<?php
/**
 * Recherche et choix du point, communs au paiement classique et au paiement en blocs :
 * deux appels wc-ajax, le point choisi est gardé dans la session WooCommerce du client.
 * Le client n'envoie que l'identifiant du point : nom et adresse viennent toujours de notre
 * dernière recherche, jamais du navigateur.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Selection {

	const SESSION_POINT   = 'expediemalin_pr_point';
	const SESSION_RESULTS = 'expediemalin_pr_results';
	const NONCE           = 'expediemalin-pr';
	/** Dernier point de chaque réseau d'un acheteur connecté (métadonnée de son compte WordPress). */
	const USER_META       = '_expediemalin_last_pickup';
	/** Au-delà, un point retenu n'est plus proposé : il a pu fermer. */
	const REMEMBER_DAYS   = 180;

	public static function init() {
		add_action( 'wc_ajax_expediemalin_pr_search', array( __CLASS__, 'ajax_search' ) );
		add_action( 'wc_ajax_expediemalin_pr_select', array( __CLASS__, 'ajax_select' ) );
	}

	public static function ajax_search() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			self::expired();
		}
		self::require_session();

		$network = sanitize_key( wp_unslash( $_POST['network'] ?? '' ) );
		if ( ! isset( EM_PR_Networks::enabled()[ $network ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This shipping method is not available.', 'expediemalin-point-relais' ) ), 400 );
		}

		$postal_code = sanitize_text_field( wp_unslash( $_POST['postalCode'] ?? '' ) );
		$city        = sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) );
		$country     = sanitize_text_field( wp_unslash( $_POST['country'] ?? 'FR' ) );

		if ( '' === trim( $postal_code ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a postcode to find pickup points.', 'expediemalin-point-relais' ) ), 400 );
		}

		$points = EM_PR_API::search( $network, $postal_code, $city, $country );
		if ( is_wp_error( $points ) ) {
			wp_send_json_error( array( 'message' => $points->get_error_message() ), 502 );
		}

		// Résultats gardés pour que le choix ne repose que sur nos données.
		$results = (array) WC()->session->get( self::SESSION_RESULTS, array() );
		foreach ( $points as $p ) {
			$results[ $network . '|' . $p['id'] ] = array_merge( $p, array( 'network' => $network ) );
		}
		// Garde-fou : la session ne doit pas grossir sans fin si le client cherche longtemps.
		if ( count( $results ) > 200 ) {
			$results = array_slice( $results, -200, null, true );
		}
		WC()->session->set( self::SESSION_RESULTS, $results );

		wp_send_json_success(
			array(
				'points'   => $points,
				'selected' => self::selected_point( $network ),
			)
		);
	}

	public static function ajax_select() {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			self::expired();
		}
		self::require_session();

		$network = sanitize_key( wp_unslash( $_POST['network'] ?? '' ) );
		$id      = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
		$results = (array) WC()->session->get( self::SESSION_RESULTS, array() );
		$key     = $network . '|' . $id;

		if ( ! isset( $results[ $key ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This pickup point is no longer available. Please search again.', 'expediemalin-point-relais' ) ), 400 );
		}

		WC()->session->set( self::SESSION_POINT, $results[ $key ] );
		wp_send_json_success( array( 'selected' => $results[ $key ] ) );
	}

	/** Point choisi pour ce réseau, sinon le dernier point de l'acheteur connecté pour ce réseau, sinon null. */
	public static function selected_point( $network ) {
		if ( ! WC()->session ) {
			return null;
		}
		$point = WC()->session->get( self::SESSION_POINT );
		if ( is_array( $point ) && ( $point['network'] ?? '' ) === $network ) {
			return $point;
		}
		$remembered = self::remembered_points();
		return $remembered[ $network ] ?? null;
	}

	/**
	 * Derniers points de l'acheteur connecté, par réseau (récents seulement).
	 *
	 * @return array<string, array>
	 */
	public static function remembered_points() {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return array();
		}
		$out = array();
		foreach ( (array) get_user_meta( $user_id, self::USER_META, true ) as $network => $point ) {
			if ( ! is_array( $point ) || empty( $point['id'] ) || ! isset( EM_PR_Networks::enabled()[ $network ] ) ) {
				continue;
			}
			if ( ( (int) ( $point['savedAt'] ?? 0 ) ) < time() - self::REMEMBER_DAYS * DAY_IN_SECONDS ) {
				continue;
			}
			$out[ $network ] = $point;
		}
		return $out;
	}

	/** Retient le point de cette commande pour la prochaine commande de l'acheteur. */
	public static function remember( $user_id, $network, $point ) {
		if ( ! $user_id || empty( $point['id'] ) ) {
			return;
		}
		$all             = (array) get_user_meta( $user_id, self::USER_META, true );
		$all[ $network ] = array_merge(
			array_intersect_key( $point, array_flip( array( 'id', 'name', 'street', 'postalCode', 'city', 'country', 'latitude', 'longitude', 'openingHours' ) ) ),
			array(
				'network' => $network,
				'savedAt' => time(),
			)
		);
		update_user_meta( $user_id, self::USER_META, $all );
	}

	public static function clear() {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_POINT, null );
			WC()->session->set( self::SESSION_RESULTS, null );
		}
	}

	/** Réseau du mode de livraison choisi, si c'est l'un des nôtres. */
	public static function chosen_network() {
		$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		foreach ( $chosen as $rate_id ) {
			$network = EM_PR_Networks::network_from_rate_id( $rate_id );
			if ( $network ) {
				return $network;
			}
		}
		return null;
	}

	/** Une ligne d'adresse lisible (admin, email, page de remerciement). */
	public static function format_address( $point ) {
		$parts = array_filter(
			array(
				$point['street'] ?? '',
				trim( ( $point['postalCode'] ?? '' ) . ' ' . ( $point['city'] ?? '' ) ),
				( isset( $point['country'] ) && 'FR' !== $point['country'] ) ? $point['country'] : '',
			)
		);
		return implode( ', ', $parts );
	}

	private static function expired() {
		wp_send_json_error( array( 'message' => __( 'The page has expired. Reload it and choose your pickup point again.', 'expediemalin-point-relais' ) ), 403 );
	}

	private static function require_session() {
		if ( ! WC()->session ) {
			wp_send_json_error( array( 'message' => __( 'Session not found. Please reload the page.', 'expediemalin-point-relais' ) ), 400 );
		}
	}
}
