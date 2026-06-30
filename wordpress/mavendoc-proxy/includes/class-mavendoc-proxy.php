<?php
/**
 * Classe principal do plugin (singleton).
 *
 * @package MavenDoc_Proxy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MavenDoc_Proxy {

	/**
	 * Instância única.
	 *
	 * @var MavenDoc_Proxy|null
	 */
	private static $instance = null;

	/**
	 * Nome da option onde guardamos todas as configurações.
	 */
	const OPTION = 'mavendoc_proxy_options';

	/**
	 * Retorna (e cria, se preciso) a instância única.
	 *
	 * @return MavenDoc_Proxy
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Construtor: liga os módulos.
	 */
	private function __construct() {
		load_plugin_textdomain( 'mavendoc-proxy', false, dirname( MAVENDOC_PROXY_BASENAME ) . '/languages' );

		// Painel de administração.
		if ( is_admin() ) {
			new MavenDoc_Settings();
		}

		// Interceptador (front-end + handler das requisições do proxy).
		new MavenDoc_Interceptor();
	}

	/**
	 * Lê uma configuração.
	 *
	 * @param string $key     Chave.
	 * @param mixed  $default Valor padrão.
	 * @return mixed
	 */
	public static function get_option( $key, $default = '' ) {
		$opts = get_option( self::OPTION, array() );
		return ( is_array( $opts ) && isset( $opts[ $key ] ) ) ? $opts[ $key ] : $default;
	}

	/**
	 * Configurações padrão.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'      => '',
			'environment'  => 'prod',   // prod | hlg
			'scope'        => 'site',   // site | all
			'exceptions'   => '',       // um caminho por linha
			'salt_secret'  => '',       // opcional (ver CONTRATO-API.md)
			'failure_mode' => 'closed', // closed | open
			'cache_ttl'    => 43200,    // 12h em segundos
			'secret'       => '',       // gerado na ativação (assinatura de URLs)
		);
	}

	/**
	 * Ativação: garante defaults e gera o segredo de assinatura.
	 */
	public static function activate() {
		$opts = get_option( self::OPTION, array() );
		if ( ! is_array( $opts ) ) {
			$opts = array();
		}
		$opts = array_merge( self::defaults(), $opts );

		if ( empty( $opts['secret'] ) ) {
			$opts['secret'] = wp_generate_password( 64, true, true );
		}

		update_option( self::OPTION, $opts );
	}

	/**
	 * Desativação: limpa transientes de cache (mantém as configurações).
	 */
	public static function deactivate() {
		global $wpdb;
		// Bulk-remove our hash->uuid cache transients. Direct query (no user input; only our
		// own static prefixes) because there is no core API to delete transients by prefix.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mavendoc_h_%' OR option_name LIKE '_transient_timeout_mavendoc_h_%'" );
	}
}
