<?php
/**
 * Plugin Name: RoyalNet Form Studio
 * Plugin URI: https://royalnet.jp/store/royalnet-form-studio/
 * Description: Lightweight, fast, and theme-independent WordPress form builder with visual layout editing, spam protection, confirmation screen, and entry storage.
 * Version: 1.0.0
 * Author: RoyalNet
 * Author URI: https://royalnet.jp/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: royalnet-form-studio
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 8.0
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセスを禁止
}

// プラグイン定数の定義
define( 'RNFS_VERSION', '1.0.0' );
define( 'RNFS_FILE', __FILE__ );
define( 'RNFS_DIR', plugin_dir_path( __FILE__ ) );
define( 'RNFS_URL', plugin_dir_url( __FILE__ ) );
define( 'RNFS_SLUG', 'royalnet-form-studio' );
define( 'RNFS_TEXT_DOMAIN', 'royalnet-form-studio' );

// コアクラスの読み込み
require_once RNFS_DIR . 'includes/class-rnfs-db.php';
require_once RNFS_DIR . 'includes/class-rnfs-cpt.php';
require_once RNFS_DIR . 'includes/class-rnfs-fields.php';
require_once RNFS_DIR . 'includes/class-rnfs-handler.php';
require_once RNFS_DIR . 'includes/class-rnfs-shortcode.php';
require_once RNFS_DIR . 'includes/class-rnfs-importer.php';
require_once RNFS_DIR . 'includes/class-rnfs-rest.php';

if ( is_admin() ) {
	require_once RNFS_DIR . 'admin/class-rnfs-admin.php';
}

/**
 * プラグイン有効化時の初期化処理
 *
 * @return void
 */
function rnfs_activate(): void {
	RNFS_DB::create_tables();

	if ( false === get_option( 'rnfs_settings' ) ) {
		add_option( 'rnfs_settings', array(
			'honeypot_enabled'         => true,
			'min_submit_seconds'       => 2,
			'delete_data_on_uninstall' => false,
		), '', 'no' );
	}

	// カスタム投稿タイプを登録し、初回サンプルフォームを作成
	RNFS_CPT::register_post_type();
	RNFS_CPT::maybe_create_default_form();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'rnfs_activate' );

/**
 * プラグイン無効化時の処理
 *
 * @return void
 */
function rnfs_deactivate(): void {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'rnfs_deactivate' );

/**
 * プラグインの全モジュールを初期化
 *
 * @return void
 */
function rnfs_init(): void {
	RNFS_CPT::get_instance()->init();
	RNFS_Handler::get_instance()->init();
	RNFS_Shortcode::get_instance()->init();
	RNFS_Importer::get_instance()->init();
	RNFS_REST::get_instance()->init();

	if ( is_admin() && class_exists( 'RNFS_Admin' ) ) {
		RNFS_Admin::get_instance()->init();
	}

	/**
	 * RoyalNet Form Studio 初期化完了後に発火するアクション（Pro版等の拡張用）
	 */
	do_action( 'rnfs_loaded' );
}
add_action( 'plugins_loaded', 'rnfs_init' );
