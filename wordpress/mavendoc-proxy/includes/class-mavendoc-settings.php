<?php
/**
 * Página de configurações no painel do WordPress.
 *
 * @package MavenDoc_Proxy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MavenDoc_Settings {

	/**
	 * Liga os hooks de administração.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_mavendoc_test', array( $this, 'ajax_test' ) );
		add_filter( 'plugin_action_links_' . MAVENDOC_PROXY_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Adiciona o item de menu em Configurações.
	 */
	public function menu() {
		add_options_page(
			__( 'MavenDoc Proxy', 'mavendoc-proxy' ),
			__( 'MavenDoc Proxy', 'mavendoc-proxy' ),
			'manage_options',
			'mavendoc-proxy',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Link "Configurações" na lista de plugins.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url  = admin_url( 'options-general.php?page=mavendoc-proxy' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Configurações', 'mavendoc-proxy' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Carrega CSS e JS apenas na nossa página.
	 *
	 * @param string $hook Hook atual.
	 */
	public function assets( $hook ) {
		if ( 'settings_page_mavendoc-proxy' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'mavendoc-proxy-admin', MAVENDOC_PROXY_URL . 'assets/admin.css', array(), MAVENDOC_PROXY_VERSION );
		wp_enqueue_script( 'mavendoc-proxy-admin', MAVENDOC_PROXY_URL . 'assets/admin.js', array(), MAVENDOC_PROXY_VERSION, true );
		wp_localize_script(
			'mavendoc-proxy-admin',
			'MavenDocProxy',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'mavendoc_test' ),
				'show'          => __( 'Mostrar', 'mavendoc-proxy' ),
				'hide'          => __( 'Ocultar', 'mavendoc-proxy' ),
				'testing'       => __( 'Testando…', 'mavendoc-proxy' ),
				'requestFailed' => __( 'Falha na requisição.', 'mavendoc-proxy' ),
			)
		);
	}

	/**
	 * Registra a option e a sanitização.
	 */
	public function register() {
		register_setting(
			'mavendoc_proxy_group',
			MavenDoc_Proxy::OPTION,
			array( $this, 'sanitize' )
		);
	}

	/**
	 * Sanitiza os campos do formulário.
	 *
	 * @param array $input Entrada.
	 * @return array
	 */
	public function sanitize( $input ) {
		$current = get_option( MavenDoc_Proxy::OPTION, array() );
		if ( ! is_array( $current ) ) {
			$current = array();
		}
		$out = array_merge( MavenDoc_Proxy::defaults(), $current );

		$out['api_key']     = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
		$out['environment'] = ( isset( $input['environment'] ) && 'hlg' === $input['environment'] ) ? 'hlg' : 'prod';
		$out['scope']       = ( isset( $input['scope'] ) && 'all' === $input['scope'] ) ? 'all' : 'site';
		$out['failure_mode'] = ( isset( $input['failure_mode'] ) && 'open' === $input['failure_mode'] ) ? 'open' : 'closed';
		$out['salt_secret'] = isset( $input['salt_secret'] ) ? sanitize_text_field( $input['salt_secret'] ) : '';
		$out['cache_ttl']   = isset( $input['cache_ttl'] ) ? max( 0, (int) $input['cache_ttl'] ) : 43200;
		$out['exceptions']  = isset( $input['exceptions'] ) ? sanitize_textarea_field( $input['exceptions'] ) : '';

		// Garante que o segredo de assinatura exista.
		if ( empty( $out['secret'] ) ) {
			$out['secret'] = wp_generate_password( 64, true, true );
		}

		return $out;
	}

	/**
	 * Renderiza a página de configurações.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$env          = MavenDoc_Proxy::get_option( 'environment', 'prod' );
		$scope        = MavenDoc_Proxy::get_option( 'scope', 'site' );
		$failure_mode = MavenDoc_Proxy::get_option( 'failure_mode', 'closed' );
		$api_key      = MavenDoc_Proxy::get_option( 'api_key', '' );
		$salt_secret  = MavenDoc_Proxy::get_option( 'salt_secret', '' );
		$cache_ttl    = MavenDoc_Proxy::get_option( 'cache_ttl', 43200 );
		$exceptions   = MavenDoc_Proxy::get_option( 'exceptions', '' );
		?>
		<div class="wrap mavendoc-wrap">
			<h1><span class="mavendoc-badge">MavenDoc</span> <?php esc_html_e( 'Proxy de Anonimização de PDFs', 'mavendoc-proxy' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Com o plugin ativo, todo arquivo PDF do seu site passa pelo MavenDoc e é anonimizado antes de chegar ao público.', 'mavendoc-proxy' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'mavendoc_proxy_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mavendoc_api_key"><?php esc_html_e( 'API KEY', 'mavendoc-proxy' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[api_key]"
								id="mavendoc_api_key" type="password" class="regular-text"
								value="<?php echo esc_attr( $api_key ); ?>" autocomplete="off" />
							<button type="button" class="button" id="mavendoc-toggle-key"><?php esc_html_e( 'Mostrar', 'mavendoc-proxy' ); ?></button>
							<p class="description"><?php esc_html_e( 'Sua chave do MavenDoc. Fica somente no servidor, nunca aparece para o visitante.', 'mavendoc-proxy' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Ambiente', 'mavendoc-proxy' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[environment]" value="prod" <?php checked( $env, 'prod' ); ?> />
								<?php esc_html_e( 'Produção', 'mavendoc-proxy' ); ?> — <code>mavendoc.maven.com.br</code></label><br />
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[environment]" value="hlg" <?php checked( $env, 'hlg' ); ?> />
								<?php esc_html_e( 'Homologação', 'mavendoc-proxy' ); ?> — <code>hlg.maven.com.br</code></label>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Abrangência', 'mavendoc-proxy' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[scope]" value="site" <?php checked( $scope, 'site' ); ?> />
								<?php esc_html_e( 'Apenas PDFs deste site (recomendado)', 'mavendoc-proxy' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[scope]" value="all" <?php checked( $scope, 'all' ); ?> />
								<?php esc_html_e( 'Todos os PDFs (inclusive links externos)', 'mavendoc-proxy' ); ?></label>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="mavendoc_exceptions"><?php esc_html_e( 'Caminhos de exceção', 'mavendoc-proxy' ); ?></label></th>
						<td>
							<textarea name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[exceptions]" id="mavendoc_exceptions"
								rows="5" class="large-text code" placeholder="/wp-content/uploads/publicos/&#10;/editais-abertos/"><?php echo esc_textarea( $exceptions ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Um caminho por linha. PDFs cuja URL contenha algum desses trechos NÃO serão anonimizados.', 'mavendoc-proxy' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'Se o MavenDoc falhar', 'mavendoc-proxy' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[failure_mode]" value="closed" <?php checked( $failure_mode, 'closed' ); ?> />
								<?php esc_html_e( 'Bloquear a entrega (seguro — recomendado)', 'mavendoc-proxy' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[failure_mode]" value="open" <?php checked( $failure_mode, 'open' ); ?> />
								<?php esc_html_e( 'Entregar o PDF original (não recomendado — pode vazar)', 'mavendoc-proxy' ); ?></label>
						</td>
					</tr>

					<tr class="mavendoc-advanced">
						<th scope="row"><label for="mavendoc_salt_secret"><?php esc_html_e( 'Salt secret (opcional)', 'mavendoc-proxy' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[salt_secret]" id="mavendoc_salt_secret"
								type="text" class="regular-text" value="<?php echo esc_attr( $salt_secret ); ?>" autocomplete="off" />
							<p class="description"><?php esc_html_e( 'Só preencha se o seu serviço NÃO devolve o "salt" e você quer que o plugin o calcule (HMAC-SHA256). Veja o CONTRATO-API.', 'mavendoc-proxy' ); ?></p>
						</td>
					</tr>

					<tr class="mavendoc-advanced">
						<th scope="row"><label for="mavendoc_cache_ttl"><?php esc_html_e( 'Cache (segundos)', 'mavendoc-proxy' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( MavenDoc_Proxy::OPTION ); ?>[cache_ttl]" id="mavendoc_cache_ttl"
								type="number" min="0" step="60" value="<?php echo esc_attr( $cache_ttl ); ?>" class="small-text" />
							<p class="description"><?php esc_html_e( 'Tempo que o plugin lembra do par arquivo→documento processado, para não consultar a API toda vez. Padrão: 43200 (12h).', 'mavendoc-proxy' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Salvar configurações', 'mavendoc-proxy' ) ); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'Testar conexão', 'mavendoc-proxy' ); ?></h2>
			<p><?php esc_html_e( 'Verifica se o servidor consegue falar com o MavenDoc usando a API KEY e o ambiente salvos acima.', 'mavendoc-proxy' ); ?></p>
			<p>
				<button type="button" class="button button-secondary" id="mavendoc-test"><?php esc_html_e( 'Testar agora', 'mavendoc-proxy' ); ?></button>
				<span id="mavendoc-test-result" class="mavendoc-result"></span>
			</p>
		</div>
		<?php
	}

	/**
	 * AJAX: testa a conexão chamando checkFile com um hash fictício.
	 */
	public function ajax_test() {
		check_ajax_referer( 'mavendoc_test' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sem permissão.', 'mavendoc-proxy' ) ) );
		}
		if ( '' === MavenDoc_Proxy::get_option( 'api_key', '' ) ) {
			wp_send_json_error( array( 'message' => __( 'Informe e salve a API KEY antes de testar.', 'mavendoc-proxy' ) ) );
		}

		// Hash fictício só para checar conectividade e autenticação.
		$result = MavenDoc_Client::check_file( md5( 'mavendoc-proxy-ping' ) );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$code = $result->get_error_code();
			if ( 'mavendoc_http' === $code && is_array( $data ) ) {
				wp_send_json_error( array( 'message' => sprintf( __( 'Conectou, mas o MavenDoc respondeu com erro: %s. Confira a API KEY e o ambiente.', 'mavendoc-proxy' ), $result->get_error_message() ) ) );
			}
			wp_send_json_error( array( 'message' => sprintf( __( 'Não foi possível conectar: %s', 'mavendoc-proxy' ), $result->get_error_message() ) ) );
		}

		// Recebemos JSON válido => conectividade + auth OK.
		wp_send_json_success( array( 'message' => __( '✓ Conexão OK! O servidor fala com o MavenDoc.', 'mavendoc-proxy' ) ) );
	}
}
