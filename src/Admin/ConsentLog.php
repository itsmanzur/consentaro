<?php
/**
 * Optional, off-by-default consent decision log (GDPR "proof of consent").
 *
 * @package Consentaro
 */

declare(strict_types=1);

namespace Consentaro\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records/reads/prunes individual consent-decision rows. Every write is
 * gated on the consent_log_enabled setting here — the single place that
 * guarantee lives, regardless of who calls record().
 */
final class ConsentLog {

	/**
	 * Daily prune cron hook name.
	 */
	public const CRON_HOOK = 'consentaro_prune_consent_log';

	/**
	 * Option holding the date logging was last switched on.
	 */
	public const SINCE_OPTION = 'consentaro_consent_log_since';

	/**
	 * Hard cap on rows returned by an export, to keep it a bounded request.
	 */
	private const EXPORT_LIMIT = 5000;

	/**
	 * Hooks.
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'prune' ) );
		add_filter( 'consentaro_consent_log_query', array( $this, 'provideQuery' ), 10, 2 );
		add_filter( 'consentaro_consent_log_summary', array( $this, 'provideSummary' ), 10, 2 );
	}

	/**
	 * Thin filter wrapper around query(), kept separate so query() stays
	 * directly unit-testable. Used by add-ons such as Consentaro Pro.
	 *
	 * @param mixed                $default Incoming value (null).
	 * @param array<string, mixed> $args    Query args — see query().
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function provideQuery( $default, array $args = array() ): array {
		unset( $default );
		return $this->query( $args );
	}

	/**
	 * Thin filter wrapper around summary(). Used by add-ons such as Consentaro Pro.
	 *
	 * @param mixed                $default Incoming value (null).
	 * @param array<string, mixed> $args    Summary args — see summary().
	 * @return array<string, mixed>
	 */
	public function provideSummary( $default, array $args = array() ): array {
		unset( $default );
		return $this->summary( $args );
	}

	/**
	 * Table name helper.
	 */
	private function tableName(): string {
		global $wpdb;
		return $wpdb->prefix . 'consentaro_consent_log';
	}

	/**
	 * Whether logging is turned on in settings.
	 */
	private function isEnabled(): bool {
		$settings = get_option( 'consentaro_settings', array() );
		return is_array( $settings ) && ! empty( $settings['consent_log_enabled'] );
	}

	/**
	 * Insert one decision row — no-ops unless consent_log_enabled is true.
	 *
	 * @param string               $rid        Non-identifying per-browser token.
	 * @param string               $action     'accept-all' | 'deny-all' | 'customize'.
	 * @param array<string, mixed> $categories Granted consent state at this moment.
	 * @param array<string, mixed> $meta       Optional extras: 'policy_version' (string), 'region' (country code, never an IP).
	 */
	public function record( string $rid, string $action, array $categories, array $meta = array() ): void {
		if ( ! $this->isEnabled() ) {
			return;
		}

		global $wpdb;

		$policy_version = isset( $meta['policy_version'] ) && is_scalar( $meta['policy_version'] )
			? substr( sanitize_key( (string) $meta['policy_version'] ), 0, 32 )
			: '';
		$region         = isset( $meta['region'] ) && is_scalar( $meta['region'] )
			? substr( strtoupper( preg_replace( '/[^A-Za-z0-9-]/', '', (string) $meta['region'] ) ), 0, 8 )
			: '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$this->tableName(),
			array(
				'rid'            => sanitize_text_field( $rid ),
				'action'         => sanitize_key( $action ),
				'categories'     => (string) wp_json_encode( $categories ),
				'policy_version' => $policy_version,
				'region'         => $region,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Whether logging is on. Lets callers skip building extra row data
	 * (such as a geo lookup) when record() would discard it anyway.
	 */
	public function isLoggingEnabled(): bool {
		return $this->isEnabled();
	}

	/**
	 * Delete rows older than the configured retention window. Runs daily
	 * via the CRON_HOOK cron event.
	 */
	public function prune(): void {
		$settings = get_option( 'consentaro_settings', array() );
		$months   = is_array( $settings ) && isset( $settings['consent_expiry_months'] )
			? (int) $settings['consent_expiry_months']
			: 12;
		$months   = max( 1, min( 24, $months ) );

		/**
		 * Filters how many months of Consent Log rows are kept before the daily
		 * prune deletes them. Default: the "consent expiry" setting (1-24).
		 * Add-ons (Consentaro Pro) may keep proof of consent longer, up to 120.
		 *
		 * @param int $months Retention in months.
		 */
		$months = max( 1, min( 120, (int) apply_filters( 'consentaro_consent_log_retention_months', $months ) ) );

		global $wpdb;
		$cutoff = current_datetime()->modify( "-{$months} months" )->format( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$this->tableName()} WHERE created_at < %s", $cutoff ) );
	}

	/**
	 * Paginated, filterable read of the log — backs the
	 * `consentaro_consent_log_query` filter that add-ons use to show the log.
	 *
	 * Supported $args: page (int, default 1), per_page (int, default 20, max
	 * 100), action ('accept-all'|'deny-all'|'customize'), date_from/date_to
	 * ('Y-m-d', inclusive), rid_search (partial rid match), orderby
	 * ('created_at'|'action'|'rid', default created_at), order ('ASC'|'DESC',
	 * default DESC).
	 *
	 * Deliberately does NOT check the consent_log_enabled setting (unlike
	 * record()): this only reads rows that were already collected, and they
	 * should stay visible even after logging has been switched off. Returns
	 * an empty result (never an error) if the table doesn't exist.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function query( array $args = array() ): array {
		$empty = array(
			'items' => array(),
			'total' => 0,
		);

		if ( ! $this->tableExists() ) {
			return $empty;
		}

		global $wpdb;

		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();

		$action = isset( $args['action'] ) ? sanitize_key( (string) $args['action'] ) : '';
		if ( in_array( $action, array( 'accept-all', 'deny-all', 'customize' ), true ) ) {
			$where[]  = 'action = %s';
			$params[] = $action;
		}

		$date_from = $this->validDate( $args['date_from'] ?? null );
		if ( null !== $date_from ) {
			$where[]  = 'created_at >= %s';
			$params[] = $date_from . ' 00:00:00';
		}

		$date_to = $this->validDate( $args['date_to'] ?? null );
		if ( null !== $date_to ) {
			$where[]  = 'created_at <= %s';
			$params[] = $date_to . ' 23:59:59';
		}

		$rid_search = isset( $args['rid_search'] ) ? trim( sanitize_text_field( (string) $args['rid_search'] ) ) : '';
		if ( '' !== $rid_search ) {
			$where[]  = 'rid LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $rid_search ) . '%';
		}

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'created_at';
		if ( ! in_array( $orderby, array( 'created_at', 'action', 'rid' ), true ) ) {
			$orderby = 'created_at';
		}
		$order = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );
		$table     = $this->tableName();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( empty( $params ) ? $total_sql : $wpdb->prepare( $total_sql, $params ) );

		// $orderby/$order are whitelisted above, so interpolating them is safe.
		$rows_sql = "SELECT rid, action, categories, policy_version, region, created_at FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results(
			$wpdb->prepare( $rows_sql, array_merge( $params, array( $per_page, $offset ) ) ),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Decision counts by action for an inclusive Y-m-d window (site time).
	 * Zeros when logging is off or the table is missing.
	 *
	 * @param string $from First day, 'Y-m-d'.
	 * @param string $to   Last day, 'Y-m-d'.
	 * @return array{accepted: int, denied: int, customized: int}
	 */
	public function countByAction( string $from, string $to ): array {
		$out = array(
			'accepted'   => 0,
			'denied'     => 0,
			'customized' => 0,
		);

		$from = $this->validDate( $from );
		$to   = $this->validDate( $to );
		if ( null === $from || null === $to || ! $this->isEnabled() || ! $this->tableExists() ) {
			return $out;
		}

		global $wpdb;
		$table = $this->tableName();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action, COUNT(*) AS n FROM {$table} WHERE created_at >= %s AND created_at <= %s GROUP BY action",
				$from . ' 00:00:00',
				$to . ' 23:59:59'
			),
			ARRAY_A
		);
		// phpcs:enable

		$map = array(
			'accept-all' => 'accepted',
			'deny-all'   => 'denied',
			'customize'  => 'customized',
		);
		foreach ( (array) $rows as $row ) {
			$action = (string) ( $row['action'] ?? '' );
			if ( isset( $map[ $action ] ) ) {
				$out[ $map[ $action ] ] = (int) ( $row['n'] ?? 0 );
			}
		}

		return $out;
	}

	/**
	 * Aggregated counts for a date window, for reports. Reads rows that are
	 * already collected, so it works after logging was switched off.
	 *
	 * @param array<string, mixed> $args 'date_from' / 'date_to' ('Y-m-d', inclusive; default: last 30 days, at most 366 days).
	 * @return array{
	 *     date_from: string, date_to: string, total: int,
	 *     by_action: array<string, int>,
	 *     by_day: array<string, array<string, int>>,
	 *     by_region: array<string, array<string, int>>,
	 *     by_version: array<string, array<string, int>>,
	 *     granted: array<string, int>, granted_of: int
	 * }
	 */
	public function summary( array $args = array() ): array {
		$to   = $this->validDate( $args['date_to'] ?? null ) ?? gmdate( 'Y-m-d', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$from = $this->validDate( $args['date_from'] ?? null ) ?? gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		if ( $from > $to ) {
			$from = $to;
		}
		// Keep the window sane.
		$earliest = gmdate( 'Y-m-d', strtotime( $to . ' -365 days' ) );
		if ( $from < $earliest ) {
			$from = $earliest;
		}

		$out = array(
			'date_from'  => $from,
			'date_to'    => $to,
			'total'      => 0,
			'by_action'  => array(
				'accept-all' => 0,
				'deny-all'   => 0,
				'customize'  => 0,
			),
			'by_day'     => array(),
			'by_region'  => array(),
			'by_version' => array(),
			'granted'    => array(
				'analytics_storage'       => 0,
				'ad_storage'              => 0,
				'personalization_storage' => 0,
			),
			'granted_of' => 0,
		);

		if ( ! $this->tableExists() ) {
			return $out;
		}

		global $wpdb;
		$table = $this->tableName();
		$lo    = $from . ' 00:00:00';
		$hi    = $to . ' 23:59:59';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS d, region, policy_version AS v, action, COUNT(*) AS n FROM {$table} WHERE created_at >= %s AND created_at <= %s GROUP BY d, region, v, action",
				$lo,
				$hi
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			$action = (string) ( $row['action'] ?? '' );
			if ( ! isset( $out['by_action'][ $action ] ) ) {
				continue;
			}
			$n      = (int) ( $row['n'] ?? 0 );
			$day    = (string) ( $row['d'] ?? '' );
			$region = '' === (string) ( $row['region'] ?? '' ) ? '-' : (string) $row['region'];
			$ver    = '' === (string) ( $row['v'] ?? '' ) ? '-' : (string) $row['v'];

			$out['total']                 += $n;
			$out['by_action'][ $action ]   += $n;
			foreach ( array(
				'by_day'     => $day,
				'by_region'  => $region,
				'by_version' => $ver,
			) as $bucket => $key ) {
				if ( ! isset( $out[ $bucket ][ $key ] ) ) {
					$out[ $bucket ][ $key ] = array(
						'accept-all' => 0,
						'deny-all'   => 0,
						'customize'  => 0,
					);
				}
				$out[ $bucket ][ $key ][ $action ] += $n;
			}
		}
		ksort( $out['by_day'] );

		// Which categories people granted: read at most 20,000 newest rows of the window.
		$cats = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT categories FROM {$table} WHERE created_at >= %s AND created_at <= %s ORDER BY id DESC LIMIT 20000",
				$lo,
				$hi
			)
		);
		// phpcs:enable

		foreach ( (array) $cats as $json ) {
			$decoded = json_decode( (string) $json, true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			++$out['granted_of'];
			foreach ( array_keys( $out['granted'] ) as $type ) {
				if ( isset( $decoded[ $type ] ) && 'granted' === $decoded[ $type ] ) {
					++$out['granted'][ $type ];
				}
			}
		}

		return $out;
	}
	/**
	 * Date logging was last turned on ('Y-m-d'), or null if unknown.
	 */
	public function enabledSince(): ?string {
		$value = get_option( self::SINCE_OPTION, '' );
		return is_string( $value ) && '' !== $value ? $value : null;
	}

	/**
	 * Whether the log table exists (it is created on activation/load, but a
	 * hand-dropped table must not turn a read into a fatal error).
	 */
	private function tableExists(): bool {
		global $wpdb;
		$table = $this->tableName();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Returns a 'Y-m-d' string only if it is a real calendar date.
	 *
	 * @param mixed $value Candidate value.
	 */
	private function validDate( $value ): ?string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}
		$parsed = \DateTime::createFromFormat( 'Y-m-d', $value );
		return ( false !== $parsed && $parsed->format( 'Y-m-d' ) === $value ) ? $value : null;
	}

	/**
	 * CSV export of the most recent rows (capped).
	 */
	public function exportCsv(): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rid, action, categories, created_at FROM {$this->tableName()} ORDER BY created_at DESC LIMIT %d",
				self::EXPORT_LIMIT
			),
			ARRAY_A
		);

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In memory, not a file.
		if ( false === $handle ) {
			return '';
		}

		fputcsv( $handle, array( 'rid', 'action', 'categories', 'created_at' ) );
		foreach ( (array) $rows as $row ) {
			fputcsv(
				$handle,
				array(
					$row['rid'] ?? '',
					$row['action'] ?? '',
					$row['categories'] ?? '',
					$row['created_at'] ?? '',
				)
			);
		}

		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return false !== $csv ? $csv : '';
	}
}
