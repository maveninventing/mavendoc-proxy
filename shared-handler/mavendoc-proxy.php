<?php
/**
 * MavenDoc Proxy — handler PHP universal.
 *
 * Recebe uma requisição de PDF roteada pelo servidor web (Apache/Nginx/Varnish)
 * e executa o fluxo:  md5 -> checkFile -> uploadBase64 -> redirect (wait/download).
 *
 * O servidor web deve repassar o caminho original do PDF no parâmetro
 * "mavendoc_src". Exemplo de regra (Apache):
 *
 *   RewriteRule ^(.+\.pdf)$ /mavendoc-proxy.php?mavendoc_src=$1 [L,QSA,NC]
 *
 * Configuração: copie config.example.php para config.php e edite.
 *
 * Requisitos: PHP 7.4+ com extensão cURL.
 *
 * @package mavendoc-saas-proxy
 */

/* ---------------------------------------------------------------------- */
/*  CONSTANTES DA API  (ajuste se o seu serviço usar nomes diferentes)    */
/* ---------------------------------------------------------------------- */

const MAVENDOC_PATH_PREFIX = '/mavendoc-proxy';
const MAVENDOC_AUTH_HEADER = 'X-MavenDoc-ApiKey';
const MAVENDOC_HOSTS = array(
	'prod' => 'https://mavendoc.maven.com.br',
	'hlg'  => 'https://hlg.maven.com.br',
);

/* ---------------------------------------------------------------------- */

$config = mavendoc_load_config();

// Caminho do PDF solicitado (repassado pelo servidor web).
$src = isset( $_GET['mavendoc_src'] ) ? (string) $_GET['mavendoc_src'] : '';
if ( '' === $src ) {
	mavendoc_fail( $config, 'Requisição inválida (sem origem).', 400 );
}

// Normaliza para o caminho da URL (remove querystring/fragmento).
$url_path = '/' . ltrim( explode( '?', explode( '#', $src )[0] )[0], '/' );

// Exceções: entrega normal (sem anonimizar).
foreach ( $config['exceptions'] as $ex ) {
	if ( '' !== $ex && false !== strpos( $url_path, $ex ) ) {
		mavendoc_passthrough( $config, $url_path );
	}
}

// Resolve o arquivo no disco, com segurança (precisa estar dentro do root).
$file = mavendoc_resolve_file( $config['document_root'], $url_path );
if ( ! $file ) {
	mavendoc_fail( $config, 'Arquivo não encontrado.', 404 );
}

$content  = @file_get_contents( $file );
if ( false === $content ) {
	mavendoc_handle_failure( $config, 'Não foi possível ler o arquivo.', null, null );
}
$filename = basename( $file );
$hash     = md5( $content );

// Cache hash -> {uuid, salt}.
$cached = mavendoc_cache_get( $config, $hash );
if ( $cached && ! empty( $cached['uuid'] ) ) {
	mavendoc_redirect( mavendoc_download_url( $config, $cached['uuid'], $cached['salt'] ) );
}

// checkFile.
$check = mavendoc_check_file( $config, $hash );
if ( null === $check ) {
	mavendoc_handle_failure( $config, 'Falha ao consultar o MavenDoc (checkFile).', $content, $filename );
}

if ( ! empty( $check['exists'] ) && ! empty( $check['uuid'] ) ) {
	$uuid = $check['uuid'];
	$salt = mavendoc_resolve_salt( $config, $uuid, $check );
	mavendoc_cache_set( $config, $hash, $uuid, $salt );
	mavendoc_redirect( mavendoc_download_url( $config, $uuid, $salt ) );
}

// Não existe -> uploadBase64.
$upload = mavendoc_upload_base64( $config, $filename, $hash, base64_encode( $content ) );
if ( null === $upload || empty( $upload['uuid'] ) ) {
	mavendoc_handle_failure( $config, 'Falha no upload para o MavenDoc.', $content, $filename );
}

$uuid = $upload['uuid'];
$salt = mavendoc_resolve_salt( $config, $uuid, $upload );

// Em processamento: a tela "wait" leva ao download quando ficar pronto.
mavendoc_redirect( mavendoc_wait_url( $config, $uuid, $salt ) );


/* ====================================================================== */
/*  FUNÇÕES                                                              */
/* ====================================================================== */

/**
 * Carrega config.php (ou aborta com instrução).
 *
 * @return array
 */
function mavendoc_load_config() {
	$path = __DIR__ . '/config.php';
	if ( ! is_file( $path ) ) {
		http_response_code( 500 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		exit( "MavenDoc Proxy: arquivo config.php não encontrado. Copie config.example.php para config.php e edite.\n" );
	}
	$cfg = require $path;

	$defaults = array(
		'api_key'       => '',
		'environment'   => 'prod',
		'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? '/var/www/html',
		'exceptions'    => array(),
		'failure_mode'  => 'closed',
		'cache_dir'     => sys_get_temp_dir() . '/mavendoc-cache',
		'cache_ttl'     => 43200,
		'salt_secret'   => '',
	);
	return array_merge( $defaults, is_array( $cfg ) ? $cfg : array() );
}

/**
 * Host base do ambiente.
 *
 * @param array $config Config.
 * @return string
 */
function mavendoc_base_url( $config ) {
	$env = $config['environment'];
	return MAVENDOC_HOSTS[ $env ] ?? MAVENDOC_HOSTS['prod'];
}

/**
 * Resolve o arquivo dentro do document_root com proteção anti path-traversal.
 *
 * @param string $root     Raiz pública.
 * @param string $url_path Caminho da URL.
 * @return string|false
 */
function mavendoc_resolve_file( $root, $url_path ) {
	$real_root = realpath( $root );
	if ( false === $real_root ) {
		return false;
	}
	$decoded   = rawurldecode( $url_path );
	$candidate = realpath( $real_root . '/' . ltrim( $decoded, '/' ) );

	if ( false === $candidate ) {
		return false;
	}
	if ( 0 !== strpos( $candidate, $real_root ) ) {
		return false; // fora da raiz pública
	}
	if ( '.pdf' !== strtolower( substr( $candidate, -4 ) ) ) {
		return false;
	}
	return $candidate;
}

/**
 * checkFile?hash=md5.
 *
 * @param array  $config Config.
 * @param string $hash   MD5.
 * @return array|null
 */
function mavendoc_check_file( $config, $hash ) {
	$url = mavendoc_base_url( $config ) . MAVENDOC_PATH_PREFIX . '/checkFile?hash=' . rawurlencode( $hash );
	return mavendoc_http_json(
		$config,
		'GET',
		$url,
		null,
		array( MAVENDOC_AUTH_HEADER . ': ' . $config['api_key'] )
	);
}

/**
 * uploadBase64.
 *
 * @param array  $config   Config.
 * @param string $filename Nome.
 * @param string $hash     MD5.
 * @param string $base64   Conteúdo base64.
 * @return array|null
 */
function mavendoc_upload_base64( $config, $filename, $hash, $base64 ) {
	$url  = mavendoc_base_url( $config ) . MAVENDOC_PATH_PREFIX . '/uploadBase64';
	$body = json_encode(
		array(
			'filename' => $filename,
			'hash'     => $hash,
			'data'     => $base64,
		)
	);
	return mavendoc_http_json(
		$config,
		'POST',
		$url,
		$body,
		array(
			MAVENDOC_AUTH_HEADER . ': ' . $config['api_key'],
			'Content-Type: application/json',
		)
	);
}

/**
 * Executa uma requisição HTTP e decodifica JSON. Retorna null em erro.
 *
 * @param array       $config  Config.
 * @param string      $method  Método.
 * @param string      $url     URL.
 * @param string|null $body    Corpo.
 * @param array       $headers Cabeçalhos.
 * @return array|null
 */
function mavendoc_http_json( $config, $method, $url, $body, $headers ) {
	$ch = curl_init( $url );
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => array_merge( array( 'Accept: application/json' ), $headers ),
			CURLOPT_TIMEOUT        => ( 'POST' === $method ) ? 60 : 20,
			CURLOPT_CONNECTTIMEOUT => 10,
		)
	);
	if ( null !== $body ) {
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $body );
	}
	$resp = curl_exec( $ch );
	$code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
	curl_close( $ch );

	if ( false === $resp || $code < 200 || $code >= 300 ) {
		return null;
	}
	$data = json_decode( $resp, true );
	return is_array( $data ) ? $data : null;
}

/**
 * Resolve o salt (resposta -> HMAC).
 *
 * @param array  $config   Config.
 * @param string $uuid     UUID.
 * @param array  $response Resposta da API.
 * @return string
 */
function mavendoc_resolve_salt( $config, $uuid, $response ) {
	if ( ! empty( $response['salt'] ) ) {
		return (string) $response['salt'];
	}
	if ( '' !== $config['salt_secret'] ) {
		return hash_hmac( 'sha256', $uuid, $config['salt_secret'] );
	}
	return '';
}

/**
 * URL pública de download.
 *
 * @param array  $config Config.
 * @param string $uuid   UUID.
 * @param string $salt   Salt.
 * @return string
 */
function mavendoc_download_url( $config, $uuid, $salt ) {
	return mavendoc_base_url( $config ) . MAVENDOC_PATH_PREFIX
		. '/downloadFile?id=' . rawurlencode( $uuid ) . '&salt=' . rawurlencode( $salt );
}

/**
 * URL pública da tela de espera.
 *
 * @param array  $config Config.
 * @param string $uuid   UUID.
 * @param string $salt   Salt.
 * @return string
 */
function mavendoc_wait_url( $config, $uuid, $salt ) {
	return mavendoc_base_url( $config ) . MAVENDOC_PATH_PREFIX
		. '/wait?id=' . rawurlencode( $uuid ) . '&salt=' . rawurlencode( $salt );
}

/* ----------------------------- cache em disco -------------------------- */

/**
 * Lê do cache.
 *
 * @param array  $config Config.
 * @param string $hash   Hash.
 * @return array|null
 */
function mavendoc_cache_get( $config, $hash ) {
	$file = mavendoc_cache_file( $config, $hash );
	if ( ! is_file( $file ) ) {
		return null;
	}
	if ( ( time() - filemtime( $file ) ) > (int) $config['cache_ttl'] ) {
		@unlink( $file );
		return null;
	}
	$data = json_decode( (string) @file_get_contents( $file ), true );
	return is_array( $data ) ? $data : null;
}

/**
 * Grava no cache.
 *
 * @param array  $config Config.
 * @param string $hash   Hash.
 * @param string $uuid   UUID.
 * @param string $salt   Salt.
 */
function mavendoc_cache_set( $config, $hash, $uuid, $salt ) {
	if ( ! is_dir( $config['cache_dir'] ) ) {
		@mkdir( $config['cache_dir'], 0700, true );
	}
	$file = mavendoc_cache_file( $config, $hash );
	@file_put_contents(
		$file,
		json_encode(
			array(
				'uuid' => $uuid,
				'salt' => $salt,
			)
		)
	);
}

/**
 * Caminho do arquivo de cache para um hash.
 *
 * @param array  $config Config.
 * @param string $hash   Hash.
 * @return string
 */
function mavendoc_cache_file( $config, $hash ) {
	return rtrim( $config['cache_dir'], '/' ) . '/mavendoc_' . preg_replace( '/[^a-f0-9]/', '', $hash ) . '.json';
}

/* ----------------------------- saídas ---------------------------------- */

/**
 * Redireciona (302) e encerra.
 *
 * @param string $url Destino.
 */
function mavendoc_redirect( $url ) {
	header( 'Cache-Control: no-store, no-cache, must-revalidate' );
	header( 'Location: ' . $url, true, 302 );
	exit;
}

/**
 * Entrega o arquivo original diretamente (modo exceção/open).
 *
 * @param array  $config   Config.
 * @param string $url_path Caminho.
 */
function mavendoc_passthrough( $config, $url_path ) {
	$file = mavendoc_resolve_file( $config['document_root'], $url_path );
	if ( ! $file ) {
		mavendoc_fail( $config, 'Arquivo não encontrado.', 404 );
	}
	header( 'Content-Type: application/pdf' );
	header( 'Content-Length: ' . filesize( $file ) );
	header( 'Content-Disposition: inline; filename="' . basename( $file ) . '"' );
	readfile( $file );
	exit;
}

/**
 * Decide o que fazer quando o MavenDoc falha.
 *
 * @param array       $config   Config.
 * @param string      $message  Mensagem.
 * @param string|null $content  Conteúdo (modo open).
 * @param string|null $filename Nome (modo open).
 */
function mavendoc_handle_failure( $config, $message, $content, $filename ) {
	if ( 'open' === $config['failure_mode'] && null !== $content ) {
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . strlen( $content ) );
		header( 'Content-Disposition: inline; filename="' . basename( (string) $filename ) . '"' );
		echo $content;
		exit;
	}
	mavendoc_fail( $config, 'O serviço de anonimização está indisponível. Tente novamente em instantes.', 503 );
}

/**
 * Página de erro e encerramento.
 *
 * @param array  $config  Config.
 * @param string $message Mensagem.
 * @param int    $status  HTTP status.
 */
function mavendoc_fail( $config, $message, $status = 503 ) {
	http_response_code( $status );
	header( 'Cache-Control: no-store' );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!doctype html><meta charset="utf-8"><title>MavenDoc</title>';
	echo '<div style="font-family:system-ui,Arial,sans-serif;max-width:520px;margin:80px auto;text-align:center">';
	echo '<h2 style="color:#0b3d91">MavenDoc</h2><p>' . htmlspecialchars( $message, ENT_QUOTES, 'UTF-8' ) . '</p></div>';
	exit;
}
