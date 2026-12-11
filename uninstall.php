<?php
/**
 * RoyalNet Form Studio アンインストール処理
 *
 * 「アンインストール時に全データを削除する」が有効な場合のみ
 * カスタムテーブル・フォーム定義・オプションを削除する。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$rnfs_settings = get_option( 'rnfs_settings', array() );

if ( ! empty( $rnfs_settings['delete_data_on_uninstall'] ) ) {
	global $wpdb;

	// カスタムテーブル削除
	$rnfs_table = $wpdb->prefix . 'rnfs_entries';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin uninstall removes its own custom table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $rnfs_table ) );

	// カスタム投稿タイプ rn_form の全投稿を削除
	$rnfs_posts = get_posts( array(
		'post_type'      => 'rnfs_form',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	) );
	foreach ( $rnfs_posts as $rnfs_post_id ) {
		wp_delete_post( $rnfs_post_id, true );
	}

	// オプション削除
	delete_option( 'rnfs_settings' );
}
