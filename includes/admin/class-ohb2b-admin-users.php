<?php
/**
 * User profile: B2B section. Fields come from `ohb2b_user_fields` (the Pro add-on adds tax exemption and
 * net terms); the core shows the customer's B2B role.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * User profile fields.
 */
class OHB2B_Admin_Users {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'edit_user_profile', array( __CLASS__, 'render' ), 20 );
		add_action( 'personal_options_update', array( __CLASS__, 'save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save' ) );
	}

	/**
	 * Fields: key => [label, type (text|checkbox|select|number), options?, description?].
	 *
	 * @return array
	 */
	public static function fields() {
		/**
		 * Filter the B2B user profile fields (stored as user meta under their key).
		 *
		 * @param array $fields Fields.
		 */
		return (array) apply_filters( 'ohb2b_user_fields', array() );
	}

	/**
	 * Render the section.
	 *
	 * @param WP_User $user User.
	 */
	public static function render( $user ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$role  = ohb2b_user_role( $user->ID );
		$roles = ohb2b_roles();
		echo '<h2>' . esc_html( OHB2B_NAME ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'B2B role', 'oakhammer-b2b' ) . '</th><td>' . esc_html( '' === $role ? __( 'None — retail prices', 'oakhammer-b2b' ) : $roles[ $role ]['label'] ) . '<p class="description">' . esc_html__( 'Change it with the Role setting above.', 'oakhammer-b2b' ) . '</p></td></tr>';
		wp_nonce_field( 'ohb2b_user_' . $user->ID, 'ohb2b_user_nonce' );
		foreach ( self::fields() as $key => $f ) {
			$val = get_user_meta( $user->ID, $key, true );
			echo '<tr><th><label for="' . esc_attr( $key ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
			switch ( $f['type'] ) {
				case 'checkbox':
					echo '<label><input type="checkbox" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="yes"' . checked( 'yes', $val, false ) . '> ' . esc_html( isset( $f['cb_label'] ) ? $f['cb_label'] : '' ) . '</label>';
					break;
				case 'select':
					echo '<select id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '">';
					foreach ( $f['options'] as $ok => $ol ) {
						echo '<option value="' . esc_attr( (string) $ok ) . '"' . selected( (string) $val, (string) $ok, false ) . '>' . esc_html( $ol ) . '</option>';
					}
					echo '</select>';
					break;
				default:
					echo '<input type="text" class="regular-text" id="' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $val ) . '">';
			}
			if ( ! empty( $f['description'] ) ) {
				echo '<p class="description">' . esc_html( $f['description'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</table>';
	}

	/**
	 * Save.
	 *
	 * @param int $user_id User id.
	 */
	public static function save( $user_id ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! isset( $_POST['ohb2b_user_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ohb2b_user_nonce'] ) ), 'ohb2b_user_' . $user_id ) ) {
			return;
		}
		foreach ( self::fields() as $key => $f ) {
			$raw = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			switch ( $f['type'] ) {
				case 'checkbox':
					$val = 'yes' === $raw ? 'yes' : 'no';
					break;
				case 'select':
					$val = array_key_exists( $raw, $f['options'] ) ? $raw : '';
					break;
				case 'number':
					$raw = wc_format_decimal( $raw );
					$val = ( '' === $raw || ! is_numeric( $raw ) || (float) $raw < 0 ) ? '' : $raw;
					break;
				default:
					$val = $raw;
			}
			if ( '' === $val ) {
				delete_user_meta( $user_id, $key );
			} else {
				update_user_meta( $user_id, $key, $val );
			}
		}
	}
}
