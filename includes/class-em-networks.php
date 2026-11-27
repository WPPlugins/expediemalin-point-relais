<?php
/**
 * Réseaux de points relais. Chaque réseau coché par le marchand devient un mode de livraison ; la
 * recherche, l'enregistrement dans la commande et l'import dans l'app suivent le réseau en paramètre.
 * Ajouter un réseau = une entrée ici, une classe de mode de livraison et le réseau ouvert côté API
 * (Core.Constants.PickupNetworks).
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Networks {

	/**
	 * Clé = identifiant du réseau envoyé à l'API et enregistré dans la commande.
	 * max_kg : poids maximum d'un colis dans ce réseau (null = aucune limite connue ici). Mêmes valeurs
	 * que l'API (Carriers:ParcelLimits:Rules) ; au-delà, le mode n'est pas proposé au paiement.
	 *
	 * @return array<string, array{label:string, method_title:string, class:string, available:bool, max_kg:int|null}>
	 */
	public static function all() {
		return array(
			'mondial_relay'        => array(
				'label'        => 'Mondial Relay',
				'method_title' => __( 'Mondial Relay pickup point', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Mondial_Relay',
				'available'    => true,
				'max_kg'       => 30,
			),
			'colissimo'            => array(
				'label'        => 'Colissimo',
				'method_title' => __( 'Colissimo pickup point', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Colissimo',
				'available'    => true,
				'max_kg'       => 20,
			),
			'chronopost_relais'    => array(
				'label'        => 'Chronopost',
				'method_title' => __( 'Chronopost Chrono Relais', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Chronopost_Relais',
				'available'    => true,
				'max_kg'       => 20,
			),
			'chronopost_shop2shop' => array(
				'label'        => 'Chronopost Shop2Shop',
				'method_title' => __( 'Chronopost Shop2Shop', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Chronopost_Shop2Shop',
				'available'    => true,
				'max_kg'       => 20,
			),
			'ups'                  => array(
				'label'        => 'UPS',
				'method_title' => __( 'UPS Access Point', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Ups',
				'available'    => true,
				'max_kg'       => 20,
			),
			'colis_prive'          => array(
				'label'        => 'Colis Privé',
				'method_title' => __( 'Colis Privé pickup point', 'expediemalin-point-relais' ),
				'class'        => 'EM_PR_Shipping_Colis_Prive',
				'available'    => true,
				'max_kg'       => null,
			),
		);
	}

	/** Réseaux proposés par l'extension ET cochés par le marchand. */
	public static function enabled() {
		$checked = (array) get_option( 'expediemalin_pr_networks', array( 'mondial_relay' ) );
		$out     = array();
		foreach ( self::all() as $key => $network ) {
			if ( $network['available'] && in_array( $key, $checked, true ) ) {
				$out[ $key ] = $network;
			}
		}
		return $out;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** Identifiant WooCommerce du mode de livraison d'un réseau (ex. « expediemalin_mondial_relay »). */
	public static function method_id( $network ) {
		return 'expediemalin_' . $network;
	}

	/**
	 * Réseau d'un identifiant de tarif choisi au paiement (« expediemalin_mondial_relay:3 »), sinon null.
	 */
	public static function network_from_rate_id( $rate_id ) {
		$method = strtok( (string) $rate_id, ':' );
		foreach ( array_keys( self::all() ) as $key ) {
			if ( self::method_id( $key ) === $method ) {
				return $key;
			}
		}
		return null;
	}

	public static function load_shipping_methods() {
		require_once EXPEDIEMALIN_PR_DIR . 'includes/class-em-shipping-method.php';
	}

	public static function register_shipping_methods( $methods ) {
		if ( ! class_exists( 'EM_PR_Shipping_Method' ) ) {
			self::load_shipping_methods();
		}
		foreach ( self::enabled() as $key => $network ) {
			if ( class_exists( $network['class'] ) ) {
				$methods[ self::method_id( $key ) ] = $network['class'];
			}
		}
		return $methods;
	}
}
