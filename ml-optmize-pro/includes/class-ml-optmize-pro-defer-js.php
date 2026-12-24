<?php
/**
 * Defer JS — adiciona defer em scripts nao criticos via filtro de script_loader_tag.
 *
 * Estrategia padrao Perfmatters: defer por padrao, exclusoes via configuracao.
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Defer_JS {

	const CACHE_KEY_EXCLUDED = 'ml_optimize_pro_defer_excluded';

	/**
	 * Abertura de uma tag de script, com ">" permitido dentro de aspas.
	 */
	const OPEN_TAG = '<script\b(?:=\s*"[^"]*"|=\s*\'[^\']*\'|=(?!\s*["\'])|[^<>=]++)*+>';

	/**
	 * Registra hooks.
	 */
	public static function register() {
		if ( is_admin() ) {
			return;
		}
		if ( ! ML_Optimize_Pro_Settings::is_on( 'defer_js' ) ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_buffer' ), 7 );
		if ( function_exists( 'wp_get_script_tag' ) && version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ) {
			// O WordPress decide quem pode ser adiado: script com codigo ligado a ele, ou usado por
			// um que nao pode esperar, continua na ordem normal.
			add_action( 'wp_print_scripts', array( __CLASS__, 'mark_strategy' ), 9998 );
			add_action( 'wp_print_footer_scripts', array( __CLASS__, 'mark_strategy' ), 1 );
			return;
		}
		add_filter( 'script_loader_tag', array( __CLASS__, 'add_defer' ), 20, 2 );
		add_filter( 'clean_url', array( __CLASS__, 'add_defer_to_external' ), 20, 3 );
	}

	/**
	 * Inicia buffer.
	 */
	public static function maybe_start_buffer() {
		if ( ! is_feed() ) {
			ob_start( array( __CLASS__, 'keep_order' ) );
		}
	}

	/**
	 * Script escrito direto na pagina por tema ou plugin (sem passar pelo WordPress) pode usar um que
	 * veio antes dele. Entao os que vem antes do ultimo desses voltam para a ordem normal.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function keep_order( $html ) {
		if ( ! is_string( $html ) || false === strpos( $html, 'data-wp-strategy' ) ) {
			return $html;
		}
		$parts = preg_split( '#(<!--.*?-->|' . self::OPEN_TAG . '.*?</script\s*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return str_replace( ' defer data-wp-strategy=', ' data-wp-strategy=', $html );
		}
		$raw = false;
		for ( $i = count( $parts ) - 2; $i > 0; $i -= 2 ) {
			if ( 0 !== stripos( $parts[ $i ], '<script' ) ) {
				continue;
			}
			preg_match( '#^' . self::OPEN_TAG . '#i', $parts[ $i ], $tag );
			$end  = strlen( $tag[0] ) - 1;
			$open = substr( $tag[0], 0, $end );
			if ( $raw && false !== strpos( $open, 'data-wp-strategy' ) ) {
				$parts[ $i ] = preg_replace( '/\sdefer(?:=(["\'])(?:defer)?\1)?(?=\s|$)/i', '', $open ) . substr( $parts[ $i ], $end );
			}
			$raw = $raw || self::is_raw( $open );
		}
		return implode( '', $parts );
	}

	/**
	 * Script que roda na hora e pode depender de outro sem o WordPress saber?
	 *
	 * @param string $open Abertura da tag.
	 * @return bool
	 */
	private static function is_raw( $open ) {
		if ( preg_match( '/\stype\s*=\s*["\']?([^"\'\s>]*)/i', $open, $type ) && ! in_array( strtolower( $type[1] ), array( '', 'text/javascript', 'application/javascript' ), true ) ) {
			return false;
		}
		if ( preg_match( '/\ssrc\s*=/i', $open ) && preg_match( '/\s(?:defer|async)\b/i', $open ) ) {
			return false;
		}
		return ! preg_match( '/\sid\s*=\s*["\'][^"\']+-js(?:-extra|-after|-translations)?["\']/i', $open );
	}

	/**
	 * Marca os scripts enfileirados (e o que eles usam) para adiar.
	 */
	public static function mark_strategy() {
		if ( is_admin() ) {
			return;
		}
		$scripts = wp_scripts();
		$queue   = $scripts->queue;
		$seen    = array();
		while ( $queue ) {
			$handle = array_pop( $queue );
			if ( isset( $seen[ $handle ] ) || ! isset( $scripts->registered[ $handle ] ) ) {
				continue;
			}
			$seen[ $handle ] = true;
			$item            = $scripts->registered[ $handle ];
			$queue           = array_merge( $queue, (array) $item->deps );
			if ( ! $item->src || self::is_excluded( $handle ) || $scripts->get_data( $handle, 'strategy' ) ) {
				continue;
			}
			$scripts->add_data( $handle, 'strategy', 'defer' );
		}
	}

	/**
	 * Adiciona defer em scripts WP enfileirados (WordPress anterior ao 6.3).
	 *
	 * @param string $tag    Tag <script>.
	 * @param string $handle Handle.
	 * @return string
	 */
	public static function add_defer( $tag, $handle ) {
		if ( self::is_excluded( $handle ) || wp_scripts()->get_data( $handle, 'after' ) ) {
			return $tag;
		}
		// Nao defer em scripts com async, type=module, ou ja defer.
		if ( false !== stripos( $tag, ' async' ) || false !== stripos( $tag, ' defer' ) || false !== stripos( $tag, 'type="module"' ) ) {
			return $tag;
		}
		// Nao defer scripts no admin (mas a gente ja bloqueou is_admin).
		return str_replace( ' src=', ' defer data-wp-strategy="defer" src=', $tag );
	}

	/**
	 * Adiciona defer em scripts inline externos (clean_url filter).
	 *
	 * @param string $url          URL.
	 * @param string $original_url Original.
	 * @param string $context      Contexto.
	 * @return string
	 */
	public static function add_defer_to_external( $url, $original_url, $context ) {
		return $url;
	}

	/**
	 * Verifica se handle esta nas exclusoes.
	 *
	 * @param string $handle Handle.
	 * @return bool
	 */
	public static function is_excluded( $handle ) {
		$excluded = self::default_excluded();
		$excluded = apply_filters( 'ml_optimize_pro_defer_excluded', $excluded );
		return in_array( $handle, (array) $excluded, true );
	}

	/**
	 * Lista default de exclusoes (scripts criticos que nao podem ser defered).
	 *
	 * @return array
	 */
	public static function default_excluded() {
		return array(
			'jquery-core',
			'jquery-migrate',
			'wp-util',
			'wp-i18n',
			'wp-hooks',
			'wp-element',
			'wp-data',
			'wp-api-fetch',
			'wp-polyfill',
			'wp-dom-ready',
			'regenerator-runtime',
			'react',
			'react-dom',
			'wp-editor',
			'wp-blocks',
			'wp-block-library',
		);
	}
}
