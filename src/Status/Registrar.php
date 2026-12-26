<?php
/**
 * Registers the stored statuses with WooCommerce the way it registers its own (SPEC §9).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Status;

/**
 * Adds statuses to wc_get_order_statuses() and, for classic storage, as post statuses. It never
 * touches the paid, pending, stock or report lists (SPEC §6 Must never 7): a status WooCommerce
 * doesn't list there is simply treated as neutral.
 *
 * WooCommerce registers its post statuses on init in every request; ours join them there. The
 * list is an autoloaded option, so reading it costs no query (SPEC §10, Must never 10).
 */
final class Registrar {

	/**
	 * The status list.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Constructor.
	 *
	 * @param Repository|null $repository The status list; a new one when omitted.
	 */
	public function __construct( ?Repository $repository = null ) {
		$this->repository = $repository ?? new Repository();
	}

	/**
	 * Hook into WooCommerce. Call only when WooCommerce is active.
	 */
	public function register(): void {
		add_filter( 'wc_order_statuses', array( $this, 'add_to_status_list' ) );
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( $this, 'add_post_statuses' ) );
	}

	/**
	 * Append each stored status after WooCommerce's own; never change or remove an existing entry.
	 *
	 * @param mixed $statuses Key => label.
	 * @return mixed
	 */
	public function add_to_status_list( $statuses ) {
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}

		foreach ( $this->labels() as $key => $label ) {
			if ( ! isset( $statuses[ $key ] ) ) {
				$statuses[ $key ] = $label;
			}
		}

		return $statuses;
	}

	/**
	 * Add each stored status to WooCommerce's post status list, with the arguments it gives its own.
	 *
	 * @param mixed $post_statuses Key => register_post_status() arguments.
	 * @return mixed
	 */
	public function add_post_statuses( $post_statuses ) {
		if ( ! is_array( $post_statuses ) ) {
			return $post_statuses;
		}

		foreach ( $this->labels() as $key => $label ) {
			if ( ! isset( $post_statuses[ $key ] ) ) {
				$post_statuses[ $key ] = self::post_status_args( $label );
			}
		}

		return $post_statuses;
	}

	/**
	 * The stored statuses that have a label, key => label, in stored order.
	 *
	 * @return array<string, string>
	 */
	private function labels(): array {
		$labels = array();
		foreach ( $this->repository->all() as $key => $status ) {
			if ( is_string( $status['label'] ?? null ) && '' !== $status['label'] ) {
				$labels[ $key ] = $status['label'];
			}
		}

		return $labels;
	}

	/**
	 * The register_post_status() arguments WooCommerce uses for its own statuses. The label_count
	 * is the array _n_noop() returns, built by hand because the label is the owner's, not a literal.
	 *
	 * @param string $label The status label.
	 * @return array<string, mixed>
	 */
	private static function post_status_args( string $label ): array {
		$count = esc_html( str_replace( '%', '%%', $label ) ) . ' <span class="count">(%s)</span>';

		return array(
			'label'                     => $label,
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			'label_count'               => array(
				0          => $count,
				1          => $count,
				'singular' => $count,
				'plural'   => $count,
				'context'  => null,
				'domain'   => null,
			),
		);
	}
}
