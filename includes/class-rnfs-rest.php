<?php
/**
 * RoyalNet Form Studio REST API コントローラークラス
 *
 * フォーム送信・フォーム保存・送信履歴取得の REST エンドポイント (royalnet-form-studio/v1) を提供する。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_REST {

	/**
	 * REST 名前空間
	 */
	const NAMESPACE = 'royalnet-form-studio/v1';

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
	 * REST ルートを登録
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// 公開: フォーム送信
		register_rest_route( self::NAMESPACE, '/submit', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_submit' ),
			'permission_callback' => '__return_true',
		) );

		// 管理: フォーム保存
		register_rest_route( self::NAMESPACE, '/forms/(?P<id>\d+)', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'save_form' ),
			'permission_callback' => array( $this, 'check_admin_permission' ),
		) );

		// 管理: 送信履歴一覧
		register_rest_route( self::NAMESPACE, '/entries', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_entries' ),
			'permission_callback' => array( $this, 'check_admin_permission' ),
		) );

		// 管理: 送信履歴ステータス変更
		register_rest_route( self::NAMESPACE, '/entries/(?P<id>\d+)/status', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'update_entry_status' ),
			'permission_callback' => array( $this, 'check_admin_permission' ),
		) );
	}

	/**
	 * 管理者権限チェック
	 *
	 * @return bool
	 */
	public function check_admin_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * 公開フォーム送信エンドポイント
	 *
	 * @param \WP_REST_Request $request リクエスト
	 * @return \WP_REST_Response
	 */
	public function handle_submit( \WP_REST_Request $request ): \WP_REST_Response {
		$params = $request->get_params();
		$nonce  = isset( $params['rnfs_nonce'] ) ? sanitize_text_field( (string) $params['rnfs_nonce'] ) : '';

		if ( ! wp_verify_nonce( $nonce, 'rnfs_submit_action' ) ) {
			return new \WP_REST_Response( array(
				'success' => false,
				'data'    => array( 'message' => __( 'Security verification failed.', 'royalnet-form-studio' ) ),
			), 403 );
		}

		$clean_post  = RNFS_Handler::sanitize_submission_post( $params, false );
		$clean_files = RNFS_Handler::sanitize_submission_files( $request->get_file_params() );
		$result      = RNFS_Handler::get_instance()->process_submission( $clean_post, $clean_files );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			return new \WP_REST_Response( array(
				'success' => false,
				'data'    => array(
					'message'      => $result->get_error_message(),
					'field_errors' => is_array( $data ) && isset( $data['field_errors'] ) ? $data['field_errors'] : array(),
				),
			), 400 );
		}

		return new \WP_REST_Response( array(
			'success' => true,
			'data'    => $result,
		), 200 );
	}

	/**
	 * フォーム構成・設定の保存
	 *
	 * @param \WP_REST_Request $request リクエスト
	 * @return \WP_REST_Response
	 */
	public function save_form( \WP_REST_Request $request ): \WP_REST_Response {
		$form_id = absint( $request['id'] );
		$title   = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$fields  = $request->get_param( 'fields' );
		$settings = $request->get_param( 'settings' );

		if ( 0 === $form_id ) {
			$form_id = wp_insert_post( array(
				'post_title'  => $title ?: __( 'Untitled Form', 'royalnet-form-studio' ),
				'post_type'   => 'rnfs_form',
				'post_status' => 'publish',
			) );
		} else {
			$form = get_post( $form_id );
			if ( ! $form || 'rnfs_form' !== $form->post_type ) {
				return new \WP_REST_Response( array( 'message' => __( 'Form not found.', 'royalnet-form-studio' ) ), 404 );
			}
			wp_update_post( array(
				'ID'         => $form_id,
				'post_title' => $title ?: $form->post_title,
			) );
		}

		if ( is_array( $fields ) ) {
			$clean_fields = $this->sanitize_fields_array( $fields );
			update_post_meta( $form_id, '_rnfs_form_fields', wp_json_encode( $clean_fields, JSON_UNESCAPED_UNICODE ) );
		}

		if ( is_array( $settings ) ) {
			$allowed_badge  = array( 'after', 'before', 'right', 'none' );
			$badge_pos      = sanitize_key( $settings['badge_position'] ?? 'after' );
			$allowed_styles = array( 'default', 'minimal' );
			$style_mode     = sanitize_key( $settings['style_mode'] ?? 'default' );
			$admin_emails_raw = array_map( 'trim', explode( ',', (string) ( $settings['admin_email'] ?? '' ) ) );
			$admin_emails     = array_values( array_filter( array_map( 'sanitize_email', $admin_emails_raw ), 'is_email' ) );
			$clean_settings = array(
				'admin_notify_enabled'   => ! empty( $settings['admin_notify_enabled'] ),
				'admin_email'            => implode( ', ', $admin_emails ),
				'admin_subject'          => sanitize_text_field( $settings['admin_subject'] ?? '' ),
				'auto_reply_enabled'     => ! empty( $settings['auto_reply_enabled'] ),
				'auto_reply_to_field'    => sanitize_key( $settings['auto_reply_to_field'] ?? 'email' ),
				'auto_reply_subject'     => sanitize_text_field( $settings['auto_reply_subject'] ?? '' ),
				'auto_reply_body'        => sanitize_textarea_field( $settings['auto_reply_body'] ?? '' ),
				'confirm_screen_enabled' => ! empty( $settings['confirm_screen_enabled'] ),
				'badge_position'         => in_array( $badge_pos, $allowed_badge, true ) ? $badge_pos : 'after',
				'style_mode'             => in_array( $style_mode, $allowed_styles, true ) ? $style_mode : 'default',
				'wrapper_id'             => sanitize_html_class( (string) ( $settings['wrapper_id'] ?? '' ) ),
				'wrapper_class'          => RNFS_Shortcode::sanitize_html_classes( (string) ( $settings['wrapper_class'] ?? '' ) ),
				'submit_id'              => sanitize_html_class( (string) ( $settings['submit_id'] ?? '' ) ),
				'submit_class'           => RNFS_Shortcode::sanitize_html_classes( (string) ( $settings['submit_class'] ?? '' ) ),
				'success_message'        => sanitize_textarea_field( $settings['success_message'] ?? '' ),
				'redirect_url'           => esc_url_raw( $settings['redirect_url'] ?? '' ),
				'submit_label'           => sanitize_text_field( $settings['submit_label'] ?? __( 'Submit', 'royalnet-form-studio' ) ),
			);
			update_post_meta( $form_id, '_rnfs_form_settings', $clean_settings );
		}

		/**
		 * フォーム保存時の追加メタ保存フック（Pro版設定保存用）
		 *
		 * @param int              $form_id フォームID
		 * @param \WP_REST_Request $request リクエスト
		 */
		do_action( 'rnfs_save_form_extra', $form_id, $request );

		return new \WP_REST_Response( array(
			'success'   => true,
			'form_id'   => $form_id,
			'shortcode' => '[rnfs_form id="' . $form_id . '"]',
			'message'   => __( 'Form saved.', 'royalnet-form-studio' ),
		), 200 );
	}

	/**
	 * フィールド配列をサニタイズ
	 *
	 * @param array $fields 生のフィールド配列
	 * @return array
	 */
	private function sanitize_fields_array( array $fields ): array {
		$clean = array();
		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$options = array();
			if ( isset( $f['options'] ) && is_array( $f['options'] ) ) {
				foreach ( $f['options'] as $opt ) {
					$opt_str = sanitize_text_field( (string) $opt );
					if ( '' !== $opt_str ) {
						$options[] = $opt_str;
					}
				}
			}

			$item = array(
				'id'          => sanitize_html_class( $f['id'] ?? uniqid( 'fld_' ) ),
				'type'        => sanitize_key( $f['type'] ?? 'text' ),
				'label'       => sanitize_text_field( $f['label'] ?? '' ),
				'name'        => sanitize_key( $f['name'] ?? '' ),
				'placeholder' => sanitize_text_field( $f['placeholder'] ?? '' ),
				'required'    => ! empty( $f['required'] ),
				'width'         => ( isset( $f['width'] ) && 'half' === $f['width'] ) ? 'half' : 'full',
				'css_id'        => sanitize_html_class( (string) ( $f['css_id'] ?? '' ) ),
				'css_class'     => RNFS_Shortcode::sanitize_html_classes( (string) ( $f['css_class'] ?? '' ) ),
				'help_text'            => sanitize_text_field( (string) ( $f['help_text'] ?? '' ) ),
				'confirm_email'        => ( 'email' === sanitize_key( $f['type'] ?? 'text' ) ) && ! empty( $f['confirm_email'] ),
				'confirm_email_layout' => ( isset( $f['confirm_email_layout'] ) && 'horizontal' === $f['confirm_email_layout'] ) ? 'horizontal' : 'vertical',
				'min_length'      => absint( $f['min_length'] ?? 0 ),
				'max_length'      => absint( $f['max_length'] ?? 0 ),
				'pattern'         => sanitize_text_field( (string) ( $f['pattern'] ?? '' ) ),
				'validate_format' => array_key_exists( 'validate_format', $f ) ? ! empty( $f['validate_format'] ) : true,
				'min_date'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $f['min_date'] ?? '' ) ) ? (string) $f['min_date'] : '',
				'max_date'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $f['max_date'] ?? '' ) ) ? (string) $f['max_date'] : '',
				'options'         => $options,
			);

			if ( isset( $f['conditions'] ) && is_array( $f['conditions'] ) ) {
				$item['conditions'] = array_map( 'sanitize_text_field', $f['conditions'] );
			}

			$clean[] = $item;
		}
		return $clean;
	}

	/**
	 * 送信履歴一覧を取得
	 *
	 * @param \WP_REST_Request $request リクエスト
	 * @return \WP_REST_Response
	 */
	public function get_entries( \WP_REST_Request $request ): \WP_REST_Response {
		$result = RNFS_DB::get_entries( array(
			'form_id'  => absint( $request->get_param( 'form_id' ) ),
			'status'   => sanitize_key( (string) $request->get_param( 'status' ) ),
			'search'   => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'page'     => absint( $request->get_param( 'page' ) ?: 1 ),
			'per_page' => absint( $request->get_param( 'per_page' ) ?: 20 ),
		) );

		return new \WP_REST_Response( $result, 200 );
	}

	/**
	 * エントリーステータスを更新
	 *
	 * @param \WP_REST_Request $request リクエスト
	 * @return \WP_REST_Response
	 */
	public function update_entry_status( \WP_REST_Request $request ): \WP_REST_Response {
		$entry_id = absint( $request['id'] );
		$status   = sanitize_key( (string) $request->get_param( 'status' ) );

		if ( 'delete' === $status ) {
			$ok = RNFS_DB::delete_entry( $entry_id );
		} else {
			$ok = RNFS_DB::update_status( $entry_id, $status );
		}

		return new \WP_REST_Response( array( 'success' => $ok ), $ok ? 200 : 400 );
	}
}
