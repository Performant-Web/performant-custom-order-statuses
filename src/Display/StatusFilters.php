<?php
/**
 * The count text of the filter link for a custom status on the classic orders list (SPEC §8 F2, §9 component 6).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Display;

/**
 * Builds the label_count that register_post_status() takes. The label is the owner's, so the array is built
 * here in the shape _n_noop() returns for WooCommerce's own statuses.
 */
final class StatusFilters {

	/**
	 * The label_count for a status: the label, then the count in brackets, for every count.
	 *
	 * @param string $label The status label.
	 * @return array<int|string, string|null>
	 */
	public static function label_count( string $label ): array {
		// A label can contain '%', which sprintf() would read as a placeholder; the count is the only one.
		$count = esc_html( str_replace( '%', '%%', $label ) ) . ' <span class="count">(%s)</span>';

		return array(
			0          => $count,
			1          => $count,
			'singular' => $count,
			'plural'   => $count,
			'context'  => null,
			'domain'   => null,
		);
	}
}
