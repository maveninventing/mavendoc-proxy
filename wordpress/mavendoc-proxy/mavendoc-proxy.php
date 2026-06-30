<?php
/**
 * Plugin Name:       MavenDoc Proxy
 * Plugin URI:        https://maven.com.br/mavendoc
 * Description:       Anonimiza automaticamente todos os PDFs do seu site antes de entregá-los ao público, usando o serviço MavenDoc. Sem precisar programar — basta informar sua API KEY e o ambiente.
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Maven
 * Author URI:        https://maven.com.br
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mavendoc-proxy
 * Domain Path:       /languages
 *
 * @package MavenDoc_Proxy
 */

// Bloqueia acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MAVENDOC_PROXY_VERSION', '1.0.0' );
define( 'MAVENDOC_PROXY_FILE', __FILE__ );
define( 'MAVENDOC_PROXY_DIR', plugin_dir_path( __FILE__ ) );
define( 'MAVENDOC_PROXY_URL', plugin_dir_url( __FILE__ ) );
define( 'MAVENDOC_PROXY_BASENAME', plugin_basename( __FILE__ ) );

require_once MAVENDOC_PROXY_DIR . 'includes/class-mavendoc-proxy.php';
require_once MAVENDOC_PROXY_DIR . 'includes/class-mavendoc-client.php';
require_once MAVENDOC_PROXY_DIR . 'includes/class-mavendoc-interceptor.php';
require_once MAVENDOC_PROXY_DIR . 'includes/class-mavendoc-settings.php';

register_activation_hook( __FILE__, array( 'MavenDoc_Proxy', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'MavenDoc_Proxy', 'deactivate' ) );

// Inicializa o plugin.
add_action(
	'plugins_loaded',
	function () {
		MavenDoc_Proxy::instance();
	}
);
