<?php
/**
 * Paiement : bouton « Choisir un point relais » sous le mode de livraison, choix obligatoire,
 * point enregistré dans la commande. Paiement classique ET paiement en blocs.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Checkout {

	/** Métadonnées lues par Expédie Malin à la synchro des commandes : ne pas les renommer. */
	const META_NETWORK  = '_expediemalin_pickup_network';
	const META_ID       = '_expediemalin_pickup_id';
	const META_NAME     = '_expediemalin_pickup_name';
	const META_ADDRESS  = '_expediemalin_pickup_address';
	const META_STREET   = '_expediemalin_pickup_street';
	const META_POSTCODE = '_expediemalin_pickup_postcode';
	const META_CITY     = '_expediemalin_pickup_city';
	const META_COUNTRY  = '_expediemalin_pickup_country';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		// Paiement classique.
		add_action( 'woocommerce_after_shipping_rate', array( __CLASS__, 'render_classic' ), 10, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic' ), 10, 1 );
		add_action( 'woocommerce_checkout_order_processed', array( 'EM_PR_Selection', 'clear' ) );

		// Paiement en blocs.
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'save_blocks' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( 'EM_PR_Selection', 'clear' ) );
	}

	public static function enqueue() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		if ( empty( EM_PR_Networks::enabled() ) ) {
			return;
		}

		$v = EXPEDIEMALIN_PR_VERSION;
		wp_enqueue_style( 'expediemalin-leaflet', EXPEDIEMALIN_PR_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_style( 'expediemalin-pr', EXPEDIEMALIN_PR_URL . 'assets/css/picker.css', array( 'expediemalin-leaflet' ), $v );
		wp_enqueue_script( 'expediemalin-leaflet', EXPEDIEMALIN_PR_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', true );
		wp_enqueue_script( 'expediemalin-pr-picker', EXPEDIEMALIN_PR_URL . 'assets/js/picker.js', array( 'expediemalin-leaflet' ), $v, true );

		$networks = array();
		foreach ( EM_PR_Networks::enabled() as $key => $n ) {
			$networks[ $key ] = array(
				'label'    => $n['label'],
				'methodId' => EM_PR_Networks::method_id( $key ),
			);
		}

		$selected = WC()->session ? WC()->session->get( EM_PR_Selection::SESSION_POINT ) : null;

		wp_localize_script(
			'expediemalin-pr-picker',
			'expediemalinPR',
			array(
				'ajaxUrl'  => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'    => wp_create_nonce( EM_PR_Selection::NONCE ),
				'networks' => $networks,
				'selected' => is_array( $selected ) ? $selected : null,
				// Derniers points de l'acheteur connecté, proposés d'office (il peut en changer).
				'remembered'    => (object) EM_PR_Selection::remembered_points(),
				'leafletImages' => EXPEDIEMALIN_PR_URL . 'assets/vendor/leaflet/images/',
				'i18n'          => array(
					'searchFailed' => __( 'The pickup point search failed. Please try again in a moment.', 'expediemalin-point-relais' ),
					'closed' => __( 'Closed', 'expediemalin-point-relais' ),
					'hours' => __( 'Opening hours', 'expediemalin-point-relais' ),
					'saving' => __( 'Saving your pickup point…', 'expediemalin-point-relais' ),
					'pick' => __( 'Choose this point', 'expediemalin-point-relais' ),
					'needPostcode' => __( 'Enter a postcode.', 'expediemalin-point-relais' ),
					'searching' => __( 'Searching for pickup points…', 'expediemalin-point-relais' ),
					'noPoints' => __( 'No pickup point found near this postcode. Try a nearby postcode.', 'expediemalin-point-relais' ),
					'postcode' => __( 'Postcode', 'expediemalin-point-relais' ),
					'city' => __( 'City', 'expediemalin-point-relais' ),
					'search' => __( 'Search', 'expediemalin-point-relais' ),
					'close' => __( 'Close', 'expediemalin-point-relais' ),
					'choose' => __( 'Choose a pickup point', 'expediemalin-point-relais' ),
					/* translators: %s: pickup network name, e.g. Mondial Relay */
					'chooseNetwork' => __( 'Choose a %s pickup point', 'expediemalin-point-relais' ),
					'mustChoose' => __( 'Choose a pickup point for delivery.', 'expediemalin-point-relais' ),
					/* translators: %s: pickup network name, e.g. Mondial Relay */
					'required' => __( 'Choose your %s pickup point to complete your order.', 'expediemalin-point-relais' ),
					'change' => __( 'Change pickup point', 'expediemalin-point-relais' ),
				),
			)
		);

		$blocks = function_exists( 'has_block' ) && has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) );
		if ( $blocks ) {
			wp_enqueue_script(
				'expediemalin-pr-blocks',
				EXPEDIEMALIN_PR_URL . 'assets/js/checkout-blocks.js',
				array( 'expediemalin-pr-picker', 'wp-element', 'wp-plugins', 'wp-data', 'wc-blocks-checkout' ),
				$v,
				true
			);
		} else {
			wp_enqueue_script( 'expediemalin-pr-classic', EXPEDIEMALIN_PR_URL . 'assets/js/checkout-classic.js', array( 'jquery', 'expediemalin-pr-picker' ), $v, true );
		}
	}

	/** Sous le mode de livraison choisi : le point retenu et le bouton pour le choisir ou le changer. */
	public static function render_classic( $method, $index ) {
		if ( ! is_checkout() ) {
			return;
		}
		$network = EM_PR_Networks::network_from_rate_id( $method->get_id() );
		if ( ! $network ) {
			return;
		}
		$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		if ( ( $chosen[ $index ] ?? '' ) !== $method->get_id() ) {
			return;
		}

		$point = EM_PR_Selection::selected_point( $network );
		echo '<div class="em-pr-classic" data-network="' . esc_attr( $network ) . '">';
		if ( $point ) {
			echo '<div class="em-pr-selected"><strong>' . esc_html( $point['name'] ) . '</strong><br>' . esc_html( EM_PR_Selection::format_address( $point ) ) . '</div>';
			echo '<button type="button" class="button em-pr-choose">' . esc_html__( 'Change pickup point', 'expediemalin-point-relais' ) . '</button>';
		} else {
			echo '<button type="button" class="button alt em-pr-choose">' . esc_html__( 'Choose a pickup point', 'expediemalin-point-relais' ) . '</button>';
		}
		echo '</div>';
	}

	public static function validate_classic( $data, $errors ) {
		$network = null;
		foreach ( (array) ( $data['shipping_method'] ?? array() ) as $rate_id ) {
			$network = $network ?: EM_PR_Networks::network_from_rate_id( $rate_id );
		}
		if ( ! $network ) {
			return;
		}
		$country = ! empty( $data['ship_to_different_address'] ) ? ( $data['shipping_country'] ?? '' ) : ( $data['billing_country'] ?? '' );
		$message = self::missing_point_message( $network, $country );
		if ( $message ) {
			$errors->add( 'shipping', $message );
		}
	}

	public static function save_classic( $order ) {
		self::attach_point( $order );
	}

	/**
	 * Paiement en blocs : appelé à la validation de la commande. Une exception ici bloque la
	 * commande et affiche le message au client, comme la validation du paiement classique.
	 */
	public static function save_blocks( $order ) {
		$network = self::order_network( $order );
		if ( ! $network ) {
			return;
		}
		$message = self::missing_point_message( $network, $order->get_shipping_country() );
		if ( $message ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'expediemalin_pickup_missing', esc_html( $message ), 400 );
		}
		self::attach_point( $order );
	}

	/** Message d'erreur si le point manque ou ne correspond pas au pays de livraison, sinon null. */
	private static function missing_point_message( $network, $country ) {
		$point = EM_PR_Selection::selected_point( $network );
		if ( ! $point ) {
			return __( 'Choose a pickup point for delivery before placing your order.', 'expediemalin-point-relais' );
		}
		if ( $country && strtoupper( $country ) !== strtoupper( $point['country'] ?? 'FR' ) ) {
			return __( 'The selected pickup point is not in the delivery country. Please choose another pickup point.', 'expediemalin-point-relais' );
		}
		return null;
	}

	private static function order_network( $order ) {
		foreach ( $order->get_shipping_methods() as $item ) {
			$network = EM_PR_Networks::network_from_rate_id( $item->get_method_id() . ':' . $item->get_instance_id() );
			if ( $network ) {
				return $network;
			}
		}
		return null;
	}

	private static function attach_point( $order ) {
		$network = self::order_network( $order );
		if ( ! $network ) {
			return;
		}
		$point = EM_PR_Selection::selected_point( $network );
		if ( ! $point ) {
			return;
		}

		$order->update_meta_data( self::META_NETWORK, $network );
		$order->update_meta_data( self::META_ID, $point['id'] );
		$order->update_meta_data( self::META_NAME, $point['name'] );
		$order->update_meta_data( self::META_ADDRESS, EM_PR_Selection::format_address( $point ) );
		$order->update_meta_data( self::META_STREET, $point['street'] );
		$order->update_meta_data( self::META_POSTCODE, $point['postalCode'] );
		$order->update_meta_data( self::META_CITY, $point['city'] );
		$order->update_meta_data( self::META_COUNTRY, $point['country'] );

		EM_PR_Selection::remember( $order->get_customer_id(), $network, $point );
	}

	/** Point enregistré dans une commande, sinon null. */
	public static function order_point( $order ) {
		$id = $order->get_meta( self::META_ID );
		if ( '' === (string) $id ) {
			return null;
		}
		$network = (string) $order->get_meta( self::META_NETWORK );
		$n       = EM_PR_Networks::get( $network );
		return array(
			'network' => $network,
			'label'   => $n ? $n['label'] : $network,
			'id'      => (string) $id,
			'name'    => (string) $order->get_meta( self::META_NAME ),
			'address' => (string) $order->get_meta( self::META_ADDRESS ),
		);
	}
}
