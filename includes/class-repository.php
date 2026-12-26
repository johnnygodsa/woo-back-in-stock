<?php
namespace WooBackInStock;

defined( 'ABSPATH' ) || exit;

// The plugin owns this table; rows change too often for object caching to help.
// Array arguments to prepare() are counted wrongly by the placeholder sniff.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

class Repository {
	public const STATUSES = array( 'pending', 'active', 'sending', 'notified', 'unsubscribed' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wbis_subscriptions';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				product_id bigint(20) unsigned NOT NULL,
				variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
				email varchar(150) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				notified_at datetime DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY target_email (product_id,variation_id,email),
				KEY queue (product_id,variation_id,status,id),
				KEY email (email)
			) {$charset};"
		);
		update_option( 'wbis_db_version', WBIS_VERSION );
	}

	public function find( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
	}

	public function find_target( int $product_id, int $variation_id, string $email ): ?object {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND variation_id = %d AND email = %s',
				self::table(),
				$product_id,
				$variation_id,
				$email
			)
		);
	}

	/** Returns 0 when the unique key already holds this target and email. */
	public function insert( int $product_id, int $variation_id, string $email, string $status ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (product_id, variation_id, email, status, created_at, updated_at) VALUES (%d, %d, %s, %s, %s, %s)',
				self::table(),
				$product_id,
				$variation_id,
				$email,
				$status,
				$now,
				$now
			)
		);
		return $wpdb->rows_affected ? (int) $wpdb->insert_id : 0;
	}

	public function set_status( int $id, string $status ): void {
		global $wpdb;
		$fields = array(
			'status'     => $status,
			'updated_at' => current_time( 'mysql', true ),
		);
		if ( 'notified' === $status ) {
			$fields['notified_at'] = $fields['updated_at'];
		}
		$wpdb->update( self::table(), $fields, array( 'id' => $id ) );
	}

	/** Atomically takes an active row, so two workers can never email it twice. */
	public function claim( int $id ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->update(
			self::table(),
			array( 'status' => 'sending' ),
			array(
				'id'     => $id,
				'status' => 'active',
			)
		);
	}

	/** @return object[] */
	public function active_batch( int $product_id, int $variation_id, int $after_id, int $limit ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE product_id = %d AND variation_id = %d AND status = 'active' AND id > %d ORDER BY id LIMIT %d",
				self::table(),
				$product_id,
				$variation_id,
				$after_id,
				$limit
			)
		);
	}

	/** @return int[] Variation IDs (0 for the product itself) that have people waiting. */
	public function waiting_variations( int $product_id ): array {
		global $wpdb;
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare( "SELECT DISTINCT variation_id FROM %i WHERE product_id = %d AND status = 'active'", self::table(), $product_id )
			)
		);
	}

	/**
	 * @param array $filters Optional status, product_id and search keys.
	 * @return object[]
	 */
	public function search( array $filters, int $limit, int $offset = 0 ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR product_id = %d ) AND email LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d",
				array_merge( $this->filter_args( $filters ), array( $limit, $offset ) )
			)
		);
	}

	public function count( array $filters ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR product_id = %d ) AND email LIKE %s",
				$this->filter_args( $filters )
			)
		);
	}

	private function filter_args( array $filters ): array {
		global $wpdb;
		$status     = (string) ( $filters['status'] ?? '' );
		$product_id = (int) ( $filters['product_id'] ?? 0 );
		$like       = '%' . $wpdb->esc_like( (string) ( $filters['search'] ?? '' ) ) . '%';
		return array( self::table(), $status, $status, $product_id, $product_id, $like );
	}

	/** @return int[] */
	public function product_ids(): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT product_id FROM %i', self::table() ) ) );
	}

	/** @return object[] */
	public function by_email( string $email, int $limit, int $offset = 0 ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id LIMIT %d OFFSET %d', self::table(), $email, $limit, $offset )
		);
	}

	/** @param int[] $ids */
	public function delete( array $ids ): int {
		global $wpdb;
		$deleted = 0;
		foreach ( $ids as $id ) {
			$deleted += (int) $wpdb->delete( self::table(), array( 'id' => (int) $id ) );
		}
		return $deleted;
	}
}
