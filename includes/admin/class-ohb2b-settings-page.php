<?php
/**
 * WooCommerce settings page for B2B. Add-ons add sections through `ohb2b_settings_sections`
 * and `ohb2b_settings_section_{id}`.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class OHB2B_Settings_Page extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'ohb2b';
		$this->label = __( 'B2B', 'oakhammer-b2b' );
		parent::__construct();
	}

	/**
	 * Sections.
	 *
	 * @return array
	 */
	protected function get_own_sections() {
		/**
		 * Filter the B2B settings sections ('' is General).
		 *
		 * @param array $sections id => label.
		 */
		return (array) apply_filters( 'ohb2b_settings_sections', array( '' => __( 'General', 'oakhammer-b2b' ) ) );
	}

	/**
	 * General section.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		return OHB2B_Settings::general_fields();
	}

	/**
	 * Other sections come from add-ons.
	 *
	 * @param string $section_id Section.
	 * @return array
	 */
	protected function get_settings_for_section_core( $section_id ) {
		if ( '' === $section_id ) {
			return $this->get_settings_for_default_section();
		}
		/**
		 * Fields for an add-on section.
		 *
		 * @param array $fields Fields.
		 */
		return (array) apply_filters( 'ohb2b_settings_section_' . sanitize_key( $section_id ), array() );
	}
}
