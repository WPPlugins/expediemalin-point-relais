<?php
/**
 * Affichage dans la commande : point relais choisi (admin, emails, page de remerciement, compte
 * client), suivi du colis posé par Expédie Malin quand l'étiquette est faite (emails au client et
 * « Mon compte »), et bouton « Expédier avec Expédie Malin » dans l'admin.
 */

defined( 'ABSPATH' ) || exit;

class EM_PR_Order_Display {

	/** Suivi écrit par Expédie Malin en passant la commande « Terminée ». Ne pas renommer (API : WooCommerceProvider). */
	const META_TRACKING_NUMBER  = '_expediemalin_tracking_number';
	const META_TRACKING_URL     = '_expediemalin_tracking_url';
	const META_TRACKING_CARRIER = '_expediemalin_tracking_carrier';

	public static function init() {
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email' ), 10, 4 );
		add_action( 'woocommerce_order_details_after_customer_details', array( __CLASS__, 'customer' ) );
		// Page de remerciement en blocs : le hook ci-dessus n'y passe pas.
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'customer' ), 5 );
	}

	/** Déjà affiché sur cette page (classique : les deux hooks passent). */
	private static $shown = false;

	/** Suivi du colis de la commande, sinon null. */
	public static function tracking( $order ) {
		$number = trim( (string) $order->get_meta( self::META_TRACKING_NUMBER ) );
		if ( '' === $number ) {
			return null;
		}
		$url = trim( (string) $order->get_meta( self::META_TRACKING_URL ) );
		return array(
			'number'  => $number,
			'url'     => ( '' !== $url && 0 === strpos( $url, 'https://' ) ) ? $url : '',
			'carrier' => trim( (string) $order->get_meta( self::META_TRACKING_CARRIER ) ),
		);
	}

	/** Lien vers cette commande dans Expédie Malin, ou '' si la clé n'est pas réglée. */
	public static function app_link( $order ) {
		$store_id = EM_PR_Settings::store_id();
		if ( '' === $store_id ) {
			return '';
		}
		return add_query_arg(
			array(
				'boutique' => $store_id,
				'commande' => $order->get_id(),
			),
			EM_PR_Settings::app_url() . '/dashboard/ecommerce'
		);
	}

	public static function admin( $order ) {
		$point    = EM_PR_Checkout::order_point( $order );
		$tracking = self::tracking( $order );
		$link     = self::app_link( $order );

		echo '<div class="em-pr-admin" style="clear:both;padding-top:8px;">';
		if ( $point ) {
			echo '<h3>' . esc_html__( 'Pickup point chosen by the customer', 'expediemalin-point-relais' ) . '</h3>';
			echo '<p><strong>' . esc_html( $point['label'] . ' : ' . $point['name'] ) . '</strong><br>';
			echo esc_html( $point['address'] ) . '<br>';
			echo esc_html__( 'Pickup point ID:', 'expediemalin-point-relais' ) . ' ' . esc_html( $point['id'] ) . '</p>';
		}
		if ( $tracking ) {
			echo '<h3>' . esc_html__( 'Parcel tracking', 'expediemalin-point-relais' ) . '</h3><p>';
			echo esc_html( trim( $tracking['carrier'] . ' ' . $tracking['number'] ) );
			if ( $tracking['url'] ) {
				echo '<br><a href="' . esc_url( $tracking['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'View tracking', 'expediemalin-point-relais' ) . '</a>';
			}
			echo '</p>';
		}
		if ( $link ) {
			$label = $tracking ? __( 'View in Expédie Malin', 'expediemalin-point-relais' ) : __( 'Ship with Expédie Malin', 'expediemalin-point-relais' );
			echo '<p><a class="button' . ( $tracking ? '' : ' button-primary' ) . '" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html( $label ) . '</a></p>';
		}
		echo '</div>';
	}

	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		$point = EM_PR_Checkout::order_point( $order );
		// Le suivi ne concerne que l'acheteur : jamais dans les emails envoyés à la boutique.
		$tracking = $sent_to_admin ? null : self::tracking( $order );
		if ( ! $point && ! $tracking ) {
			return;
		}

		if ( $plain_text ) {
			if ( $tracking ) {
				echo "\n" . esc_html__( 'Track your parcel', 'expediemalin-point-relais' ) . "\n";
				echo esc_html( trim( $tracking['carrier'] . ' ' . $tracking['number'] ) ) . "\n";
				if ( $tracking['url'] ) {
					echo esc_url_raw( $tracking['url'] ) . "\n";
				}
			}
			if ( $point ) {
				echo "\n" . esc_html__( 'Delivery pickup point', 'expediemalin-point-relais' ) . "\n";
				echo esc_html( $point['label'] . ' : ' . $point['name'] ) . "\n" . esc_html( $point['address'] ) . "\n";
			}
			echo "\n";
			return;
		}

		if ( $tracking ) {
			echo '<h2>' . esc_html__( 'Track your parcel', 'expediemalin-point-relais' ) . '</h2>';
			echo '<p style="margin-bottom:24px;">' . esc_html( trim( $tracking['carrier'] . ' ' . $tracking['number'] ) );
			if ( $tracking['url'] ) {
				echo '<br><a href="' . esc_url( $tracking['url'] ) . '">' . esc_html__( 'Track my parcel', 'expediemalin-point-relais' ) . '</a>';
			}
			echo '</p>';
		}
		if ( $point ) {
			echo '<h2>' . esc_html__( 'Delivery pickup point', 'expediemalin-point-relais' ) . '</h2>';
			echo '<p style="margin-bottom:24px;"><strong>' . esc_html( $point['label'] . ' : ' . $point['name'] ) . '</strong><br>' . esc_html( $point['address'] ) . '</p>';
		}
	}

	public static function customer( $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order || self::$shown ) {
			return;
		}
		$point    = EM_PR_Checkout::order_point( $order );
		$tracking = self::tracking( $order );
		if ( ! $point && ! $tracking ) {
			return;
		}
		self::$shown = true;

		if ( $tracking ) {
			echo '<section class="em-pr-customer em-pr-tracking" style="margin-bottom:2em;"><h2 class="woocommerce-column__title">' . esc_html__( 'Track your parcel', 'expediemalin-point-relais' ) . '</h2><p>';
			echo esc_html( trim( $tracking['carrier'] . ' ' . $tracking['number'] ) );
			if ( $tracking['url'] ) {
				echo '<br><a href="' . esc_url( $tracking['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Track my parcel', 'expediemalin-point-relais' ) . '</a>';
			}
			echo '</p></section>';
		}
		if ( $point ) {
			echo '<section class="em-pr-customer"><h2 class="woocommerce-column__title">' . esc_html__( 'Delivery pickup point', 'expediemalin-point-relais' ) . '</h2>';
			echo '<address><strong>' . esc_html( $point['label'] . ' : ' . $point['name'] ) . '</strong><br>' . esc_html( $point['address'] ) . '</address></section>';
		}
	}
}
