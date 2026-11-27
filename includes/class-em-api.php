<?php
/**
 * Appel de l'API Expédie Malin, toujours depuis le serveur WordPress : la clé de la boutique
 * ne part jamais dans le navigateur du client.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_API {

	const CACHE_TTL = 900; // 15 min : les points d'un code postal ne bougent pas d'une commande à l'autre.

	/**
	 * @return array|WP_Error Liste de points normalisés (id, name, street, postalCode, city, country, latitude, longitude, openingHours, distanceMeters).
	 */
	public static function search( $network, $postal_code, $city, $country, $use_cache = true ) {
		$key = EM_PR_Settings::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'em_no_key', __( 'Pickup point search is not set up on this store yet.', 'expediemalin-point-relais' ) );
		}

		$body = array(
			'network'    => (string) $network,
			'postalCode' => trim( (string) $postal_code ),
			'city'       => trim( (string) $city ),
			'country'    => strtoupper( trim( (string) $country ) ) ?: 'FR',
		);

		$cache_key = 'em_pr_' . md5( wp_json_encode( $body ) . '|' . md5( $key ) );
		if ( $use_cache ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_remote_post(
			EM_PR_Settings::api_url() . '/api/public/pickup-points/search',
			array(
				'timeout' => 20,
				'headers' => self::headers( $key ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'em_unreachable', __( 'The pickup point service is not responding. Please try again in a moment.', 'expediemalin-point-relais' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 401 === $status || 403 === $status ) {
			return new WP_Error( 'em_bad_key', __( 'Expédie Malin key refused. Copy your store key again from Expédie Malin, E-commerce orders page, “Extension WordPress” button.', 'expediemalin-point-relais' ) );
		}
		if ( 429 === $status ) {
			return new WP_Error( 'em_rate_limited', __( 'Too many searches in a short time. Please try again in a few minutes.', 'expediemalin-point-relais' ) );
		}

		$errors = isset( $data['errors'] ) && is_array( $data['errors'] ) ? $data['errors'] : array();
		if ( $status >= 400 || ! is_array( $data ) || ( ! empty( $errors ) && empty( $data['pickupPoints'] ) ) ) {
			$message = ! empty( $errors[0]['message'] )
				? self::clean_message( $errors[0]['message'] )
				: __( 'The pickup point search failed. Please try again in a moment.', 'expediemalin-point-relais' );
			return new WP_Error( 'em_search_failed', $message );
		}

		$points = array();
		foreach ( (array) ( $data['pickupPoints'] ?? array() ) as $p ) {
			if ( empty( $p['id'] ) ) {
				continue;
			}
			$points[] = array(
				'id'             => (string) $p['id'],
				'name'           => (string) ( $p['name'] ?? '' ),
				'street'         => (string) ( $p['street'] ?? '' ),
				'postalCode'     => (string) ( $p['postalCode'] ?? '' ),
				'city'           => (string) ( $p['city'] ?? '' ),
				'country'        => (string) ( $p['country'] ?? $body['country'] ),
				'latitude'       => isset( $p['latitude'] ) ? (float) $p['latitude'] : null,
				'longitude'      => isset( $p['longitude'] ) ? (float) $p['longitude'] : null,
				'openingHours'   => isset( $p['openingHours'] ) && is_array( $p['openingHours'] ) ? $p['openingHours'] : array(),
				'distanceMeters' => isset( $p['distanceMeters'] ) ? (int) $p['distanceMeters'] : null,
			);
		}

		set_transient( $cache_key, $points, self::CACHE_TTL );
		return $points;
	}

	const QUOTE_TTL       = 1800; // 30 min : le prix d'un même colis vers un même code postal ne bouge pas.
	const QUOTE_ERROR_TTL = 120;  // Service injoignable : on ne le redemande pas à chaque calcul du panier.

	/**
	 * Prix réel Expédie Malin (TTC) d'un réseau pour ce colis.
	 * Tous les réseaux cochés sont demandés d'un coup et gardés ensemble : les modes d'une même
	 * zone ne font qu'un seul appel.
	 *
	 * @return float|false|WP_Error Prix ; false si le réseau n'a pas d'offre pour ce colis ; WP_Error si le prix est indisponible.
	 */
	public static function quote( $network, $postal_code, $city, $country, $weight_kg ) {
		$key = EM_PR_Settings::api_key();
		if ( '' === $key ) {
			return new WP_Error( 'em_no_key', 'no key' );
		}
		$postal_code = trim( (string) $postal_code );
		if ( '' === $postal_code ) {
			return new WP_Error( 'em_no_postcode', 'no postcode' );
		}

		$body = array(
			'networks'   => array_keys( EM_PR_Networks::enabled() ),
			'postalCode' => $postal_code,
			'city'       => trim( (string) $city ),
			'country'    => strtoupper( trim( (string) $country ) ) ?: 'FR',
			'weightKg'   => round( (float) $weight_kg, 2 ),
		);
		$cache_key = 'em_pr_q_' . md5( wp_json_encode( $body ) . '|' . md5( $key ) );

		$quotes = get_transient( $cache_key );
		if ( ! is_array( $quotes ) ) {
			$quotes = self::fetch_quotes( $key, $body );
			set_transient( $cache_key, $quotes, isset( $quotes['_error'] ) ? self::QUOTE_ERROR_TTL : self::QUOTE_TTL );
		}

		if ( isset( $quotes['_error'] ) ) {
			return new WP_Error( 'em_quote_failed', (string) $quotes['_error'] );
		}
		if ( ! array_key_exists( $network, $quotes ) ) {
			return new WP_Error( 'em_quote_missing', 'network not quoted' );
		}
		return null === $quotes[ $network ] ? false : (float) $quotes[ $network ];
	}

	/** @return array<string, float|null> Prix par réseau (null = indisponible), ou array('_error' => message). */
	private static function fetch_quotes( $key, $body ) {
		$response = wp_remote_post(
			EM_PR_Settings::api_url() . '/api/public/pickup-points/quote',
			array(
				'timeout' => 8,
				'headers' => self::headers( $key ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( '_error' => 'unreachable' );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $status >= 400 || ! is_array( $data ) || ! empty( $data['errors'] ) ) {
			$message = ! empty( $data['errors'][0]['message'] ) ? self::clean_message( $data['errors'][0]['message'] ) : 'HTTP ' . $status;
			return array( '_error' => $message );
		}
		$out = array();
		foreach ( (array) ( $data['quotes'] ?? array() ) as $q ) {
			if ( empty( $q['network'] ) ) {
				continue;
			}
			$out[ (string) $q['network'] ] = ! empty( $q['available'] ) && isset( $q['price'] ) ? (float) $q['price'] : null;
		}
		return $out;
	}

	private static function headers( $key ) {
		return array(
			'Content-Type'       => 'application/json',
			'Accept'             => 'application/json',
			'X-Expediemalin-Key' => $key,
			'User-Agent'         => 'ExpedieMalin-PointRelais/' . EXPEDIEMALIN_PR_VERSION . '; ' . home_url(),
		);
	}

	/** Nos messages d'erreur commencent parfois par le champ en cause (« postalCode: … ») : on ne garde que la phrase. */
	private static function clean_message( $message ) {
		return preg_replace( '/^[a-zA-Z]+:\s*/', '', (string) $message );
	}
}
