<?php
/**
 * RoyalNet Form Studio データベース管理クラス
 *
 * 送信履歴テーブル ({prefix}rnfs_entries) の作成およびCRUD操作を担当する。
 *
 * @package RoyalNetFormStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RNFS_DB {

	/**
	 * オブジェクトキャッシュのグループ名
	 */
	const CACHE_GROUP = 'rnfs_entries';

	/**
	 * テーブル名を取得
	 *
	 * @return string
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'rnfs_entries';
	}

	/**
	 * エントリーキャッシュのバージョンキーを取得（更新時にインクリメント）
	 *
	 * @return string
	 */
	private static function get_cache_salt(): string {
		$salt = wp_cache_get( 'cache_salt', self::CACHE_GROUP );
		if ( false === $salt ) {
			$salt = (string) microtime( true );
			wp_cache_set( 'cache_salt', $salt, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}
		return (string) $salt;
	}

	/**
	 * エントリーキャッシュを無効化
	 *
	 * @return void
	 */
	private static function flush_cache(): void {
		wp_cache_set( 'cache_salt', (string) microtime( true ), self::CACHE_GROUP, HOUR_IN_SECONDS );
	}

	/**
	 * カスタムテーブルを作成（dbDelta使用）
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			form_id BIGINT UNSIGNED NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'unread',
			fields_json LONGTEXT NOT NULL,
			meta_json TEXT NULL,
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_form_status (form_id, status),
			KEY idx_created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * 送信エントリーを新規登録
	 *
	 * @param array $data 登録データ（form_id, status, fields, meta, ip_address, user_agent）
	 * @return int|false 成功時は挿入ID、失敗時はfalse
	 */
	public static function insert_entry( array $data ) {
		global $wpdb;

		$table_name = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert for form entries.
		$inserted = $wpdb->insert(
			$table_name,
			array(
				'form_id'     => absint( $data['form_id'] ?? 0 ),
				'status'      => sanitize_key( $data['status'] ?? 'unread' ),
				'fields_json' => wp_json_encode( $data['fields'] ?? array(), JSON_UNESCAPED_UNICODE ),
				'meta_json'   => wp_json_encode( $data['meta'] ?? array(), JSON_UNESCAPED_UNICODE ),
				'ip_address'  => substr( sanitize_text_field( $data['ip_address'] ?? '' ), 0, 45 ),
				'user_agent'  => substr( sanitize_text_field( $data['user_agent'] ?? '' ), 0, 255 ),
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return false;
		}

		$entry_id = (int) $wpdb->insert_id;

		self::flush_cache();

		return $entry_id;
	}

	/**
	 * エントリーを1件取得
	 *
	 * @param int $entry_id エントリーID
	 * @return array|null
	 */
	public static function get_entry( int $entry_id ): ?array {
		global $wpdb;

		$cache_key = 'entry_' . $entry_id . '_' . self::get_cache_salt();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : null;
		}

		$table_name = self::get_table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table lookup cached via wp_cache.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table_name, $entry_id ),
			ARRAY_A
		);

		if ( ! $row ) {
			wp_cache_set( $cache_key, 'not_found', self::CACHE_GROUP, MINUTE_IN_SECONDS * 5 );
			return null;
		}

		$row['fields'] = json_decode( $row['fields_json'], true ) ?: array();
		$row['meta']   = json_decode( $row['meta_json'] ?? '', true ) ?: array();

		wp_cache_set( $cache_key, $row, self::CACHE_GROUP, MINUTE_IN_SECONDS * 5 );
		return $row;
	}

	/**
	 * エントリー一覧を検索・取得
	 *
	 * @param array $args フィルタ条件（form_id, status, search, page, per_page）
	 * @return array{items: array, total: int}
	 */
	public static function get_entries( array $args = array() ): array {
		global $wpdb;

		$table_name = self::get_table_name();
		$form_id    = absint( $args['form_id'] ?? 0 );
		$status_raw = sanitize_key( $args['status'] ?? '' );
		$status     = in_array( $status_raw, array( 'unread', 'read', 'spam', 'trash' ), true ) ? $status_raw : '';
		$search     = sanitize_text_field( $args['search'] ?? '' );
		$search_pat = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		$page       = max( 1, absint( $args['page'] ?? 1 ) );
		$per_page   = max( 1, min( 200, absint( $args['per_page'] ?? 20 ) ) );
		$offset     = ( $page - 1 ) * $per_page;

		$cache_key = 'list_' . md5( wp_json_encode( array( $form_id, $status, $search, $page, $per_page ) ) ) . '_' . self::get_cache_salt();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		// 件数取得
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table paginated count cached via wp_cache.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( 0 = %d OR form_id = %d ) AND ( ( '' = %s AND status != 'trash' ) OR ( '' != %s AND status = %s ) ) AND ( '' = %s OR fields_json LIKE %s )",
				$table_name,
				$form_id,
				$form_id,
				$status,
				$status,
				$status,
				$search,
				$search_pat
			)
		);

		// データ取得
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table paginated query cached via wp_cache.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( 0 = %d OR form_id = %d ) AND ( ( '' = %s AND status != 'trash' ) OR ( '' != %s AND status = %s ) ) AND ( '' = %s OR fields_json LIKE %s ) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
				$table_name,
				$form_id,
				$form_id,
				$status,
				$status,
				$status,
				$search,
				$search_pat,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$row['fields'] = json_decode( $row['fields_json'], true ) ?: array();
			$row['meta']   = json_decode( $row['meta_json'] ?? '', true ) ?: array();
		}

		$result = array(
			'items' => $rows ?: array(),
			'total' => $total,
		);

		wp_cache_set( $cache_key, $result, self::CACHE_GROUP, MINUTE_IN_SECONDS * 5 );
		return $result;
	}

	/**
	 * フォーム別の受信件数を取得
	 *
	 * @param int    $form_id フォームID
	 * @param string $status  空文字の場合は trash 以外の全件
	 * @return int
	 */
	public static function count_entries( int $form_id, string $status = '' ): int {
		global $wpdb;

		$cache_key = 'count_' . $form_id . '_' . sanitize_key( $status ) . '_' . self::get_cache_salt();
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$table_name = self::get_table_name();

		if ( '' !== $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table count cached via wp_cache.
			$count = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d AND status = %s', $table_name, $form_id, $status )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table count cached via wp_cache.
			$count = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND status != 'trash'", $table_name, $form_id )
			);
		}

		wp_cache_set( $cache_key, $count, self::CACHE_GROUP, MINUTE_IN_SECONDS * 5 );
		return $count;
	}

	/**
	 * エントリーのステータスを更新
	 *
	 * @param int    $entry_id エントリーID
	 * @param string $status   新しいステータス (unread|read|spam|trash)
	 * @return bool
	 */
	public static function update_status( int $entry_id, string $status ): bool {
		global $wpdb;

		if ( ! in_array( $status, array( 'unread', 'read', 'spam', 'trash' ), true ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update followed by cache flush.
		$updated = $wpdb->update(
			self::get_table_name(),
			array( 'status' => $status ),
			array( 'id' => $entry_id ),
			array( '%s' ),
			array( '%d' )
		);

		self::flush_cache();
		return false !== $updated;
	}

	/**
	 * エントリーを物理削除
	 *
	 * @param int $entry_id エントリーID
	 * @return bool
	 */
	public static function delete_entry( int $entry_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table delete followed by cache flush.
		$deleted = $wpdb->delete(
			self::get_table_name(),
			array( 'id' => $entry_id ),
			array( '%d' )
		);

		self::flush_cache();
		return false !== $deleted;
	}
}
