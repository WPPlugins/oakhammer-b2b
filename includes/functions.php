<?php
/**
 * Public helper functions.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * The role every install has.
 */
const OHB2B_WHOLESALE_ROLE = 'ohb2b_wholesale';

/**
 * Cost of a product or variation, from the best available source.
 *
 * Every pricing and margin calculation goes through here.
 *
 * @param WC_Product|int $product Product, variation or id.
 * @return array{cost: float|null, source: string} Source is bom, woo_cogs, ohb2b or none.
 */
function ohb2b_get_cost( $product ) {
	return OHB2B_Cost::get( $product );
}

/**
 * B2B roles: slug => settings. Free has one wholesale role; the Pro add-on adds more through the filter.
 *
 * Settings keys: label, rule (type/value), floor (margin floor %, or ''), breaks (list of min/pct),
 * min_order (amount or '').
 *
 * @return array<string, array>
 */
function ohb2b_roles() {
	$roles = array(
		OHB2B_WHOLESALE_ROLE => array(
			'label'     => __( 'Wholesale', 'oakhammer-b2b' ),
			'rule'      => array(),
			'floor'     => '',
			'breaks'    => array(),
			'min_order' => '',
		),
	);
	/**
	 * Filter the B2B roles.
	 *
	 * @param array $roles Role slug => settings.
	 */
	return (array) apply_filters( 'ohb2b_roles', $roles );
}

/**
 * The B2B role a user has, or '' for retail customers and guests.
 *
 * @param int|null $user_id User id; defaults to the current user.
 * @return string
 */
function ohb2b_user_role( $user_id = null ) {
	$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
	if ( $user_id <= 0 ) {
		return '';
	}
	$user = get_userdata( $user_id );
	if ( ! $user ) {
		return '';
	}
	$role = '';
	foreach ( array_keys( ohb2b_roles() ) as $slug ) {
		if ( in_array( $slug, (array) $user->roles, true ) ) {
			$role = $slug;
			break;
		}
	}
	/**
	 * Filter the B2B role resolved for a user.
	 *
	 * @param string $role    Role slug or ''.
	 * @param int    $user_id User id.
	 */
	return (string) apply_filters( 'ohb2b_user_role', $role, $user_id );
}

/**
 * Whether a user is a B2B customer.
 *
 * @param int|null $user_id User id; defaults to the current user.
 * @return bool
 */
function ohb2b_is_b2b( $user_id = null ) {
	return '' !== ohb2b_user_role( $user_id );
}

/**
 * Human label for a cost source.
 *
 * @param string $source Source key.
 * @return string
 */
function ohb2b_cost_source_label( $source ) {
	switch ( $source ) {
		case 'bom':
			return __( 'from BOM Pricing', 'oakhammer-b2b' );
		case 'woo_cogs':
			return __( 'from WooCommerce cost of goods', 'oakhammer-b2b' );
		case 'ohb2b':
			return __( 'from the B2B cost field', 'oakhammer-b2b' );
		default:
			return __( 'no cost — margin not checked', 'oakhammer-b2b' );
	}
}

/**
 * One-line cost description for admin screens, e.g. "Cost $182.40 · from BOM Pricing".
 *
 * @param array $cost Result of ohb2b_get_cost().
 * @return string Plain text.
 */
function ohb2b_cost_text( array $cost ) {
	if ( null === $cost['cost'] ) {
		return __( 'No cost — margin not checked', 'oakhammer-b2b' );
	}
	/* translators: 1: formatted cost, 2: where it came from */
	return sprintf( __( 'Cost %1$s · %2$s', 'oakhammer-b2b' ), ohb2b_money_text( $cost['cost'] ), ohb2b_cost_source_label( $cost['source'] ) );
}

/**
 * Money as plain text (no HTML), e.g. "$1,234.50".
 *
 * @param float $amount Amount.
 * @return string
 */
function ohb2b_money_text( $amount ) {
	return html_entity_decode( wp_strip_all_tags( wc_price( (float) $amount ) ), ENT_QUOTES, 'UTF-8' );
}

/**
 * Margin as a percentage of price, or null when there is no cost or no price.
 *
 * @param float      $price Price.
 * @param float|null $cost  Cost.
 * @return float|null
 */
function ohb2b_margin_pct( $price, $cost ) {
	if ( null === $cost || (float) $price <= 0 ) {
		return null;
	}
	return round( ( (float) $price - (float) $cost ) / (float) $price * 100, 2 );
}

/**
 * Where B2B notifications go.
 *
 * @return string
 */
function ohb2b_notify_email() {
	$email = (string) get_option( 'ohb2b_notify_email', '' );
	return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
}
