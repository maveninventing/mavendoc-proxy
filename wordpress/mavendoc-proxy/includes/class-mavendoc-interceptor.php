<?php
/**
 * Interceptador de PDFs.
 *
 * Duas responsabilidades:
 *  1) Reescrever, no HTML da página, os links que apontam para arquivos .pdf,
 *     fazendo-os passar pelo nosso endpoint interceptador.
 *  2) Tratar as requisições desse endpoint, executando o fluxo do proxy
 *     (md5 -> checkFile -> uploadBase64 -> redirect para wait/downloadFile).
 *
 * @package MavenDoc_Proxy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MavenDoc_Interceptor {

	/**
	 * Liga os hooks.
	 */
	public function __construct() {
		// Trata as requisições do interceptador o mais cedo possível.
		add_action( 'parse_request', array( $this, 'maybe_handle_request' ) );

		// Buffer de saída para reescrever os links .pdf na página.
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 1 );
	}

	/* --------------------------------------------------------------------- */
	/*  (1) TRATAMENTO DO ENDPOINT INTERCEPTADOR                             */
	/* --------------------------------------------------------------------- */

	/**
	 * Detecta ?mavendoc_proxy=... e executa o fluxo.
	 */
	public function maybe_handle_request() {
		// Public proxy endpoint reached via a rewritten link / server rewrite, not an
		// authenticated form. By design there is no nonce: the signed-link mode is validated
		// by an HMAC signature (below) and the upload mode is constrained to the uploads
		// folder. All reads are unslashed and sanitized; nonce verification does not apply.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['mavendoc_proxy'] ) ) {
			return;
		}

		$mode = sanitize_text_field( wp_unslash( $_GET['mavendoc_proxy'] ) );

		// Modo "upload": acesso direto a um PDF da pasta de uploads (via .htaccess).
		if ( 'upload' === $mode ) {
			$rel  = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : '';
			$path = $this->resolve_uploads_path( $rel );
			if ( ! $path ) {
				$this->fail( __( 'Arquivo não encontrado.', 'mavendoc-proxy' ) );
			}
			$this->process_local_file( $path, basename( $path ) );
			return; // process_local_file faz redirect e exit.
		}

		// Modo assinado: links reescritos no HTML.
		$src = isset( $_GET['src'] ) ? sanitize_text_field( wp_unslash( $_GET['src'] ) ) : '';
		$sig = isset( $_GET['sig'] ) ? sanitize_text_field( wp_unslash( $_GET['sig'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $src || '' === $sig ) {
			$this->fail( __( 'Requisição inválida.', 'mavendoc-proxy' ) );
		}
		if ( ! hash_equals( self::sign( $src ), $sig ) ) {
			$this->fail( __( 'Assinatura inválida.', 'mavendoc-proxy' ) );
		}

		$url = self::b64url_decode( $src );
		if ( false === $url || '' === $url ) {
			$this->fail( __( 'Origem inválida.', 'mavendoc-proxy' ) );
		}

		$this->process_source_url( $url );
	}

	/**
	 * Resolve a URL de origem e dispara o processamento.
	 *
	 * @param string $url URL absoluta do PDF.
	 */
	protected function process_source_url( $url ) {
		// Tenta resolver para arquivo local (mais rápido que baixar).
		$local = $this->url_to_local_path( $url );
		if ( $local ) {
			$this->process_local_file( $local, basename( wp_parse_url( $url, PHP_URL_PATH ) ) );
			return;
		}

		// Externo: baixa o conteúdo.
		$resp = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			$this->handle_failure( __( 'Não foi possível obter o PDF de origem.', 'mavendoc-proxy' ) );
		}
		$content  = wp_remote_retrieve_body( $resp );
		$filename = basename( wp_parse_url( $url, PHP_URL_PATH ) );
		$this->process_content( $content, $filename );
	}

	/**
	 * Lê um arquivo local e dispara o processamento.
	 *
	 * @param string $path     Caminho absoluto.
	 * @param string $filename Nome do arquivo.
	 */
	protected function process_local_file( $path, $filename ) {
		$content = @file_get_contents( $path ); // phpcs:ignore
		if ( false === $content ) {
			$this->handle_failure( __( 'Não foi possível ler o arquivo.', 'mavendoc-proxy' ) );
		}
		$this->process_content( $content, $filename );
	}

	/**
	 * Núcleo do fluxo: md5 -> cache -> checkFile -> uploadBase64 -> redirect.
	 *
	 * @param string $content  Conteúdo binário do PDF.
	 * @param string $filename Nome do arquivo.
	 */
	protected function process_content( $content, $filename ) {
		// Content fingerprint for cache/dedup — NOT a security hash. The MavenDoc API keys
		// documents by their MD5, so this must stay MD5 to match the service contract.
		$hash = md5( $content );

		// Cache: hash -> {uuid, salt} (pula a chamada à API se já conhecido).
		$cached = get_transient( 'mavendoc_h_' . $hash );
		if ( is_array( $cached ) && ! empty( $cached['uuid'] ) ) {
			$this->redirect( MavenDoc_Client::download_url( $cached['uuid'], $cached['salt'] ) );
		}

		// (2) checkFile.
		$check = MavenDoc_Client::check_file( $hash );
		if ( is_wp_error( $check ) ) {
			$this->handle_failure( $check->get_error_message(), $content, $filename );
		}

		if ( ! empty( $check['exists'] ) && ! empty( $check['uuid'] ) ) {
			$uuid = $check['uuid'];
			$salt = MavenDoc_Client::resolve_salt( $uuid, $check );
			$this->cache( $hash, $uuid, $salt );
			$this->redirect( MavenDoc_Client::download_url( $uuid, $salt ) );
		}

		// (3) não existe -> uploadBase64.
		$upload = MavenDoc_Client::upload_base64( $filename, $hash, base64_encode( $content ) );
		if ( is_wp_error( $upload ) || empty( $upload['uuid'] ) ) {
			$msg = is_wp_error( $upload ) ? $upload->get_error_message() : __( 'Falha no upload para o MavenDoc.', 'mavendoc-proxy' );
			$this->handle_failure( $msg, $content, $filename );
		}

		$uuid = $upload['uuid'];
		$salt = MavenDoc_Client::resolve_salt( $uuid, $upload );

		// Ainda processando: a tela "wait" redireciona ao download quando pronto.
		$this->redirect( MavenDoc_Client::wait_url( $uuid, $salt ) );
	}

	/* --------------------------------------------------------------------- */
	/*  (2) REESCRITA DE LINKS NO HTML                                       */
	/* --------------------------------------------------------------------- */

	/**
	 * Inicia o buffer de saída no front-end, se aplicável.
	 */
	public function maybe_start_buffer() {
		if ( is_admin() || is_feed() || is_robots() ) {
			return;
		}
		// Sem API KEY, o plugin não faz nada (modo "desligado").
		if ( '' === MavenDoc_Proxy::get_option( 'api_key', '' ) ) {
			return;
		}
		// Respeita os caminhos de exceção para a URL atual.
		if ( $this->is_excepted_request() ) {
			return;
		}
		ob_start( array( $this, 'rewrite_buffer' ) );
	}

	/**
	 * Reescreve os links .pdf no HTML.
	 *
	 * @param string $html HTML da página.
	 * @return string
	 */
	public function rewrite_buffer( $html ) {
		if ( false === stripos( $html, '.pdf' ) ) {
			return $html;
		}

		$scope     = MavenDoc_Proxy::get_option( 'scope', 'site' ); // site | all
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

		// Casa href|src|data = "...algo.pdf[?query]"
		$pattern = '/(href|src|data)\s*=\s*([\'"])([^\'"]+?\.pdf)((?:\?|#)[^\'"]*)?\2/i';

		$html = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $scope, $site_host ) {
				$attr  = $m[1];
				$quote = $m[2];
				$raw   = $m[3] . ( isset( $m[4] ) ? $m[4] : '' );

				$abs  = $this->to_absolute_url( $raw );
				$host = wp_parse_url( $abs, PHP_URL_HOST );

				// Já é uma URL do nosso proxy? Não mexe.
				if ( false !== strpos( $abs, 'mavendoc_proxy=' ) ) {
					return $m[0];
				}
				// Escopo "apenas deste site": ignora PDFs externos.
				if ( 'site' === $scope && $host && $host !== $site_host ) {
					return $m[0];
				}
				// Caminho em exceção.
				if ( $this->is_excepted_url( $abs ) ) {
					return $m[0];
				}

				$proxied = $this->interceptor_url( $abs );
				return $attr . '=' . $quote . esc_attr( $proxied ) . $quote;
			},
			$html
		);

		return $html;
	}

	/**
	 * Monta a URL do endpoint interceptador (assinada) para uma URL de PDF.
	 *
	 * @param string $abs_url URL absoluta do PDF.
	 * @return string
	 */
	public function interceptor_url( $abs_url ) {
		$src = self::b64url_encode( $abs_url );
		return add_query_arg(
			array(
				'mavendoc_proxy' => '1',
				'src'            => $src,
				'sig'            => self::sign( $src ),
			),
			home_url( '/' )
		);
	}

	/* --------------------------------------------------------------------- */
	/*  HELPERS                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Converte uma URL possivelmente relativa em absoluta (mesma origem).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected function to_absolute_url( $url ) {
		$url = trim( $url );
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return ( is_ssl() ? 'https:' : 'http:' ) . $url;
		}
		if ( 0 === strpos( $url, '/' ) ) {
			return home_url( $url );
		}
		// Relativa sem barra: resolve a partir da home (aproximação).
		return home_url( '/' . ltrim( $url, '/' ) );
	}

	/**
	 * Resolve um caminho relativo dentro da pasta de uploads, com segurança.
	 *
	 * @param string $rel Caminho relativo.
	 * @return string|false
	 */
	protected function resolve_uploads_path( $rel ) {
		$uploads = wp_get_upload_dir();
		$base    = $uploads['basedir'];

		$rel       = ltrim( str_replace( '\\', '/', $rel ), '/' );
		$candidate = realpath( $base . '/' . $rel );
		$real_base = realpath( $base );

		if ( false === $candidate || false === $real_base ) {
			return false;
		}
		// Garante que está DENTRO da pasta de uploads (anti path traversal).
		if ( 0 !== strpos( $candidate, $real_base ) ) {
			return false;
		}
		if ( '.pdf' !== strtolower( substr( $candidate, -4 ) ) ) {
			return false;
		}
		return $candidate;
	}

	/**
	 * Se a URL apontar para a pasta de uploads, devolve o caminho local.
	 *
	 * @param string $url URL absoluta.
	 * @return string|false
	 */
	protected function url_to_local_path( $url ) {
		$uploads = wp_get_upload_dir();
		$baseurl = $uploads['baseurl'];

		// Normaliza esquema para comparar.
		$url_n     = preg_replace( '#^https?:#i', '', $url );
		$baseurl_n = preg_replace( '#^https?:#i', '', $baseurl );

		if ( 0 === strpos( $url_n, $baseurl_n ) ) {
			$rel = substr( $url_n, strlen( $baseurl_n ) );
			$rel = explode( '?', $rel )[0];
			return $this->resolve_uploads_path( $rel );
		}
		return false;
	}

	/**
	 * Lista de caminhos de exceção (uma linha por caminho).
	 *
	 * @return array
	 */
	protected function exceptions() {
		$raw = (string) MavenDoc_Proxy::get_option( 'exceptions', '' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Verifica se uma URL bate com algum caminho de exceção.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	protected function is_excepted_url( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		foreach ( $this->exceptions() as $ex ) {
			if ( '' !== $ex && false !== strpos( $path, $ex ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Verifica se a requisição atual está em um caminho de exceção.
	 *
	 * @return bool
	 */
	protected function is_excepted_request() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		foreach ( $this->exceptions() as $ex ) {
			if ( '' !== $ex && false !== strpos( $uri, $ex ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Salva no cache hash -> {uuid, salt}.
	 *
	 * @param string $hash Hash.
	 * @param string $uuid UUID.
	 * @param string $salt Salt.
	 */
	protected function cache( $hash, $uuid, $salt ) {
		$ttl = (int) MavenDoc_Proxy::get_option( 'cache_ttl', 43200 );
		set_transient(
			'mavendoc_h_' . $hash,
			array(
				'uuid' => $uuid,
				'salt' => $salt,
			),
			$ttl
		);
	}

	/**
	 * Decide o que fazer quando o MavenDoc falha.
	 *
	 * @param string      $message  Mensagem.
	 * @param string|null $content  Conteúdo do PDF (para modo "open").
	 * @param string|null $filename Nome (para modo "open").
	 */
	protected function handle_failure( $message, $content = null, $filename = null ) {
		$mode = MavenDoc_Proxy::get_option( 'failure_mode', 'closed' );

		if ( 'open' === $mode && null !== $content ) {
			// Entrega o ORIGINAL (NÃO recomendado — pode vazar não anonimizado).
			nocache_headers();
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: inline; filename="' . sanitize_file_name( (string) $filename ) . '"' );
			header( 'Content-Length: ' . strlen( $content ) );
			echo $content; // phpcs:ignore
			exit;
		}

		$this->fail( __( 'O serviço de anonimização está indisponível no momento. Tente novamente em instantes.', 'mavendoc-proxy' ) );
	}

	/**
	 * Encerra com uma página de erro 503.
	 *
	 * @param string $message Mensagem.
	 */
	protected function fail( $message ) {
		status_header( 503 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><meta charset="utf-8"><title>MavenDoc</title>';
		echo '<div style="font-family:system-ui,Arial,sans-serif;max-width:520px;margin:80px auto;text-align:center">';
		echo '<h2 style="color:#0b3d91">MavenDoc</h2>';
		echo '<p>' . esc_html( $message ) . '</p>';
		echo '</div>';
		exit;
	}

	/**
	 * Redireciona (302) e encerra.
	 *
	 * @param string $url URL de destino.
	 */
	protected function redirect( $url ) {
		nocache_headers();
		wp_redirect( $url, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect — destino é o host MavenDoc configurado.
		exit;
	}

	/* --------------------------------------------------------------------- */
	/*  ASSINATURA / ENCODING                                                */
	/* --------------------------------------------------------------------- */

	/**
	 * Assina dados com o segredo do plugin (anti open-proxy).
	 *
	 * @param string $data Dados.
	 * @return string
	 */
	public static function sign( $data ) {
		return hash_hmac( 'sha256', $data, (string) MavenDoc_Proxy::get_option( 'secret', '' ) );
	}

	/**
	 * Base64 URL-safe (encode).
	 *
	 * @param string $s String.
	 * @return string
	 */
	public static function b64url_encode( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	/**
	 * Base64 URL-safe (decode).
	 *
	 * @param string $s String.
	 * @return string|false
	 */
	public static function b64url_decode( $s ) {
		return base64_decode( strtr( $s, '-_', '+/' ) ); // phpcs:ignore
	}
}
