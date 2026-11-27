<?php
/**
 * Poids du colis au paiement : produits du panier (unité de la boutique convertie en kg) plus le
 * poids d'emballage réglé dans l'onglet Expédie Malin. Sert au prix réel et au poids maximum par réseau.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Cart {

	/**
	 * Poids en kg du colis, ou 0 si inconnu : un seul produit sans poids et le total serait faux,
	 * donc trop bas. Le prix réel retombe alors sur le prix fixe.
	 */
	public static function package_weight_kg( $package ) {
		$total = 0.0;
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) {
				continue;
			}
			$weight = (float) $product->get_weight();
			if ( $weight <= 0 ) {
				return 0.0;
			}
			$total += wc_get_weight( $weight, 'kg' ) * max( 1, (int) ( $item['quantity'] ?? 1 ) );
		}
		if ( $total <= 0 ) {
			return 0.0;
		}
		return round( $total + EM_PR_Settings::packaging_kg(), 3 );
	}
}
