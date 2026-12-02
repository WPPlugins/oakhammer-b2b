<?php
/**
 * Data removal. Runs from uninstall.php when "Remove data on delete" is on (or OHB2B_REMOVE_ALL_DATA
 * is true). Removes only this plugin's data: ohb2b_* options, _ohb2b_* product meta, ohb2b_* user and
 * term meta, ohb2b_* roles (their users become customers) and ohb2b_* tables. Orders are kept as they are.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uninstaller.
 */
class OHB2B_Uninstall {

	/**
	 * Whether the owner asked for data removal.
	 *
	 * @return bool
	 */
	public static function wanted() {
		if ( defined( 'OHB2B_REMOVE_ALL_DATA' ) && true === OHB2B_REMOVE_ALL_DATA ) {
			return true;
		}
		return 'yes' === get_option( 'ohb2b_delete_data', 'no' );
	}

	/**
	 * Remove everything this plugin stored.
	 */
	public static function run() {
		global $wpdb;

		// Roles: move users to "customer", then remove the roles.
		$role_slugs = array( 'ohb2b_wholesale' );
		$wp_roles   = wp_roles();
		foreach ( array_keys( $wp_roles->roles ) as $slug ) {
			if ( 0 === strpos( $slug, 'ohb2b_' ) ) {
				$role_slugs[] = $slug;
			}
		}
		$role_slugs = array_unique( $role_slugs );
		foreach ( $role_slugs as $slug ) {
			foreach ( get_users(
				array(
					'role'   => $slug,
					'fields' => 'ID',
				)
			) as $uid ) {
				$user = new WP_User( (int) $uid );
				$user->remove_role( $slug );
				if ( empty( $user->roles ) ) {
					$user->add_role( 'customer' );
				}
			}
			remove_role( $slug );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-off cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( '_ohb2b_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->usermeta, $wpdb->esc_like( 'ohb2b_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->termmeta, $wpdb->esc_like( 'ohb2b_' ) . '%' ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'ohb2b_' ) . '%', $wpdb->esc_like( '_transient_ohb2b_' ) . '%', $wpdb->esc_like( '_transient_timeout_ohb2b_' ) . '%' ) );
		foreach ( array( 'ohb2b_quote_lines', 'ohb2b_quotes' ) as $table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}
		// phpcs:enable

		delete_option( 'woocommerce_ohb2b_net_terms_settings' );
		wp_clear_scheduled_hook( 'ohb2b_expire_quotes' );
		wp_cache_flush();
	}
}
