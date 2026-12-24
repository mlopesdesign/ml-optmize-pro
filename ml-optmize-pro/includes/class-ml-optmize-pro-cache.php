<?php
/**
 * Cache — page cache em disco (HTML estatico) com mobile separado.
 *
 * Estrategia:
 * - buffer de saida em template_redirect (front-end)
 * - mobile cache separado via wp_is_mobile() se habilitado
 * - exclusao de URLs via filter (carrinho, checkout, conta)
 * - so visita anonima usa o cache (ver visitor_has_state)
 * - chave = endereco completo, com o que vem depois do "?"
 * - lifespan configuravel com auto-purge
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Cache {

	const CACHE_GROUP = 'ml_optpro_cache';
	const CACHE_FILE_EXT = '.html';

	/**
	 * Formato do cache. Mudou o formato, o que estava guardado e apagado uma unica vez.
	 */
	const CACHE_REV        = 3;
	const CACHE_REV_OPTION = 'ml_optimize_pro_cache_rev';

	/**
	 * Limite de paginas guardadas que tem "?" no endereco (protege o disco).
	 */
	const MAX_QUERY_FILES = 1000;

	/**
	 * Chave calculada no inicio da visita atual.
	 *
	 * @var string
	 */
	private static $current_key = '';

	/**
	 * Registra hooks.
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'maybe_reset_old_cache' ), 1 );
		// O endereco que esta no ar sai do cache antes de o post mudar, ir para a lixeira ou ser apagado.
		foreach ( array( 'pre_post_update', 'wp_trash_post', 'before_delete_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'purge_current_link' ) );
		}
		add_action( 'transition_comment_status', array( __CLASS__, 'purge_on_comment_status' ), 10, 3 );
		// Se admin, nao cacheia.
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_buffer' ), 1 );
		add_filter( 'ml_optimize_pro_cache_skip', array( __CLASS__, 'default_skip_rules' ), 5 );
	}

	/**
	 * Apaga uma vez as paginas guardadas em formato anterior. Se sobrar arquivo (permissao),
	 * tenta de novo em 1 hora; arquivo antigo nunca e entregue, porque o nome mudou.
	 */
	public static function maybe_reset_old_cache() {
		if ( self::CACHE_REV === (int) get_option( self::CACHE_REV_OPTION, 0 ) || get_transient( 'ml_optimize_pro_cache_rev_retry' ) ) {
			return;
		}
		self::purge_all();
		// Arquivos juntados pelas versoes antigas, que ficavam em pasta fechada.
		foreach ( array( 'css', 'js' ) as $sub ) {
			self::rmdir_recursive( ML_OPTIMIZE_PRO_CACHE_DIR . $sub . '/' );
		}
		if ( glob( ML_OPTIMIZE_PRO_CACHE_DIR . 'pages/*/*' . self::CACHE_FILE_EXT ) ) {
			set_transient( 'ml_optimize_pro_cache_rev_retry', 1, HOUR_IN_SECONDS );
			return;
		}
		update_option( self::CACHE_REV_OPTION, self::CACHE_REV, true );
	}

	/**
	 * A visita traz algum estado proprio (login, senha de post, comentario, carrinho)?
	 * Se sim, a pagina e montada na hora: nao sai do cache nem entra nele.
	 *
	 * @return bool
	 */
	public static function visitor_has_state() {
		if ( is_user_logged_in() ) {
			return true;
		}
		/**
		 * Comecos de nome de cookie que deixam a visita fora do cache.
		 *
		 * @param array $prefixes Comecos de nome.
		 */
		$prefixes = (array) apply_filters(
			'ml_optimize_pro_cache_bypass_cookies',
			array( 'wordpress_logged_in_', 'wordpress_sec_', 'wp-postpass_', 'comment_author_', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_', 'woocommerce_recently_viewed', 'edd_' )
		);
		foreach ( array_keys( $_COOKIE ) as $name ) {
			$name = (string) $name;
			foreach ( $prefixes as $prefix ) {
				if ( '' !== (string) $prefix && 0 === strpos( $name, (string) $prefix ) ) {
					return true;
				}
			}
			// Carrinho de outros plugins de loja.
			if ( preg_match( '/(^|[_-])(shopping|my|wc|wp)?(cart|carrinho|basket)([_-]|$)/i', $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A pagina atual fica fora do cache? Carrinho, pagamento, conta e conteudo com senha, sim.
	 *
	 * @return bool
	 */
	private static function page_is_private() {
		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return true;
		}
		foreach ( array( 'is_cart', 'is_checkout', 'is_account_page' ) as $check ) {
			if ( function_exists( $check ) && call_user_func( $check ) ) {
				return true;
			}
		}
		$post = is_singular() ? get_queried_object() : null;
		return $post instanceof WP_Post && '' !== (string) $post->post_password;
	}

	/**
	 * A resposta grava cookie ou pede para nao ser guardada?
	 *
	 * @return bool
	 */
	private static function response_is_private() {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'set-cookie:' ) ) {
				return true;
			}
			if ( 0 === stripos( $header, 'cache-control:' ) && preg_match( '/no-store|no-cache|private/i', $header ) ) {
				return true;
			}
			// Mapa do site e outros formatos: o cache guarda so paginas HTML.
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'text/html' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Decide se deve cachear a request atual.
	 *
	 * A opcao "cache_logged_users" continua guardada, mas nao participa da decisao.
	 *
	 * @return bool
	 */
	public static function should_cache() {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'cache_enabled' ) ) {
			return false;
		}
		if ( self::visitor_has_state() || self::page_is_private() ) {
			return false;
		}
		// So GET, sem POST.
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		if ( ! empty( $_GET ) ) {
			// Previa, feed, busca, comentario em analise e acoes de carrinho.
			$blocked = array( 'preview', 'preview_id', 'preview_nonce', 'feed', 's', 'unapproved', 'moderation-hash', 'add-to-cart', 'remove_item', 'wc-ajax', 'mlopt_teste' );
			foreach ( $blocked as $key ) {
				if ( isset( $_GET[ $key ] ) ) {
					return false;
				}
			}
		}
		/**
		 * Filter para outras regras de skip.
		 *
		 * @param bool $skip Se true, NAO cacheia.
		 */
		if ( apply_filters( 'ml_optimize_pro_cache_skip', false ) ) {
			return false;
		}
		// Bypass robots / preview / etc.
		if ( is_preview() || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}
		// URL excluidas pela config.
		$excluded = (array) ML_Optimize_Pro_Settings::get( 'cache_excluded_urls', array() );
		if ( self::url_in_excluded_list( $excluded ) ) {
			return false;
		}
		// Nao cacheia paginas de erro 404.
		if ( is_404() ) {
			return false;
		}
		return true;
	}

	/**
	 * Excluded URLs padrao.
	 *
	 * @param bool $skip Default false.
	 * @return bool
	 */
	public static function default_skip_rules( $skip ) {
		// Nao cacheia AJAX, REST, cron, instalacao.
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return true;
		}
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return true;
		}
		if ( defined( 'WP_INSTALLING' ) && WP_INSTALLING ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		return $skip;
	}

	/**
	 * Verifica se a URL atual bate com alguma da lista de exclusao.
	 *
	 * @param array $patterns Patterns.
	 * @return bool
	 */
	private static function url_in_excluded_list( $patterns ) {
		if ( empty( $patterns ) ) {
			return false;
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! $uri ) {
			return false;
		}
		// A lista pode estar salva como texto unico (um endereco por linha ou separado por espaco).
		$patterns = preg_split( '/\s+/', implode( "\n", array_map( 'strval', $patterns ) ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $patterns as $pattern ) {
			if ( false !== strpos( $uri, $pattern ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inicia buffer se aplicavel.
	 */
	public static function maybe_start_buffer() {
		if ( ! self::should_cache() ) {
			return;
		}
		$key = self::cache_key();
		self::$current_key = $key;
		$file = self::cache_file( $key );
		if ( file_exists( $file ) ) {
			$mtime = (int) filemtime( $file );
			$lifespan = (int) ML_Optimize_Pro_Settings::get( 'cache_lifespan', 10 * HOUR_IN_SECONDS );
			if ( $lifespan > 0 && ( time() - $mtime ) < $lifespan && filesize( $file ) > 0 ) {
				// Serve cache.
				header( 'X-ML-Optimize-Pro-Cache: HIT' );
				header( 'X-ML-Optimize-Pro-Cache-Key: ' . sanitize_key( $key ) );
				readfile( $file );
				exit;
			}
			// Expirado.
			@unlink( $file );
		}
		header( 'X-ML-Optimize-Pro-Cache: MISS' );
		ob_start( array( __CLASS__, 'on_buffer_end' ) );
	}

	/**
	 * Callback de fim de buffer — salva HTML no cache.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function on_buffer_end( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 255 ) {
			return $html;
		}
		// So cacheia 200 OK.
		if ( function_exists( 'http_response_code' ) && 200 !== http_response_code() ) {
			return $html;
		}
		// Confere de novo no fim: a propria pagina pode ter aberto carrinho, sessao ou login.
		if ( '' === self::$current_key || self::visitor_has_state() || self::page_is_private() || self::response_is_private() ) {
			return $html;
		}
		$key = self::$current_key;
		$file = self::cache_file( $key );
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( '__q' === substr( $key, -3 ) && ! self::has_room_for_query( $dir ) ) {
			return $html;
		}
		// Comentario marcador no HTML (ajuda debug).
		$marker = '<!-- ML Optimize Pro cache: ' . esc_attr( $key ) . ' @ ' . current_time( 'mysql' ) . ' -->';
		$html = $html . "\n" . $marker;
		// Grava ao lado e troca o nome: ninguem recebe pagina vazia ou pela metade.
		$tmp = $file . '.' . uniqid( 'tmp', true );
		if ( strlen( $html ) !== @file_put_contents( $tmp, $html ) || ! @rename( $tmp, $file ) ) {
			@unlink( $tmp );
		}
		return $html;
	}

	/**
	 * Cabe mais uma pagina com "?" no endereco? No limite, retira antes as vencidas.
	 *
	 * @param string $dir Pasta.
	 * @return bool
	 */
	private static function has_room_for_query( $dir ) {
		$files = (array) glob( $dir . '/*__q' . self::CACHE_FILE_EXT );
		if ( count( $files ) < self::MAX_QUERY_FILES ) {
			return true;
		}
		$limit = time() - (int) ML_Optimize_Pro_Settings::get( 'cache_lifespan', 10 * HOUR_IN_SECONDS );
		$freed = 0;
		foreach ( $files as $old ) {
			if ( (int) @filemtime( $old ) < $limit && @unlink( $old ) ) {
				$freed++;
			}
		}
		return $freed > 0;
	}

	/**
	 * Calcula chave de cache da request atual: aparelho + caminho + endereco completo.
	 * O caminho fica separado para a limpeza achar todas as variacoes da mesma pagina.
	 *
	 * @return string
	 */
	public static function cache_key() {
		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
		$asked  = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( (string) wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$parts  = explode( '?', $uri, 2 );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$device = ( ML_Optimize_Pro_Settings::is_on( 'cache_mobile' ) && wp_is_mobile() ) ? 'mobile' : 'desktop';
		$full   = ( is_ssl() ? 'https://' : 'http://' ) . $asked . $uri;
		return $host . '__' . $device . '__' . self::path_hash( $parts[0] ) . '__' . md5( self::CACHE_REV . $full ) . ( isset( $parts[1] ) && '' !== $parts[1] ? '__q' : '' );
	}

	/**
	 * Resumo do caminho, igual para o endereco pedido e para o link do post.
	 *
	 * @param string $path Caminho.
	 * @return string
	 */
	private static function path_hash( $path ) {
		$path = strtolower( trim( rawurldecode( (string) $path ), '/' ) );
		return md5( '' === $path ? '_root_' : $path );
	}

	/**
	 * Path do arquivo de cache para a chave.
	 *
	 * @param string $key Chave.
	 * @return string
	 */
	public static function cache_file( $key ) {
		$dir = ML_OPTIMIZE_PRO_CACHE_DIR . 'pages/' . substr( $key, 0, 2 ) . '/';
		return $dir . $key . self::CACHE_FILE_EXT;
	}

	/**
	 * Limpa todo o cache.
	 *
	 * @return int Quantos arquivos removidos.
	 */
	public static function purge_all() {
		$dir   = ML_OPTIMIZE_PRO_CACHE_DIR . 'pages/';
		$count = is_dir( $dir ) ? self::rmdir_recursive( $dir ) : 0;
		ML_Optimize_Pro_Assets::purge_files();
		return $count;
	}

	/**
	 * Limpa URL especifica, com todas as variacoes dela (aparelho e parametros).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function purge_url( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			return false;
		}
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$count = 0;
		$files = glob( dirname( self::cache_file( $host . '__' ) ) . '/' . $host . '__*__' . self::path_hash( $path ) . '__*' . self::CACHE_FILE_EXT );
		foreach ( (array) $files as $file ) {
			if ( @unlink( $file ) ) {
				$count++;
			}
		}
		return $count > 0;
	}

	/**
	 * Retira do cache o endereco atual de um post publicado (antes de ele mudar).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function purge_current_link( $post_id ) {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'cache_purge_on_update' ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( $url ) {
			self::purge_url( $url );
		}
	}

	/**
	 * Comentario aprovado, recusado ou apagado: refaz a pagina do post.
	 *
	 * @param string     $new_status Situacao nova.
	 * @param string     $old_status Situacao antiga.
	 * @param WP_Comment $comment    Comentario.
	 */
	public static function purge_on_comment_status( $new_status, $old_status, $comment ) {
		if ( $new_status !== $old_status && ! empty( $comment->comment_post_ID ) ) {
			self::purge_current_link( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Limpa cache por hook de acao do WP (post update, comment, etc).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function purge_on_post_change( $post_id ) {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'cache_purge_on_update' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		$url = get_permalink( $post_id );
		if ( $url ) {
			self::purge_url( $url );
		}
		// Limpa home e archives.
		self::purge_url( home_url( '/' ) );
		if ( function_exists( 'get_post_type_archive_link' ) ) {
			$pt = get_post_type( $post_id );
			if ( $pt ) {
				$link = get_post_type_archive_link( $pt );
				if ( $link ) {
					self::purge_url( $link );
				}
			}
		}
		ML_Optimize_Pro_Logs::add( 'cache', sprintf( 'Cache refeito para o post #%d', $post_id ), 'info' );
	}

	/**
	 * Remove recursivamente.
	 *
	 * @param string $dir Diretorio.
	 * @return int Total removido.
	 */
	private static function rmdir_recursive( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$count = 0;
		$items = @scandir( $dir );
		if ( ! is_array( $items ) ) {
			return 0;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $item;
			if ( is_dir( $path ) ) {
				$count += self::rmdir_recursive( $path );
			} else {
				if ( @unlink( $path ) ) {
					$count++;
				}
			}
		}
		@rmdir( $dir );
		return $count;
	}
}
