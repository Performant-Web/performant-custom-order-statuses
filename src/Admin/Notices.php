<?php
/**
 * The warnings on WooCommerce → Order Statuses for a key clash and a status with no name (SPEC §9, §11).
 *
 * @package Performant\OrderStatuses
 */

namespace Performant\OrderStatuses\Admin;

use Performant\OrderStatuses\Status\Repository;

/**
 * Shows the problems on our screen only. There is no admin_notices hook: a warning on another page
 * would name a problem the owner can only fix here.
 */
final class Notices {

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
	 * The problems with the stored statuses, one entry each.
	 *
	 * A clash is a stored key whose WooCommerce label is not ours: another plugin added the key first or
	 * changed it later, and Registrar never overwrites. A no_label is a stored status with an empty name.
	 *
	 * @return array<int, array{type: string, key: string, shown_as: string}>
	 */
	public function problems(): array {
		$names    = wc_get_order_statuses();
		$problems = array();

		foreach ( $this->repository->all() as $key => $status ) {
			$key   = (string) $key;
			$label = (string) ( $status['label'] ?? '' );

			if ( '' === trim( $label ) ) {
				$problems[] = array(
					'type'     => 'no_label',
					'key'      => $key,
					'shown_as' => '',
				);
				continue;
			}

			if ( isset( $names[ $key ] ) && (string) $names[ $key ] !== $label ) {
				$problems[] = array(
					'type'     => 'clash',
					'key'      => $key,
					'shown_as' => (string) $names[ $key ],
				);
			}
		}

		return $problems;
	}

	/**
	 * Print one warning per problem. Prints nothing when there are none.
	 */
	public function render(): void {
		foreach ( $this->problems() as $problem ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- message() escapes every value it builds.
			echo '<div class="notice notice-warning"><p>' . $this->message( $problem ) . '</p></div>';
		}
	}

	/**
	 * The text of one problem, with its values escaped.
	 *
	 * @param array{type: string, key: string, shown_as: string} $problem The problem.
	 */
	private function message( array $problem ): string {
		$code = '<code>' . esc_html( $problem['key'] ) . '</code>';

		if ( 'clash' === $problem['type'] ) {
			return sprintf(
				/* translators: 1: the status key, 2: the label WooCommerce shows for it. */
				esc_html__( 'Another plugin also uses the key %1$s, and WooCommerce shows it as “%2$s”. Orders with this key can\'t be told apart. Deactivate the other plugin\'s status, or add a new status here and move the orders to it.', 'performant-order-statuses' ),
				$code,
				esc_html( $problem['shown_as'] )
			);
		}

		$edit = add_query_arg(
			array(
				'page'   => StatusScreen::PAGE,
				'action' => 'edit',
				'key'    => $problem['key'],
			),
			admin_url( 'admin.php' )
		);

		return sprintf(
			/* translators: 1: the status key, 2: the URL of the edit form. */
			esc_html__( 'The status %1$s has no name. %2$s', 'performant-order-statuses' ),
			$code,
			'<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit it to add one.', 'performant-order-statuses' ) . '</a>'
		);
	}
}
