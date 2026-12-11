<?php
/**
 * RoyalNet Form Studio ショートコード & Gutenbergブロック登録クラス
 *
 * [rnfs_form id="123"] ショートコードおよび royalnet-form-studio/form ブロックを描画する。
 * フォームが存在するページでのみフロントエンドアセットを読み込むゼロオーバーヘッド設計。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_Shortcode {

	/**
	 * シングルトンインスタンス
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * アセットエンキュー済みフラグ
	 *
	 * @var bool
	 */
	private static bool $assets_enqueued = false;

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
		add_action( 'init', array( $this, 'register_shortcode_and_block' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_action( 'template_redirect', array( $this, 'handle_preview_request' ) );
	}

	/**
	 * フォームプレビューURLを生成
	 *
	 * @param int $form_id フォームID
	 * @return string
	 */
	public static function get_preview_url( int $form_id ): string {
		return wp_nonce_url(
			add_query_arg( array( 'rnfs_preview' => $form_id ), home_url( '/' ) ),
			'rnfs_preview_' . $form_id
		);
	}

	/**
	 * 管理者向けのライブフォームプレビューを描画
	 *
	 * @return void
	 */
	public function handle_preview_request(): void {
		if ( ! isset( $_GET['rnfs_preview'] ) ) {
			return;
		}

		$form_id = absint( $_GET['rnfs_preview'] );
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'rnfs_preview_' . $form_id ) ) {
			wp_die( esc_html__( 'You do not have permission to preview this form.', 'royalnet-form-studio' ), 403 );
		}

		$form = get_post( $form_id );
		if ( ! $form || 'rnfs_form' !== $form->post_type ) {
			wp_die( esc_html__( 'Form not found.', 'royalnet-form-studio' ), 404 );
		}

		show_admin_bar( false );

		add_action( 'wp_enqueue_scripts', static function (): void {
			$preview_css = 'body.rn-forms-preview-page{margin:0;padding:32px 20px;background:#f1f5f9;color:#0f172a;font-family:system-ui,-apple-system,sans-serif;transition:background .25s ease,color .25s ease;}'
				. 'body.rn-forms-preview-page.rn-dark-mode{background:#0b1120;color:#f8fafc;}'
				. '.rn-preview-bar{display:flex;align-items:center;justify-content:space-between;margin-bottom:24px;padding:12px 18px;border-radius:12px;background:rgba(255,255,255,.9);border:1px solid #cbd5e1;}'
				. 'body.rn-dark-mode .rn-preview-bar{background:rgba(30,41,59,.85);border-color:rgba(255,255,255,.12);}'
				. '.rn-preview-toggle{padding:6px 14px;border-radius:8px;border:1px solid #94a3b8;background:transparent;color:inherit;cursor:pointer;font-weight:600;}';
			wp_register_style( 'rnfs-preview-inline', false, array(), RNFS_VERSION );
			wp_enqueue_style( 'rnfs-preview-inline' );
			wp_add_inline_style( 'rnfs-preview-inline', $preview_css );

			$preview_js = "document.addEventListener('DOMContentLoaded',function(){var b=document.getElementById('rn-preview-mode-btn');if(b){b.addEventListener('click',function(){var d=document.body.classList.toggle('rn-dark-mode');document.body.classList.toggle('rn-light-mode',!d);});}});";
			wp_register_script( 'rnfs-preview-inline', false, array(), RNFS_VERSION, true );
			wp_enqueue_script( 'rnfs-preview-inline' );
			wp_add_inline_script( 'rnfs-preview-inline', $preview_js );
		}, 20 );

		?><!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<meta name="viewport" content="width=device-width, initial-scale=1" />
			<title><?php echo esc_html( $form->post_title . ' — ' . __( 'Form Preview', 'royalnet-form-studio' ) ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body <?php body_class( 'rn-forms-preview-page' ); ?>>
			<div class="rn-preview-bar">
				<strong><?php echo esc_html__( 'Form Preview:', 'royalnet-form-studio' ) . ' ' . esc_html( $form->post_title ); ?></strong>
				<button type="button" class="rn-preview-toggle" id="rn-preview-mode-btn"><?php esc_html_e( 'Toggle Light / Dark', 'royalnet-form-studio' ); ?></button>
			</div>
			<?php echo $this->render_form_html( $form_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * ブロックエディタ用の軽量Vanilla JSを登録
	 *
	 * @return void
	 */
	public function enqueue_block_editor_assets(): void {
		$js_path = RNFS_DIR . 'admin/js/block.js';
		wp_enqueue_script(
			'rnfs-block-editor',
			RNFS_URL . 'admin/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : RNFS_VERSION,
			true
		);

		$forms = get_posts( array(
			'post_type'      => 'rnfs_form',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
		) );
		$options = array( array( 'label' => __( 'Please select a form', 'royalnet-form-studio' ), 'value' => 0 ) );
		foreach ( $forms as $f ) {
			$options[] = array( 'label' => $f->post_title . ' (#' . $f->ID . ')', 'value' => $f->ID );
		}
		wp_localize_script( 'rnfs-block-editor', 'rnfsBlockData', array(
			'forms' => $options,
			'i18n'  => array(
				'blockTitle'  => __( 'RoyalNet Form Studio Embed', 'royalnet-form-studio' ),
				'selectLabel' => __( 'Select a form to display', 'royalnet-form-studio' ),
			),
		) );
	}

	/**
	 * ショートコードと動的ブロックを登録
	 *
	 * @return void
	 */
	public function register_shortcode_and_block(): void {
		add_shortcode( 'rnfs_form', array( $this, 'render_shortcode' ) );

		if ( function_exists( 'register_block_type' ) ) {
			register_block_type( 'royalnet-form-studio/form', array(
				'api_version'     => 2,
				'attributes'      => array(
					'formId' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'render_callback' => array( $this, 'render_block' ),
			) );
		}
	}

	/**
	 * 半角スペース区切りの複数CSSクラスを安全にサニタイズ
	 *
	 * @param string $classes 入力クラス文字列
	 * @return string
	 */
	public static function sanitize_html_classes( string $classes ): string {
		$parts = preg_split( '/\s+/', trim( $classes ) );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$clean = array();
		foreach ( $parts as $part ) {
			$sanitized = sanitize_html_class( $part );
			if ( '' !== $sanitized ) {
				$clean[] = $sanitized;
			}
		}
		return implode( ' ', array_unique( $clean ) );
	}

	/**
	 * フロントエンド用 CSS / JS を事前登録
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$css_path     = RNFS_DIR . 'public/css/rnfs-style.css';
		$min_css_path = RNFS_DIR . 'public/css/rnfs-minimal.css';
		$js_path      = RNFS_DIR . 'public/js/rnfs-public.js';

		wp_register_style(
			'rnfs-style',
			RNFS_URL . 'public/css/rnfs-style.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : RNFS_VERSION
		);

		wp_register_style(
			'rnfs-minimal-style',
			RNFS_URL . 'public/css/rnfs-minimal.css',
			array(),
			file_exists( $min_css_path ) ? (string) filemtime( $min_css_path ) : RNFS_VERSION
		);

		wp_register_script(
			'rnfs-script',
			RNFS_URL . 'public/js/rnfs-public.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : RNFS_VERSION,
			true
		);
	}

	/**
	 * アセットをオンデマンドでエンキュー
	 *
	 * @param string $style_mode スタイルモード (default|minimal)
	 * @return string エンキューしたスタイルハンドル名
	 */
	public static function enqueue_assets( string $style_mode = 'default' ): string {
		$style_handle = ( 'minimal' === $style_mode ) ? 'rnfs-minimal-style' : 'rnfs-style';

		// FSEブロックテーマでは wp_enqueue_scripts より先にショートコードが実行されるため、未登録なら即時登録する
		if ( ! wp_script_is( 'rnfs-script', 'registered' ) ) {
			self::get_instance()->register_assets();
		}

		wp_enqueue_style( $style_handle );

		if ( self::$assets_enqueued ) {
			return $style_handle;
		}
		self::$assets_enqueued = true;

		wp_enqueue_script( 'rnfs-script' );

		wp_localize_script( 'rnfs-script', 'rnfsData', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'restUrl' => esc_url_raw( rest_url( 'royalnet-form-studio/v1/submit' ) ),
			'nonce'   => wp_create_nonce( 'rnfs_submit_action' ),
			'i18n'    => array(
				'sending'      => __( 'Sending...', 'royalnet-form-studio' ),
				'networkError' => __( 'A network error occurred. Please check your connection and try again.', 'royalnet-form-studio' ),
				'submitError'  => __( 'Failed to submit. Please check your input.', 'royalnet-form-studio' ),
				'requiredErr'      => __( 'Please fill in all required fields.', 'royalnet-form-studio' ),
				'emailErr'         => __( 'Please enter a valid email address.', 'royalnet-form-studio' ),
				'emailMismatchErr' => __( 'Email addresses do not match.', 'royalnet-form-studio' ),
				'telErr'           => __( 'Please enter a valid phone number.', 'royalnet-form-studio' ),
				'urlErr'           => __( 'Please enter a valid URL starting with http:// or https://.', 'royalnet-form-studio' ),
				'dateErr'          => __( 'Please enter a valid date.', 'royalnet-form-studio' ),
				/* translators: %s: Minimum date */
				'minDateErr'       => __( 'Please select a date on or after %s.', 'royalnet-form-studio' ),
				/* translators: %s: Maximum date */
				'maxDateErr'       => __( 'Please select a date on or before %s.', 'royalnet-form-studio' ),
				/* translators: %d: Minimum character count */
				'minLenErr'        => __( 'Please enter at least %d characters.', 'royalnet-form-studio' ),
				/* translators: %d: Maximum character count */
				'maxLenErr'        => __( 'Please enter %d characters or fewer.', 'royalnet-form-studio' ),
				'patternErr'       => __( 'Please enter a value matching the required format.', 'royalnet-form-studio' ),
				'confirmBtn'       => __( 'Review Input', 'royalnet-form-studio' ),
				'sendBtn'      => __( 'Send Message', 'royalnet-form-studio' ),
				'agreedLabel'  => __( 'Agreed', 'royalnet-form-studio' ),
				'emptyLabel'   => __( '(Empty)', 'royalnet-form-studio' ),
			),
		) );

		/**
		 * フロントエンドフォームアセット読み込み時に発火（Pro版アセットの追加読み込み用）
		 */
		do_action( 'rnfs_enqueue_public_assets' );

		return $style_handle;
	}

	/**
	 * Gutenbergブロックの描画コールバック
	 *
	 * @param array $attributes ブロック属性
	 * @return string
	 */
	public function render_block( array $attributes ): string {
		$form_id = isset( $attributes['formId'] ) ? absint( $attributes['formId'] ) : 0;
		return $this->render_form_html( $form_id );
	}

	/**
	 * ショートコードの描画コールバック
	 *
	 * @param array|string $atts ショートコード属性
	 * @return string
	 */
	public function render_shortcode( $atts ): string {
		$atts = shortcode_atts( array(
			'id'   => 0,
			'lang' => '',
		), $atts, 'rnfs_form' );

		return $this->render_form_html( absint( $atts['id'] ), sanitize_key( (string) $atts['lang'] ) );
	}

	/**
	 * フォーム全体のHTMLを生成
	 *
	 * @param int    $form_id フォームID
	 * @param string $lang    任意ロケール指定（例: en, ja）
	 * @return string
	 */
	public function render_form_html( int $form_id, string $lang = '' ): string {
		if ( ! $form_id ) {
			return '';
		}

		$form = get_post( $form_id );
		if ( ! $form || 'rnfs_form' !== $form->post_type || 'publish' !== $form->post_status ) {
			return '';
		}

		$switched_locale = false;
		if ( 'en' === $lang || 'en_us' === strtolower( $lang ) ) {
			if ( function_exists( 'switch_to_locale' ) ) {
				$switched_locale = switch_to_locale( 'en_US' );
			}
		}

		$fields   = RNFS_CPT::get_form_fields( $form_id );
		$settings = RNFS_CPT::get_form_settings( $form_id );

		/**
		 * 受付期間外・先着締切時などにフォームの代わりに表示するHTMLを返すフィルター（Pro版拡張用）
		 *
		 * @param string $closed_html 締切通知HTML（空文字なら通常表示）
		 * @param int    $form_id     フォームID
		 * @param array  $settings    フォーム設定
		 */
		$closed_html = (string) apply_filters( 'rnfs_closed_notice_html', '', $form_id, $settings );
		if ( '' !== $closed_html ) {
			if ( $switched_locale && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
			return wp_kses_post( $closed_html );
		}

		$style_mode = ( isset( $settings['style_mode'] ) && 'minimal' === $settings['style_mode'] ) ? 'minimal' : 'default';
		self::enqueue_assets( $style_mode );

		$badge_pos     = sanitize_key( $settings['badge_position'] ?? 'after' );
		$wrapper_id    = sanitize_html_class( (string) ( $settings['wrapper_id'] ?? '' ) );
		$wrapper_extra = self::sanitize_html_classes( (string) ( $settings['wrapper_class'] ?? '' ) );
		$submit_id     = sanitize_html_class( (string) ( $settings['submit_id'] ?? '' ) );
		$submit_extra  = self::sanitize_html_classes( (string) ( $settings['submit_class'] ?? '' ) );

		$base_classes = array(
			'rn-forms-wrapper',
			'minimal' === $style_mode ? 'rn-forms-mode-minimal' : 'rn-forms-glass-card',
			'rn-badge-pos-' . $badge_pos,
		);
		if ( '' !== $wrapper_extra ) {
			$base_classes = array_merge( $base_classes, explode( ' ', $wrapper_extra ) );
		}
		$wrapper_classes = apply_filters( 'rnfs_form_classes', $base_classes, $form_id );

		$class_str  = implode( ' ', array_map( 'sanitize_html_class', (array) $wrapper_classes ) );
		$submit_cls = trim( 'rn-forms-submit-btn' . ( '' !== $submit_extra ? ' ' . $submit_extra : '' ) );
		$ts_token   = base64_encode( (string) time() );
		$page_url   = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );

		ob_start();
		?>
		<div<?php echo '' !== $wrapper_id ? ' id="' . esc_attr( $wrapper_id ) . '"' : ''; ?> class="<?php echo esc_attr( $class_str ); ?>" data-form-id="<?php echo esc_attr( (string) $form_id ); ?>">
			<form class="rn-forms-form" id="rn-forms-form-<?php echo esc_attr( (string) $form_id ); ?>" data-form-id="<?php echo esc_attr( (string) $form_id ); ?>" novalidate>
				<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form_id ); ?>" />
				<input type="hidden" name="rnfs_nonce" value="<?php echo esc_attr( wp_create_nonce( 'rnfs_submit_action' ) ); ?>" />
				<input type="hidden" name="rnfs_ts" value="<?php echo esc_attr( $ts_token ); ?>" />
				<input type="hidden" name="rnfs_page_url" value="<?php echo esc_url( (string) $page_url ); ?>" />

				<!-- スパム対策ハニーポット（人間には非表示） -->
				<div class="rn-forms-hp-wrap" aria-hidden="true">
					<label for="rn-hp-<?php echo esc_attr( (string) $form_id ); ?>"><?php esc_html_e( 'Website', 'royalnet-form-studio' ); ?></label>
					<input type="text" id="rn-hp-<?php echo esc_attr( (string) $form_id ); ?>" name="rnfs_hp_website" tabindex="-1" autocomplete="off" value="" />
				</div>

				<?php do_action( 'rnfs_before_fields', $form_id, $fields ); ?>

				<div class="rn-forms-grid">
					<?php
					foreach ( $fields as $field ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo RNFS_Fields::render_field( $field, $form_id );
					}
					?>
				</div>

				<?php do_action( 'rnfs_after_fields', $form_id, $fields ); ?>

				<?php if ( ! empty( $settings['confirm_screen_enabled'] ) ) : ?>
					<div class="rn-confirm-screen" style="display:none;" data-confirm-enabled="1">
						<h4 class="rn-confirm-title"><?php esc_html_e( 'Confirm Your Input', 'royalnet-form-studio' ); ?></h4>
						<p class="rn-confirm-lead"><?php esc_html_e( 'Please review your details below. If everything looks good, click "Send Message".', 'royalnet-form-studio' ); ?></p>
						<dl class="rn-confirm-list"></dl>
						<div class="rn-confirm-actions">
							<button type="button" class="rn-confirm-back-btn"><?php esc_html_e( 'Edit', 'royalnet-form-studio' ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<div class="rn-forms-feedback" role="alert" style="display:none;"></div>

				<div class="rn-forms-submit-wrap">
					<button type="submit"<?php echo '' !== $submit_id ? ' id="' . esc_attr( $submit_id ) . '"' : ''; ?> class="<?php echo esc_attr( $submit_cls ); ?>"
						data-default-label="<?php echo esc_attr( $settings['submit_label'] ); ?>"
						data-confirm-label="<?php echo esc_attr__( 'Review Input', 'royalnet-form-studio' ); ?>"
						data-send-label="<?php echo esc_attr__( 'Send Message', 'royalnet-form-studio' ); ?>">
						<span class="rn-forms-btn-text"><?php echo esc_html( ! empty( $settings['confirm_screen_enabled'] ) ? __( 'Review Input', 'royalnet-form-studio' ) : $settings['submit_label'] ); ?></span>
						<span class="rn-forms-btn-spinner" style="display:none;" aria-hidden="true"></span>
					</button>
				</div>

				<?php do_action( 'rnfs_after_submit_button', $form_id, $fields ); ?>
			</form>

			<div class="rn-forms-success-box" style="display:none;">
				<div class="rn-forms-success-icon" aria-hidden="true">✓</div>
				<h3 class="rn-forms-success-title"><?php esc_html_e( 'Submission Complete', 'royalnet-form-studio' ); ?></h3>
				<p class="rn-forms-success-desc"><?php echo esc_html( $settings['success_message'] ); ?></p>
			</div>
		</div>
		<?php
		$output = (string) ob_get_clean();
		if ( $switched_locale && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $output;
	}
}
