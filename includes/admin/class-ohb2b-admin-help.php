<?php
/**
 * Help & feedback page: links to the docs and an in-plugin form for bug reports,
 * feature requests and questions. Nothing is sent unless the user submits the form.
 *
 * @package Oakhammer\B2B
 */

defined( 'ABSPATH' ) || exit;

/**
 * Help and feedback.
 */
class OHB2B_Admin_Help {

	const DOCS_URL = 'https://www.oakhammersoftware.com/b2b/docs/';
	const SLUG     = 'ohb2b-help';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 70 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Where feedback goes.
	 *
	 * @return string
	 */
	public static function support_email() {
		return OHB2B_Feedback::support_email();
	}

	/**
	 * Admin URL of this page.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Hidden submenu page (linked from the plugins list, the settings tab and the add-on's B2B screen).
	 */
	public static function menu() {
		/* translators: %s: plugin name */
		add_submenu_page( '', sprintf( __( '%s help & feedback', 'oakhammer-b2b' ), OHB2B_NAME ), '', 'manage_woocommerce', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Links in the plugin description row.
	 *
	 * @param array  $meta Meta links.
	 * @param string $file Plugin file.
	 * @return array
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( OHB2B_FILE ) === $file ) {
			$meta[] = '<a href="' . esc_url( self::DOCS_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Docs', 'oakhammer-b2b' ) . '</a>';
			$meta[] = '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Help & feedback', 'oakhammer-b2b' ) . '</a>';
		}
		return $meta;
	}

	/**
	 * Diagnostics shown on the form and sent with reports (shared component plus B2B rows).
	 *
	 * @return array
	 */
	public static function diagnostics() {
		return OHB2B_Feedback::diagnostics();
	}

	/**
	 * Render the page; the form (and its submit) is the shared OHB2B_Feedback component.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		?>
		<div class="wrap ohb2b-help">
			<?php /* translators: %s: plugin name */ ?>
			<h1><?php echo esc_html( sprintf( __( '%s: help & feedback', 'oakhammer-b2b' ), OHB2B_NAME ) ); ?></h1>

			<div class="ohb2b-help-grid" style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
				<div class="card" style="flex:1 1 360px;max-width:640px">
					<h2><?php esc_html_e( 'Guides', 'oakhammer-b2b' ); ?></h2>
					<ul>
						<li><a href="<?php echo esc_url( self::DOCS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'User guide: wholesale role, wholesale prices, guest prices, minimum order', 'oakhammer-b2b' ); ?></a></li>
						<li><a href="<?php echo esc_url( self::DOCS_URL . '#pro' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Pro: roles, cost-based pricing, margin floors, quantity breaks, dealer applications', 'oakhammer-b2b' ); ?></a></li>
						<li><a href="<?php echo esc_url( self::DOCS_URL . '#business' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Business: quotes and net terms', 'oakhammer-b2b' ); ?></a></li>
						<li><a href="<?php echo esc_url( self::DOCS_URL . '#developers' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Developers: hooks, the cost resolver, WP-CLI', 'oakhammer-b2b' ); ?></a></li>
						<li><a href="<?php echo esc_url( OHB2B_Feedback::REWARDS_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Bug rewards: a free month for bugs we can confirm', 'oakhammer-b2b' ); ?></a></li>
					</ul>
					<h2><?php esc_html_e( 'Quick start', 'oakhammer-b2b' ); ?></h2>
					<ol>
						<li>
							<?php
							printf(
								/* translators: %s: link to the settings tab */
								esc_html__( 'Choose guest price hiding and the wholesale minimum order in %s.', 'oakhammer-b2b' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=ohb2b' ) ) . '">' . esc_html__( 'WooCommerce → Settings → B2B', 'oakhammer-b2b' ) . '</a>'
							);
							?>
						</li>
						<li><?php esc_html_e( 'Edit a customer and set their role to "Wholesale customer".', 'oakhammer-b2b' ); ?></li>
						<li><?php esc_html_e( 'Edit a product, open the B2B tab and set the wholesale price (fixed, or % off retail).', 'oakhammer-b2b' ); ?></li>
						<li><?php esc_html_e( 'Log in as that customer to check: the wholesale price shows on the product page, cart and checkout.', 'oakhammer-b2b' ); ?></li>
					</ol>
				</div>

				<div style="flex:1 1 360px;max-width:640px"><?php OHB2B_Feedback::render_form(); ?></div>
			</div>
		</div>
		<?php
	}
}
