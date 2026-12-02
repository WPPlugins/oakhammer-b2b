<?php
/**
 * Email helper: WooCommerce's email template around our message, sent through wp_mail.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mail.
 */
class OHB2B_Mail {

	/**
	 * Send an HTML email in the store's WooCommerce email style.
	 *
	 * @param string   $to          Recipient.
	 * @param string   $subject     Subject.
	 * @param string   $heading     Heading inside the email.
	 * @param string   $body_html   Body HTML (already escaped).
	 * @param string[] $attachments File paths.
	 * @return bool
	 */
	public static function send( $to, $subject, $heading, $body_html, array $attachments = array() ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$mailer  = WC()->mailer();
		$message = $mailer->wrap_message( $heading, $body_html );
		$email   = new WC_Email();
		$message = $email->style_inline( $message );
		/**
		 * Fires before a B2B email is sent (tests and logging).
		 *
		 * @param string $to      Recipient.
		 * @param string $subject Subject.
		 */
		do_action( 'ohb2b_before_send_mail', $to, $subject );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		return (bool) wp_mail( $to, $subject, $message, $headers, $attachments );
	}
}
