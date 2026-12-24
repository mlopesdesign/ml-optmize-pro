<?php
/**
 * Browser Cache — cabeçalhos de cache (Expires, Cache-Control) pelo .htaccess.
 *
 * Toda gravação segue a mesma ordem: confere se o site está abrindo, faz a cópia, grava,
 * confere de novo e, se algo mudou para pior, devolve o arquivo original sozinho.
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Browser_Cache {

	const MARKER_START = '# BEGIN ML Optimize Pro Browser Cache';
	const MARKER_END   = '# END ML Optimize Pro Browser Cache';
	const BACKUP_EXT   = '.ml-optpro.bak';

	/**
	 * Conteúdo original enquanto a gravação não foi confirmada (null = nada pendente).
	 *
	 * @var string|null
	 */
	private static $pending = null;

	/**
	 * Registra hooks.
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_flush_rules' ) );
	}

	/**
	 * Aplica as regras no .htaccess.
	 *
	 * @return bool|WP_Error
	 */
	public static function apply() {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'browser_cache_enabled' ) ) {
			return self::remove();
		}
		$server = self::detect_server();
		if ( 'apache' === $server || 'litespeed' === $server ) {
			$expiry = (int) ML_Optimize_Pro_Settings::get( 'browser_cache_expiry', 365 * DAY_IN_SECONDS );
			return self::update_htaccess( self::MARKER_START . "\n" . self::apache_rules( $expiry ) . "\n" . self::MARKER_END . "\n" );
		}
		// Nginx / outros: o painel mostra as regras para aplicar no servidor.
		return true;
	}

	/**
	 * Remove as regras.
	 *
	 * @return bool|WP_Error
	 */
	public static function remove() {
		if ( ! file_exists( self::htaccess_path() ) ) {
			return true;
		}
		return self::update_htaccess( '' );
	}

	/**
	 * As regras deste plugin estão gravadas no .htaccess?
	 *
	 * @return bool
	 */
	public static function is_applied() {
		$path = self::htaccess_path();
		return is_readable( $path ) && false !== strpos( (string) file_get_contents( $path ), self::MARKER_START );
	}

	/**
	 * Troca o bloco do plugin no .htaccess, com cópia, teste e volta automática.
	 *
	 * @param string $block Bloco novo (vazio = só remover).
	 * @return bool|WP_Error
	 */
	private static function update_htaccess( $block ) {
		$path    = self::htaccess_path();
		$existed = file_exists( $path );
		$old     = $existed ? file_get_contents( $path ) : '';
		if ( false === $old ) {
			return new WP_Error( 'ml_optpro_bc_read', __( 'Não foi possível ler o arquivo .htaccess.', 'ml-optmize-pro' ) );
		}
		$clean = preg_replace( '/' . preg_quote( self::MARKER_START, '/' ) . '.*?' . preg_quote( self::MARKER_END, '/' ) . "\s*/is", '', $old );
		if ( null === $clean ) {
			return new WP_Error( 'ml_optpro_bc_regex', __( 'Não foi possível separar as regras antigas no .htaccess. Nada foi alterado.', 'ml-optmize-pro' ) );
		}
		$new = $block . $clean;
		if ( $new === $old ) {
			return true;
		}
		if ( $existed ? ! is_writable( $path ) : ! is_writable( dirname( $path ) ) ) {
			return new WP_Error( 'ml_optpro_bc_write', __( 'Não foi possível gravar o .htaccess. Verifique as permissões do arquivo.', 'ml-optmize-pro' ) );
		}

		// 1. O site abre agora? Sem essa resposta não há como saber se a mudança deu certo.
		$before = self::probe();
		if ( ! self::is_healthy( $before ) ) {
			return self::fail( 'ml_optpro_bc_probe', __( 'O .htaccess não foi alterado: o servidor não deixou o plugin conferir se o site está abrindo.', 'ml-optmize-pro' ) );
		}

		// 2. Cópia conferida.
		if ( $existed ) {
			$backup = $path . self::BACKUP_EXT;
			if ( ! @copy( $path, $backup ) || file_get_contents( $backup ) !== $old ) {
				return self::fail( 'ml_optpro_bc_backup', __( 'O .htaccess não foi alterado: não foi possível fazer a cópia de segurança.', 'ml-optmize-pro' ) );
			}
		}

		// 3. Gravação. Se o PHP parar no meio do teste, o encerramento devolve o original.
		self::$pending = $old;
		register_shutdown_function( array( __CLASS__, 'restore_pending' ) );
		if ( strlen( $new ) !== @file_put_contents( $path, $new, LOCK_EX ) ) {
			self::restore_pending();
			return self::fail( 'ml_optpro_bc_write', __( 'Não foi possível gravar o .htaccess. O arquivo original foi mantido.', 'ml-optmize-pro' ) );
		}

		// 4. O site continua abrindo? Tenta duas vezes para não confundir com uma falha passageira.
		$after = self::probe();
		if ( $after !== $before ) {
			sleep( 1 );
			$after = self::probe();
		}
		if ( $after !== $before ) {
			self::restore_pending();
			return self::fail( 'ml_optpro_bc_rollback', __( 'O site não abriu com as novas regras. O .htaccess original foi devolvido automaticamente e o site segue como estava.', 'ml-optmize-pro' ) );
		}
		self::$pending = null;
		ML_Optimize_Pro_Logs::add(
			'browser_cache',
			'' === $block ? 'Regras de cache do navegador retiradas do .htaccess. O site foi conferido e abre normalmente.' : 'Regras de cache do navegador gravadas no .htaccess. O site foi conferido e abre normalmente.',
			'success'
		);
		return true;
	}

	/**
	 * Devolve o .htaccess original se houver gravação sem confirmação.
	 */
	public static function restore_pending() {
		if ( null === self::$pending ) {
			return;
		}
		$old           = self::$pending;
		self::$pending = null;
		$path          = self::htaccess_path();
		if ( strlen( $old ) !== @file_put_contents( $path, $old, LOCK_EX ) && file_exists( $path . self::BACKUP_EXT ) ) {
			@copy( $path . self::BACKUP_EXT, $path );
		}
	}

	/**
	 * Registra e devolve o erro.
	 *
	 * @param string $code    Código.
	 * @param string $message Mensagem.
	 * @return WP_Error
	 */
	private static function fail( $code, $message ) {
		ML_Optimize_Pro_Logs::add( 'browser_cache', $message, 'error' );
		return new WP_Error( $code, $message );
	}

	/**
	 * Abre a página inicial e um arquivo estático do plugin e devolve os códigos de resposta.
	 *
	 * @return array
	 */
	private static function probe() {
		$codes = array();
		foreach ( array( home_url( '/' ), ML_OPTIMIZE_PRO_URL . 'assets/admin.css' ) as $url ) {
			$response = wp_remote_get(
				add_query_arg( 'mlopt_teste', wp_rand(), $url ),
				array(
					'timeout'   => 10,
					'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
					'headers'   => array( 'Cache-Control' => 'no-cache' ),
				)
			);
			$codes[] = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		}
		return $codes;
	}

	/**
	 * As duas respostas do teste são de site no ar?
	 *
	 * @param array $codes Códigos.
	 * @return bool
	 */
	private static function is_healthy( $codes ) {
		foreach ( $codes as $code ) {
			if ( $code < 200 || $code >= 400 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Gera bloco de regras Apache.
	 *
	 * @param int $expiry Expiry em segundos.
	 * @return string
	 */
	public static function apache_rules( $expiry ) {
		$expiry = max( 60, (int) $expiry );
		$rules  = <<<HTACCESS
<IfModule mod_expires.c>
ExpiresActive On
ExpiresDefault A0
ExpiresByType text/css "access plus {$expiry} seconds"
ExpiresByType application/javascript "access plus {$expiry} seconds"
ExpiresByType text/javascript "access plus {$expiry} seconds"
ExpiresByType application/x-javascript "access plus {$expiry} seconds"
ExpiresByType image/jpeg "access plus {$expiry} seconds"
ExpiresByType image/jpg "access plus {$expiry} seconds"
ExpiresByType image/png "access plus {$expiry} seconds"
ExpiresByType image/gif "access plus {$expiry} seconds"
ExpiresByType image/webp "access plus {$expiry} seconds"
ExpiresByType image/avif "access plus {$expiry} seconds"
ExpiresByType image/svg+xml "access plus {$expiry} seconds"
ExpiresByType image/x-icon "access plus {$expiry} seconds"
ExpiresByType font/woff "access plus {$expiry} seconds"
ExpiresByType font/woff2 "access plus {$expiry} seconds"
ExpiresByType application/font-woff "access plus {$expiry} seconds"
ExpiresByType application/font-woff2 "access plus {$expiry} seconds"
ExpiresByType video/mp4 "access plus {$expiry} seconds"
ExpiresByType application/pdf "access plus {$expiry} seconds"
</IfModule>
<IfModule mod_headers.c>
<FilesMatch "\.(css|js|jpg|jpeg|png|gif|webp|avif|svg|woff|woff2|ico|mp4|pdf)$">
Header set Cache-Control "public, max-age={$expiry}, immutable"
</FilesMatch>
</IfModule>
HTACCESS;
		/**
		 * Regras gravadas no .htaccess.
		 *
		 * @param string $rules  Regras.
		 * @param int    $expiry Validade em segundos.
		 */
		return (string) apply_filters( 'ml_optimize_pro_htaccess_rules', $rules, $expiry );
	}

	/**
	 * Gera snippet Nginx (para exibir nas instruções).
	 *
	 * @param int $expiry Expiry em segundos.
	 * @return string
	 */
	public static function nginx_rules( $expiry ) {
		$expiry = max( 60, (int) $expiry );
		return <<<NGINX
# ML Optimize Pro - Browser Cache
location ~* \.(css|js|jpg|jpeg|png|gif|webp|avif|svg|woff|woff2|ico|mp4|pdf)$ {
    expires {$expiry}s;
    add_header Cache-Control "public, max-age={$expiry}, immutable";
    access_log off;
    log_not_found off;
}
NGINX;
	}

	/**
	 * Detecta servidor web.
	 *
	 * @return string apache|nginx|litespeed|unknown
	 */
	public static function detect_server() {
		if ( isset( $_SERVER['SERVER_SOFTWARE'] ) ) {
			$sw = strtolower( (string) $_SERVER['SERVER_SOFTWARE'] );
			if ( false !== strpos( $sw, 'apache' ) ) {
				return 'apache';
			}
			if ( false !== strpos( $sw, 'litespeed' ) ) {
				return 'litespeed';
			}
			if ( false !== strpos( $sw, 'nginx' ) ) {
				return 'nginx';
			}
		}
		// Fallback: checa existência do .htaccess.
		if ( file_exists( self::htaccess_path() ) ) {
			return 'apache';
		}
		return 'unknown';
	}

	/**
	 * Caminho do .htaccess.
	 *
	 * @return string
	 */
	public static function htaccess_path() {
		return ABSPATH . '.htaccess';
	}

	/**
	 * Primeira gravação depois de instalar (uma tentativa por site).
	 */
	public static function maybe_flush_rules() {
		if ( wp_doing_ajax() || ! ML_Optimize_Pro_Settings::is_on( 'browser_cache_enabled' ) ) {
			return;
		}
		if ( ! get_option( 'ml_optimize_pro_bc_applied' ) ) {
			// Marca antes de gravar: o teste abre o próprio site e não pode chamar a si mesmo.
			update_option( 'ml_optimize_pro_bc_applied', 1, false );
			self::apply();
		}
	}
}
