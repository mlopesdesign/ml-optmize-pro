<?php
/**
 * Assets — reduz e junta HTML, CSS e JavaScript no HTML final.
 *
 * Regra única: a página nunca perde nada. Um arquivo só é trocado depois que o substituto existe
 * no disco com conteúdo; em qualquer dúvida, a tag original fica como estava. Arquivos do tema
 * nunca são trocados.
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Assets {

	/**
	 * Pasta pública dos arquivos gerados. Fica fora da pasta das páginas guardadas, que é
	 * fechada para acesso direto.
	 */
	const PUBLIC_DIR = 'ml-optmize-pro-arquivos';

	/**
	 * Muda quando a forma de gerar os arquivos muda.
	 */
	const BUILD = 1;

	/**
	 * Registra hooks.
	 */
	public static function register() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_buffer' ), 2 );
	}

	/**
	 * Inicia buffer de saida.
	 */
	public static function maybe_start_buffer() {
		if ( ! self::should_process() ) {
			return;
		}
		ob_start( array( __CLASS__, 'on_buffer_end' ) );
	}

	/**
	 * Decide se processa o output.
	 *
	 * @return bool
	 */
	public static function should_process() {
		$any_on = ML_Optimize_Pro_Settings::is_on( 'minify_html' )
			|| ML_Optimize_Pro_Settings::is_on( 'minify_css' )
			|| ML_Optimize_Pro_Settings::is_on( 'combine_css' )
			|| ML_Optimize_Pro_Settings::is_on( 'combine_js' );
		if ( ! $any_on ) {
			return false;
		}
		// So processa GET HTML.
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		if ( is_feed() || is_preview() ) {
			return false;
		}
		if ( ! empty( $_GET ) ) {
			$bypass = array( 'no-opt', 'no-cache' );
			foreach ( $bypass as $key ) {
				if ( isset( $_GET[ $key ] ) ) {
					return false;
				}
			}
		}
		// Bypass se a request tem Accept que nao inclui HTML.
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
		if ( $accept && false === strpos( $accept, 'text/html' ) && false === strpos( $accept, '*/*' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Callback de fim de buffer — processa o HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function on_buffer_end( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 100 || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		// So processa 200.
		if ( function_exists( 'http_response_code' ) && 200 !== http_response_code() ) {
			return $html;
		}
		return self::process_html( $html );
	}

	/**
	 * Pipeline de processamento.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function process_html( $html ) {
		// Página com um bloco muito grande passava do limite padrão de busca do PHP.
		$limit = ini_get( 'pcre.backtrack_limit' );
		@ini_set( 'pcre.backtrack_limit', '50000000' );
		$html = self::process_css( $html );
		$html = self::process_js( $html );
		if ( ML_Optimize_Pro_Settings::is_on( 'minify_html' ) ) {
			$html = self::minify_html( $html );
		}
		@ini_set( 'pcre.backtrack_limit', (string) $limit );
		return $html;
	}

	/**
	 * Separa as tags que interessam, mantendo a ordem. Posições ímpares são tags.
	 *
	 * @param string $html HTML.
	 * @return array|null
	 */
	private static function split_tags( $html ) {
		$parts = preg_split( '#(<!--.*?-->|<script\b.*?</script\s*>|<style\b.*?</style\s*>|<noscript\b.*?</noscript\s*>|<template\b.*?</template\s*>|<link\b[^>]*>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		return is_array( $parts ) && count( $parts ) > 1 ? $parts : null;
	}

	/**
	 * Processa CSS no HTML: troca cada arquivo pela versão reduzida e, se pedido, junta vizinhos.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function process_css( $html ) {
		$minify  = ML_Optimize_Pro_Settings::is_on( 'minify_css' );
		$combine = ML_Optimize_Pro_Settings::is_on( 'combine_css' );
		if ( ! $minify && ! $combine ) {
			return $html;
		}
		$parts = self::split_tags( $html );
		if ( ! $parts ) {
			return $html;
		}
		$runs = array();
		$run  = array();
		for ( $i = 1, $n = count( $parts ); $i < $n; $i += 2 ) {
			$tag = $parts[ $i ];
			if ( 0 === stripos( $tag, '<link' ) ) {
				if ( ! preg_match( '/\srel\s*=\s*["\']?[^"\'>]*\bstylesheet\b/i', $tag ) ) {
					continue;
				}
				$item = self::css_item( $tag );
				if ( $item ) {
					$run[ $i ] = $item;
					continue;
				}
			} elseif ( 0 !== stripos( $tag, '<style' ) ) {
				continue;
			}
			// Outro estilo no meio: a ordem entre eles decide o visual, então o grupo acaba aqui.
			$runs[] = $run;
			$run    = array();
		}
		$runs[] = $run;
		foreach ( $runs as $run ) {
			if ( $combine && count( $run ) > 1 ) {
				$url = self::combine_css_run( $run, $minify );
				if ( $url ) {
					$first = key( $run );
					foreach ( $run as $i => $item ) {
						$parts[ $i ] = $i === $first ? '<link rel="stylesheet" id="ml-optpro-css-' . $first . '" href="' . esc_url( $url ) . '" media="all" data-no-optimize="1" />' : '';
					}
					continue;
				}
			}
			if ( ! $minify ) {
				continue;
			}
			foreach ( $run as $i => $item ) {
				if ( preg_match( '/[.-]min\.css$/i', $item['file'] ) ) {
					continue;
				}
				$url = self::build( 'css', array( $item ), 'min', static function () use ( $item ) {
					return self::read_css( $item, true );
				} );
				if ( $url ) {
					$parts[ $i ] = str_replace( $item['raw_href'], esc_url( $url ), $parts[ $i ] );
				}
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Lê uma tag de CSS. Nulo = não mexer nela.
	 *
	 * @param string $tag Tag.
	 * @return array|null
	 */
	private static function css_item( $tag ) {
		if ( ! preg_match( '/\srel\s*=\s*(["\']?)stylesheet\1[\s\/>]/i', $tag ) || preg_match( '/data-no-optimize|\s(?:integrity|disabled|onload|title)\b/i', $tag ) ) {
			return null;
		}
		if ( ! preg_match( '/\shref\s*=\s*(["\'])(.*?)\1/is', $tag, $href ) ) {
			return null;
		}
		$url  = trim( wp_specialchars_decode( $href[2], ENT_QUOTES ) );
		$file = self::local_file( $url, 'css' );
		if ( ! $file ) {
			return null;
		}
		$media = preg_match( '/\smedia\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ? trim( wp_specialchars_decode( $m[2], ENT_QUOTES ) ) : 'all';
		return array(
			'raw_href' => $href[2],
			'file'     => $file,
			'base'     => preg_replace( '#[^/]*$#', '', preg_replace( '/[?\#].*$/s', '', $url ) ),
			'media'    => '' === $media ? 'all' : $media,
		);
	}

	/**
	 * Lê um CSS com os endereços internos completos (o arquivo gerado mora em outra pasta).
	 *
	 * @param array $item   Item de css_item.
	 * @param bool  $minify Reduzir.
	 * @return string|null
	 */
	private static function read_css( $item, $minify ) {
		$css = file_get_contents( $item['file'] );
		// image-set("a.png" 1x) aceita endereço sem url(): esse arquivo fica como está.
		if ( ! is_string( $css ) || preg_match( '~image-set\((?:[^;{}]*?[(,\s])?["\'](?!https?:|/|data:)~i', $css ) ) {
			return null;
		}
		$css  = preg_replace( '/^\xEF\xBB\xBF/', '', $css );
		$base = $item['base'];
		$css  = preg_replace_callback(
			'~/\*.*?\*/|(@import\s+)(["\'])(.*?)\2|url\(\s*(["\']?)(.*?)\4\s*\)|"(?:[^"\\\\\n]++|\\\\.)*+"|\'(?:[^\'\\\\\n]++|\\\\.)*+\'|\\\\.~is',
			static function ( $m ) use ( $base ) {
				if ( ! empty( $m[1] ) ) {
					return $m[1] . $m[2] . self::absolute( $m[3], $base ) . $m[2];
				}
				if ( isset( $m[5] ) && '' !== $m[5] ) {
					$url = self::absolute( $m[5], $base );
					return $url === $m[5] ? $m[0] : 'url(' . $m[4] . $url . $m[4] . ')';
				}
				return $m[0];
			},
			$css
		);
		if ( ! is_string( $css ) ) {
			return null;
		}
		return $minify ? self::minify_css( $css ) : $css;
	}

	/**
	 * Completa um endereço relativo.
	 *
	 * @param string $url  Endereço.
	 * @param string $base Pasta do arquivo original.
	 * @return string
	 */
	private static function absolute( $url, $base ) {
		return preg_match( '~^(?:[a-z][a-z0-9+.-]*:|/|\#|$)~i', trim( $url ) ) ? $url : $base . trim( $url );
	}

	/**
	 * Junta um grupo de CSS vizinhos.
	 *
	 * @param array $run    Itens.
	 * @param bool  $minify Reduzir.
	 * @return string|null Endereço ou nulo se não der para juntar.
	 */
	private static function combine_css_run( $run, $minify ) {
		return self::build( 'css', $run, 'junto' . (int) $minify, static function () use ( $run, $minify ) {
			$out = '';
			foreach ( $run as $item ) {
				$css = self::read_css( $item, $minify );
				// @import e @charset só valem no começo do arquivo: esse grupo fica separado.
				if ( null === $css || preg_match( '/@(?:import|charset|namespace)\b/i', $css ) ) {
					return null;
				}
				$out .= 'all' === strtolower( $item['media'] ) ? $css . "\n" : '@media ' . $item['media'] . "{\n" . $css . "\n}\n";
			}
			return $out;
		} );
	}

	/**
	 * Processa JS no HTML: junta só scripts vizinhos, no mesmo lugar e na mesma ordem.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function process_js( $html ) {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'combine_js' ) ) {
			return $html;
		}
		$parts = self::split_tags( $html );
		if ( ! $parts ) {
			return $html;
		}
		$runs = array();
		$run  = array();
		$mode = null;
		for ( $i = 1, $n = count( $parts ); $i < $n; $i += 2 ) {
			$tag = $parts[ $i ];
			if ( 0 !== stripos( $tag, '<script' ) ) {
				continue;
			}
			$item = self::js_item( $tag );
			if ( ! $item || ( $run && $item['defer'] !== $mode ) ) {
				$runs[] = $run;
				$run    = array();
			}
			if ( $item ) {
				$run[ $i ] = $item;
				$mode      = $item['defer'];
			}
		}
		$runs[] = $run;
		foreach ( $runs as $run ) {
			if ( count( $run ) < 2 ) {
				continue;
			}
			$url = self::build( 'js', $run, 'junto', static function () use ( $run ) {
				$out = '';
				foreach ( $run as $item ) {
					$js = file_get_contents( $item['file'] );
					// "use strict" no começo de um arquivo passaria a valer para todos os outros.
					$js = is_string( $js ) ? preg_replace( '/^\xEF\xBB\xBF/', '', $js ) : null;
					if ( ! is_string( $js ) || preg_match( '~^(?:\s|/\*.*?\*/|//[^\n]*\n)*+["\']use strict["\']~s', $js ) ) {
						return null;
					}
					$out .= $js . "\n;\n";
				}
				return $out;
			} );
			if ( ! $url ) {
				continue;
			}
			$first = key( $run );
			foreach ( $run as $i => $item ) {
				$parts[ $i ] = $i === $first ? '<script id="ml-optpro-js-' . $first . '" src="' . esc_url( $url ) . '"' . ( $item['defer'] ? ' defer' : '' ) . ' data-no-optimize="1"></script>' : '';
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Lê uma tag de script. Nulo = não mexer nela.
	 *
	 * @param string $tag Tag.
	 * @return array|null
	 */
	private static function js_item( $tag ) {
		if ( ! preg_match( '#^<script\b([^>]*)>\s*</script\s*>$#i', $tag, $open ) || preg_match( '/data-no-optimize|\s(?:async|nomodule|integrity|crossorigin|onload)\b/i', $open[1] ) ) {
			return null;
		}
		if ( preg_match( '/\stype\s*=\s*["\']?([^"\'\s>]+)/i', $open[1], $type ) && 'text/javascript' !== strtolower( $type[1] ) ) {
			return null;
		}
		if ( ! preg_match( '/\ssrc\s*=\s*(["\'])(.*?)\1/is', $open[1], $src ) ) {
			return null;
		}
		$file = self::local_file( trim( wp_specialchars_decode( $src[2], ENT_QUOTES ) ), 'js' );
		return $file ? array(
			'file'  => $file,
			'defer' => (bool) preg_match( '/\sdefer\b/i', $open[1] ),
		) : null;
	}

	/**
	 * Arquivo no disco de um endereço deste site. Nulo para arquivo externo, do tema ou inexistente.
	 *
	 * @param string $url Endereço.
	 * @param string $ext Extensão esperada.
	 * @return string|null
	 */
	private static function local_file( $url, $ext ) {
		if ( false !== strpos( rawurldecode( $url ), "\0" ) ) {
			return null;
		}
		$clean = preg_replace( array( '/[?\#].*$/s', '#^https?:#i' ), '', $url );
		if ( 0 === strpos( $clean, '/' ) && 0 !== strpos( $clean, '//' ) ) {
			$clean = '//' . wp_parse_url( home_url(), PHP_URL_HOST ) . $clean;
		}
		foreach ( array( get_stylesheet_directory_uri(), get_template_directory_uri(), get_theme_root_uri() ) as $theme ) {
			if ( 0 === strpos( $clean, trailingslashit( preg_replace( '#^https?:#i', '', $theme ) ) ) ) {
				return null;
			}
		}
		$roots = array(
			content_url( '/' )  => trailingslashit( WP_CONTENT_DIR ),
			includes_url( '/' ) => ABSPATH . WPINC . '/',
		);
		foreach ( $roots as $root_url => $root_dir ) {
			$root_url = preg_replace( '#^https?:#i', '', $root_url );
			if ( 0 === strpos( $clean, $root_url ) ) {
				$file = realpath( $root_dir . rawurldecode( substr( $clean, strlen( $root_url ) ) ) );
				$real = realpath( $root_dir );
				if ( $file && $real && 0 === strpos( $file, $real . DIRECTORY_SEPARATOR ) && strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) === $ext && is_readable( $file ) && filesize( $file ) > 0 ) {
					return $file;
				}
				return null;
			}
		}
		return null;
	}

	/**
	 * Garante o arquivo gerado e devolve o endereço dele. Nulo = fica tudo como estava.
	 *
	 * @param string   $ext   css|js.
	 * @param array    $items Itens de origem.
	 * @param string   $kind  Forma de gerar.
	 * @param callable $make  Devolve o conteúdo (ou nulo).
	 * @return string|null
	 */
	private static function build( $ext, $items, $kind, $make ) {
		$id = array( self::BUILD, $kind );
		foreach ( $items as $item ) {
			$id[] = $item['file'] . '|' . filemtime( $item['file'] ) . '|' . filesize( $item['file'] ) . '|' . ( isset( $item['base'] ) ? $item['base'] . '|' . $item['media'] : '' );
		}
		$name = md5( implode( "\n", $id ) ) . '.' . $ext;
		$dir  = WP_CONTENT_DIR . '/cache/' . self::PUBLIC_DIR . '/';
		$file = $dir . $name;
		if ( ! is_file( $file ) || ! filesize( $file ) ) {
			$body = call_user_func( $make );
			if ( ! is_string( $body ) || '' === trim( $body ) || ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) ) {
				return null;
			}
			// Grava ao lado e troca o nome: ninguém recebe arquivo pela metade.
			$tmp = $file . '.' . uniqid( 'tmp', true );
			if ( strlen( $body ) !== @file_put_contents( $tmp, $body ) || ! @rename( $tmp, $file ) ) {
				@unlink( $tmp );
				return null;
			}
			@chmod( $file, 0644 );
		} elseif ( filemtime( $file ) < time() - 7 * DAY_IN_SECONDS ) {
			@touch( $file );
		}
		return content_url( 'cache/' . self::PUBLIC_DIR . '/' . $name );
	}

	/**
	 * Apaga os arquivos gerados que ninguém usa há 30 dias. Os recentes ficam: outro cache (servidor
	 * ou CDN) pode ter guardado uma página que aponta para eles.
	 */
	public static function purge_files() {
		foreach ( (array) glob( WP_CONTENT_DIR . '/cache/' . self::PUBLIC_DIR . '/*' ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - 30 * DAY_IN_SECONDS ) {
				@unlink( $file );
			}
		}
	}

	/**
	 * Reduz CSS sem mudar o significado: tira comentários e espaços que não contam. Textos entre
	 * aspas e url() ficam intactos. Espaços em volta de ":", "+", "-", ">" e "~" ficam, porque em
	 * calc(), em seletores e em variáveis eles fazem diferença.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function minify_css( $css ) {
		if ( ! is_string( $css ) ) {
			return '';
		}
		$keep = '\\\\[0-9a-f]{1,6}\s?|\\\\.|"(?:[^"\\\\\n]++|\\\\.)*+"|\'(?:[^\'\\\\\n]++|\\\\.)*+\'|url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\s*\)';
		$out  = preg_replace_callback(
			'~(' . $keep . ')|(?<=[\s{};,/]|^)/\*.*?\*/|/\*.*?\*/(?=[\s{};,]|$)|(/\*.*?\*/)~is',
			static function ( $m ) {
				if ( ! empty( $m[1] ) ) {
					return $m[1];
				}
				// Comentário colado entre dois nomes separa um do outro: fica, vazio.
				return isset( $m[2] ) ? '/**/' : ' ';
			},
			$css
		);
		if ( ! is_string( $out ) ) {
			return $css;
		}
		$out = preg_replace_callback(
			'~(' . $keep . ')|\s*([{};,])\s*|:\s+(?=[;}])|\s+~is',
			static function ( $m ) {
				if ( ! empty( $m[1] ) ) {
					return $m[1];
				}
				// Variável vazia (--x: ;) precisa do espaço.
				if ( ':' === $m[0][0] ) {
					return ': ';
				}
				return isset( $m[2] ) && '' !== $m[2] ? $m[2] : ' ';
			},
			$out
		);
		return is_string( $out ) && '' !== trim( $out ) ? trim( $out ) : $css;
	}

	/**
	 * Mantido por compatibilidade: devolve o código como veio. Reduzir JavaScript por troca de texto
	 * muda o programa.
	 *
	 * @param string $js JS.
	 * @return string
	 */
	public static function minify_js( $js ) {
		return is_string( $js ) ? $js : '';
	}

	/**
	 * Reduz HTML: tira comentários e troca sequências de espaço por um só, apenas no texto. Tags,
	 * script, style, pre, textarea e code passam intactos.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function minify_html( $html ) {
		if ( ! is_string( $html ) ) {
			return '';
		}
		$out = preg_replace_callback(
			'~<!--.*?-->|<(script|style|pre|textarea|code)\b.*?</\1\s*>|<[a-z/!?](?:=\s*"[^"]*"|=\s*\'[^\']*\'|=(?!\s*["\'])|[^<>=]++)*+>|\s+~is',
			static function ( $m ) {
				$piece = $m[0];
				if ( 0 === strpos( $piece, '<!--' ) ) {
					// Condicionais e comentários que outros programas leem ficam.
					return preg_match( '~^<!--\s*(?:\[if|<!\[|!|/?ko\b|/?noptimize|/?noindex|/?googleo)|\[endif\]~i', $piece ) ? $piece : '';
				}
				return '<' === $piece[0] ? $piece : ' ';
			},
			$html
		);
		return is_string( $out ) && '' !== $out ? $out : $html;
	}
}
