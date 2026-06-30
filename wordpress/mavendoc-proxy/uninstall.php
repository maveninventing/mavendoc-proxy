<?php
/**
 * Executado quando o plugin é REMOVIDO (não apenas desativado).
 * Limpa as configurações e o cache.
 *
 * @package MavenDoc_Proxy
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'mavendoc_proxy_options' );

global $wpdb;
// Bulk-remove our hash->uuid cache transients. Direct query (no user input; only our own
// static prefixes) because there is no core API to delete transients by prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_mavendoc_h_%' OR option_name LIKE '_transient_timeout_mavendoc_h_%'" );
