<?php
/**
 * Cliente HTTP da API MavenDoc.
 *
 * >>> Se o seu serviço usar nomes diferentes, ajuste as constantes abaixo. <<<
 *
 * @package MavenDoc_Proxy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MavenDoc_Client {

	/** Prefixo de caminho dos endpoints. */
	const PATH_PREFIX = '/mavendoc-proxy';

	/** Cabeçalho de autenticação (API KEY). */
	const AUTH_HEADER = 'X-MavenDoc-ApiKey';

	/**
	 * Mapa de ambientes -> host.
	 *
	 * @return array
	 */
	public static function host_map() {
		return array(
			'prod' => 'https://mavendoc.maven.com.br',
			'hlg'  => 'https://hlg.maven.com.br',
		);
	}

	/**
	 * URL base do ambiente configurado.
	 *
	 * @return string
	 */
	public static function base_url() {
		$env = MavenDoc_Proxy::get_option( 'environment', 'prod' );
		$map = self::host_map();
		return isset( $map[ $env ] ) ? $map[ $env ] : $map['prod'];
	}

	/**
	 * Monta a URL de um endpoint da API.
	 *
	 * @param string $endpoint Ex.: '/checkFile'.
	 * @return string
	 */
	public static function api_url( $endpoint ) {
		return self::base_url() . self::PATH_PREFIX . $endpoint;
	}

	/**
	 * Cabeçalhos autenticados (chamadas de servidor).
	 *
	 * @return array
	 */
	public static function auth_headers() {
		return array(
			self::AUTH_HEADER => MavenDoc_Proxy::get_option( 'api_key', '' ),
			'Accept'          => 'application/json',
		);
	}

	/**
	 * checkFile?hash=md5 (usa API KEY).
	 *
	 * @param string $hash MD5 do PDF.
	 * @return array|WP_Error
	 */
	public static function check_file( $hash ) {
		$url  = add_query_arg( array( 'hash' => $hash ), self::api_url( '/checkFile' ) );
		$resp = wp_remote_get(
			$url,
			array(
				'timeout' => 20,
				'headers' => self::auth_headers(),
			)
		);
		return self::parse_json( $resp );
	}

	/**
	 * uploadBase64 (usa API KEY).
	 *
	 * @param string $filename Nome do arquivo.
	 * @param string $hash     MD5.
	 * @param string $base64   Conteúdo em base64.
	 * @return array|WP_Error
	 */
	public static function upload_base64( $filename, $hash, $base64 ) {
		$url  = self::api_url( '/uploadBase64' );
		$resp = wp_remote_post(
			$url,
			array(
				'timeout' => 60,
				'headers' => array_merge(
					self::auth_headers(),
					array( 'Content-Type' => 'application/json' )
				),
				'body'    => wp_json_encode(
					array(
						'filename' => $filename,
						'hash'     => $hash,
						'data'     => $base64,
					)
				),
			)
		);
		return self::parse_json( $resp );
	}

	/**
	 * URL pública para download do PDF anonimizado.
	 *
	 * @param string $uuid UUID.
	 * @param string $salt Salt.
	 * @return string
	 */
	public static function download_url( $uuid, $salt ) {
		return add_query_arg(
			array(
				'id'   => rawurlencode( $uuid ),
				'salt' => rawurlencode( $salt ),
			),
			self::api_url( '/downloadFile' )
		);
	}

	/**
	 * URL pública da tela de espera.
	 *
	 * @param string $uuid UUID.
	 * @param string $salt Salt.
	 * @return string
	 */
	public static function wait_url( $uuid, $salt ) {
		return add_query_arg(
			array(
				'id'   => rawurlencode( $uuid ),
				'salt' => rawurlencode( $salt ),
			),
			self::api_url( '/wait' )
		);
	}

	/**
	 * Resolve o salt: primeiro tenta o campo da resposta; senão deriva por HMAC.
	 *
	 * @param string $uuid     UUID.
	 * @param array  $response Resposta da API.
	 * @return string
	 */
	public static function resolve_salt( $uuid, $response ) {
		if ( is_array( $response ) && ! empty( $response['salt'] ) ) {
			return (string) $response['salt'];
		}
		$secret = MavenDoc_Proxy::get_option( 'salt_secret', '' );
		if ( '' !== $secret ) {
			return hash_hmac( 'sha256', $uuid, $secret );
		}
		return '';
	}

	/**
	 * Interpreta a resposta JSON, tratando erros HTTP.
	 *
	 * @param array|WP_Error $resp Resposta do wp_remote_*.
	 * @return array|WP_Error
	 */
	protected static function parse_json( $resp ) {
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = wp_remote_retrieve_body( $resp );

		// Detecta um desafio do Cloudflare: ele bloqueia chamadas servidor-a-servidor
		// (checkFile/uploadBase64) devolvendo uma página HTML em vez do JSON da API.
		$cf_mitigated = wp_remote_retrieve_header( $resp, 'cf-mitigated' );
		if ( 'challenge' === $cf_mitigated
			|| ( $code >= 400 && is_string( $body ) && false !== stripos( $body, 'cf-chl' ) )
			|| ( is_string( $body ) && false !== stripos( $body, '<title>Just a moment' ) ) ) {
			return new WP_Error(
				'mavendoc_cf_challenge',
				__( 'O serviço está protegido por um desafio do Cloudflare que bloqueia chamadas automáticas. No Cloudflare, crie uma regra de WAF para liberar (skip) as chamadas ao serviço MavenDoc Proxy.', 'mavendoc-proxy' )
			);
		}

		$data = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'mavendoc_http', sprintf( 'HTTP %d do MavenDoc', $code ), array( 'body' => $body ) );
		}
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'mavendoc_json', 'Resposta inválida (JSON) do MavenDoc.' );
		}
		return $data;
	}
}
