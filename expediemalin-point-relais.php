<?php
/**
 * Plugin Name:       Expédie Malin for WooCommerce
 * Plugin URI:        https://expediemalin.fr/guide-point-relais/
 * Description:       Ship your WooCommerce orders with Expédie Malin: Mondial Relay, Colissimo, Chronopost, UPS, Colis Privé, DHL and FedEx at negotiated rates. Pickup point choice at checkout, real shipping prices, tracking sent to your customers.
 * Version:           1.3.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Expédie Malin
 * Author URI:        https://expediemalin.fr
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       expediemalin-point-relais
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.6
 * WC tested up to:   11.3
 */

defined( 'ABSPATH' ) || exit;

define( 'EXPEDIEMALIN_PR_VERSION', '1.3.0' );
define( 'EXPEDIEMALIN_PR_FILE', __FILE__ );
define( 'EXPEDIEMALIN_PR_DIR', plugin_dir_path( __FILE__ ) );
define( 'EXPEDIEMALIN_PR_URL', plugin_dir_url( __FILE__ ) );

/*
 * Compatibilité déclarée avant l'initialisation de WooCommerce : commandes en tables dédiées (HPOS)
 * et paiement en blocs. Sans cette déclaration, WooCommerce affiche un avertissement à l'activation.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

// Mises à jour depuis expediemalin.fr, même si WooCommerce est désactivé. Absent de la version
// wordpress.org (build.sh --wporg) : le répertoire officiel fait lui-même les mises à jour.
if ( file_exists( EXPEDIEMALIN_PR_DIR . 'includes/class-em-updater.php' ) ) {
	require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-updater.php';
	EM_PR_Updater::init();
}

// Traduction française fournie dans la version directe (site expediemalin.fr). Absente de la version
// wordpress.org (build.sh --wporg), où translate.wordpress.org fournit les traductions.
if ( file_exists( EXPEDIEMALIN_PR_DIR . 'includes/class-em-i18n.php' ) ) {
	require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-i18n.php';
}

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Expédie Malin for WooCommerce: WooCommerce must be installed and activated.', 'expediemalin-point-relais' ) . '</p></div>';
				}
			);
			return;
		}

		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-networks.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-settings.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-api.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-cart.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-selection.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-checkout.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-order-display.php';
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-rest-settings.php';

		EM_PR_Settings::init();
		EM_PR_Selection::init();
		EM_PR_Checkout::init();
		EM_PR_Order_Display::init();
		EM_PR_REST_Settings::init();

		add_action( 'woocommerce_shipping_init', array( 'EM_PR_Networks', 'load_shipping_methods' ) );
		add_filter( 'woocommerce_shipping_methods', array( 'EM_PR_Networks', 'register_shipping_methods' ) );
	}
);

/*
 * Option d'adresse d'API créée vide (sans chargement automatique) : elle apparaît ainsi dans
 * wp-admin/options.php, où nos essais la renseignent sans toucher à wp-config.php. Vide = API de prod.
 */
register_activation_hook(
	__FILE__,
	function () {
		add_option( 'expediemalin_pr_api_url', '', '', false );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$url = admin_url( 'admin.php?page=wc-settings&tab=expediemalin' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'expediemalin-point-relais' ) . '</a>' );
		return $links;
	}
);
