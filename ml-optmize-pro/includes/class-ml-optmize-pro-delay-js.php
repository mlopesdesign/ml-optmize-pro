<?php
/**
 * Delay JS Execution — adia a execucao de scripts ate interacao do usuario.
 *
 * Estrategia (padrao WP Rocket): captura o HTML, encontra <script src> e inline,
 * converte src em type="text/plain" + data-original-src, e adiciona um loader JS
 * que restaura quando ha interacao.
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Delay_JS {

	const LOADER_HANDLE = 'ml-optmize-pro-delay-loader';

	/**
	 * Registra hooks.
	 */
	public static function register() {
		if ( is_admin() ) {
			return;
		}
		if ( ! ML_Optimize_Pro_Settings::is_on( 'delay_js' ) ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_start_buffer' ), 3 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_loader' ) );
	}

	/**
	 * Inicia buffer.
	 */
	public static function maybe_start_buffer() {
		if ( ! self::should_process() ) {
			return;
		}
		ob_start( array( __CLASS__, 'on_buffer_end' ) );
	}

	/**
	 * Enfileira o loader JS.
	 */
	public static function enqueue_loader() {
		wp_register_script( self::LOADER_HANDLE, '', array(), ML_OPTIMIZE_PRO_VERSION, true );
		wp_enqueue_script( self::LOADER_HANDLE );
		wp_add_inline_script( self::LOADER_HANDLE, self::loader_js() );
	}

	/**
	 * Decide se processa.
	 *
	 * @return bool
	 */
	private static function should_process() {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'delay_js' ) ) {
			return false;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		if ( is_feed() || is_preview() || is_user_logged_in() ) {
			return false;
		}
		return true;
	}

	/**
	 * Processa buffer final.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function on_buffer_end( $html ) {
		if ( ! is_string( $html ) || strlen( $html ) < 100 ) {
			return $html;
		}
		if ( function_exists( 'http_response_code' ) && 200 !== http_response_code() ) {
			return $html;
		}
		$exclusions = self::get_exclusions();
		$out        = preg_replace_callback(
			'#<!--.*?-->|(' . ML_Optimize_Pro_Defer_JS::OPEN_TAG . ')(.*?)</script\s*>#is',
			static function ( $m ) use ( $exclusions ) {
				return empty( $m[1] ) || ! self::can_delay( $m[1], $m[2], $exclusions ) ? $m[0] : self::hold_tag( $m[1] ) . $m[2] . '</script>';
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	/**
	 * Este script pode esperar? Todos esperam juntos e voltam na mesma ordem; por isso so ficam de fora
	 * os que nao dependem da ordem (async e modulo), o jQuery, o proprio carregador e as excecoes.
	 *
	 * @param string $open       Abertura da tag.
	 * @param string $body       Conteudo.
	 * @param array  $exclusions Excecoes escolhidas na tela.
	 * @return bool
	 */
	private static function can_delay( $open, $body, $exclusions ) {
		if ( preg_match( '/\stype\s*=\s*["\']?([^"\'\s>]*)/i', $open, $type ) && ! in_array( strtolower( $type[1] ), array( '', 'text/javascript', 'application/javascript' ), true ) ) {
			return false;
		}
		if ( preg_match( '/data-no-delay|\s(?:async|nomodule)\b|\sid\s*=\s*["\'](?:jquery-core-js|jquery-migrate-js|' . preg_quote( self::LOADER_HANDLE, '/' ) . ')|\ssrc\s*=\s*["\']?[^"\'\s>]*\/jquery(?:-migrate)?(?:\.min)?\.js/i', $open ) ) {
			return false;
		}
		// document.write depois da pagina pronta apagaria tudo.
		if ( false !== stripos( $body, 'document.write' ) ) {
			return false;
		}
		foreach ( $exclusions as $excl ) {
			if ( false !== stripos( $open, $excl ) || false !== stripos( $body, $excl ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Marca a tag para esperar, guardando o endereco.
	 *
	 * @param string $open Abertura da tag.
	 * @return string
	 */
	private static function hold_tag( $open ) {
		$open = preg_replace( '/\stype\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $open, 1 );
		$open = preg_replace( '/\ssrc(?=\s*=)/i', ' data-ml-optmize-src', $open, 1 );
		return '<script type="text/plain" data-ml-optmize-delay' . substr( $open, 7 );
	}

	/**
	 * Retorna lista de exclusoes parseada.
	 *
	 * @return array
	 */
	private static function get_exclusions() {
		$raw = (string) ML_Optimize_Pro_Settings::get( 'delay_js_exclusions', '' );
		$list = array_filter( array_map( 'trim', preg_split( "/[\r\n]+/", $raw ) ) );
		return array_map( 'strtolower', $list );
	}

	/**
	 * Loader JS que restaura os scripts ao detectar interacao.
	 *
	 * @return string
	 */
	public static function loader_js() {
		return <<<JS
(function(){
  var events = ['mousemove','keydown','wheel','touchstart','touchmove','scroll','click'];
  var started = false;
  function restore(){
    if (started) return;
    started = true;
    events.forEach(function(ev){ window.removeEventListener(ev, restore, { passive: true }); });
    var all = [].slice.call(document.querySelectorAll('script[data-ml-optmize-delay]'));
    // Mesma ordem do navegador: primeiro os normais, depois os de "defer".
    var list = all.filter(function(s){ return !(s.hasAttribute('defer') && s.hasAttribute('data-ml-optmize-src')); })
      .concat(all.filter(function(s){ return s.hasAttribute('defer') && s.hasAttribute('data-ml-optmize-src'); }));
    // Quem ainda espera o aviso de "pagina pronta" recebe na hora certa, no fim da fila.
    var late = [];
    [[document, 'DOMContentLoaded'], [window, 'DOMContentLoaded'], [window, 'load']].forEach(function(x){
      var add = x[0].addEventListener;
      x[0].addEventListener = function(name, fn){
        var passed = name === 'load' ? document.readyState === 'complete' : document.readyState !== 'loading';
        if (name === x[1] && fn && passed) { late.push([x[0], name, fn]); return; }
        return add.apply(this, arguments);
      };
    });
    function next(){
      var s = list.shift();
      if (!s) {
        late.splice(0).forEach(function(l){
          try { typeof l[2] === 'function' ? l[2].call(l[0], new Event(l[1])) : l[2].handleEvent(new Event(l[1])); }
          catch (e) { setTimeout(function(){ throw e; }); }
        });
        return;
      }
      var ns = document.createElement('script'), src = s.getAttribute('data-ml-optmize-src');
      [].forEach.call(s.attributes, function(a){
        if (a.name !== 'type' && a.name.indexOf('data-ml-optmize-') !== 0) ns.setAttribute(a.name, a.value);
      });
      if (s.nonce) ns.nonce = s.nonce;
      if (src) {
        ns.async = false;
        ns.onload = ns.onerror = next;
        ns.src = src;
      } else {
        ns.text = s.textContent;
      }
      s.parentNode.replaceChild(ns, s);
      if (!src) next();
    }
    next();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', restore);
  }
  events.forEach(function(ev){ window.addEventListener(ev, restore, { passive: true }); });
  setTimeout(restore, 4000);
})();
JS;
	}
}
