<?php
/**
 * Per-site storage for the WP-Cron preload queue.
 *
 * @package FastLayer
 */

namespace FastLayer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the bounded URL list separately from the job's progress metadata.
 */
class Preload_Queue {
	const VERSION_OPTION = 'fastlayer_queue_db_version';
	const DB_VERSION     = 1;

	/**
	 * Creates or upgrades the current site's table and migrates legacy URLs.
	 *
	 * @return bool Whether the queue is ready.
	 */
	public static function upgrade() {
		global $wpdb;

		$state = get_option( Page_Cache::PRELOAD_STATE_OPTION, array() );
		if ( self::DB_VERSION === (int) get_option( self::VERSION_OPTION ) && ( ! is_array( $state ) || ! array_key_exists( 'queue', $state ) ) ) {
			return true;
		}

		// Admin and cron can both encounter the legacy option in the same instant.
		// Serialize migration so a late caller cannot restore URLs already processed.
		$lock = 'fastlayer_queue_' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Advisory locks belong to the live connection.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 0 ) ) ) {
			return false;
		}
		try {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( self::VERSION_OPTION, 'options' );
			wp_cache_delete( Page_Cache::PRELOAD_STATE_OPTION, 'options' );
			return self::upgrade_locked();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release the advisory lock on this connection.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * Prepares the schema and migrates pending URLs under the upgrade lock.
	 *
	 * @return bool Whether the queue is ready.
	 */
	private static function upgrade_locked() {
		global $wpdb;

		if ( self::DB_VERSION !== (int) get_option( self::VERSION_OPTION ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$table = $wpdb->prefix . 'fastlayer_cache_queue';
			$sql   = self::prepare(
				'CREATE TABLE %i (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					url text NOT NULL,
					url_hash char(32) NOT NULL,
					status varchar(7) NOT NULL,
					modified bigint unsigned NOT NULL DEFAULT 0,
					last_accessed bigint unsigned NOT NULL DEFAULT 0,
					PRIMARY KEY  (id),
					UNIQUE KEY url_hash (url_hash),
					KEY status_id (status,id)
				)'
			);
			dbDelta( $sql . ' ENGINE=InnoDB ' . $wpdb->get_charset_collate() );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema checks must read the database.
			if ( $wpdb->last_error || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return false;
			}
			update_option( self::VERSION_OPTION, self::DB_VERSION, false );
		}

		$state = get_option( Page_Cache::PRELOAD_STATE_OPTION, array() );
		if ( ! is_array( $state ) || ! array_key_exists( 'queue', $state ) ) {
			return true;
		}

		$urls = array();
		foreach ( (array) $state['queue'] as $url ) {
			if ( is_string( $url ) && '' !== $url ) {
				$urls[ $url ] = $url;
			}
		}
		$urls = array_slice( array_values( $urls ), 0, Page_Cache::PRELOAD_MAX_URLS );
		if ( ! self::replace_pending( $urls ) ) {
			return false;
		}
		if ( ! empty( $state['queue_built'] ) && in_array( $state['status'] ?? '', array( 'queued', 'running' ), true ) ) {
			$state['total'] = (int) ( $state['processed'] ?? 0 ) + count( $urls );
		}
		unset( $state['queue'] );
		return update_option( Page_Cache::PRELOAD_STATE_OPTION, $state, false ) || get_option( Page_Cache::PRELOAD_STATE_OPTION ) === $state;
	}

	/**
	 * Gets pending URLs in queue order.
	 *
	 * @param int $limit Maximum number of results.
	 * @return array|null URLs, or null on a database error.
	 */
	public static function pending( $limit = Page_Cache::PRELOAD_MAX_URLS ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB -- Live queue state, with SQL prepared in self::prepare().
		$urls = $wpdb->get_col( self::prepare( 'SELECT url FROM %i WHERE status = %s ORDER BY id LIMIT %d', 'pending', $limit ) );
		return $wpdb->last_error ? null : $urls;
	}

	/**
	 * Gets URL statuses for the warmup screen.
	 *
	 * @return array Statuses keyed by URL.
	 */
	public static function statuses() {
		global $wpdb;
		if ( ! self::upgrade() ) {
			return array();
		}
		// phpcs:ignore WordPress.DB -- Live queue state, with SQL prepared in self::prepare().
		$rows = $wpdb->get_results( self::prepare( 'SELECT url, status FROM %i ORDER BY id' ), ARRAY_A );
		return array_column( $rows, 'status', 'url' );
	}

	/**
	 * Replaces pending URLs atomically in the supplied order.
	 *
	 * @param string[] $urls Pending URLs.
	 * @param bool     $reset Whether to clear completed rows for a new job.
	 * @return bool Whether the change committed.
	 */
	public static function replace_pending( $urls, $reset = false ) {
		global $wpdb;
		// phpcs:disable WordPress.DB -- Transaction and live queue writes, with SQL prepared in self::prepare().
		if ( false === $wpdb->query( $wpdb->prepare( 'START TRANSACTION /* %d */', 0 ) ) ) {
			return false;
		}
		$deleted = $reset
			? $wpdb->query( self::prepare( 'DELETE FROM %i' ) )
			: $wpdb->query( self::prepare( 'DELETE FROM %i WHERE status = %s', 'pending' ) );
		if ( false === $deleted ) {
			$wpdb->query( $wpdb->prepare( 'ROLLBACK /* %d */', 0 ) );
			// A site migration can lose the table but keep the version; clearing it lets upgrade() rebuild the table.
			delete_option( self::VERSION_OPTION );
			return false;
		}
		$modified = time();
		foreach ( array_chunk( $urls, 100 ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $url ) {
				array_push( $values, $url, md5( $url ), 'pending', $modified );
			}
			$rows = implode( ', ', array_fill( 0, count( $chunk ), '(%s, %s, %s, %d)' ) );
			if ( false === $wpdb->query( self::prepare( 'REPLACE INTO %i (url, url_hash, status, modified) VALUES ' . $rows, ...$values ) ) ) {
				$wpdb->query( $wpdb->prepare( 'ROLLBACK /* %d */', 0 ) );
				return false;
			}
		}
		if ( false === $wpdb->query( $wpdb->prepare( 'COMMIT /* %d */', 0 ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ROLLBACK /* %d */', 0 ) );
			return false;
		}
		// phpcs:enable WordPress.DB
		return true;
	}

	/**
	 * Records the result of a warming attempt.
	 *
	 * @param string $url URL that was attempted.
	 * @param bool   $success Whether warming succeeded.
	 * @return bool Whether the pending row was updated.
	 */
	public static function finish( $url, $success ) {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB -- Live queue update, with SQL prepared in self::prepare().
		return 1 === $wpdb->query( self::prepare( 'UPDATE %i SET status = %s, modified = %d, last_accessed = %d WHERE url_hash = %s AND status = %s', $success ? 'done' : 'failed', $now, $now, md5( $url ), 'pending' ) );
	}

	/**
	 * Removes the current site's queue and schema version on uninstall.
	 */
	public static function drop() {
		global $wpdb;
		// phpcs:ignore WordPress.DB -- Uninstall removes the plugin-owned table using a prepared identifier.
		$wpdb->query( self::prepare( 'DROP TABLE IF EXISTS %i' ) );
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Prepares SQL with the current site's queue table as its first identifier.
	 *
	 * @param string $sql  SQL template.
	 * @param mixed  ...$args Values for remaining placeholders.
	 * @return string Prepared SQL.
	 */
	private static function prepare( $sql, ...$args ) {
		global $wpdb;
		$table = $wpdb->prefix . 'fastlayer_cache_queue';
		if ( $wpdb->has_cap( 'identifier_placeholders' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Templates are supplied by this class only.
			return $wpdb->prepare( $sql, $table, ...$args );
		}

		// WordPress 6.0 and 6.1 do not implement %i. Quote the core-controlled prefix.
		$sql = str_replace( '%i', '`' . str_replace( '`', '``', esc_sql( $table ) ) . '`', $sql );
		// Identifier-only statements still need a placeholder on these versions.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Templates are supplied by this class only.
		return $wpdb->prepare( $sql . ' /* %d */', ...array_merge( $args, array( 0 ) ) );
	}
}
