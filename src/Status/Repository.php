<?php
/**
 * Reads and writes the list of custom order statuses, stored in one autoloaded option (SPEC §9).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Status;

/**
 * Callers validate input (Status\Validator, Status\KeyMaker) before writing. Reads drop malformed
 * entries but never rewrite the option: a read path makes no writes.
 *
 * The option is autoloaded: it is a short list, read wherever WooCommerce lists order statuses
 * (every request registers them), so reading it must cost no query. It is created on activation
 * because a missing option costs a query on every read.
 */
final class Repository {

	private const OPTION         = 'perfstatus_statuses';
	private const VERSION_OPTION = 'perfstatus_db_version';
	private const KEY_PREFIX     = 'wc-';
	private const MAX_KEY_LENGTH = 20;
	private const SITE_BATCH     = 100;

	/**
	 * Every field an entry may hold, with its default.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = array(
		'key'     => '',
		'label'   => '',
		'colour'  => '',
		'email'   => false,
		'subject' => '',
		'heading' => '',
		'paid'    => false,
		'stock'   => false,
		'reports' => '',
	);

	/**
	 * The stored entries keyed by key, read once per request. Null until the first read.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $cache = null;

	/**
	 * Create the options on activation: on every site of a network activation, otherwise on this site.
	 *
	 * @param bool $network_wide Whether the plugin was network-activated.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::create_on_every_site();
			return;
		}
		self::create();
	}

	/**
	 * Create the options on a site that a network-active plugin has just been given (wp_initialize_site).
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function create_for_new_site( \WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::create();
		restore_current_blog();
	}

	/**
	 * Add the options when they are missing: the empty, autoloaded list, and the version (not
	 * autoloaded, nothing reads it on a request). Never changes a stored value.
	 */
	public static function create(): void {
		add_option( self::OPTION, array(), '', true );
		add_option( self::VERSION_OPTION, PERFSTATUS_VERSION, '', false );
	}

	/**
	 * Walk every site in ID order, a batch at a time, so a large network never loads all sites at once.
	 */
	private static function create_on_every_site(): void {
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITE_BATCH,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);

			$more = count( $ids ) === self::SITE_BATCH;
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::create();
				restore_current_blog();
			}
			$offset += self::SITE_BATCH;
		} while ( $more );
	}

	/**
	 * Forget the per-request copy so the next read goes to the database.
	 */
	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Every status keyed by key, in stored order, after the perfstatus_statuses filter.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		if ( null === self::$cache ) {
			self::$cache = $this->read();
		}

		/**
		 * Filters the list of custom statuses before it is used.
		 *
		 * @param array<string, array<string, mixed>> $statuses Statuses keyed by key.
		 */
		return $this->as_list( apply_filters( 'perfstatus_statuses', self::$cache ), self::$cache );
	}

	/**
	 * A filter callback may return anything: keep its result only when it is an array.
	 *
	 * @param mixed                               $value    What the filter returned.
	 * @param array<string, array<string, mixed>> $fallback The unfiltered statuses.
	 * @return array<string, array<string, mixed>>
	 */
	private function as_list( mixed $value, array $fallback ): array {
		return is_array( $value ) ? $value : $fallback;
	}

	/**
	 * One status by key, or null.
	 *
	 * @param string $key The status key.
	 * @return array<string, mixed>|null
	 */
	public function get( string $key ): ?array {
		return $this->all()[ $key ] ?? null;
	}

	/**
	 * The keys of every status, in stored order.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array_keys( $this->all() );
	}

	/**
	 * Append a status. Refuses a key that is already stored.
	 *
	 * @param array<string, mixed> $status The status, with a key.
	 * @return bool False when the key is taken or the write fails.
	 */
	public function add( array $status ): bool {
		$key = $status['key'] ?? '';
		$map = $this->stored();

		if ( ! is_string( $key ) || '' === $key || isset( $map[ $key ] ) ) {
			return false;
		}

		$map[ $key ] = $this->entry( $status );

		return $this->save( $map );
	}

	/**
	 * Change the fields of a stored status. A key in $fields is ignored: a key is never renamed.
	 *
	 * @param string               $key    The status key.
	 * @param array<string, mixed> $fields The fields to change.
	 * @return bool False when the status is missing or the write fails.
	 */
	public function update( string $key, array $fields ): bool {
		$map = $this->stored();

		if ( ! isset( $map[ $key ] ) ) {
			return false;
		}

		unset( $fields['key'] );
		$map[ $key ] = $this->entry( array_merge( $map[ $key ], $fields ) );

		return $this->save( $map );
	}

	/**
	 * Remove a status entry. Deciding whether orders still use it is the caller's job.
	 *
	 * @param string $key The status key.
	 * @return bool False when the status is missing or the write fails.
	 */
	public function delete( string $key ): bool {
		$map = $this->stored();

		if ( ! isset( $map[ $key ] ) ) {
			return false;
		}

		unset( $map[ $key ] );

		return $this->save( $map );
	}

	/**
	 * The valid stored entries, keyed by key. Reads the database only when this request has not yet.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function stored(): array {
		if ( null === self::$cache ) {
			self::$cache = $this->read();
		}

		return self::$cache;
	}

	/**
	 * Read the option and keep the valid entries. A missing or non-array option reads as empty.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function read(): array {
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$map = array();
		foreach ( $raw as $entry ) {
			if ( self::is_valid( $entry ) ) {
				$map[ $entry['key'] ] = $this->entry( $entry );
			}
		}

		return $map;
	}

	/**
	 * Write the list and refresh the per-request copy. Returns true when the stored value matches,
	 * which covers WordPress returning false for an unchanged value.
	 *
	 * @param array<string, array<string, mixed>> $map The entries keyed by key.
	 * @return bool
	 */
	private function save( array $map ): bool {
		$list = array_values( $map );
		$ok   = update_option( self::OPTION, $list, true );

		self::$cache = null;

		return $ok || get_option( self::OPTION ) === $list;
	}

	/**
	 * Keep only the known fields, with defaults for the ones missing.
	 *
	 * @param array<string, mixed> $fields The raw fields.
	 * @return array<string, mixed>
	 */
	private function entry( array $fields ): array {
		return array_merge( self::DEFAULTS, array_intersect_key( $fields, self::DEFAULTS ) );
	}

	/**
	 * A stored entry is usable when it has a string key with the prefix, at most MAX_KEY_LENGTH long.
	 *
	 * @param mixed $entry A stored value.
	 */
	private static function is_valid( $entry ): bool {
		if ( ! is_array( $entry ) || ! isset( $entry['key'] ) || ! is_string( $entry['key'] ) ) {
			return false;
		}

		$key = $entry['key'];

		return str_starts_with( $key, self::KEY_PREFIX ) && strlen( $key ) <= self::MAX_KEY_LENGTH;
	}
}
