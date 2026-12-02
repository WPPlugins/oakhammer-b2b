<?php
/**
 * Freemius integration (opt-in usage insights, add-on store, contact form).
 *
 * Inactive until both of these exist:
 *   1. The Freemius SDK at vendor/freemius/start.php.
 *   2. OHB2B_FS_ID and OHB2B_FS_PUBLIC_KEY in includes/freemius-config.php (Oakhammer Software LLC account).
 * Without them the plugin runs normally and makes no outside connections.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

if ( file_exists( OHB2B_DIR . 'includes/freemius-config.php' ) ) {
	require_once OHB2B_DIR . 'includes/freemius-config.php';
}

if ( ! function_exists( 'ohb2b_fs' ) ) {
	/**
	 * Freemius instance for the free plugin, or null when not configured.
	 *
	 * @return Freemius|null
	 */
	function ohb2b_fs() {
		global $ohb2b_fs;

		if ( isset( $ohb2b_fs ) ) {
			return $ohb2b_fs;
		}

		$sdk = OHB2B_DIR . 'vendor/freemius/start.php';
		if ( ! file_exists( $sdk ) || ! defined( 'OHB2B_FS_ID' ) || ! defined( 'OHB2B_FS_PUBLIC_KEY' ) || '' === OHB2B_FS_ID ) {
			$ohb2b_fs = null;
			return null;
		}

		require_once $sdk;
		$ohb2b_fs = fs_dynamic_init(
			array(
				'id'             => OHB2B_FS_ID,
				'slug'           => 'oakhammer-b2b',
				'type'           => 'plugin',
				'public_key'     => OHB2B_FS_PUBLIC_KEY,
				'is_premium'     => false,
				'has_addons'     => true,
				'has_paid_plans' => false,
				'menu'           => array(
					'slug'    => 'ohb2b-help',
					'account' => false,
					'contact' => true,
					'support' => false,
					'parent'  => array( 'slug' => 'woocommerce' ),
				),
			)
		);
		// Keep Freemius out of the way (Plugin Directory guideline 11): no redirect on activation,
		// no deactivation survey, no trial or affiliate notices.
		$ohb2b_fs->add_filter( 'redirect_on_activation', '__return_false' );
		$ohb2b_fs->add_filter( 'show_deactivation_feedback_form', '__return_false' );
		$ohb2b_fs->add_filter( 'show_trial', '__return_false' );
		$ohb2b_fs->add_filter( 'show_affiliate_program_notice', '__return_false' );
		return $ohb2b_fs;
	}

	if ( ohb2b_fs() ) {
		/**
		 * Fires once Freemius is loaded for the free plugin. The add-on initialises on this.
		 */
		do_action( 'ohb2b_fs_loaded' );
	}
}
