<?php
/**
 * Uninstall: remove plugin data only when the owner opted in
 * (WooCommerce → Settings → B2B → "Remove data on delete", or OHB2B_REMOVE_ALL_DATA in wp-config.php).
 *
 * @package Oakhammer\B2B
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-ohb2b-uninstall.php';

if ( OHB2B_Uninstall::wanted() ) {
	OHB2B_Uninstall::run();
}
