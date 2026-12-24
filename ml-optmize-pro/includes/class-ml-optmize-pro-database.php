<?php
/**
 * Database — limpeza e otimizacao do banco de dados.
 *
 * - Limpa: revisoes, autodrafts, trash, spam comments, transients expirados.
 * - Otimiza tabelas.
 * - Limita revisoes futuras.
 * - Só roda quando o administrador pede, nunca sozinha.
 *
 * @package MLOptimizePro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ML_Optimize_Pro_Database {

	/**
	 * Tamanho máximo de tabela para compactar (64 MB).
	 */
	const OPTIMIZE_MAX_BYTES = 67108864;

	/**
	 * Registra hooks.
	 */
	public static function register() {
		if ( ! ML_Optimize_Pro_Settings::is_on( 'db_cleanup_enabled' ) ) {
			return;
		}
		add_filter( 'wp_revisions_to_keep', array( __CLASS__, 'limit_revisions' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_auto_disable_autosave' ) );
	}

	/**
	 * Limita revisoes.
	 *
	 * @param int $num Default.
	 * @return int
	 */
	public static function limit_revisions( $num ) {
		$limit = (int) ML_Optimize_Pro_Settings::get( 'db_revisions_limit', 5 );
		return max( 0, $limit );
	}

	/**
	 * Desabilita autosave se configurado.
	 */
	public static function maybe_auto_disable_autosave() {
		if ( ! defined( 'AUTOSAVE_INTERVAL' ) ) {
			return;
		}
		// 1 hora por padrao para reduzir carga.
		// Pode ser alterado em wp-config.php.
	}

	/**
	 * Agendamento antigo: a limpeza não roda mais sozinha. Retira o agendamento e não apaga nada.
	 */
	public static function run_cleanup() {
		wp_clear_scheduled_hook( 'ml_optimize_pro_db_cleanup_event' );
	}

	/**
	 * Limpeza pedida pelo administrador, sempre pelas funções do próprio WordPress: os dados
	 * ligados (campos, categorias, anexos) saem juntos e os outros plugins são avisados.
	 * Trabalha por tempo; se sobrar, "more" volta verdadeiro e o painel chama de novo.
	 *
	 * @param string $source Fonte.
	 * @return array Estatisticas.
	 */
	public static function run( $source = 'manual' ) {
		global $wpdb;
		$stats = array(
			'revisions'  => 0,
			'autodrafts' => 0,
			'trash'      => 0,
			'spam'       => 0,
			'transients' => 0,
			'optimize'   => 0,
			'skipped'    => 0,
			'more'       => false,
		);
		if ( 'manual' !== $source ) {
			return $stats;
		}
		$deadline = microtime( true ) + 12;
		$delete_post = static function ( $id ) {
			return (bool) wp_delete_post( $id, true );
		};
		$steps = array(
			array( 'revisions', 'db_cleanup_revisions', $wpdb->posts, 'ID', "post_type = 'revision'", static function ( $id ) {
				$done = wp_delete_post_revision( $id );
				return $done && ! is_wp_error( $done );
			} ),
			// Rascunho automático recente pode estar aberto agora no editor de alguém.
			array( 'autodrafts', 'db_cleanup_autodrafts', $wpdb->posts, 'ID', $wpdb->prepare( "post_status = 'auto-draft' AND post_modified < %s", wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ), $delete_post ),
			array( 'trash', 'db_cleanup_trash', $wpdb->posts, 'ID', "post_status = 'trash'", $delete_post ),
			array( 'spam', 'db_cleanup_spam', $wpdb->comments, 'comment_ID', "comment_approved = 'spam'", static function ( $id ) {
				return (bool) wp_delete_comment( $id, true );
			} ),
		);
		foreach ( $steps as $step ) {
			if ( ! ML_Optimize_Pro_Settings::is_on( $step[1] ) ) {
				continue;
			}
			$last = 0;
			do {
				// Tabela, coluna e condição são fixas, montadas acima.
				$ids = $wpdb->get_col( "SELECT {$step[3]} FROM {$step[2]} WHERE {$step[4]} AND {$step[3]} > " . (int) $last . " ORDER BY {$step[3]} ASC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL
				foreach ( $ids as $id ) {
					if ( microtime( true ) > $deadline ) {
						$stats['more'] = true;
						return $stats;
					}
					$last = (int) $id;
					if ( call_user_func( $step[5], $last ) ) {
						$stats[ $step[0] ]++;
					}
				}
			} while ( 100 === count( $ids ) );
		}
		if ( ML_Optimize_Pro_Settings::is_on( 'db_cleanup_transients' ) ) {
			$stats['transients'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
			delete_expired_transients( true );
		}
		if ( ML_Optimize_Pro_Settings::is_on( 'db_cleanup_optimize' ) ) {
			// Compactar trava a tabela enquanto roda: só as pequenas, uma por vez, dentro do tempo.
			$tables = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
			foreach ( (array) $tables as $table ) {
				if ( empty( $table->Engine ) ) {
					continue;
				}
				if ( (int) $table->Data_length + (int) $table->Index_length > self::OPTIMIZE_MAX_BYTES || microtime( true ) > $deadline ) {
					$stats['skipped']++;
					continue;
				}
				$wpdb->query( 'OPTIMIZE TABLE `' . str_replace( '`', '``', $table->Name ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL
				$stats['optimize']++;
			}
		}
		return $stats;
	}

	/**
	 * Resumo da limpeza em uma frase, para os registros.
	 *
	 * @param array $stats Números.
	 * @return string
	 */
	public static function describe( $stats ) {
		return sprintf(
			'Limpeza pedida no painel: %1$d revisões, %2$d rascunhos automáticos, %3$d da lixeira, %4$d comentários spam e %5$d dados temporários. Tabelas compactadas: %6$d; puladas por tamanho ou tempo: %7$d.',
			$stats['revisions'],
			$stats['autodrafts'],
			$stats['trash'],
			$stats['spam'],
			$stats['transients'],
			$stats['optimize'],
			$stats['skipped']
		);
	}

	/**
	 * Estatisticas atuais (para o dashboard).
	 *
	 * @return array
	 */
	public static function get_stats() {
		global $wpdb;
		$out = array();
		$out['revisions']  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		$out['autodrafts'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
		$out['trash']      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" );
		$out['spam']       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
		$out['transients'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '_transient_%' AND option_name NOT LIKE '_transient_timeout_%'" );
		$out['orphan_meta'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
		$out['db_size']     = self::get_db_size();
		return $out;
	}

	/**
	 * Tamanho do banco.
	 *
	 * @return string
	 */
	public static function get_db_size() {
		global $wpdb;
		$result = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(data_length + index_length) FROM information_schema.TABLES WHERE table_schema = %s",
				DB_NAME
			)
		);
		if ( ! $result ) {
			return '0 KB';
		}
		return self::format_bytes( (int) $result );
	}

	/**
	 * Formata bytes.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function format_bytes( $bytes ) {
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$bytes = max( $bytes, 0 );
		$pow   = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
		$pow   = min( $pow, count( $units ) - 1 );
		$bytes /= ( 1 << ( 10 * $pow ) );
		return round( $bytes, 2 ) . ' ' . $units[ $pow ];
	}
}
