<?php
/**
 * Réglages : onglet « Expédie Malin » dans WooCommerce > Réglages.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Settings {

	const DEFAULT_API_URL = 'https://api.expediemalin.fr';
	const DEFAULT_APP_URL = 'https://app.expediemalin.fr';

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_expediemalin', array( __CLASS__, 'render' ) );
		add_action( 'woocommerce_update_options_expediemalin', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'connect_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'dismiss_notice' ) );
	}

	public static function api_key() {
		return trim( (string) get_option( 'expediemalin_pr_api_key', '' ) );
	}

	/**
	 * Adresse de l'API. Absente des réglages : seuls nos essais la changent, par la constante
	 * EXPEDIEMALIN_API_URL ou l'option expediemalin_pr_api_url (modifiable dans wp-admin/options.php).
	 */
	public static function api_url() {
		// La constante (wp-config.php, essais de développement) peut viser une API locale en HTTP.
		if ( defined( 'EXPEDIEMALIN_API_URL' ) && '' !== trim( (string) EXPEDIEMALIN_API_URL ) ) {
			return rtrim( trim( (string) EXPEDIEMALIN_API_URL ), '/' );
		}
		$url = trim( (string) get_option( 'expediemalin_pr_api_url', '' ) );
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			$url = self::DEFAULT_API_URL;
		}
		return rtrim( $url, '/' );
	}

	/** Adresse de l'app Expédie Malin (bouton « Expédier avec Expédie Malin »). Constante EXPEDIEMALIN_APP_URL pour nos essais. */
	public static function app_url() {
		if ( defined( 'EXPEDIEMALIN_APP_URL' ) && '' !== trim( (string) EXPEDIEMALIN_APP_URL ) ) {
			return rtrim( trim( (string) EXPEDIEMALIN_APP_URL ), '/' );
		}
		return self::DEFAULT_APP_URL;
	}

	/** Identifiant Expédie Malin de la boutique, lu dans la clé (emk_<32 caractères hexadécimaux>_…), sinon ''. */
	public static function store_id() {
		if ( ! preg_match( '/^emk_([0-9a-f]{32})_/i', self::api_key(), $m ) ) {
			return '';
		}
		$h = strtolower( $m[1] );
		return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20 );
	}

	/**
	 * Page de l'app qui relie cette boutique à Expédie Malin (connexion WooCommerce en un clic) :
	 * le marchand se connecte ou crée son compte, approuve l'accès, et Expédie Malin règle ensuite
	 * l'extension (clé, réseaux, modes de livraison) par cette même connexion.
	 */
	public static function connect_url() {
		return add_query_arg( 'boutique', rawurlencode( home_url() ), self::app_url() . '/connexion-woocommerce' );
	}

	/** Poids d'emballage ajouté à chaque colis, en kg. */
	public static function packaging_kg() {
		$grams = (float) str_replace( ',', '.', (string) get_option( 'expediemalin_pr_packaging_g', '0' ) );
		return $grams > 0 ? $grams / 1000 : 0.0;
	}

	const NOTICE_DISMISSED = 'expediemalin_pr_connect_notice_dismissed';

	/**
	 * Tant que la boutique n'est pas reliée : une invitation à le faire, sur la page des extensions et
	 * dans WooCommerce, jamais sur notre onglet (qui a déjà le bouton). Le marchand peut la fermer.
	 */
	public static function connect_notice() {
		if ( '' !== self::api_key() || ! current_user_can( 'manage_woocommerce' ) || get_user_meta( get_current_user_id(), self::NOTICE_DISMISSED, true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		$on_tab = isset( $_GET['tab'] ) && 'expediemalin' === sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- lecture seule de la page affichée.
		if ( $on_tab || ( 'plugins' !== $id && false === strpos( $id, 'woocommerce' ) ) ) {
			return;
		}
		$dismiss = wp_nonce_url( add_query_arg( 'expediemalin_pr_dismiss', '1' ), 'expediemalin_pr_dismiss' );
		echo '<div class="notice notice-info"><p><strong>Expédie Malin</strong> : ' . esc_html__( 'connect your store to ship your orders and offer pickup points at checkout.', 'expediemalin-point-relais' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::connect_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Connect my store to Expédie Malin', 'expediemalin-point-relais' ) . '</a> ';
		echo '<a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Hide this message', 'expediemalin-point-relais' ) . '</a></p></div>';
	}

	public static function dismiss_notice() {
		if ( ! isset( $_GET['expediemalin_pr_dismiss'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		check_admin_referer( 'expediemalin_pr_dismiss' );
		update_user_meta( get_current_user_id(), self::NOTICE_DISMISSED, 1 );
		wp_safe_redirect( remove_query_arg( array( 'expediemalin_pr_dismiss', '_wpnonce' ) ) );
		exit;
	}

	public static function add_tab( $tabs ) {
		$tabs['expediemalin'] = 'Expédie Malin';
		return $tabs;
	}

	private static function fields() {
		$networks = array();
		foreach ( EM_PR_Networks::all() as $key => $network ) {
			$networks[ $key ] = $network['available']
				? $network['method_title']
				: $network['method_title'] . ' ' . __( '(coming soon)', 'expediemalin-point-relais' );
		}

		return array(
			array(
				'title' => __( 'Pickup points at checkout', 'expediemalin-point-relais' ),
				'type'  => 'title',
				'desc'  => __( 'Filled in automatically when you connect your store. To do it by hand: paste the key shown in Expédie Malin, E-commerce orders page, “Extension WordPress” button of your store, then add the pickup point methods in WooCommerce > Settings > Shipping and choose their price: fixed, or Expédie Malin real price based on the parcel weight.', 'expediemalin-point-relais' ),
				'id'    => 'expediemalin_pr_section',
			),
			array(
				'title'       => __( 'Expédie Malin key', 'expediemalin-point-relais' ),
				'id'          => 'expediemalin_pr_api_key',
				'type'        => 'password',
				'default'     => '',
				'placeholder' => 'emk_…',
				'css'         => 'min-width:420px;',
				'autoload'    => false,
			),
			array(
				'title'   => __( 'Networks offered', 'expediemalin-point-relais' ),
				'id'      => 'expediemalin_pr_networks',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'default' => array( 'mondial_relay' ),
				'options' => $networks,
				'desc'    => __( 'Each checked network becomes a shipping method to add to your zones.', 'expediemalin-point-relais' ),
			),
			array(
				'title'             => __( 'Packaging weight (g)', 'expediemalin-point-relais' ),
				'id'                => 'expediemalin_pr_packaging_g',
				'type'              => 'number',
				'default'           => '0',
				'css'               => 'width:100px;',
				'custom_attributes' => array(
					'min'  => '0',
					'step' => '1',
				),
				'desc'              => __( 'Added to the product weight for the real price and each network’s maximum weight. Box and padding, for example 150.', 'expediemalin-point-relais' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'expediemalin_pr_section',
			),
		);
	}

	public static function render() {
		self::render_connection();
		woocommerce_admin_fields( self::fields() );
	}

	/** Haut de l'onglet : boutique reliée ou non, et le bouton pour la relier. */
	private static function render_connection() {
		echo '<h2>' . esc_html__( 'Your Expédie Malin account', 'expediemalin-point-relais' ) . '</h2>';
		if ( '' !== self::api_key() ) {
			echo '<p><span style="color:#008a20;font-weight:600;">&#9679; ' . esc_html__( 'Store connected to Expédie Malin.', 'expediemalin-point-relais' ) . '</span> ';
			echo esc_html__( 'Your orders arrive in Expédie Malin, where you create the labels.', 'expediemalin-point-relais' ) . '</p>';
			echo '<p><a class="button" href="' . esc_url( self::app_url() . '/dashboard/ecommerce' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open Expédie Malin', 'expediemalin-point-relais' ) . '</a></p>';
			return;
		}
		echo '<p style="max-width:720px;">' . esc_html__( 'Connect your store in one click: your orders arrive in Expédie Malin to ship them with Mondial Relay, Colissimo, Chronopost, UPS, Colis Privé, DHL or FedEx, and the pickup points are set up for your checkout. No account yet? You create it on the way.', 'expediemalin-point-relais' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::connect_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Connect my store to Expédie Malin', 'expediemalin-point-relais' ) . '</a></p>';
	}

	public static function save() {
		// WooCommerce vérifie déjà son nonce et ce droit avant d'appeler ce hook : contrôle explicite en plus.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		woocommerce_update_options( self::fields() );

		// Un réseau « bientôt » ne doit jamais rester coché.
		$checked   = (array) get_option( 'expediemalin_pr_networks', array() );
		$available = array_keys(
			array_filter(
				EM_PR_Networks::all(),
				function ( $n ) {
					return $n['available'];
				}
			)
		);
		update_option( 'expediemalin_pr_networks', array_values( array_intersect( $checked, $available ) ) );

		if ( '' === self::api_key() ) {
			return;
		}

		// Essai immédiat de la clé sur le premier réseau coché : le marchand sait tout de suite si ça marche.
		$enabled = array_keys( EM_PR_Networks::enabled() );
		$test    = EM_PR_API::search( $enabled ? $enabled[0] : 'mondial_relay', '75001', 'Paris', 'FR', false );
		if ( is_wp_error( $test ) ) {
			WC_Admin_Settings::add_error( $test->get_error_message() );
		} else {
			WC_Admin_Settings::add_message( __( 'Key verified: pickup point search works.', 'expediemalin-point-relais' ) );
		}
	}
}
