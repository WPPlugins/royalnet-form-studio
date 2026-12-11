<?php
/**
 * RoyalNet Form Studio Contact Form 7 ワンクリックインポータークラス
 *
 * 既存の Contact Form 7 フォーム (wpcf7_contact_form) のショートコードタグと
 * メール設定を自動解析し、RoyalNet Form Studio 形式へ変換・インポートする。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_Importer {

	/**
	 * シングルトンインスタンス
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * インスタンス取得
	 *
	 * @return self
	 */
	public static function get_instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * フック登録
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * インポート用RESTルートを登録
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route( 'royalnet-form-studio/v1', '/import-cf7', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_import_cf7' ),
			'permission_callback' => function (): bool {
				return current_user_can( 'manage_options' );
			},
		) );
	}

	/**
	 * サイト内の Contact Form 7 フォーム一覧を取得
	 *
	 * @return array
	 */
	public static function get_cf7_forms(): array {
		if ( ! post_type_exists( 'wpcf7_contact_form' ) ) {
			return array();
		}
		return get_posts( array(
			'post_type'      => 'wpcf7_contact_form',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
		) );
	}

	/**
	 * CF7 フォームのインポート実行
	 *
	 * @param \WP_REST_Request $request リクエスト
	 * @return \WP_REST_Response
	 */
	public function handle_import_cf7( \WP_REST_Request $request ): \WP_REST_Response {
		$cf7_forms = self::get_cf7_forms();
		if ( empty( $cf7_forms ) ) {
			return new \WP_REST_Response( array(
				'success' => false,
				'message' => __( 'No Contact Form 7 forms found to import.', 'royalnet-form-studio' ),
			), 404 );
		}

		$target_id = absint( $request->get_param( 'cf7_id' ) );
		$imported  = 0;

		foreach ( $cf7_forms as $cf7 ) {
			if ( $target_id > 0 && $cf7->ID !== $target_id ) {
				continue;
			}
			$new_id = $this->convert_single_cf7( $cf7 );
			if ( $new_id > 0 ) {
				$imported++;
			}
		}

		return new \WP_REST_Response( array(
			'success'  => $imported > 0,
			'imported' => $imported,
			/* translators: %d: インポートされたフォーム数 */
			'message'  => sprintf( __( 'Successfully imported %d form(s) from Contact Form 7.', 'royalnet-form-studio' ), $imported ),
		), 200 );
	}

	/**
	 * 単一の CF7 投稿を RoyalNet Form Studio へ変換
	 *
	 * @param \WP_Post $cf7 CF7投稿オブジェクト
	 * @return int 作成されたフォームID
	 */
	private function convert_single_cf7( \WP_Post $cf7 ): int {
		$form_markup = (string) get_post_meta( $cf7->ID, '_form', true );
		$mail_meta   = get_post_meta( $cf7->ID, '_mail', true );
		$mail2_meta  = get_post_meta( $cf7->ID, '_mail_2', true );

		$fields = $this->parse_cf7_tags( $form_markup );
		if ( empty( $fields ) ) {
			$fields = RNFS_CPT::get_default_contact_fields();
		}

		$new_id = wp_insert_post( array(
			'post_title'  => $cf7->post_title . ' (Imported)',
			'post_type'   => 'rnfs_form',
			'post_status' => 'publish',
		) );

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		update_post_meta( $new_id, '_rnfs_form_fields', wp_json_encode( $fields, JSON_UNESCAPED_UNICODE ) );

		$defaults = RNFS_CPT::get_form_settings( 0 );
		if ( is_array( $mail_meta ) ) {
			if ( ! empty( $mail_meta['recipient'] ) && is_email( $mail_meta['recipient'] ) ) {
				$defaults['admin_email'] = sanitize_email( $mail_meta['recipient'] );
			}
			if ( ! empty( $mail_meta['subject'] ) ) {
				$defaults['admin_subject'] = sanitize_text_field( $mail_meta['subject'] );
			}
		}
		if ( is_array( $mail2_meta ) && ! empty( $mail2_meta['active'] ) ) {
			$defaults['auto_reply_enabled'] = true;
			if ( ! empty( $mail2_meta['subject'] ) ) {
				$defaults['auto_reply_subject'] = sanitize_text_field( $mail2_meta['subject'] );
			}
		}

		update_post_meta( $new_id, '_rnfs_form_settings', $defaults );
		return (int) $new_id;
	}

	/**
	 * CF7 のショートコードタグ ([text* your-name ...]) を解析してフィールド配列へ変換
	 *
	 * @param string $markup CF7フォームテンプレート
	 * @return array
	 */
	private function parse_cf7_tags( string $markup ): array {
		$fields  = array();
		$pattern = '/\[(text|email|tel|url|date|textarea|select|radio|checkbox|acceptance)(\*?)\s+([a-zA-Z0-9_-]+)([^\]]*)\]/i';

		if ( ! preg_match_all( $pattern, $markup, $matches, PREG_SET_ORDER ) ) {
			return $fields;
		}

		foreach ( $matches as $idx => $m ) {
			$cf7_type = strtolower( $m[1] );
			$required = ( '*' === $m[2] || 'acceptance' === $cf7_type );
			$name     = sanitize_key( str_replace( '-', '_', $m[3] ) );
			$rest     = trim( $m[4] );

			$type = 'acceptance' === $cf7_type ? 'consent' : $cf7_type;
			$placeholder = '';
			$options     = array();

			// placeholder "..." の抽出
			if ( preg_match( '/placeholder\s+"([^"]*)"/i', $rest, $pm ) ) {
				$placeholder = sanitize_text_field( $pm[1] );
			}

			// 選択肢 "..." の抽出
			if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				$cleaned = preg_replace( '/placeholder\s+"[^"]*"/i', '', $rest );
				if ( preg_match_all( '/"([^"]+)"/', (string) $cleaned, $om ) ) {
					$options = array_map( 'sanitize_text_field', $om[1] );
				}
			}

			$fields[] = array(
				'id'          => 'fld_imp_' . ( $idx + 1 ),
				'type'        => $type,
				'label'       => ucwords( str_replace( '_', ' ', $name ) ),
				'name'        => $name,
				'placeholder' => $placeholder,
				'required'    => $required,
				'width'       => 'full',
				'options'     => $options,
			);
		}

		return $fields;
	}
}
