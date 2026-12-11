<?php
/**
 * RoyalNet Form Studio 送信ハンドラークラス
 *
 * Ajax / REST からのフォーム送信を受付、Nonce検証・ハニーポット・タイムスタンプ検証、
 * フィールド単位のサニタイズ＆バリデーション、DB保存、管理者メール通知を実行する。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_Handler {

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
		add_action( 'wp_ajax_rnfs_submit', array( $this, 'handle_ajax_submission' ) );
		add_action( 'wp_ajax_nopriv_rnfs_submit', array( $this, 'handle_ajax_submission' ) );
	}

	/**
	 * 送信POSTデータを再帰的にサニタイズ
	 *
	 * @param array $raw_post   生POSTデータ
	 * @param bool  $do_unslash wp_unslash を適用するか（$_POST 経由は true、REST 経由は false）
	 * @return array サニタイズ済み配列
	 */
	public static function sanitize_submission_post( array $raw_post, bool $do_unslash = true ): array {
		$source = $do_unslash ? wp_unslash( $raw_post ) : $raw_post;
		$clean  = array();

		if ( isset( $source['form_id'] ) ) {
			$clean['form_id'] = absint( $source['form_id'] );
		}
		if ( isset( $source['rnfs_hp_website'] ) && is_scalar( $source['rnfs_hp_website'] ) ) {
			$clean['rnfs_hp_website'] = sanitize_text_field( (string) $source['rnfs_hp_website'] );
		}
		if ( isset( $source['rnfs_ts'] ) && is_scalar( $source['rnfs_ts'] ) ) {
			$clean['rnfs_ts'] = sanitize_text_field( (string) $source['rnfs_ts'] );
		}
		if ( isset( $source['rnfs_page_url'] ) && is_scalar( $source['rnfs_page_url'] ) ) {
			$clean['rnfs_page_url'] = esc_url_raw( (string) $source['rnfs_page_url'] );
		}

		// フォーム入力フィールド（複数行テキストの改行を保持するため sanitize_textarea_field を適用）
		$clean['fields'] = array();
		if ( isset( $source['fields'] ) && is_array( $source['fields'] ) ) {
			foreach ( $source['fields'] as $field_key => $field_val ) {
				$safe_key = sanitize_key( (string) $field_key );
				if ( '' === $safe_key ) {
					continue;
				}
				if ( is_array( $field_val ) ) {
					$clean['fields'][ $safe_key ] = array_map(
						static function ( $item ): string {
							return is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
						},
						$field_val
					);
				} elseif ( is_scalar( $field_val ) ) {
					$clean['fields'][ $safe_key ] = sanitize_textarea_field( (string) $field_val );
				}
			}
		}

		// スパム検証トークンなど拡張用スカラー値もサニタイズして保持
		$reserved = array( 'action', 'rnfs_nonce', 'form_id', 'rnfs_hp_website', 'rnfs_ts', 'rnfs_page_url', 'fields' );
		foreach ( $source as $key => $val ) {
			$safe_key = sanitize_key( (string) $key );
			if ( '' === $safe_key || in_array( $safe_key, $reserved, true ) ) {
				continue;
			}
			if ( is_scalar( $val ) ) {
				$clean[ $safe_key ] = sanitize_text_field( (string) $val );
			}
		}

		return $clean;
	}

	/**
	 * アップロードファイルメタデータをサニタイズ
	 *
	 * @param array $raw_files 生 $_FILES 配列
	 * @return array サニタイズ済みファイル配列
	 */
	public static function sanitize_submission_files( array $raw_files ): array {
		$clean = array();

		foreach ( $raw_files as $key => $file ) {
			$safe_key = sanitize_key( (string) $key );
			if ( '' === $safe_key || ! is_array( $file ) ) {
				continue;
			}

			// 単一ファイル構造のみ安全に正規化（ネスト配列の場合は各要素を正規化）
			if ( isset( $file['name'] ) && is_array( $file['name'] ) ) {
				$normalized = array(
					'name'     => array(),
					'type'     => array(),
					'tmp_name' => array(),
					'error'    => array(),
					'size'     => array(),
				);
				foreach ( $file['name'] as $sub_key => $sub_name ) {
					$safe_sub = sanitize_key( (string) $sub_key );
					if ( '' === $safe_sub ) {
						continue;
					}
					$tmp_path = isset( $file['tmp_name'][ $sub_key ] ) && is_string( $file['tmp_name'][ $sub_key ] ) ? $file['tmp_name'][ $sub_key ] : '';
					$normalized['name'][ $safe_sub ]     = sanitize_file_name( (string) $sub_name );
					$normalized['type'][ $safe_sub ]     = isset( $file['type'][ $sub_key ] ) ? sanitize_mime_type( (string) $file['type'][ $sub_key ] ) : '';
					$normalized['tmp_name'][ $safe_sub ] = ( '' !== $tmp_path && is_uploaded_file( $tmp_path ) ) ? $tmp_path : '';
					$normalized['error'][ $safe_sub ]    = isset( $file['error'][ $sub_key ] ) ? absint( $file['error'][ $sub_key ] ) : UPLOAD_ERR_NO_FILE;
					$normalized['size'][ $safe_sub ]     = isset( $file['size'][ $sub_key ] ) ? absint( $file['size'][ $sub_key ] ) : 0;
				}
				$clean[ $safe_key ] = $normalized;
			} else {
				$tmp_path = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
				$clean[ $safe_key ] = array(
					'name'     => isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '',
					'type'     => isset( $file['type'] ) ? sanitize_mime_type( (string) $file['type'] ) : '',
					'tmp_name' => ( '' !== $tmp_path && is_uploaded_file( $tmp_path ) ) ? $tmp_path : '',
					'error'    => isset( $file['error'] ) ? absint( $file['error'] ) : UPLOAD_ERR_NO_FILE,
					'size'     => isset( $file['size'] ) ? absint( $file['size'] ) : 0,
				);
			}
		}

		return $clean;
	}

	/**
	 * Ajaxリクエストのハンドリング
	 *
	 * @return void
	 */
	public function handle_ajax_submission(): void {
		$nonce = isset( $_POST['rnfs_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['rnfs_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'rnfs_submit_action' ) ) {
			wp_send_json_error( array(
				'message' => __( 'Security verification failed. Please reload the page and try again.', 'royalnet-form-studio' ),
			), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized recursively immediately inside sanitize_submission_post() and sanitize_submission_files().
		$clean_post = self::sanitize_submission_post( $_POST, true );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field-by-field immediately inside sanitize_submission_files().
		$clean_files = self::sanitize_submission_files( $_FILES );

		$result = $this->process_submission( $clean_post, $clean_files );

		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			wp_send_json_error( array(
				'message'      => $result->get_error_message(),
				'field_errors' => is_array( $data ) && isset( $data['field_errors'] ) ? $data['field_errors'] : array(),
			), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * フォーム送信のコア処理（Ajax / REST 共通）
	 *
	 * @param array $post_data サニタイズ済みPOSTデータ
	 * @param array $files     サニタイズ済みファイルデータ
	 * @return array|\WP_Error
	 */
	public function process_submission( array $post_data, array $files = array() ) {
		$form_id = isset( $post_data['form_id'] ) ? absint( $post_data['form_id'] ) : 0;
		$form    = $form_id ? get_post( $form_id ) : null;

		if ( ! $form || 'rnfs_form' !== $form->post_type || 'publish' !== $form->post_status ) {
			return new \WP_Error( 'invalid_form', __( 'The specified form was not found.', 'royalnet-form-studio' ) );
		}

		$global_settings = get_option( 'rnfs_settings', array() );

		// 1. ハニーポット検証（BOTが入力していたらダミー成功を返却して処理を中断）
		if ( ! empty( $global_settings['honeypot_enabled'] ) && ! empty( $post_data['rnfs_hp_website'] ) ) {
			return array(
				'entry_id'     => 0,
				'message'      => __( 'Your inquiry has been received.', 'royalnet-form-studio' ),
				'redirect_url' => '',
			);
		}

		// 2. タイムスタンプによる超高速BOT送信チェック
		$min_sec = isset( $global_settings['min_submit_seconds'] ) ? absint( $global_settings['min_submit_seconds'] ) : 2;
		if ( $min_sec > 0 && ! empty( $post_data['rnfs_ts'] ) ) {
			$ts_raw      = sanitize_text_field( (string) $post_data['rnfs_ts'] );
			$rendered_at = absint( base64_decode( $ts_raw, true ) );
			if ( $rendered_at > 0 && ( time() - $rendered_at ) < $min_sec ) {
				return new \WP_Error( 'too_fast', __( 'Submission was too fast. Please wait a moment and try again.', 'royalnet-form-studio' ) );
			}
		}

		$fields_def    = RNFS_CPT::get_form_fields( $form_id );
		$form_settings = RNFS_CPT::get_form_settings( $form_id );
		$raw_fields    = isset( $post_data['fields'] ) && is_array( $post_data['fields'] ) ? $post_data['fields'] : array();

		// 3. 拡張バリデーション（Pro版の reCAPTCHA / Turnstile 等）
		$ext_validation = apply_filters( 'rnfs_validate_submission', true, $form_id, $post_data, $fields_def );
		if ( is_wp_error( $ext_validation ) ) {
			return $ext_validation;
		}

		// 4. フィールドごとのサニタイズ・必須＆型チェック
		$sanitized_entries = array();
		$field_errors      = array();

		foreach ( $fields_def as $field ) {
			$type     = sanitize_key( $field['type'] ?? 'text' );
			$name     = sanitize_key( $field['name'] ?? '' );
			$label    = $field['label'] ?? $name;
			$required = ! empty( $field['required'] );

			// step（ページ区切り）や spam_badge 等のレイアウト要素はスキップ
			if ( '' === $name || 'step' === $type || 'spam_badge' === $type ) {
				continue;
			}

			$val = $raw_fields[ $name ] ?? '';

			if ( 'file' === $type ) {
				// Pro版ファイル処理フックへ委譲
				$file_val = apply_filters( 'rnfs_prepare_file_field', '', $field, $files, $form_id );
				if ( is_wp_error( $file_val ) ) {
					$field_errors[ $name ] = $file_val->get_error_message();
					continue;
				}
				$val = $file_val;
			} elseif ( is_array( $val ) ) {
				$val = array_map( 'sanitize_text_field', $val );
				$val = array_filter( $val, static function( $v ) {
					return '' !== $v;
				} );
			} elseif ( 'textarea' === $type ) {
				$val = sanitize_textarea_field( (string) $val );
			} elseif ( 'email' === $type ) {
				$val = sanitize_email( (string) $val );
			} elseif ( 'url' === $type ) {
				$val = esc_url_raw( (string) $val );
			} else {
				$val = sanitize_text_field( (string) $val );
			}

			// 必須チェック
			$is_empty = is_array( $val ) ? empty( $val ) : ( '' === trim( (string) $val ) );
			if ( $required && $is_empty ) {
				/* translators: %s: フィールドラベル */
				$field_errors[ $name ] = sprintf( __( '%s is required.', 'royalnet-form-studio' ), $label );
				continue;
			}

			// メールアドレス形式＆再入力一致チェック
			if ( 'email' === $type && ! $is_empty ) {
				if ( ! is_email( $val ) ) {
					$field_errors[ $name ] = __( 'Please enter a valid email address.', 'royalnet-form-studio' );
					continue;
				}
				if ( ! empty( $field['confirm_email'] ) ) {
					$confirm_val = sanitize_email( (string) ( $raw_fields[ $name . '_confirm' ] ?? '' ) );
					if ( strtolower( $val ) !== strtolower( $confirm_val ) ) {
						$field_errors[ $name ] = __( 'Email addresses do not match.', 'royalnet-form-studio' );
						continue;
					}
				}
			}

			$validate_format = array_key_exists( 'validate_format', $field ) ? ! empty( $field['validate_format'] ) : true;

			// 電話番号形式チェック
			if ( 'tel' === $type && $validate_format && ! $is_empty && ! preg_match( '/^[0-9+\-\s()]{7,20}$/', (string) $val ) ) {
				$field_errors[ $name ] = __( 'Please enter a valid phone number.', 'royalnet-form-studio' );
				continue;
			}

			// URL形式チェック
			if ( 'url' === $type && $validate_format && ! $is_empty && ! wp_http_validate_url( (string) $val ) ) {
				$field_errors[ $name ] = __( 'Please enter a valid URL starting with http:// or https://.', 'royalnet-form-studio' );
				continue;
			}

			// 日付形式＆実在日付・範囲チェック
			if ( 'date' === $type && ! $is_empty ) {
				if ( $validate_format ) {
					$date_ok = false;
					if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $val, $dm ) ) {
						$date_ok = checkdate( (int) $dm[2], (int) $dm[3], (int) $dm[1] );
					}
					if ( ! $date_ok ) {
						$field_errors[ $name ] = __( 'Please enter a valid date.', 'royalnet-form-studio' );
						continue;
					}
				}
				$min_date = trim( (string) ( $field['min_date'] ?? '' ) );
				$max_date = trim( (string) ( $field['max_date'] ?? '' ) );
				if ( '' !== $min_date && (string) $val < $min_date ) {
					/* translators: 1: Field label, 2: Minimum date */
					$field_errors[ $name ] = sprintf( __( '%1$s must be on or after %2$s.', 'royalnet-form-studio' ), $label, $min_date );
					continue;
				}
				if ( '' !== $max_date && (string) $val > $max_date ) {
					/* translators: 1: Field label, 2: Maximum date */
					$field_errors[ $name ] = sprintf( __( '%1$s must be on or before %2$s.', 'royalnet-form-studio' ), $label, $max_date );
					continue;
				}
			}

			// 文字数制限チェック（最小・最大）
			if ( ! $is_empty && is_string( $val ) ) {
				$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $val, 'UTF-8' ) : strlen( $val );
				$min_len = absint( $field['min_length'] ?? 0 );
				$max_len = absint( $field['max_length'] ?? 0 );
				if ( $min_len > 0 && $len < $min_len ) {
					/* translators: 1: Field label, 2: Minimum characters */
					$field_errors[ $name ] = sprintf( __( '%1$s must be at least %2$d characters.', 'royalnet-form-studio' ), $label, $min_len );
					continue;
				}
				if ( $max_len > 0 && $len > $max_len ) {
					/* translators: 1: Field label, 2: Maximum characters */
					$field_errors[ $name ] = sprintf( __( '%1$s must be %2$d characters or fewer.', 'royalnet-form-studio' ), $label, $max_len );
					continue;
				}

				// カスタム正規表現パターンチェック
				$pattern = trim( (string) ( $field['pattern'] ?? '' ) );
				if ( '' !== $pattern ) {
					$regex = '/' . str_replace( '/', '\/', $pattern ) . '/u';
					if ( false !== preg_match( $regex, $val ) && 1 !== preg_match( $regex, $val ) ) {
						/* translators: %s: Field label */
						$field_errors[ $name ] = sprintf( __( '%s does not match the required format.', 'royalnet-form-studio' ), $label );
						continue;
					}
				}
			}

			$sanitized_entries[ $name ] = array(
				'label' => $label,
				'type'  => $type,
				'value' => $val,
			);
		}

		if ( ! empty( $field_errors ) ) {
			return new \WP_Error(
				'validation_failed',
				reset( $field_errors ),
				array( 'field_errors' => $field_errors )
			);
		}

		// 5. DB保存（データロスト防止）
		$ip_address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$page_url   = isset( $post_data['rnfs_page_url'] ) ? esc_url_raw( wp_unslash( $post_data['rnfs_page_url'] ) ) : '';

		$entry_data = apply_filters( 'rnfs_prepare_entry_data', array(
			'form_id'    => $form_id,
			'status'     => 'unread',
			'fields'     => $sanitized_entries,
			'meta'       => array( 'page_url' => $page_url ),
			'ip_address' => $ip_address,
			'user_agent' => $user_agent,
		), $form_id, $post_data );

		$entry_id = RNFS_DB::insert_entry( $entry_data );
		if ( false === $entry_id ) {
			return new \WP_Error( 'db_error', __( 'Failed to save submission data. Please try again later.', 'royalnet-form-studio' ) );
		}

		// 6. 管理者通知メール送信
		if ( ! empty( $form_settings['admin_notify_enabled'] ) ) {
			$this->send_admin_notification( $form, $form_settings, $sanitized_entries, $entry_id, $ip_address );
		}

		// 7. 送信者への自動返信メール（無料版標準搭載）
		if ( ! empty( $form_settings['auto_reply_enabled'] ) ) {
			$this->send_auto_reply( $form, $form_settings, $sanitized_entries );
		}

		/**
		 * フォーム送信完了後に発火するアクション（Pro版の自動返信・Webhook等で使用）
		 *
		 * @param int   $entry_id          登録されたエントリーID
		 * @param int   $form_id           フォームID
		 * @param array $sanitized_entries サニタイズ済みフィールドデータ
		 * @param array $form_settings     フォーム設定
		 */
		do_action( 'rnfs_after_submit', $entry_id, $form_id, $sanitized_entries, $form_settings );

		return array(
			'entry_id'     => $entry_id,
			'message'      => $form_settings['success_message'],
			'redirect_url' => ! empty( $form_settings['redirect_url'] ) ? esc_url_raw( $form_settings['redirect_url'] ) : '',
		);
	}

	/**
	 * 管理者へ通知メールを送信
	 *
	 * @param \WP_Post $form          フォーム投稿オブジェクト
	 * @param array    $form_settings フォーム設定
	 * @param array    $entries       サニタイズ済み送信データ
	 * @param int      $entry_id      エントリーID
	 * @param string   $ip_address    送信元IP
	 * @return void
	 */
	private function send_admin_notification( \WP_Post $form, array $form_settings, array $entries, int $entry_id, string $ip_address ): void {
		$to_raw     = $form_settings['admin_email'] ?: get_option( 'admin_email' );
		$to_parts   = array_map( 'trim', explode( ',', (string) $to_raw ) );
		$recipients = array_values( array_filter( array_map( 'sanitize_email', $to_parts ), 'is_email' ) );
		if ( empty( $recipients ) ) {
			return;
		}
		$to = count( $recipients ) === 1 ? $recipients[0] : $recipients;

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = str_replace(
			array( '{site_name}', '{form_title}' ),
			array( $site_name, $form->post_title ),
			$form_settings['admin_subject']
		);

		/* translators: %s: Form title */
		$body  = sprintf( __( 'New submission received from "%s".', 'royalnet-form-studio' ), $form->post_title ) . "\n\n";
		$body .= "--------------------------------------------------\n";

		$reply_to_email = '';
		foreach ( $entries as $item ) {
			$val_str = is_array( $item['value'] ) ? implode( ', ', $item['value'] ) : (string) $item['value'];
			if ( 'consent' === $item['type'] ) {
				$val_str = $val_str ? __( 'Agreed', 'royalnet-form-studio' ) : __( 'Not agreed', 'royalnet-form-studio' );
			}
			$body .= '■ ' . $item['label'] . ': ' . $val_str . "\n";

			if ( 'email' === $item['type'] && '' === $reply_to_email && is_email( $val_str ) ) {
				$reply_to_email = $val_str;
			}
		}

		$body .= "--------------------------------------------------\n";
		/* translators: %s: Sender IP address */
		$body .= sprintf( __( 'Sender IP: %s', 'royalnet-form-studio' ), $ip_address ) . "\n";
		/* translators: %s: Admin entry detail URL */
		$body .= sprintf( __( 'View in Admin: %s', 'royalnet-form-studio' ), admin_url( 'admin.php?page=royalnet-form-studio-entries&entry_id=' . $entry_id ) ) . "\n";

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( '' !== $reply_to_email ) {
			$headers[] = 'Reply-To: ' . $reply_to_email;
		}

		wp_mail( $to, $subject, $body, $headers );
	}

	/**
	 * 送信者宛ての自動返信メールを送信
	 *
	 * @param \WP_Post $form          フォーム投稿オブジェクト
	 * @param array    $form_settings フォーム設定
	 * @param array    $entries       サニタイズ済み送信データ
	 * @return void
	 */
	private function send_auto_reply( \WP_Post $form, array $form_settings, array $entries ): void {
		$target_field = sanitize_key( $form_settings['auto_reply_to_field'] ?? 'email' );
		$recipient    = '';

		if ( isset( $entries[ $target_field ]['value'] ) && is_email( $entries[ $target_field ]['value'] ) ) {
			$recipient = sanitize_email( $entries[ $target_field ]['value'] );
		} else {
			foreach ( $entries as $item ) {
				if ( 'email' === ( $item['type'] ?? '' ) && is_email( $item['value'] ?? '' ) ) {
					$recipient = sanitize_email( $item['value'] );
					break;
				}
			}
		}

		if ( ! is_email( $recipient ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$all_lines = array();
		$subject   = (string) ( $form_settings['auto_reply_subject'] ?? '' );
		$body      = (string) ( $form_settings['auto_reply_body'] ?? '' );

		foreach ( $entries as $key => $item ) {
			$val_str     = is_array( $item['value'] ) ? implode( ', ', $item['value'] ) : (string) $item['value'];
			$all_lines[] = '■ ' . ( $item['label'] ?? $key ) . ': ' . $val_str;
			$subject     = str_replace( '{' . $key . '}', $val_str, $subject );
			$body        = str_replace( '{' . $key . '}', $val_str, $body );
		}

		$search  = array( '{all_fields}', '{site_name}', '{form_title}' );
		$replace = array( implode( "\n", $all_lines ), $site_name, $form->post_title );
		$subject = str_replace( $search, $replace, $subject );
		$body    = str_replace( $search, $replace, $body );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		wp_mail( $recipient, $subject, $body, $headers );
	}
}
