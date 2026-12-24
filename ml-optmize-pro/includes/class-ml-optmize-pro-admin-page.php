<?php
/**
 * Admin Page — render das telas premium (Performance Hub + tabs).
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Admin_Page {

	/**
	 * Renderiza dashboard (Performance Hub).
	 */
	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permissão negada.', 'ml-optmize-pro' ) );
		}
		$score   = ML_Optimize_Pro_Performance_Hub::get_score();
		$modules = ML_Optimize_Pro_Performance_Hub::get_active_modules();
		$db      = ML_Optimize_Pro_Performance_Hub::get_db_stats();
		$logs    = ML_Optimize_Pro_Logs::get( 8 );
		$last_cleanup = get_option( 'ml_optimize_pro_last_cleanup', '' );
		$last_preload = get_option( 'ml_optimize_pro_last_preload', '' );
		?>
		<div class="wrap ml-optmize-pro-admin">
			<?php self::render_header( 'Painel', 'Nota estimada de otimização, módulos ligados e atalhos.' ); ?>
			<?php self::render_tabs( 'dashboard' ); ?>

			<div class="mlopt-grid">
				<div class="mlopt-card">
					<h2>Nota estimada</h2>
					<div class="mlopt-score-display">
						<div class="mlopt-score-value-big"><?php echo (int) $score['percentage']; ?><span>%</span></div>
						<div class="mlopt-score-label-big">Otimização estimada</div>
					</div>
					<p class="description">Nota calculada pelos módulos ligados e pela configuração atual.</p>
				</div>

				<div class="mlopt-card">
					<h2>Módulos ligados</h2>
					<p class="description"><?php echo (int) $modules['active']; ?> de <?php echo (int) $modules['total']; ?> módulos ligados.</p>
					<div class="mlopt-modules-grid">
						<?php foreach ( $modules['modules'] as $name => $on ) : ?>
							<div class="mlopt-module-pill <?php echo $on ? 'is-on' : 'is-off'; ?>">
								<span class="dashicons <?php echo $on ? 'dashicons-yes' : 'dashicons-minus'; ?>"></span>
								<?php echo esc_html( self::module_label( $name ) ); ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="mlopt-card">
					<h2>Atalhos</h2>
					<div class="mlopt-shortcuts">
						<button class="button button-primary mlopt-btn" data-action="purge-cache">
							<span class="dashicons dashicons-trash"></span> Limpar cache
						</button>
						<button class="button mlopt-btn" data-action="run-db">
							<span class="dashicons dashicons-database"></span> Limpar banco agora
						</button>
						<button class="button mlopt-btn" data-action="check-update">
							<span class="dashicons dashicons-update"></span> Procurar atualização
						</button>
						<button class="button mlopt-btn" data-action="export-settings">
							<span class="dashicons dashicons-download"></span> Exportar configuração
						</button>
					</div>
				</div>

				<div class="mlopt-card">
					<h2>Banco de dados</h2>
					<ul class="mlopt-stats">
						<li><span>Revisões</span><strong><?php echo (int) $db['revisions']; ?></strong></li>
						<li><span>Rascunhos automáticos</span><strong><?php echo (int) $db['autodrafts']; ?></strong></li>
						<li><span>Lixeira</span><strong><?php echo (int) $db['trash']; ?></strong></li>
						<li><span>Comentários spam</span><strong><?php echo (int) $db['spam']; ?></strong></li>
						<li><span>Dados temporários</span><strong><?php echo (int) $db['transients']; ?></strong></li>
						<li><span>Tamanho do banco</span><strong><?php echo esc_html( $db['db_size'] ); ?></strong></li>
					</ul>
					<?php if ( $last_cleanup ) : ?>
						<p class="description">Última limpeza: <?php echo esc_html( $last_cleanup ); ?></p>
					<?php endif; ?>
				</div>

				<div class="mlopt-card">
					<h2>Atividade recente</h2>
					<?php if ( empty( $logs ) ) : ?>
						<p class="description">Nenhuma atividade registrada ainda.</p>
					<?php else : ?>
						<ul class="mlopt-log-list">
							<?php foreach ( $logs as $entry ) : ?>
								<li class="mlopt-log-entry mlopt-log-<?php echo esc_attr( $entry['level'] ); ?>">
									<span class="mlopt-log-time"><?php echo esc_html( $entry['time'] ); ?></span>
									<span class="mlopt-log-module"><?php echo esc_html( self::log_label( $entry['module'] ) ); ?></span>
									<span class="mlopt-log-msg"><?php echo esc_html( $entry['message'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<p class="description">Último pré-carregamento: <?php echo esc_html( $last_preload ? $last_preload : '—' ); ?></p>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Roteador de tabs.
	 */
	public static function render_tab_router() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permissão negada.', 'ml-optmize-pro' ) );
		}
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs = array( 'cache', 'files', 'lazy', 'script_manager', 'bloat', 'fonts', 'preload', 'database', 'heartbeat', 'cdn', 'speculation', 'logs', 'settings' );
		if ( ! in_array( $tab, $tabs, true ) ) {
			self::render_dashboard();
			return;
		}
		echo '<div class="wrap ml-optmize-pro-admin">';
		call_user_func( array( __CLASS__, 'render_tab_' . $tab ) );
		echo '</div>';
	}

	/**
	 * Tab: Cache.
	 */
	public static function render_tab_cache() {
		$s = ML_Optimize_Pro_Settings::all();
		self::render_header( 'Cache', 'Páginas prontas no servidor, cache do navegador e pré-carregamento.' );
		self::render_tabs( 'cache' );
		?>
		<form method="post" class="mlopt-form" data-module="cache">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Cache de página' ); ?>
				<?php self::field_toggle( 'cache_enabled', 'Ativar cache de página', 'Guarda a página pronta e entrega sem montar de novo. Só para visita comum: quem está logado, tem carrinho, comentou ou digitou senha de post recebe a página montada na hora.' ); ?>
				<?php self::field_toggle( 'cache_mobile', 'Cache separado para celular', 'Guarda uma versão própria para celular (recomendado).' ); ?>
				<?php self::field_toggle( 'cache_logged_users', 'Cache para usuários logados', 'Sua escolha continua guardada, mas esta opção não tem mais efeito: quem está logado sempre recebe a página montada na hora, nunca uma página guardada.' ); ?>
				<?php self::field_toggle( 'cache_preload', 'Pré-carregar o cache sozinho', 'Abre as páginas principais uma vez por dia para o cache já estar pronto.' ); ?>
				<?php self::field_toggle( 'cache_purge_on_update', 'Limpar o cache ao atualizar um post', 'Refaz a página do post, a inicial e a lista sempre que um post muda.' ); ?>
				<?php self::field_text( 'cache_lifespan', 'Validade (segundos)', 'Padrão 36000 (10 horas). Com 0, nenhuma página guardada é entregue.', 'number' ); ?>
				<?php self::field_textarea( 'cache_excluded_urls', 'Endereços fora do cache (um por linha)', 'Padrão: /cart, /checkout, /my-account, /wp-admin e /wp-login.php.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Cache do navegador' ); ?>
				<?php self::field_toggle( 'browser_cache_enabled', 'Ativar cache do navegador', 'Grava as regras no .htaccess: faz a cópia, grava, confere se o site abre e devolve o original sozinho se não abrir.' ); ?>
				<?php self::field_text( 'browser_cache_expiry', 'Validade (segundos)', 'Padrão 31536000 (1 ano).', 'number' ); ?>
				<p class="description"><?php echo ML_Optimize_Pro_Browser_Cache::is_applied() ? 'Situação agora: as regras estão gravadas no .htaccess deste site.' : 'Situação agora: este site não tem as regras gravadas no .htaccess.'; ?></p>
				<details class="mlopt-details"><summary>Servidor Nginx: ver as regras para copiar</summary><pre><?php echo esc_html( ML_Optimize_Pro_Browser_Cache::nginx_rules( (int) ML_Optimize_Pro_Settings::get( 'browser_cache_expiry', YEAR_IN_SECONDS ) ) ); ?></pre></details>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'cache' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: File Optimization.
	 */
	public static function render_tab_files() {
		self::render_header( 'CSS e JavaScript', 'Reduzir, juntar e adiar os arquivos que o site carrega.' );
		self::render_tabs( 'files' );
		?>
		<form method="post" class="mlopt-form" data-module="files">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Reduzir' ); ?>
				<?php self::field_toggle( 'minify_html', 'Reduzir HTML', 'Retira comentários e espaços repetidos. Scripts, estilos e textos formatados ficam intactos.' ); ?>
				<?php self::field_toggle( 'minify_css', 'Reduzir CSS', 'Entrega uma cópia menor de cada CSS dos plugins e do WordPress. O CSS do tema não é tocado.' ); ?>
				<?php self::field_toggle( 'minify_js', 'Reduzir JavaScript', 'Sem efeito: sua escolha fica guardada, mas o plugin não altera mais o código dos scripts, porque isso podia quebrar o site.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Juntar' ); ?>
				<?php self::field_toggle( 'combine_css', 'Juntar CSS', 'Agrupa os CSS vizinhos, sem mudar a ordem. Em HTTP/2, prefira desligado.' ); ?>
				<?php self::field_toggle( 'combine_js', 'Juntar JavaScript', 'Agrupa os scripts vizinhos, sem mudar a ordem. Em HTTP/2, prefira desligado.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'JavaScript' ); ?>
				<?php self::field_toggle( 'defer_js', 'Adiar JavaScript', 'Os scripts que podem esperar carregam depois da página. O WordPress decide quais, pela dependência entre eles.' ); ?>
				<?php self::field_toggle( 'delay_js', 'Esperar a primeira interação', 'O JavaScript só roda quando a pessoa mexe na página. Pode afetar sites que dependem dele logo na abertura.' ); ?>
				<?php self::field_textarea( 'delay_js_exclusions', 'Exceções (uma palavra por linha)', 'Scripts que tiverem essas palavras não esperam.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'CSS' ); ?>
				<?php self::field_toggle( 'remove_unused_css', 'CSS sem travar a abertura', 'Carrega o CSS em paralelo, sem segurar a página.' ); ?>
				<?php self::field_toggle( 'load_css_async', 'CSS em paralelo (outro método)', 'Alternativa para quando a opção acima não servir ao tema.' ); ?>
				<?php self::field_textarea( 'unused_css_safelist', 'Exceções de CSS (um endereço por linha)', 'Padrão: wp-admin, wp-includes e fonts.googleapis.com.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'files' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Lazy Load.
	 */
	public static function render_tab_lazy() {
		self::render_header( 'Carregamento adiado', 'Imagens, vídeos e blocos carregam quando a pessoa chega perto deles.' );
		self::render_tabs( 'lazy' );
		?>
		<form method="post" class="mlopt-form" data-module="lazy">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Imagens e vídeos' ); ?>
				<?php self::field_toggle( 'lazy_images', 'Imagens', 'Cada imagem carrega quando vai aparecer na tela.' ); ?>
				<?php self::field_toggle( 'lazy_iframes', 'Conteúdo incorporado (iframe)', 'Mapas e páginas incorporadas carregam quando vão aparecer.' ); ?>
				<?php self::field_toggle( 'lazy_videos', 'Vídeos do site', 'O vídeo só é baixado quando a pessoa aperta o play.' ); ?>
				<?php self::field_toggle( 'lazy_youtube', 'Vídeos do YouTube', 'Mostra a capa e só abre o YouTube no clique.' ); ?>
				<?php self::field_toggle( 'lazy_bg_images', 'Imagens de fundo', 'Exige configuração manual no tema.' ); ?>
				<?php self::field_text( 'lazy_skip_first', 'Primeiras imagens sem adiamento', 'Recomendado 1: a imagem principal abre na hora.', 'number' ); ?>
				<?php self::field_textarea( 'lazy_exclusions', 'Exceções (parte do endereço da imagem)', 'Exemplo: logo' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Blocos da página' ); ?>
				<?php self::field_toggle( 'lazy_render_enabled', 'Adiar blocos fora da tela', 'Rodapé, comentários e laterais são montados quando a pessoa chega perto.' ); ?>
				<?php self::field_textarea( 'lazy_render_selectors', 'Seletores CSS (um por linha)', 'Exemplo: #comments, #footer, .site-sidebar' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'lazy' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Script Manager.
	 */
	public static function render_tab_script_manager() {
		self::render_header( 'Gerenciador de scripts', 'Desliga scripts e CSS que não são usados em cada parte do site.' );
		self::render_tabs( 'script_manager' );
		$rules = ML_Optimize_Pro_Script_Manager::get_rules();
		?>
		<form method="post" class="mlopt-form" data-module="script_manager">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Configuração' ); ?>
				<?php self::field_toggle( 'script_manager_enabled', 'Ativar o gerenciador', 'Aplica as regras abaixo.' ); ?>
				<?php self::field_toggle( 'script_manager_test_mode', 'Modo de teste', 'Só administradores logados veem o efeito. Recomendado.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Regras' ); ?>
				<p class="description">Cada regra desliga scripts ou CSS pelo nome interno, separado por vírgula. Para buscar por trecho do endereço, comece com / (exemplo: /contact-form-7/).</p>
				<div id="mlopt-rules" class="mlopt-rules"></div>
				<button type="button" class="button" id="mlopt-add-rule">+ Adicionar regra</button>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'script_manager' ); ?>
		</form>

		<script>
		window.mloptRules = <?php echo wp_json_encode( $rules, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
		window.mloptRuleTitles = <?php echo wp_json_encode( (object) ML_Optimize_Pro_Script_Manager::rule_titles( $rules ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
		window.mloptPostTypes = <?php echo wp_json_encode( ML_Optimize_Pro_Script_Manager::post_types(), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
		</script>
		<?php
	}

	/**
	 * Tab: Bloat Remover.
	 */
	public static function render_tab_bloat() {
		self::render_header( 'Remover excessos', 'Desliga partes do WordPress que pesam e o site não usa.' );
		self::render_tabs( 'bloat' );
		?>
		<form method="post" class="mlopt-form" data-module="bloat">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'No site' ); ?>
				<?php self::field_toggle( 'bloat_emojis', 'Desligar emojis do WordPress', 'Retira o script e o CSS de emojis.' ); ?>
				<?php self::field_toggle( 'bloat_embeds', 'Desligar incorporação do WordPress', 'Retira os scripts que incorporam posts de outros sites.' ); ?>
				<?php self::field_toggle( 'bloat_dashicons', 'Desligar ícones do painel no site', 'Visitantes não carregam os ícones do painel (Dashicons).' ); ?>
				<?php self::field_toggle( 'bloat_jquery_migrate', 'Remover jQuery Migrate', 'Temas atuais não precisam dele.' ); ?>
				<?php self::field_toggle( 'bloat_query_strings', 'Retirar a versão dos arquivos', 'Retira o ?ver= do endereço de CSS e JavaScript. Com o cache do navegador ligado, ele fica, para ninguém receber arquivo velho depois de uma atualização.' ); ?>
				<?php self::field_toggle( 'bloat_wp_version', 'Esconder a versão do WordPress', 'A versão deixa de aparecer no código da página.' ); ?>
				<?php self::field_toggle( 'bloat_rsd_link', 'Retirar o link RSD', 'Só serve para editores externos antigos.' ); ?>
				<?php self::field_toggle( 'bloat_shortlink', 'Retirar o link curto', 'Retira o link curto do código da página.' ); ?>
				<?php self::field_toggle( 'bloat_rss_feeds', 'Desligar feeds RSS', 'Atenção: quem lê o site por RSS perde o acesso.' ); ?>
				<?php self::field_toggle( 'bloat_block_library', 'Retirar o CSS dos blocos', 'Para sites que não usam o editor de blocos.' ); ?>
				<?php self::field_toggle( 'bloat_gutenberg_frontend', 'Retirar estilos globais dos blocos', 'Retira o CSS global que o editor de blocos põe na página.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Acesso externo' ); ?>
				<?php self::field_toggle( 'bloat_xmlrpc', 'Desligar XML-RPC', 'Fecha uma porta antiga de acesso ao WordPress.' ); ?>
				<?php self::field_toggle( 'bloat_rest_api_users', 'Esconder a lista de usuários', 'Visitantes não consultam os usuários do site.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Plugins' ); ?>
				<?php self::field_toggle( 'bloat_woocommerce_bloat', 'Aliviar o WooCommerce', 'Fora da loja, retira os estilos e a atualização do carrinho.' ); ?>
				<?php self::field_toggle( 'bloat_google_maps', 'Desligar Google Maps', 'Retira o Google Maps de todas as páginas.' ); ?>
				<?php self::field_toggle( 'bloat_cf7', 'Contact Form 7 só onde há formulário', 'Retira os arquivos dele das outras páginas.' ); ?>
				<?php self::field_toggle( 'bloat_gravityforms', 'Gravity Forms só onde há formulário', 'Retira os arquivos dele das outras páginas.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'bloat' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Fonts.
	 */
	public static function render_tab_fonts() {
		self::render_header( 'Fontes', 'Fontes do Google no próprio site e carregadas sem esconder o texto.' );
		self::render_tabs( 'fonts' );
		?>
		<form method="post" class="mlopt-form" data-module="fonts">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Google Fonts' ); ?>
				<?php self::field_toggle( 'fonts_self_host', 'Guardar as fontes no site', 'Baixa as fontes do Google uma vez e entrega pelo seu servidor.' ); ?>
				<?php self::field_toggle( 'fonts_combine', 'Juntar as chamadas', 'Reúne vários pedidos ao Google Fonts em um só.' ); ?>
				<?php self::field_toggle( 'fonts_preload', 'Carregar fontes primeiro', 'As fontes abaixo são pedidas logo no início da página.' ); ?>
				<?php self::field_textarea( 'fonts_preload_urls', 'Fontes para carregar primeiro (uma por linha)', 'Exemplo: /wp-content/uploads/ml-optmize-pro-fonts/font_abc.woff2' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Exibição' ); ?>
				<?php self::field_toggle( 'fonts_display_swap', 'Mostrar o texto na hora', 'O texto aparece com uma fonte comum até a definitiva chegar.' ); ?>
				<?php self::field_toggle( 'fonts_system_first', 'Fontes do sistema primeiro', 'Usa a fonte do aparelho antes da troca.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'fonts' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Preload.
	 */
	public static function render_tab_preload() {
		self::render_header( 'Pré-carregamento', 'Avisa o navegador do que ele vai precisar em seguida.' );
		self::render_tabs( 'preload' );
		?>
		<form method="post" class="mlopt-form" data-module="preload">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Arquivos essenciais' ); ?>
				<?php self::field_toggle( 'preload_enabled', 'Ativar pré-carregamento', 'Vale para os arquivos da lista abaixo.' ); ?>
				<?php self::field_textarea( 'critical_resources', 'Arquivos (endereço|tipo|formato, um por linha)', 'Exemplo: /wp-content/themes/x/style.css|style|text/css' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Endereços externos' ); ?>
				<?php self::field_toggle( 'dns_prefetch_enabled', 'Localizar servidores antes', 'O navegador acha o endereço dos servidores antes de precisar deles.' ); ?>
				<?php self::field_textarea( 'dns_prefetch_hosts', 'Servidores (um por linha)', 'Exemplo: //fonts.googleapis.com' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Conexão antecipada' ); ?>
				<?php self::field_toggle( 'preconnect_enabled', 'Conectar antes', 'O navegador já deixa a conexão aberta com os servidores abaixo.' ); ?>
				<?php self::field_textarea( 'preconnect_hosts', 'Servidores (um por linha)', 'Exemplo: //fonts.gstatic.com' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'preload' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Database.
	 */
	public static function render_tab_database() {
		self::render_header( 'Banco de dados', 'O que está acumulado no banco e o que limpar.' );
		self::render_tabs( 'database' );
		$db = ML_Optimize_Pro_Performance_Hub::get_db_stats();
		?>
		<form method="post" class="mlopt-form" data-module="database">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Situação atual' ); ?>
				<ul class="mlopt-stats">
					<li><span>Revisões</span><strong><?php echo (int) $db['revisions']; ?></strong></li>
					<li><span>Rascunhos automáticos</span><strong><?php echo (int) $db['autodrafts']; ?></strong></li>
					<li><span>Lixeira</span><strong><?php echo (int) $db['trash']; ?></strong></li>
					<li><span>Comentários spam</span><strong><?php echo (int) $db['spam']; ?></strong></li>
					<li><span>Dados temporários</span><strong><?php echo (int) $db['transients']; ?></strong></li>
					<li><span>Campos sem dono</span><strong><?php echo (int) $db['orphan_meta']; ?></strong></li>
					<li><span>Tamanho do banco</span><strong><?php echo esc_html( $db['db_size'] ); ?></strong></li>
				</ul>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Revisões e limpeza' ); ?>
				<?php self::field_toggle( 'db_cleanup_enabled', 'Cuidar do banco', 'Ligado, aplica o limite de revisões abaixo. A limpeza não roda mais sozinha: ela só acontece quando você aperta "Limpar banco agora".' ); ?>
				<?php self::field_select( 'db_cleanup_schedule', 'Frequência (sem efeito: a limpeza agora é só pelo botão)', array( 'daily' => 'Diária', 'weekly' => 'Semanal' ) ); ?>
				<?php self::field_text( 'db_revisions_limit', 'Limite de revisões por post', 'Padrão 5.', 'number' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Limpar agora' ); ?>
				<?php self::field_toggle( 'db_cleanup_revisions', 'Revisões', 'Apaga as versões antigas dos posts.' ); ?>
				<?php self::field_toggle( 'db_cleanup_autodrafts', 'Rascunhos automáticos', 'Apaga os rascunhos vazios com mais de um dia.' ); ?>
				<?php self::field_toggle( 'db_cleanup_trash', 'Lixeira', 'Apaga de vez os posts, páginas e mídias que estão na lixeira.' ); ?>
				<?php self::field_toggle( 'db_cleanup_spam', 'Comentários spam', 'Apaga os comentários marcados como spam.' ); ?>
				<?php self::field_toggle( 'db_cleanup_transients', 'Dados temporários vencidos', 'Apaga os dados temporários que já venceram.' ); ?>
				<?php self::field_toggle( 'db_cleanup_optimize', 'Compactar tabelas', 'Roda junto com a limpeza. Tabelas acima de 64 MB são puladas para não travar o site.' ); ?>
				<button type="button" class="button button-primary mlopt-btn" data-action="run-db">
					<span class="dashicons dashicons-database"></span> Limpar banco agora
				</button>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'database' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Heartbeat.
	 */
	public static function render_tab_heartbeat() {
		self::render_header( 'Heartbeat', 'Consultas automáticas que o WordPress faz ao servidor.' );
		self::render_tabs( 'heartbeat' );
		?>
		<form method="post" class="mlopt-form" data-module="heartbeat">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Controle' ); ?>
				<?php self::field_toggle( 'heartbeat_frontend', 'Heartbeat no site', 'Quase nunca é necessário.' ); ?>
				<?php self::field_toggle( 'heartbeat_backend', 'Heartbeat no painel', 'Ligado, usa a frequência abaixo.' ); ?>
				<?php self::field_toggle( 'heartbeat_editor', 'Heartbeat no editor', 'O salvamento automático e o aviso de outra pessoa editando dependem dele.' ); ?>
				<?php self::field_text( 'heartbeat_frequency', 'Frequência (segundos)', 'Padrão 60. Mínimo 15.', 'number' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'heartbeat' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: CDN.
	 */
	public static function render_tab_cdn() {
		self::render_header( 'CDN', 'Entrega imagens, CSS e JavaScript por uma rede externa.' );
		self::render_tabs( 'cdn' );
		?>
		<form method="post" class="mlopt-form" data-module="cdn">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Configuração' ); ?>
				<?php self::field_toggle( 'cdn_enabled', 'Ativar CDN', 'Os arquivos do site passam a sair pelo endereço abaixo.' ); ?>
				<?php self::field_text( 'cdn_url', 'Endereço do CDN', 'Exemplo: https://cdn.seusite.com' ); ?>
				<?php self::field_textarea( 'cdn_excludes', 'Caminhos fora do CDN (um por linha)', 'Padrão: wp-content/uploads e wp-includes.' ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'cdn' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Speculation.
	 */
	public static function render_tab_speculation() {
		self::render_header( 'Navegação antecipada', 'O navegador prepara a próxima página antes do clique (Chrome e Edge).' );
		self::render_tabs( 'speculation' );
		?>
		<form method="post" class="mlopt-form" data-module="speculation">
			<?php self::render_nonce_field(); ?>
			<?php self::module_open_card( 'Próxima página' ); ?>
				<?php self::field_toggle( 'speculation_enabled', 'Ativar navegação antecipada', 'A próxima página parece abrir na hora.' ); ?>
				<?php self::field_select( 'speculation_eagerness', 'Quando preparar', array(
					'immediate'     => 'Logo que o link aparece',
					'moderate'      => 'Ao parar o mouse sobre o link',
					'conservative'  => 'Ao começar o clique',
				) ); ?>
			<?php self::module_close_card(); ?>

			<?php self::module_actions( 'speculation' ); ?>
		</form>
		<?php
	}

	/**
	 * Tab: Logs.
	 */
	public static function render_tab_logs() {
		self::render_header( 'Registros', 'O que cada módulo fez. Guarda os 200 mais recentes.' );
		self::render_tabs( 'logs' );
		$logs = ML_Optimize_Pro_Logs::get( 200 );
		?>
		<div class="mlopt-card">
			<div class="mlopt-card-actions">
				<button class="button mlopt-btn" data-action="clear-logs">
					<span class="dashicons dashicons-trash"></span> Limpar registros
				</button>
			</div>
			<?php if ( empty( $logs ) ) : ?>
				<p class="description">Nenhum registro ainda.</p>
			<?php else : ?>
				<table class="widefat mlopt-log-table">
					<thead>
						<tr><th>Quando</th><th>Módulo</th><th>Situação</th><th>Mensagem</th></tr>
					</thead>
					<tbody>
						<?php foreach ( $logs as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( $entry['time'] ); ?></td>
								<td><?php echo esc_html( self::log_label( $entry['module'] ) ); ?></td>
								<td><span class="mlopt-badge mlopt-badge-<?php echo esc_attr( $entry['level'] ); ?>"><?php echo esc_html( self::log_label( $entry['level'] ) ); ?></span></td>
								<td><?php echo esc_html( $entry['message'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tab: Settings.
	 */
	public static function render_tab_settings() {
		self::render_header( 'Configurações', 'Atualização, cópia das configurações e volta ao padrão.' );
		self::render_tabs( 'settings' );
		?>
		<form method="post" class="mlopt-form" data-module="settings">
			<?php self::render_nonce_field(); ?>
			<input type="hidden" name="action" value="save_general">
			<?php self::module_open_card( 'Atualização' ); ?>
				<?php self::field_text( 'updater_github_user', 'Usuário do GitHub', 'Dono do repositório oficial.', 'text' ); ?>
				<?php self::field_text( 'updater_github_repo', 'Repositório do GitHub', 'Nome do repositório oficial.', 'text' ); ?>
				<button type="button" class="button mlopt-btn" data-action="check-update">
					<span class="dashicons dashicons-update"></span> Procurar atualização agora
				</button>
			<?php self::module_close_card(); ?>

			<?php self::module_open_card( 'Exportar, importar e restaurar' ); ?>
				<div class="mlopt-shortcuts">
				<button type="button" class="button mlopt-btn" data-action="export-settings">
					<span class="dashicons dashicons-download"></span> Exportar configuração
				</button>
				<button type="button" class="button mlopt-btn" data-action="import-settings">
					<span class="dashicons dashicons-upload"></span> Importar configuração
				</button>
				<button type="button" class="button mlopt-btn" data-action="reset-settings">
					<span class="dashicons dashicons-undo"></span> Restaurar o padrão
				</button>
				</div>
			<?php self::module_close_card(); ?>

			<?php submit_button( 'Salvar configurações gerais' ); ?>
		</form>
		<?php
	}

	/* ===================== HELPERS ===================== */

	/**
	 * Renderiza o hero (padrao ML, replicado de mlab-admin-hero).
	 *
	 * @param string $title Titulo.
	 * @param string $desc  Descricao.
	 */
	public static function render_header( $title, $desc ) {
		self::$page_title = array( $title, $desc );
		?>
		<div class="mlopt-admin-hero">
			<div class="mlopt-admin-hero-brand">
				<div class="mlopt-admin-hero-mark"><img src="<?php echo esc_url( ML_OPTIMIZE_PRO_URL . 'assets/images/logo-ml.svg' ); ?>" alt="ML Lopes Design"></div>
				<div class="mlopt-admin-hero-copy">
					<div class="mlopt-brand-name">ML Optimize Pro</div>
					<div class="mlopt-admin-eyebrow">Velocidade para WordPress</div>
				</div>
			</div>
			<div class="mlopt-admin-hero-meta">
				<div class="mlopt-version-badge">v<?php echo esc_html( ML_OPTIMIZE_PRO_VERSION ); ?></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Título e descrição da tela atual (mostrados logo depois das abas).
	 *
	 * @var array
	 */
	private static $page_title = array( '', '' );

	/**
	 * Renderiza as abas e o título da tela.
	 *
	 * @param string $active Aba ativa.
	 */
	public static function render_tabs( $active ) {
		$tabs = array(
			'dashboard'      => array( 'label' => 'Painel', 'icon' => 'dashicons-performance' ),
			'cache'          => array( 'label' => 'Cache', 'icon' => 'dashicons-update' ),
			'files'          => array( 'label' => 'CSS e JavaScript', 'icon' => 'dashicons-media-code' ),
			'lazy'           => array( 'label' => 'Carregamento adiado', 'icon' => 'dashicons-images-alt2' ),
			'script_manager' => array( 'label' => 'Gerenciador de scripts', 'icon' => 'dashicons-editor-code' ),
			'bloat'          => array( 'label' => 'Remover excessos', 'icon' => 'dashicons-dismiss' ),
			'fonts'          => array( 'label' => 'Fontes', 'icon' => 'dashicons-editor-textcolor' ),
			'preload'        => array( 'label' => 'Pré-carregamento', 'icon' => 'dashicons-admin-site' ),
			'database'       => array( 'label' => 'Banco de dados', 'icon' => 'dashicons-database' ),
			'heartbeat'      => array( 'label' => 'Heartbeat', 'icon' => 'dashicons-heart' ),
			'cdn'            => array( 'label' => 'CDN', 'icon' => 'dashicons-cloud' ),
			'speculation'    => array( 'label' => 'Navegação antecipada', 'icon' => 'dashicons-controls-forward' ),
			'logs'           => array( 'label' => 'Registros', 'icon' => 'dashicons-list-view' ),
			'settings'       => array( 'label' => 'Configurações', 'icon' => 'dashicons-admin-generic' ),
			'license'        => array( 'label' => 'Licença', 'icon' => 'dashicons-admin-network' ),
		);
		echo '<nav class="mlopt-admin-tabs">';
		foreach ( $tabs as $key => $tab ) {
			$url = 'license' === $key ? ML_Optimize_Pro_License::tab_url() : admin_url( 'admin.php?page=' . ML_Optimize_Pro_Admin::MENU_SLUG . '&tab=' . $key );
			$class = 'mlopt-admin-tab';
			if ( $key === $active ) {
				$class .= ' is-active';
			}
			echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '">';
			echo '<span class="dashicons ' . esc_attr( $tab['icon'] ) . '"></span>';
			echo esc_html( $tab['label'] );
			echo '</a>';
		}
		echo '</nav>';
		echo '<div class="mlopt-page-title"><h1>' . esc_html( self::$page_title[0] ) . '</h1><p class="mlopt-admin-intro">' . esc_html( self::$page_title[1] ) . '</p></div>';
		$others = ML_Optimize_Pro_Settings::is_on( 'cache_enabled' ) ? ML_Optimize_Pro_Admin::other_page_caches() : array();
		if ( $others ) {
			echo '<div class="mlopt-notice"><strong>Outro plugin de cache está ativo neste site:</strong> ' . esc_html( implode( ', ', $others ) ) . '. Se o cache de página dele estiver ligado, os dois juntos podem mostrar página antiga: deixe só um cuidando das páginas.</div>';
		}
	}

	/**
	 * Renderiza o nonce field.
	 */
	public static function render_nonce_field() {
		wp_nonce_field( ML_Optimize_Pro_Admin::NONCE_ACTION, ML_Optimize_Pro_Admin::NONCE_FIELD );
	}

	/**
	 * Abre um card de modulo.
	 *
	 * @param string $title Titulo.
	 */
	public static function module_open_card( $title ) {
		echo '<div class="mlopt-card">';
		echo '<h2>' . esc_html( $title ) . '</h2>';
	}

	/**
	 * Fecha um card de modulo.
	 */
	public static function module_close_card() {
		echo '</div>';
	}

	/**
	 * Renderiza os botoes de acao do modulo.
	 *
	 * @param string $module Modulo.
	 */
	public static function module_actions( $module ) {
		?>
		<div class="mlopt-card mlopt-actions">
			<button type="button" class="button button-primary mlopt-btn-save" data-save="<?php echo esc_attr( $module ); ?>">
				<span class="dashicons dashicons-saved"></span> Salvar
			</button>
			<span class="mlopt-save-status"></span>
		</div>
		<?php
	}

	/**
	 * Field: toggle.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Desc.
	 */
	public static function field_toggle( $key, $label, $desc = '' ) {
		$val = (int) ML_Optimize_Pro_Settings::get( $key, 0 );
		?>
		<div class="mlopt-field mlopt-field-toggle">
			<label class="mlopt-toggle">
				<input type="checkbox" name="<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $val, 1 ); ?>>
				<span class="mlopt-toggle-slider"></span>
			</label>
			<div class="mlopt-field-text">
				<div class="mlopt-field-label"><?php echo esc_html( $label ); ?></div>
				<?php if ( $desc ) : ?>
					<p class="description"><?php echo esc_html( $desc ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Field: text.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Desc.
	 * @param string $type  Type.
	 */
	public static function field_text( $key, $label, $desc = '', $type = 'text' ) {
		$val = ML_Optimize_Pro_Settings::get( $key, '' );
		?>
		<div class="mlopt-field">
			<label for="<?php echo esc_attr( $key ); ?>" class="mlopt-field-label"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $type ); ?>" id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) $val ); ?>" class="regular-text mlopt-input">
			<?php if ( $desc ) : ?>
				<p class="description"><?php echo esc_html( $desc ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Field: textarea.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $desc  Desc.
	 */
	public static function field_textarea( $key, $label, $desc = '' ) {
		$val = ML_Optimize_Pro_Settings::get( $key, '' );
		if ( is_array( $val ) ) {
			$val = implode( "\n", $val );
		}
		?>
		<div class="mlopt-field">
			<label for="<?php echo esc_attr( $key ); ?>" class="mlopt-field-label"><?php echo esc_html( $label ); ?></label>
			<textarea id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" rows="4" class="large-text mlopt-input"><?php echo esc_textarea( (string) $val ); ?></textarea>
			<?php if ( $desc ) : ?>
				<p class="description"><?php echo esc_html( $desc ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Field: select.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param array  $opts  Opcoes.
	 */
	public static function field_select( $key, $label, $opts ) {
		$val = ML_Optimize_Pro_Settings::get( $key, '' );
		?>
		<div class="mlopt-field">
			<label for="<?php echo esc_attr( $key ); ?>" class="mlopt-field-label"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" class="mlopt-input">
				<?php foreach ( $opts as $opt_key => $opt_label ) : ?>
					<option value="<?php echo esc_attr( $opt_key ); ?>" <?php selected( $val, $opt_key ); ?>><?php echo esc_html( $opt_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Nome em português de um módulo ou situação dos registros.
	 *
	 * @param string $key Chave guardada no registro.
	 * @return string
	 */
	private static function log_label( $key ) {
		$labels = array(
			'cache'         => 'Cache',
			'cache_preload' => 'Pré-carregamento',
			'browser_cache' => 'Cache do navegador',
			'database'      => 'Banco de dados',
			'admin'         => 'Painel',
			'settings'      => 'Configurações',
			'info'          => 'Informação',
			'success'       => 'Certo',
			'warning'       => 'Aviso',
			'error'         => 'Erro',
		);
		return $labels[ $key ] ?? $key;
	}

	/**
	 * Retorna label de um modulo.
	 *
	 * @param string $name Modulo.
	 * @return string
	 */
	private static function module_label( $name ) {
		$labels = array(
			'cache'           => 'Cache de página',
			'browser_cache'   => 'Cache do navegador',
			'minify'          => 'Reduzir arquivos',
			'defer_js'        => 'Adiar JavaScript',
			'delay_js'        => 'Esperar interação',
			'remove_unused'   => 'CSS em paralelo',
			'lazy_load'       => 'Carregamento adiado',
			'script_manager'  => 'Gerenciador de scripts',
			'bloat'           => 'Remover excessos',
			'fonts'           => 'Fontes no site',
			'db_cleanup'      => 'Cuidar do banco',
			'cdn'             => 'CDN',
			'speculation'     => 'Navegação antecipada',
		);
		return $labels[ $name ] ?? $name;
	}
}
