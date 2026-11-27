<?php
/**
 * Réglages de l'extension exposés à l'API REST de WooCommerce (groupe « expediemalin ») : quand le
 * marchand relie sa boutique, Expédie Malin y écrit la clé et les réseaux par la connexion
 * WooCommerce qu'il vient d'approuver (droit manage_woocommerce, contrôlé par WooCommerce).
 * Sa présence signale aussi à Expédie Malin que l'extension (1.3.0 ou plus) est installée et active.
 *
 * Même rangement que l'onglet Expédie Malin : mêmes options, mêmes valeurs.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_REST_Settings {

	const GROUP = 'expediemalin';

	public static function init() {
		add_filter( 'woocommerce_settings_groups', array( __CLASS__, 'group' ) );
		add_filter( 'woocommerce_settings-' . self::GROUP, array( __CLASS__, 'settings' ) );
	}

	public static function group( $groups ) {
		$groups[] = array(
			'id'          => self::GROUP,
			'label'       => 'Expédie Malin',
			'description' => __( 'Expédie Malin connection and pickup points.', 'expediemalin-point-relais' ),
		);
		return $groups;
	}

	public static function settings( $settings ) {
		$networks = array();
		foreach ( EM_PR_Networks::all() as $key => $network ) {
			if ( $network['available'] ) {
				$networks[ $key ] = $network['method_title'];
			}
		}

		$settings[] = array(
			'id'          => 'expediemalin_pr_api_key',
			'option_key'  => 'expediemalin_pr_api_key',
			'label'       => __( 'Expédie Malin key', 'expediemalin-point-relais' ),
			'description' => '',
			'type'        => 'password',
			'default'     => '',
		);
		$settings[] = array(
			'id'          => 'expediemalin_pr_networks',
			'option_key'  => 'expediemalin_pr_networks',
			'label'       => __( 'Networks offered', 'expediemalin-point-relais' ),
			'description' => '',
			'type'        => 'multiselect',
			'default'     => array( 'mondial_relay' ),
			'options'     => $networks,
		);
		$settings[] = array(
			'id'          => 'expediemalin_pr_packaging_g',
			'option_key'  => 'expediemalin_pr_packaging_g',
			'label'       => __( 'Packaging weight (g)', 'expediemalin-point-relais' ),
			'description' => '',
			'type'        => 'number',
			'default'     => '0',
		);
		return $settings;
	}
}
