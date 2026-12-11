<?php
/**
 * RoyalNet Form Studio カスタム投稿タイプ (rn_form) 管理クラス
 *
 * フォーム定義の登録・取得・デフォルトフォームテンプレートの生成を行う。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_CPT {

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
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * カスタム投稿タイプ rn_form を登録
	 *
	 * @return void
	 */
	public static function register_post_type(): void {
		$args = array(
			'labels'             => array(
				'name'          => __( 'RoyalNet Form Studio', 'royalnet-form-studio' ),
				'singular_name' => __( 'Form', 'royalnet-form-studio' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => false, // 専用管理画面を使用するため標準UIは非表示
			'show_in_rest'       => true,
			'capability_type'    => 'post',
			'supports'           => array( 'title' ),
		);

		register_post_type( 'rnfs_form', $args );
	}

	/**
	 * フォームのフィールド定義を取得
	 *
	 * @param int $form_id フォームID
	 * @return array
	 */
	public static function get_form_fields( int $form_id ): array {
		$raw = get_post_meta( $form_id, '_rnfs_form_fields', true );
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			return is_array( $decoded ) ? $decoded : array();
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * フォームの基本設定を取得
	 *
	 * @param int $form_id フォームID
	 * @return array
	 */
	public static function get_form_settings( int $form_id ): array {
		$defaults = array(
			'admin_notify_enabled'   => true,
			'admin_email'            => get_option( 'admin_email' ),
			'admin_subject'          => __( '[{site_name}] New Inquiry: {form_title}', 'royalnet-form-studio' ),
			'auto_reply_enabled'     => true,
			'auto_reply_to_field'    => 'email',
			'auto_reply_subject'     => __( '[{site_name}] Thank you for your inquiry (Auto-Reply)', 'royalnet-form-studio' ),
			'auto_reply_body'        => __( "Thank you for contacting us.\nWe have received your inquiry with the following details:\n\n{all_fields}\n\nWe will get back to you shortly.\n---\n{site_name}", 'royalnet-form-studio' ),
			'confirm_screen_enabled' => true,
			'badge_position'         => 'after',
			'style_mode'             => 'default',
			'wrapper_id'             => '',
			'wrapper_class'          => '',
			'submit_id'              => '',
			'submit_class'           => '',
			'success_message'        => __( 'Thank you! Your inquiry has been sent successfully. We will contact you shortly.', 'royalnet-form-studio' ),
			'redirect_url'           => '',
			'submit_label'           => __( 'Submit', 'royalnet-form-studio' ),
		);

		$saved = get_post_meta( $form_id, '_rnfs_form_settings', true );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * フォームが存在しない場合、プロトタイプ互換の標準お問い合わせフォームを自動作成
	 *
	 * @return int 作成された（または既存の）フォームID
	 */
	public static function maybe_create_default_form(): int {
		$existing = get_posts( array(
			'post_type'      => 'rnfs_form',
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
		) );

		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}

		$form_id = wp_insert_post( array(
			'post_title'  => __( 'Standard Contact Form', 'royalnet-form-studio' ),
			'post_type'   => 'rnfs_form',
			'post_status' => 'publish',
		) );

		if ( is_wp_error( $form_id ) || ! $form_id ) {
			return 0;
		}

		$default_fields = self::get_default_contact_fields();
		update_post_meta( $form_id, '_rnfs_form_fields', wp_json_encode( $default_fields, JSON_UNESCAPED_UNICODE ) );
		update_post_meta( $form_id, '_rnfs_form_settings', array(
			'admin_notify_enabled'   => true,
			'admin_email'            => get_option( 'admin_email' ),
			'admin_subject'          => __( '[{site_name}] New Inquiry: {form_title}', 'royalnet-form-studio' ),
			'auto_reply_enabled'     => true,
			'auto_reply_to_field'    => 'email',
			'auto_reply_subject'     => __( '[{site_name}] Thank you for your inquiry (Auto-Reply)', 'royalnet-form-studio' ),
			'auto_reply_body'        => __( "Thank you for contacting us.\nWe have received your inquiry with the following details:\n\n{all_fields}\n\nWe will get back to you shortly.\n---\n{site_name}", 'royalnet-form-studio' ),
			'confirm_screen_enabled' => true,
			'badge_position'         => 'after',
			'style_mode'             => 'default',
			'wrapper_id'             => '',
			'wrapper_class'          => '',
			'submit_id'              => '',
			'submit_class'           => '',
			'success_message'        => __( 'Thank you! Your inquiry has been sent successfully. We will contact you shortly.', 'royalnet-form-studio' ),
			'redirect_url'           => '',
			'submit_label'           => __( 'Submit', 'royalnet-form-studio' ),
		) );

		return (int) $form_id;
	}

	/**
	 * プロトタイプ互換の標準お問い合わせフィールド配列を返す
	 *
	 * @return array
	 */
	public static function get_default_contact_fields(): array {
		return array(
			array(
				'id'          => 'fld_name',
				'type'        => 'text',
				'label'       => __( 'Full Name', 'royalnet-form-studio' ),
				'name'        => 'name',
				'placeholder' => __( 'e.g. Taro Yamada', 'royalnet-form-studio' ),
				'required'    => true,
				'width'       => 'half',
				'options'     => array(),
			),
			array(
				'id'          => 'fld_company',
				'type'        => 'text',
				'label'       => __( 'Company Name', 'royalnet-form-studio' ),
				'name'        => 'company',
				'placeholder' => __( 'e.g. RoyalNet Inc.', 'royalnet-form-studio' ),
				'required'    => false,
				'width'       => 'half',
				'options'     => array(),
			),
			array(
				'id'          => 'fld_email',
				'type'        => 'email',
				'label'       => __( 'Email Address', 'royalnet-form-studio' ),
				'name'        => 'email',
				'placeholder' => __( 'e.g. info@example.com', 'royalnet-form-studio' ),
				'required'    => true,
				'width'       => 'half',
				'options'     => array(),
			),
			array(
				'id'          => 'fld_phone',
				'type'        => 'tel',
				'label'       => __( 'Phone Number', 'royalnet-form-studio' ),
				'name'        => 'phone',
				'placeholder' => __( 'e.g. +81-3-1234-5678', 'royalnet-form-studio' ),
				'required'    => false,
				'width'       => 'half',
				'options'     => array(),
			),
			array(
				'id'          => 'fld_category',
				'type'        => 'select',
				'label'       => __( 'Inquiry Type', 'royalnet-form-studio' ),
				'name'        => 'category',
				'placeholder' => __( 'Please select', 'royalnet-form-studio' ),
				'required'    => true,
				'width'       => 'full',
				'options'     => array(
					__( 'Services & Web Development', 'royalnet-form-studio' ),
					__( 'Quotes & Consultation', 'royalnet-form-studio' ),
					__( 'Careers', 'royalnet-form-studio' ),
					__( 'Other', 'royalnet-form-studio' ),
				),
			),
			array(
				'id'          => 'fld_message',
				'type'        => 'textarea',
				'label'       => __( 'Message', 'royalnet-form-studio' ),
				'name'        => 'message',
				'placeholder' => __( 'Please enter the details of your inquiry.', 'royalnet-form-studio' ),
				'required'    => true,
				'width'       => 'full',
				'options'     => array(),
			),
			array(
				'id'          => 'fld_consent',
				'type'        => 'consent',
				'label'       => __( 'I agree to the Privacy Policy', 'royalnet-form-studio' ),
				'name'        => 'privacy_consent',
				'placeholder' => home_url( '/privacy-policy/' ),
				'required'    => true,
				'width'       => 'full',
				'options'     => array(),
			),
		);
	}

	/**
	 * 目的別フォームテンプレート一覧を取得
	 *
	 * @return array
	 */
	public static function get_templates(): array {
		return array(
			'contact'  => array(
				'label'  => __( 'Standard Contact', 'royalnet-form-studio' ),
				'fields' => self::get_default_contact_fields(),
			),
			'quote'    => array(
				'label'  => __( 'Quote / Document Request', 'royalnet-form-studio' ),
				'fields' => array(
					array( 'id' => 'fld_name', 'type' => 'text', 'label' => __( 'Full Name', 'royalnet-form-studio' ), 'name' => 'name', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_company', 'type' => 'text', 'label' => __( 'Company Name', 'royalnet-form-studio' ), 'name' => 'company', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_email', 'type' => 'email', 'label' => __( 'Email Address', 'royalnet-form-studio' ), 'name' => 'email', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_budget', 'type' => 'select', 'label' => __( 'Estimated Budget', 'royalnet-form-studio' ), 'name' => 'budget', 'placeholder' => __( 'Please select', 'royalnet-form-studio' ), 'required' => true, 'width' => 'half', 'options' => array( __( 'Under $1,000', 'royalnet-form-studio' ), __( '$1,000 - $5,000', 'royalnet-form-studio' ), __( '$5,000+', 'royalnet-form-studio' ) ) ),
					array( 'id' => 'fld_date', 'type' => 'date', 'label' => __( 'Desired Launch Date', 'royalnet-form-studio' ), 'name' => 'launch_date', 'placeholder' => '', 'required' => false, 'width' => 'full', 'options' => array() ),
					array( 'id' => 'fld_message', 'type' => 'textarea', 'label' => __( 'Project Details', 'royalnet-form-studio' ), 'name' => 'message', 'placeholder' => '', 'required' => true, 'width' => 'full', 'options' => array() ),
					array( 'id' => 'fld_consent', 'type' => 'consent', 'label' => __( 'I agree to the Privacy Policy', 'royalnet-form-studio' ), 'name' => 'privacy_consent', 'placeholder' => home_url( '/privacy-policy/' ), 'required' => true, 'width' => 'full', 'options' => array() ),
				),
			),
			'recruit'  => array(
				'label'  => __( 'Job Application', 'royalnet-form-studio' ),
				'fields' => array(
					array( 'id' => 'fld_name', 'type' => 'text', 'label' => __( 'Full Name', 'royalnet-form-studio' ), 'name' => 'name', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_email', 'type' => 'email', 'label' => __( 'Email Address', 'royalnet-form-studio' ), 'name' => 'email', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_phone', 'type' => 'tel', 'label' => __( 'Phone Number', 'royalnet-form-studio' ), 'name' => 'phone', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_role', 'type' => 'select', 'label' => __( 'Position Applied For', 'royalnet-form-studio' ), 'name' => 'position', 'placeholder' => __( 'Please select', 'royalnet-form-studio' ), 'required' => true, 'width' => 'half', 'options' => array( __( 'Engineer', 'royalnet-form-studio' ), __( 'Designer', 'royalnet-form-studio' ), __( 'Sales / Marketing', 'royalnet-form-studio' ) ) ),
					array( 'id' => 'fld_url', 'type' => 'url', 'label' => __( 'Portfolio / GitHub URL', 'royalnet-form-studio' ), 'name' => 'portfolio_url', 'placeholder' => 'https://', 'required' => false, 'width' => 'full', 'options' => array() ),
					array( 'id' => 'fld_pr', 'type' => 'textarea', 'label' => __( 'Self-Introduction & Motivation', 'royalnet-form-studio' ), 'name' => 'motivation', 'placeholder' => '', 'required' => true, 'width' => 'full', 'options' => array() ),
					array( 'id' => 'fld_consent', 'type' => 'consent', 'label' => __( 'I agree to the Privacy Policy', 'royalnet-form-studio' ), 'name' => 'privacy_consent', 'placeholder' => home_url( '/privacy-policy/' ), 'required' => true, 'width' => 'full', 'options' => array() ),
				),
			),
			'event'    => array(
				'label'  => __( 'Event Registration', 'royalnet-form-studio' ),
				'fields' => array(
					array( 'id' => 'fld_name', 'type' => 'text', 'label' => __( 'Full Name', 'royalnet-form-studio' ), 'name' => 'name', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_email', 'type' => 'email', 'label' => __( 'Email Address', 'royalnet-form-studio' ), 'name' => 'email', 'placeholder' => '', 'required' => true, 'width' => 'half', 'options' => array() ),
					array( 'id' => 'fld_attend', 'type' => 'radio', 'label' => __( 'Attendance Type', 'royalnet-form-studio' ), 'name' => 'attendance', 'placeholder' => '', 'required' => true, 'width' => 'full', 'options' => array( __( 'In-person', 'royalnet-form-studio' ), __( 'Online', 'royalnet-form-studio' ) ) ),
					array( 'id' => 'fld_note', 'type' => 'textarea', 'label' => __( 'Questions / Notes', 'royalnet-form-studio' ), 'name' => 'note', 'placeholder' => '', 'required' => false, 'width' => 'full', 'options' => array() ),
				),
			),
			'feedback' => array(
				'label'  => __( 'Survey / Feedback', 'royalnet-form-studio' ),
				'fields' => array(
					array( 'id' => 'fld_rating', 'type' => 'radio', 'label' => __( 'Overall Satisfaction', 'royalnet-form-studio' ), 'name' => 'satisfaction', 'placeholder' => '', 'required' => true, 'width' => 'full', 'options' => array( __( 'Very Satisfied', 'royalnet-form-studio' ), __( 'Satisfied', 'royalnet-form-studio' ), __( 'Neutral', 'royalnet-form-studio' ), __( 'Dissatisfied', 'royalnet-form-studio' ) ) ),
					array( 'id' => 'fld_aspects', 'type' => 'checkbox', 'label' => __( 'What did you like?', 'royalnet-form-studio' ), 'name' => 'liked_aspects', 'placeholder' => '', 'required' => false, 'width' => 'full', 'options' => array( __( 'Usability', 'royalnet-form-studio' ), __( 'Design', 'royalnet-form-studio' ), __( 'Support', 'royalnet-form-studio' ), __( 'Pricing', 'royalnet-form-studio' ) ) ),
					array( 'id' => 'fld_comment', 'type' => 'textarea', 'label' => __( 'Comments / Suggestions', 'royalnet-form-studio' ), 'name' => 'comments', 'placeholder' => '', 'required' => false, 'width' => 'full', 'options' => array() ),
				),
			),
		);
	}
}
