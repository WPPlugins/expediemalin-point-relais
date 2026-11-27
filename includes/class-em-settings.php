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

	/** Poids d'emballage ajouté à chaque colis, en kg. */
	public static function packaging_kg() {
		$grams = (float) str_replace( ',', '.', (string) get_option( 'expediemalin_pr_packaging_g', '0' ) );
		return $grams > 0 ? $grams / 1000 : 0.0;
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
				'title' => __( 'Expédie Malin pickup points', 'expediemalin-point-relais' ),
				'type'  => 'title',
				'desc'  => __( 'Paste your store key, found in Expédie Malin, E-commerce orders page, “Point relais” button of your store. Then add the shipping method in WooCommerce > Settings > Shipping, in each relevant zone, and choose its price: fixed, or Expédie Malin real price based on the parcel weight.', 'expediemalin-point-relais' ),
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
		woocommerce_admin_fields( self::fields() );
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
			WC_Admin_Settings::add_error( __( 'Add your Expédie Malin key: without it, your customers cannot choose a pickup point.', 'expediemalin-point-relais' ) );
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
