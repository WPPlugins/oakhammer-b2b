<?php
/**
 * WP-CLI: wp ohb2b ...
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * B2B pricing commands. The Pro add-on adds `wp ohb2b quote`.
 */
class OHB2B_CLI {

	/**
	 * Show where a product's cost comes from.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Product or variation id.
	 *
	 * [--format=<format>]
	 * : table, json. Default table.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function cost( $args, $assoc ) {
		$c = ohb2b_get_cost( (int) $args[0] );
		WP_CLI\Utils\format_items(
			isset( $assoc['format'] ) ? $assoc['format'] : 'table',
			array(
				array(
					'id'     => (int) $args[0],
					'cost'   => null === $c['cost'] ? '' : $c['cost'],
					'source' => $c['source'],
				),
			),
			array( 'id', 'cost', 'source' )
		);
	}

	/**
	 * Show the price a customer would pay.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ohb2b price 123 --customer=dealer@example.com --qty=10
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Product or variation id.
	 *
	 * [--customer=<customer>]
	 * : Customer id, login or email. Without it, the WP-CLI user (--user=…) is used.
	 *
	 * [--qty=<qty>]
	 * : Quantity. Default 1.
	 *
	 * [--format=<format>]
	 * : table, json. Default table.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function price( $args, $assoc ) {
		if ( isset( $assoc['customer'] ) ) {
			$who  = (string) $assoc['customer'];
			$user = get_user_by( is_numeric( $who ) ? 'id' : ( is_email( $who ) ? 'email' : 'login' ), $who );
		} else {
			$user = wp_get_current_user();
		}
		if ( ! $user || ! $user->ID ) {
			WP_CLI::error( 'Customer not found. Use --customer=<id|login|email>.' );
		}
		$ctx = OHB2B_Pricing::compute( (int) $args[0], $user->ID, isset( $assoc['qty'] ) ? (int) $assoc['qty'] : 1 );
		if ( null === $ctx ) {
			WP_CLI::log( 'Not a B2B customer (or no price): retail pricing applies.' );
			return;
		}
		WP_CLI\Utils\format_items(
			isset( $assoc['format'] ) ? $assoc['format'] : 'table',
			array(
				array(
					'price'       => $ctx['price'],
					'retail'      => $ctx['retail'],
					'role'        => $ctx['role'],
					'level'       => $ctx['level'],
					'rule'        => $ctx['rule'] ? $ctx['rule']['type'] . ' ' . $ctx['rule']['value'] : '',
					'cost'        => $ctx['cost'],
					'cost_source' => $ctx['cost_source'],
					'floored'     => $ctx['floored'] ? 'yes' : 'no',
					'notes'       => implode( ',', $ctx['notes'] ),
				),
			),
			array( 'price', 'retail', 'role', 'level', 'rule', 'cost', 'cost_source', 'floored', 'notes' )
		);
	}

	/**
	 * Set a wholesale rule on a product or variation.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Product or variation id.
	 *
	 * [--role=<role>]
	 * : B2B role. Default ohb2b_wholesale.
	 *
	 * --type=<type>
	 * : fixed, percent_off (or a type another plugin adds), or none to clear.
	 *
	 * [--value=<value>]
	 * : Value.
	 *
	 * @subcommand set-rule
	 * @param array $args  Args.
	 * @param array $assoc Options.
	 */
	public function set_rule( $args, $assoc ) {
		$id    = (int) $args[0];
		$role  = isset( $assoc['role'] ) ? sanitize_key( $assoc['role'] ) : OHB2B_WHOLESALE_ROLE;
		$rules = OHB2B_Pricing::get_item_rules( $id );
		if ( 'none' === $assoc['type'] ) {
			unset( $rules[ $role ] );
		} else {
			$rules[ $role ] = array(
				'type'  => $assoc['type'],
				'value' => isset( $assoc['value'] ) ? $assoc['value'] : '',
			);
		}
		OHB2B_Pricing::save_item_rules( $id, $rules );
		WP_CLI::success( 'Saved.' );
	}

	/**
	 * Set the B2B cost field on a product or variation.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Product or variation id.
	 *
	 * <cost>
	 * : Cost, or "none" to clear.
	 *
	 * @subcommand set-cost
	 * @param array $args Args.
	 */
	public function set_cost( $args ) {
		if ( 'none' === $args[1] ) {
			delete_post_meta( (int) $args[0], '_ohb2b_cost' );
		} else {
			update_post_meta( (int) $args[0], '_ohb2b_cost', wc_format_decimal( $args[1], 4 ) );
		}
		WP_CLI::success( 'Saved.' );
	}
}
