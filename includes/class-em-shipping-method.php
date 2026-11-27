<?php
/**
 * Un mode de livraison WooCommerce par réseau, ajouté dans les zones de livraison comme n'importe
 * quel autre mode. Deux façons de fixer le prix :
 * - prix fixe, saisi par le marchand ;
 * - prix réel : le prix de l'étiquette chez Expédie Malin pour ce colis (poids du panier, adresse),
 *   plus un ajustement en euros ou en pourcentage. Le prix fixe sert alors de secours si le prix
 *   réel n'est pas disponible (poids des produits non renseigné, service injoignable).
 * Dans les deux cas : gratuit à partir d'un montant, et mode masqué si le colis est trop lourd.
 */

defined( 'ABSPATH' ) || exit;

abstract class EM_PR_Shipping_Method extends WC_Shipping_Method {

	/** Réseau du mode (clé de EM_PR_Networks::all()). */
	abstract protected function network();

	public function __construct( $instance_id = 0 ) {
		$network                  = EM_PR_Networks::get( $this->network() );
		$this->id                 = EM_PR_Networks::method_id( $this->network() );
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = $network['method_title'];
		$this->method_description = sprintf(
			/* translators: %s: nom du réseau */
			__( 'Your customer chooses their %s pickup point at checkout. The chosen point is sent to Expédie Malin with the order.', 'expediemalin-point-relais' ),
			$network['label']
		);
		$this->supports = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init();
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init() {
		$network                    = EM_PR_Networks::get( $this->network() );
		$this->instance_form_fields = array(
			'title'       => array(
				'title'   => __( 'Name shown to the customer', 'expediemalin-point-relais' ),
				'type'    => 'text',
				'default' => $network['method_title'],
			),
			'pricing'     => array(
				'title'       => __( 'Price', 'expediemalin-point-relais' ),
				'type'        => 'select',
				'class'       => 'wc-enhanced-select',
				'default'     => 'fixed',
				'options'     => array(
					'fixed' => __( 'Fixed price', 'expediemalin-point-relais' ),
					'real'  => __( 'Expédie Malin real price, based on the parcel weight', 'expediemalin-point-relais' ),
				),
				'description' => __( 'Real price: your customer pays what the label costs you at Expédie Malin for this parcel, plus the adjustment below.', 'expediemalin-point-relais' ),
				'desc_tip'    => true,
			),
			'cost'        => array(
				'title'       => __( 'Fixed price', 'expediemalin-point-relais' ),
				'type'        => 'price',
				'placeholder' => '0',
				'description' => __( 'Price paid by your customer. With the real price, it is used as a fallback when the real price is not available (product weight missing, for example).', 'expediemalin-point-relais' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'adjust_type' => array(
				'title'   => __( 'Real price adjustment', 'expediemalin-point-relais' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'amount',
				'options' => array(
					'amount'  => __( 'In euros', 'expediemalin-point-relais' ),
					'percent' => __( 'As a percentage', 'expediemalin-point-relais' ),
				),
			),
			'adjust'      => array(
				'title'       => __( 'Adjustment value', 'expediemalin-point-relais' ),
				'type'        => 'text',
				'placeholder' => '0',
				'description' => __( 'Added to the real price: 1 for 1 € more (or 10 for 10% more). A negative number lowers the price.', 'expediemalin-point-relais' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'tax_status'  => array(
				'title'   => __( 'Tax', 'expediemalin-point-relais' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'expediemalin-point-relais' ),
					'none'    => _x( 'None', 'Tax status', 'expediemalin-point-relais' ),
				),
			),
			'free_above'  => array(
				'title'       => __( 'Free from', 'expediemalin-point-relais' ),
				'type'        => 'price',
				'placeholder' => __( 'never', 'expediemalin-point-relais' ),
				'description' => __( 'Cart amount from which this shipping becomes free. Leave empty to never offer it.', 'expediemalin-point-relais' ),
				'default'     => '',
				'desc_tip'    => true,
			),
		);
		$this->title      = $this->get_option( 'title', $network['method_title'] );
		$this->tax_status = $this->get_option( 'tax_status', 'taxable' );
	}

	public function calculate_shipping( $package = array() ) {
		$network = EM_PR_Networks::get( $this->network() );
		$weight  = EM_PR_Cart::package_weight_kg( $package );

		// Colis trop lourd pour ce réseau : le mode n'est pas proposé.
		if ( ! empty( $network['max_kg'] ) && $weight > (float) $network['max_kg'] ) {
			return;
		}

		$cost    = (float) wc_format_decimal( $this->get_option( 'cost', '0' ) );
		$is_real = false;

		if ( 'real' === $this->get_option( 'pricing', 'fixed' ) && $weight > 0 ) {
			$destination = isset( $package['destination'] ) ? (array) $package['destination'] : array();
			$quote       = EM_PR_API::quote(
				$this->network(),
				$destination['postcode'] ?? '',
				$destination['city'] ?? '',
				$destination['country'] ?? 'FR',
				$weight
			);
			if ( false === $quote ) {
				// Expédie Malin n'a pas d'offre de ce réseau pour ce colis ou cette destination.
				return;
			}
			if ( is_float( $quote ) ) {
				$cost    = $this->adjusted( $quote );
				$is_real = true;
			}
			// Sinon (service injoignable, adresse incomplète) : prix fixe de secours.
		}

		$free_above = $this->get_option( 'free_above', '' );
		if ( '' !== $free_above && null !== $free_above ) {
			$contents = isset( $package['contents_cost'] ) ? (float) $package['contents_cost'] : 0.0;
			if ( $contents >= (float) wc_format_decimal( $free_above ) ) {
				$cost = 0.0;
			}
		}

		$cost = max( 0, $cost );
		// Prix réel = prix TTC de l'étiquette : si le mode est taxable, WooCommerce ajoute la taxe au
		// prix du mode. On retire donc la taxe pour que le client paie exactement le prix calculé.
		if ( $is_real && $cost > 0 && 'taxable' === $this->tax_status && wc_tax_enabled() ) {
			$taxes = WC_Tax::calc_inclusive_tax( $cost, WC_Tax::get_shipping_tax_rates() );
			$cost  = $cost - array_sum( $taxes );
		}

		$this->add_rate(
			array(
				'id'      => $this->get_rate_id(),
				'label'   => $this->title,
				'cost'    => $cost,
				'package' => $package,
			)
		);
	}

	/** Prix réel plus l'ajustement du marchand, arrondi au centime. */
	private function adjusted( $price ) {
		$value = (float) str_replace( ',', '.', (string) $this->get_option( 'adjust', '0' ) );
		$cost  = 'percent' === $this->get_option( 'adjust_type', 'amount' )
			? $price * ( 1 + $value / 100 )
			: $price + $value;
		return round( max( 0, $cost ), 2 );
	}
}

class EM_PR_Shipping_Mondial_Relay extends EM_PR_Shipping_Method {
	protected function network() {
		return 'mondial_relay';
	}
}

class EM_PR_Shipping_Colissimo extends EM_PR_Shipping_Method {
	protected function network() {
		return 'colissimo';
	}
}

class EM_PR_Shipping_Chronopost_Relais extends EM_PR_Shipping_Method {
	protected function network() {
		return 'chronopost_relais';
	}
}

class EM_PR_Shipping_Chronopost_Shop2Shop extends EM_PR_Shipping_Method {
	protected function network() {
		return 'chronopost_shop2shop';
	}
}

class EM_PR_Shipping_Ups extends EM_PR_Shipping_Method {
	protected function network() {
		return 'ups';
	}
}

class EM_PR_Shipping_Colis_Prive extends EM_PR_Shipping_Method {
	protected function network() {
		return 'colis_prive';
	}
}
