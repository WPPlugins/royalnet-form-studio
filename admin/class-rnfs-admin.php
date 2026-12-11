<?php
/**
 * RoyalNet Form Studio 管理画面コントローラークラス
 *
 * フォーム一覧、ノーコードフォームビルダー、送信履歴ビュー、一般設定画面を描画する。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_Admin {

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
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ) );
	}

	/**
	 * 管理画面メニューを登録
	 *
	 * @return void
	 */
	public function register_menus(): void {
		add_menu_page(
			__( 'RoyalNet Form Studio', 'royalnet-form-studio' ),
			__( 'RoyalNet Form Studio', 'royalnet-form-studio' ),
			'manage_options',
			'royalnet-form-studio',
			array( $this, 'render_forms_page' ),
			'dashicons-feedback',
			26
		);

		add_submenu_page(
			'royalnet-form-studio',
			__( 'All Forms', 'royalnet-form-studio' ),
			__( 'All Forms', 'royalnet-form-studio' ),
			'manage_options',
			'royalnet-form-studio',
			array( $this, 'render_forms_page' )
		);

		add_submenu_page(
			'royalnet-form-studio',
			__( 'Add New / Edit Form', 'royalnet-form-studio' ),
			__( 'Add New', 'royalnet-form-studio' ),
			'manage_options',
			'royalnet-form-studio-builder',
			array( $this, 'render_builder_page' )
		);

		add_submenu_page(
			'royalnet-form-studio',
			__( 'Entries', 'royalnet-form-studio' ),
			__( 'Entries', 'royalnet-form-studio' ),
			'manage_options',
			'royalnet-form-studio-entries',
			array( $this, 'render_entries_page' )
		);

		add_submenu_page(
			'royalnet-form-studio',
			__( 'Settings', 'royalnet-form-studio' ),
			__( 'Settings', 'royalnet-form-studio' ),
			'manage_options',
			'royalnet-form-studio-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * 自プラグイン管理画面のみでアセットを読み込み
	 *
	 * @param string $hook 現在の管理画面フックサフィックス
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook ): void {
		if ( false === strpos( $hook, 'royalnet-form-studio' ) ) {
			return;
		}

		$css_path = RNFS_DIR . 'admin/css/admin.css';
		$js_path  = RNFS_DIR . 'admin/js/admin.js';

		wp_enqueue_style(
			'rnfs-admin-style',
			RNFS_URL . 'admin/css/admin.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : RNFS_VERSION
		);

		// ビルダー上のライブプレビュー用にフロントエンドCSSも読み込み
		$pub_css_path = RNFS_DIR . 'public/css/rnfs-style.css';
		wp_enqueue_style(
			'rnfs-style',
			RNFS_URL . 'public/css/rnfs-style.css',
			array(),
			file_exists( $pub_css_path ) ? (string) filemtime( $pub_css_path ) : RNFS_VERSION
		);

		wp_enqueue_script(
			'rnfs-admin-script',
			RNFS_URL . 'admin/js/admin.js',
			array(),
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : RNFS_VERSION,
			true
		);

		wp_localize_script( 'rnfs-admin-script', 'rnfsAdmin', array(
			'restUrl'    => esc_url_raw( rest_url( 'royalnet-form-studio/v1/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'fieldTypes' => RNFS_Fields::get_field_types(),
			'i18n'       => array(
				'saved'          => __( 'Form saved.', 'royalnet-form-studio' ),
				'saveError'      => __( 'Failed to save.', 'royalnet-form-studio' ),
				'copied'         => __( 'Copied', 'royalnet-form-studio' ),
				'confirmDel'     => __( 'Are you sure you want to delete this item?', 'royalnet-form-studio' ),
				'unset'          => __( 'Untitled', 'royalnet-form-studio' ),
				'reqTag'         => __( '*Required', 'royalnet-form-studio' ),
				'labelText'      => __( 'Label', 'royalnet-form-studio' ),
				'nameText'       => __( 'Field Name (alphanumeric)', 'royalnet-form-studio' ),
				'placeholderText'=> __( 'Placeholder / URL', 'royalnet-form-studio' ),
				'widthText'      => __( 'Width', 'royalnet-form-studio' ),
				'widthFull'      => __( '100% (1 col)', 'royalnet-form-studio' ),
				'widthHalf'      => __( '50% (2 col)', 'royalnet-form-studio' ),
				'requiredChk'    => __( 'Make this field required', 'royalnet-form-studio' ),
				'optionsText'    => __( 'Options (one per line)', 'royalnet-form-studio' ),
				'opt1'           => __( 'Option 1', 'royalnet-form-studio' ),
				'opt2'           => __( 'Option 2', 'royalnet-form-studio' ),
				'submittedAt'    => __( 'Submitted At', 'royalnet-form-studio' ),
				'ipAddress'      => __( 'IP Address', 'royalnet-form-studio' ),
				'importing'      => __( 'Importing...', 'royalnet-form-studio' ),
				'requiredBadge'  => __( 'Required', 'royalnet-form-studio' ),
				'optionalBadge'  => __( 'Optional', 'royalnet-form-studio' ),
				'pleaseSelect'   => __( 'Please select', 'royalnet-form-studio' ),
				'confirmApplyTpl'=> __( 'Replace current layout fields with the selected template?', 'royalnet-form-studio' ),
				'cssIdText'      => __( 'Custom ID', 'royalnet-form-studio' ),
				'cssClassText'   => __( 'Custom CSS Class', 'royalnet-form-studio' ),
				'cssIdPh'              => __( 'e.g. my-field-id', 'royalnet-form-studio' ),
				'cssClassPh'           => __( 'e.g. my-class another-class', 'royalnet-form-studio' ),
				'helpTextLabel'        => __( 'Help Text (Displayed below field)', 'royalnet-form-studio' ),
				'helpTextPh'           => __( 'e.g. Enter without hyphens', 'royalnet-form-studio' ),
				'confirmEmailChk'      => __( 'Add email confirmation field (re-enter check)', 'royalnet-form-studio' ),
				'confirmEmailPreviewPh'=> __( 'Re-enter your email address', 'royalnet-form-studio' ),
				'confirmPrefix'        => __( 'Confirm', 'royalnet-form-studio' ),
				'minLenLabel'          => __( 'Min Length', 'royalnet-form-studio' ),
				'maxLenLabel'          => __( 'Max Length', 'royalnet-form-studio' ),
				'patternLabel'         => __( 'Validation Pattern (Regex, Optional)', 'royalnet-form-studio' ),
				'patternPh'            => __( 'e.g. ^\\d{3}-?\\d{4}$', 'royalnet-form-studio' ),
				'validateTelChk'       => __( 'Validate phone format (digits, +, -, spaces, parentheses; 7-20 chars)', 'royalnet-form-studio' ),
				'validateUrlChk'       => __( 'Validate URL format (must start with http:// or https://)', 'royalnet-form-studio' ),
				'validateDateChk'      => __( 'Validate date format (YYYY-MM-DD and real calendar date)', 'royalnet-form-studio' ),
				'confirmEmailLayout'   => __( 'Confirmation Field Layout', 'royalnet-form-studio' ),
				'layoutVertical'       => __( 'Vertical (Stacked)', 'royalnet-form-studio' ),
				'layoutHorizontal'     => __( 'Horizontal (Side-by-side)', 'royalnet-form-studio' ),
				'minDateLabel'         => __( 'Min Date', 'royalnet-form-studio' ),
				'maxDateLabel'         => __( 'Max Date', 'royalnet-form-studio' ),
			),
		) );

		do_action( 'rnfs_enqueue_admin_assets', $hook );
	}

	/**
	 * 設定保存・フォーム削除などのPOST処理
	 *
	 * @return void
	 */
	public function handle_admin_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// 一般設定の保存
		if ( isset( $_POST['rnfs_save_settings'] ) && check_admin_referer( 'rnfs_settings_nonce' ) ) {
			$settings = array(
				'honeypot_enabled'         => ! empty( $_POST['honeypot_enabled'] ),
				'min_submit_seconds'       => absint( $_POST['min_submit_seconds'] ?? 2 ),
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ),
			);
			update_option( 'rnfs_settings', $settings );
			wp_safe_redirect( add_query_arg( array( 'page' => 'royalnet-form-studio-settings', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// フォーム削除
		if ( isset( $_GET['action'], $_GET['form_id'], $_GET['_wpnonce'] ) && 'delete_form' === $_GET['action'] ) {
			$form_id = absint( $_GET['form_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rnfs_delete_' . $form_id ) ) {
				wp_delete_post( $form_id, true );
				wp_safe_redirect( add_query_arg( array( 'page' => 'royalnet-form-studio', 'deleted' => '1' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// フォーム複製
		if ( isset( $_GET['action'], $_GET['form_id'], $_GET['_wpnonce'] ) && 'duplicate_form' === $_GET['action'] ) {
			$form_id = absint( $_GET['form_id'] );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'rnfs_duplicate_' . $form_id ) ) {
				$source = get_post( $form_id );
				if ( $source && 'rnfs_form' === $source->post_type ) {
					$new_id = wp_insert_post( array(
						'post_title'  => $source->post_title . ' ' . __( '(Copy)', 'royalnet-form-studio' ),
						'post_type'   => 'rnfs_form',
						'post_status' => 'publish',
					) );
					if ( ! is_wp_error( $new_id ) && $new_id ) {
						$raw_fields = get_post_meta( $form_id, '_rnfs_form_fields', true );
						$raw_sets   = get_post_meta( $form_id, '_rnfs_form_settings', true );
						if ( '' !== $raw_fields ) {
							update_post_meta( $new_id, '_rnfs_form_fields', $raw_fields );
						}
						if ( is_array( $raw_sets ) ) {
							update_post_meta( $new_id, '_rnfs_form_settings', $raw_sets );
						}
						/**
						 * フォーム複製後に発火（Pro版設定等の複製用）
						 *
						 * @param int $new_id  複製先フォームID
						 * @param int $form_id 複製元フォームID
						 */
						do_action( 'rnfs_after_duplicate_form', (int) $new_id, $form_id );
						wp_safe_redirect( add_query_arg( array( 'page' => 'royalnet-form-studio', 'duplicated' => '1' ), admin_url( 'admin.php' ) ) );
						exit;
					}
				}
			}
		}
	}

	/**
	 * フォーム一覧画面を描画
	 *
	 * @return void
	 */
	public function render_forms_page(): void {
		$forms = get_posts( array(
			'post_type'      => 'rnfs_form',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => 100,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		) );
		$cf7_forms = RNFS_Importer::get_cf7_forms();
		$templates = RNFS_CPT::get_templates();
		$extra_cols = apply_filters( 'rnfs_list_columns', array() );
		?>
		<div class="wrap rn-forms-admin-wrap">
			<div class="rn-forms-admin-header">
				<div>
					<h1><?php esc_html_e( 'RoyalNet Form Studio — All Forms', 'royalnet-form-studio' ); ?></h1>
					<p class="description"><?php esc_html_e( 'Copy and paste the shortcode into any page or post to publish your form.', 'royalnet-form-studio' ); ?></p>
				</div>
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<?php if ( ! empty( $cf7_forms ) ) : ?>
						<button type="button" id="rn-import-cf7-btn" class="button button-secondary">
							<?php esc_html_e( 'Import from Contact Form 7', 'royalnet-form-studio' ); ?> (<?php echo esc_html( (string) count( $cf7_forms ) ); ?>)
						</button>
					<?php endif; ?>
					<?php do_action( 'rnfs_list_toolbar_actions' ); ?>
					<select id="rn-template-picker" onchange="if(this.value) location.href='<?php echo esc_url( admin_url( 'admin.php?page=royalnet-form-studio-builder&template=' ) ); ?>'+this.value;">
						<option value=""><?php esc_html_e( '+ Create from Template...', 'royalnet-form-studio' ); ?></option>
						<?php foreach ( $templates as $tkey => $tinfo ) : ?>
							<option value="<?php echo esc_attr( $tkey ); ?>"><?php echo esc_html( $tinfo['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=royalnet-form-studio-builder' ) ); ?>" class="button button-primary button-hero">
						<?php esc_html_e( '+ Add New Form', 'royalnet-form-studio' ); ?>
					</a>
				</div>
			</div>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag. ?>
			<?php if ( isset( $_GET['deleted'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Form deleted.', 'royalnet-form-studio' ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag. ?>
			<?php if ( isset( $_GET['duplicated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Form duplicated.', 'royalnet-form-studio' ); ?></p></div>
			<?php endif; ?>

			<table class="wp-list-table widefat fixed striped rn-forms-table">
				<thead>
					<tr>
						<th style="width: 60px;">ID</th>
						<th><?php esc_html_e( 'Form Name', 'royalnet-form-studio' ); ?></th>
						<th><?php esc_html_e( 'Shortcode', 'royalnet-form-studio' ); ?></th>
						<th style="width: 140px;"><?php esc_html_e( 'Entries', 'royalnet-form-studio' ); ?></th>
						<?php foreach ( $extra_cols as $col_label ) : ?>
							<th style="width: 130px;"><?php echo esc_html( $col_label ); ?></th>
						<?php endforeach; ?>
						<th style="width: 280px;"><?php esc_html_e( 'Actions', 'royalnet-form-studio' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $forms ) ) : ?>
						<tr>
							<td colspan="5"><?php esc_html_e( 'No forms found. Click "Add New Form" to create one.', 'royalnet-form-studio' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $forms as $form ) : ?>
							<?php
							$total_count  = RNFS_DB::count_entries( $form->ID );
							$unread_count = RNFS_DB::count_entries( $form->ID, 'unread' );
							$edit_url     = admin_url( 'admin.php?page=royalnet-form-studio-builder&form_id=' . $form->ID );
							$entries_url  = admin_url( 'admin.php?page=royalnet-form-studio-entries&form_id=' . $form->ID );
							$duplicate_url = wp_nonce_url(
								admin_url( 'admin.php?page=royalnet-form-studio&action=duplicate_form&form_id=' . $form->ID ),
								'rnfs_duplicate_' . $form->ID
							);
							$delete_url   = wp_nonce_url(
								admin_url( 'admin.php?page=royalnet-form-studio&action=delete_form&form_id=' . $form->ID ),
								'rnfs_delete_' . $form->ID
							);
							$shortcode    = '[rnfs_form id="' . $form->ID . '"]';
							?>
							<tr>
								<td><strong>#<?php echo esc_html( (string) $form->ID ); ?></strong></td>
								<td>
									<a href="<?php echo esc_url( $edit_url ); ?>" class="row-title"><?php echo esc_html( $form->post_title ); ?></a>
								</td>
								<td>
									<code class="rn-forms-shortcode-code"><?php echo esc_html( $shortcode ); ?></code>
									<button type="button" class="button button-small rn-forms-copy-btn" data-copy="<?php echo esc_attr( $shortcode ); ?>">
										<?php esc_html_e( 'Copy', 'royalnet-form-studio' ); ?>
									</button>
								</td>
								<td>
									<a href="<?php echo esc_url( $entries_url ); ?>">
										<?php echo esc_html( (string) $total_count ); ?>
									</a>
									<?php if ( $unread_count > 0 ) : ?>
										<span class="rn-forms-unread-badge"><?php echo esc_html( (string) $unread_count ); ?> <?php esc_html_e( 'Unread', 'royalnet-form-studio' ); ?></span>
									<?php endif; ?>
								</td>
								<?php foreach ( array_keys( $extra_cols ) as $col_key ) : ?>
									<td><?php do_action( 'rnfs_list_column_cell', $col_key, $form->ID ); ?></td>
								<?php endforeach; ?>
								<td>
									<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small"><?php esc_html_e( 'Edit', 'royalnet-form-studio' ); ?></a>
									<a href="<?php echo esc_url( RNFS_Shortcode::get_preview_url( $form->ID ) ); ?>" target="_blank" rel="noopener noreferrer" class="button button-small"><?php esc_html_e( 'Preview', 'royalnet-form-studio' ); ?></a>
									<a href="<?php echo esc_url( $entries_url ); ?>" class="button button-small"><?php esc_html_e( 'Entries', 'royalnet-form-studio' ); ?></a>
									<a href="<?php echo esc_url( $duplicate_url ); ?>" class="button button-small"><?php esc_html_e( 'Duplicate', 'royalnet-form-studio' ); ?></a>
									<?php do_action( 'rnfs_list_row_actions', $form->ID ); ?>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small rn-forms-del-link" onclick="return confirm('<?php echo esc_js( __( 'Are you sure you want to delete this form?', 'royalnet-form-studio' ) ); ?>');">
										<?php esc_html_e( 'Delete', 'royalnet-form-studio' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * フォームビルダー画面を描画
	 *
	 * @return void
	 */
	public function render_builder_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin builder navigation parameters.
		$form_id  = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$form     = $form_id ? get_post( $form_id ) : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin template selection parameter.
		$tpl_key  = isset( $_GET['template'] ) ? sanitize_key( wp_unslash( $_GET['template'] ) ) : '';
		$templates = RNFS_CPT::get_templates();
		if ( ! $form_id && $tpl_key && isset( $templates[ $tpl_key ] ) ) {
			$title  = $templates[ $tpl_key ]['label'];
			$fields = $templates[ $tpl_key ]['fields'];
		} else {
			$title  = $form ? $form->post_title : __( 'New Contact Form', 'royalnet-form-studio' );
			$fields = $form_id ? RNFS_CPT::get_form_fields( $form_id ) : RNFS_CPT::get_default_contact_fields();
		}
		$settings = $form_id ? RNFS_CPT::get_form_settings( $form_id ) : RNFS_CPT::get_form_settings( 0 );
		$types    = RNFS_Fields::get_field_types();
		$tabs     = apply_filters( 'rnfs_builder_tabs', array(
			'fields'   => __( 'Form Fields', 'royalnet-form-studio' ),
			'settings' => __( 'Mail & Notifications', 'royalnet-form-studio' ),
			'styling'  => __( 'Style & Classes', 'royalnet-form-studio' ),
		), $form_id );
		?>
		<div class="wrap rn-forms-admin-wrap" id="rn-forms-builder-app" data-form-id="<?php echo esc_attr( (string) $form_id ); ?>">
			<div class="rn-forms-builder-topbar">
				<div class="rn-forms-builder-title-wrap">
					<input type="text" id="rn-builder-form-title" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Enter form name', 'royalnet-form-studio' ); ?>" />
					<?php if ( $form_id ) : ?>
						<code class="rn-forms-shortcode-code">[rnfs_form id="<?php echo esc_html( (string) $form_id ); ?>"]</code>
					<?php endif; ?>
				</div>
				<div class="rn-forms-builder-actions">
					<span id="rn-builder-status-msg" class="rn-builder-status"></span>
					<?php if ( $form_id ) : ?>
						<a href="<?php echo esc_url( RNFS_Shortcode::get_preview_url( $form_id ) ); ?>" target="_blank" rel="noopener noreferrer" class="button button-large">
							<?php esc_html_e( 'Preview', 'royalnet-form-studio' ); ?>
						</a>
					<?php endif; ?>
					<button type="button" id="rn-builder-save-btn" class="button button-primary button-large">
						<?php esc_html_e( 'Save Form', 'royalnet-form-studio' ); ?>
					</button>
				</div>
			</div>

			<div class="rn-forms-tabs">
				<?php $first = true; foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<button type="button" class="rn-forms-tab-btn <?php echo $first ? 'is-active' : ''; ?>" data-tab="<?php echo esc_attr( $tab_key ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</button>
				<?php $first = false; endforeach; ?>
			</div>

			<!-- タブ1: フィールド構成 -->
			<div class="rn-forms-tab-panel is-active" data-panel="fields">
				<div class="rn-template-bar">
					<span class="rn-template-bar-label"><?php esc_html_e( 'Templates:', 'royalnet-form-studio' ); ?></span>
					<?php foreach ( $templates as $tkey => $tinfo ) : ?>
						<button type="button" class="button button-small rn-template-apply-btn <?php echo $tpl_key === $tkey ? 'button-primary' : ''; ?>" data-template="<?php echo esc_attr( $tkey ); ?>">
							<?php echo esc_html( $tinfo['label'] ); ?>
						</button>
					<?php endforeach; ?>
					<div style="margin-left:auto;display:flex;align-items:center;gap:6px;">
						<label for="rn-set-badge-position" class="rn-template-bar-label" style="margin:0;"><?php esc_html_e( 'Required/Optional Badge:', 'royalnet-form-studio' ); ?></label>
						<select id="rn-set-badge-position">
							<option value="after" <?php selected( $settings['badge_position'] ?? 'after', 'after' ); ?>><?php esc_html_e( 'After Label (Default)', 'royalnet-form-studio' ); ?></option>
							<option value="before" <?php selected( $settings['badge_position'] ?? '', 'before' ); ?>><?php esc_html_e( 'Before Label', 'royalnet-form-studio' ); ?></option>
							<option value="right" <?php selected( $settings['badge_position'] ?? '', 'right' ); ?>><?php esc_html_e( 'Right Edge', 'royalnet-form-studio' ); ?></option>
							<option value="none" <?php selected( $settings['badge_position'] ?? '', 'none' ); ?>><?php esc_html_e( 'Hidden', 'royalnet-form-studio' ); ?></option>
						</select>
					</div>
				</div>
				<div class="rn-builder-workspace">
					<div class="rn-builder-palette">
						<h3><?php esc_html_e( 'Add Fields', 'royalnet-form-studio' ); ?></h3>
						<div class="rn-palette-grid">
							<?php foreach ( $types as $type_key => $type_info ) : ?>
								<button type="button" class="rn-palette-item" data-type="<?php echo esc_attr( $type_key ); ?>">
									<span class="rn-palette-icon"><?php echo esc_html( $type_info['icon'] ); ?></span>
									<span class="rn-palette-label"><?php echo esc_html( $type_info['label'] ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="rn-builder-canvas">
						<h3><?php esc_html_e( 'Form Layout', 'royalnet-form-studio' ); ?></h3>
						<div id="rn-builder-field-list" class="rn-builder-field-list"></div>
					</div>

					<div class="rn-builder-preview">
						<div class="rn-builder-preview-head">
							<h3><?php esc_html_e( 'Live Preview', 'royalnet-form-studio' ); ?></h3>
							<div style="display:flex;gap:6px;">
								<button type="button" id="rn-builder-layout-toggle" class="button button-small">
									<?php esc_html_e( 'Side / Stack', 'royalnet-form-studio' ); ?>
								</button>
								<button type="button" id="rn-builder-preview-mode" class="button button-small">
									<?php esc_html_e( 'Dark / Light', 'royalnet-form-studio' ); ?>
								</button>
							</div>
						</div>
						<div id="rn-builder-preview-stage" class="rn-preview-stage">
							<div id="rn-builder-live-preview" class="rn-forms-wrapper rn-forms-glass-card"></div>
						</div>
					</div>
				</div>
			</div>

			<!-- タブ2: メール・通知設定 -->
			<div class="rn-forms-tab-panel" data-panel="settings">
				<div class="rn-settings-card">
					<table class="form-table">
						<tr>
							<th><?php esc_html_e( 'Admin Notification', 'royalnet-form-studio' ); ?></th>
							<td>
								<label>
									<input type="checkbox" id="rn-set-admin-notify" <?php checked( ! empty( $settings['admin_notify_enabled'] ) ); ?> />
									<?php esc_html_e( 'Send notification email to admin on submission', 'royalnet-form-studio' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-admin-email"><?php esc_html_e( 'Notification Email', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-admin-email" class="regular-text" value="<?php echo esc_attr( $settings['admin_email'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Separate multiple email addresses with commas (e.g. sales@example.com, support@example.com).', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-admin-subject"><?php esc_html_e( 'Notification Subject', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-admin-subject" class="large-text" value="<?php echo esc_attr( $settings['admin_subject'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Available tags: {site_name}, {form_title}', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Auto-Reply Email', 'royalnet-form-studio' ); ?></th>
							<td>
								<label>
									<input type="checkbox" id="rn-set-autoreply-enabled" <?php checked( ! empty( $settings['auto_reply_enabled'] ) ); ?> />
									<?php esc_html_e( 'Send confirmation email to the submitter', 'royalnet-form-studio' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-autoreply-field"><?php esc_html_e( 'Recipient Email Field Name', 'royalnet-form-studio' ); ?></label></th>
							<td><input type="text" id="rn-set-autoreply-field" class="regular-text" value="<?php echo esc_attr( $settings['auto_reply_to_field'] ); ?>" /></td>
						</tr>
						<tr>
							<th><label for="rn-set-autoreply-subject"><?php esc_html_e( 'Auto-Reply Subject', 'royalnet-form-studio' ); ?></label></th>
							<td><input type="text" id="rn-set-autoreply-subject" class="large-text" value="<?php echo esc_attr( $settings['auto_reply_subject'] ); ?>" /></td>
						</tr>
						<tr>
							<th><label for="rn-set-autoreply-body"><?php esc_html_e( 'Auto-Reply Body', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<textarea id="rn-set-autoreply-body" rows="5" class="large-text"><?php echo esc_textarea( $settings['auto_reply_body'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'Available tags: {all_fields}, {site_name}, {form_title}, {field_name}', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Confirmation Screen', 'royalnet-form-studio' ); ?></th>
							<td>
								<label>
									<input type="checkbox" id="rn-set-confirm-enabled" <?php checked( ! empty( $settings['confirm_screen_enabled'] ) ); ?> />
									<?php esc_html_e( 'Show a confirmation screen before final submission', 'royalnet-form-studio' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-submit-label"><?php esc_html_e( 'Submit Button Label', 'royalnet-form-studio' ); ?></label></th>
							<td><input type="text" id="rn-set-submit-label" class="regular-text" value="<?php echo esc_attr( $settings['submit_label'] ); ?>" /></td>
						</tr>
						<tr>
							<th><label for="rn-set-success-msg"><?php esc_html_e( 'Success Message', 'royalnet-form-studio' ); ?></label></th>
							<td><textarea id="rn-set-success-msg" rows="3" class="large-text"><?php echo esc_textarea( $settings['success_message'] ); ?></textarea></td>
						</tr>
						<tr>
							<th><label for="rn-set-redirect-url"><?php esc_html_e( 'Redirect URL (Optional)', 'royalnet-form-studio' ); ?></label></th>
							<td><input type="url" id="rn-set-redirect-url" class="regular-text" value="<?php echo esc_attr( $settings['redirect_url'] ); ?>" placeholder="https://..." /></td>
						</tr>
					</table>
				</div>
			</div>

			<!-- タブ3: CSS・クラス設定 -->
			<div class="rn-forms-tab-panel" data-panel="styling">
				<div class="rn-settings-card">
					<p class="description" style="margin-bottom:16px;">
						<?php esc_html_e( 'Customize styling freely by switching to Minimal Mode (layout structure only) and assigning custom IDs and CSS classes.', 'royalnet-form-studio' ); ?>
					</p>
					<table class="form-table">
						<tr>
							<th><label for="rn-set-style-mode"><?php esc_html_e( 'Style Mode', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<select id="rn-set-style-mode">
									<option value="default" <?php selected( $settings['style_mode'] ?? 'default', 'default' ); ?>><?php esc_html_e( 'Default Style (Built-in UI)', 'royalnet-form-studio' ); ?></option>
									<option value="minimal" <?php selected( $settings['style_mode'] ?? '', 'minimal' ); ?>><?php esc_html_e( 'Minimal Style (For Custom CSS / Theme Styles)', 'royalnet-form-studio' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Minimal Mode removes built-in colors, borders, shadows, and button decorations while keeping the 2-column grid and form functionality intact.', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-wrapper-id"><?php esc_html_e( 'Form Wrapper ID', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-wrapper-id" class="regular-text" value="<?php echo esc_attr( $settings['wrapper_id'] ?? '' ); ?>" placeholder="e.g. contact-form-main" />
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-wrapper-class"><?php esc_html_e( 'Form Wrapper CSS Class', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-wrapper-class" class="regular-text" value="<?php echo esc_attr( $settings['wrapper_class'] ?? '' ); ?>" placeholder="e.g. my-contact-form custom-card" />
								<p class="description"><?php esc_html_e( 'Separate multiple classes with spaces.', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-submit-id"><?php esc_html_e( 'Submit Button ID', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-submit-id" class="regular-text" value="<?php echo esc_attr( $settings['submit_id'] ?? '' ); ?>" placeholder="e.g. gtm-contact-submit" />
								<p class="description"><?php esc_html_e( 'Useful for custom styling or analytics / GTM click tracking.', 'royalnet-form-studio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th><label for="rn-set-submit-class"><?php esc_html_e( 'Submit Button CSS Class', 'royalnet-form-studio' ); ?></label></th>
							<td>
								<input type="text" id="rn-set-submit-class" class="regular-text" value="<?php echo esc_attr( $settings['submit_class'] ?? '' ); ?>" placeholder="e.g. wp-element-button my-primary-btn" />
							</td>
						</tr>
					</table>
				</div>
			</div>

			<?php do_action( 'rnfs_builder_tab_panels', $form_id, $settings ); ?>

			<script type="application/json" id="rn-builder-initial-fields"><?php echo wp_json_encode( $fields, JSON_UNESCAPED_UNICODE ); ?></script>
			<script type="application/json" id="rn-builder-templates"><?php echo wp_json_encode( $templates, JSON_UNESCAPED_UNICODE ); ?></script>
		</div>
		<?php
	}

	/**
	 * 送信履歴画面を描画
	 *
	 * @return void
	 */
	public function render_entries_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filter parameters.
		$filter_form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filter parameters.
		$filter_status  = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list search parameter.
		$search         = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list pagination parameter.
		$current_page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

		$forms = get_posts( array(
			'post_type'      => 'rnfs_form',
			'post_status'    => 'any',
			'posts_per_page' => 100,
		) );
		$form_map = array();
		foreach ( $forms as $f ) {
			$form_map[ $f->ID ] = $f->post_title;
		}

		$result = RNFS_DB::get_entries( array(
			'form_id'  => $filter_form_id,
			'status'   => $filter_status,
			'search'   => $search,
			'page'     => $current_page,
			'per_page' => 20,
		) );
		?>
		<div class="wrap rn-forms-admin-wrap">
			<div class="rn-forms-admin-header">
				<h1><?php esc_html_e( 'RoyalNet Form Studio — Entries', 'royalnet-form-studio' ); ?></h1>
				<div class="rn-forms-entries-toolbar">
					<?php do_action( 'rnfs_entries_toolbar_actions', $filter_form_id, $filter_status ); ?>
				</div>
			</div>

			<form method="get" class="rn-entries-filter-bar">
				<input type="hidden" name="page" value="royalnet-form-studio-entries" />
				<select name="form_id">
					<option value="0"><?php esc_html_e( 'All Forms', 'royalnet-form-studio' ); ?></option>
					<?php foreach ( $form_map as $fid => $ftitle ) : ?>
						<option value="<?php echo esc_attr( (string) $fid ); ?>" <?php selected( $filter_form_id, $fid ); ?>>
							<?php echo esc_html( $ftitle ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<select name="status">
					<option value=""><?php esc_html_e( 'All Statuses', 'royalnet-form-studio' ); ?></option>
					<option value="unread" <?php selected( $filter_status, 'unread' ); ?>><?php esc_html_e( 'Unread', 'royalnet-form-studio' ); ?></option>
					<option value="read" <?php selected( $filter_status, 'read' ); ?>><?php esc_html_e( 'Read', 'royalnet-form-studio' ); ?></option>
					<option value="spam" <?php selected( $filter_status, 'spam' ); ?>><?php esc_html_e( 'Spam', 'royalnet-form-studio' ); ?></option>
				</select>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search...', 'royalnet-form-studio' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'royalnet-form-studio' ); ?></button>
			</form>

			<table class="wp-list-table widefat fixed striped rn-forms-table">
				<thead>
					<tr>
						<th style="width: 70px;">ID</th>
						<th style="width: 90px;"><?php esc_html_e( 'Status', 'royalnet-form-studio' ); ?></th>
						<th><?php esc_html_e( 'Form', 'royalnet-form-studio' ); ?></th>
						<th><?php esc_html_e( 'Summary', 'royalnet-form-studio' ); ?></th>
						<th style="width: 170px;"><?php esc_html_e( 'Submitted At', 'royalnet-form-studio' ); ?></th>
						<th style="width: 150px;"><?php esc_html_e( 'Actions', 'royalnet-form-studio' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $result['items'] ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No entries found.', 'royalnet-form-studio' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $result['items'] as $entry ) : ?>
							<?php
							$summary_parts = array();
							foreach ( array_slice( $entry['fields'], 0, 3 ) as $fld ) {
								$v = is_array( $fld['value'] ) ? implode( ', ', $fld['value'] ) : (string) $fld['value'];
								$summary_parts[] = ( $fld['label'] ?? '' ) . ': ' . mb_strimwidth( $v, 0, 36, '...' );
							}
							?>
							<tr data-entry-id="<?php echo esc_attr( (string) $entry['id'] ); ?>">
								<td>#<?php echo esc_html( (string) $entry['id'] ); ?></td>
								<td>
									<span class="rn-status-pill is-<?php echo esc_attr( $entry['status'] ); ?>">
										<?php echo esc_html( 'unread' === $entry['status'] ? __( 'Unread', 'royalnet-form-studio' ) : ( 'read' === $entry['status'] ? __( 'Read', 'royalnet-form-studio' ) : $entry['status'] ) ); ?>
									</span>
								</td>
								<td><?php echo esc_html( $form_map[ $entry['form_id'] ] ?? ( '#' . $entry['form_id'] ) ); ?></td>
								<td><?php echo esc_html( implode( ' / ', $summary_parts ) ); ?></td>
								<td><?php echo esc_html( $entry['created_at'] ); ?></td>
								<td>
									<button type="button" class="button button-small rn-entry-view-btn" data-entry='<?php echo esc_attr( wp_json_encode( $entry, JSON_UNESCAPED_UNICODE ) ); ?>'>
										<?php esc_html_e( 'View', 'royalnet-form-studio' ); ?>
									</button>
									<button type="button" class="button button-small rn-entry-delete-btn" data-entry-id="<?php echo esc_attr( (string) $entry['id'] ); ?>">
										<?php esc_html_e( 'Delete', 'royalnet-form-studio' ); ?>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<!-- エントリー詳細モーダル -->
			<div id="rn-entry-modal" class="rn-entry-modal" style="display:none;">
				<div class="rn-entry-modal-backdrop"></div>
				<div class="rn-entry-modal-dialog">
					<div class="rn-entry-modal-header">
						<h2 id="rn-entry-modal-title"><?php esc_html_e( 'Entry Details', 'royalnet-form-studio' ); ?></h2>
						<button type="button" id="rn-entry-modal-close" class="button">&times;</button>
					</div>
					<div id="rn-entry-modal-body" class="rn-entry-modal-body"></div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * 一般設定画面を描画
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		$settings = get_option( 'rnfs_settings', array() );
		?>
		<div class="wrap rn-forms-admin-wrap">
			<h1><?php esc_html_e( 'RoyalNet Form Studio — General Settings', 'royalnet-form-studio' ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag. ?>
			<?php if ( isset( $_GET['updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'royalnet-form-studio' ); ?></p></div>
			<?php endif; ?>

			<form method="post" class="rn-settings-card">
				<?php wp_nonce_field( 'rnfs_settings_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Honeypot Spam Protection', 'royalnet-form-studio' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="honeypot_enabled" value="1" <?php checked( ! empty( $settings['honeypot_enabled'] ) ); ?> />
								<?php esc_html_e( 'Enable hidden honeypot field to block automated bots', 'royalnet-form-studio' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th><label for="min_submit_seconds"><?php esc_html_e( 'Minimum Submission Time (sec)', 'royalnet-form-studio' ); ?></label></th>
						<td>
							<input type="number" id="min_submit_seconds" name="min_submit_seconds" min="0" max="30" value="<?php echo esc_attr( (string) ( $settings['min_submit_seconds'] ?? 2 ) ); ?>" />
							<p class="description"><?php esc_html_e( 'Block submissions faster than this duration (0 to disable).', 'royalnet-form-studio' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Delete Data on Uninstall', 'royalnet-form-studio' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> />
								<?php esc_html_e( 'Remove all forms, entries table, and settings when uninstalling the plugin', 'royalnet-form-studio' ); ?>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Settings', 'royalnet-form-studio' ), 'primary', 'rnfs_save_settings' ); ?>
			</form>
		</div>
		<?php
	}
}
