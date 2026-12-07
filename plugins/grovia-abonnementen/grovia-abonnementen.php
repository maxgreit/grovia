<?php
/**
 * Plugin Name: Grovia Abonnementen
 * Description: Maandabonnementen per training (GRO-107): het maandbedrag volgt het aantal trainingen, met een start-up fee voor de rest van de lopende maand.
 * Version: 0.2.0
 * Author: Grovia
 * Requires Plugins: woocommerce, woocommerce-subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rooster.php';

/*
 * Startwaarde zolang de optie grovia_abo_lessen leeg is. GRO-132 vult die optie vanuit de beheerapp (Azure SQL).
 * Trainingsdagen KA en SVW zijn voorlopig (mock-ups), te bevestigen door Grovia.
 */
const GROVIA_ABO_TRAININGSDAGEN = array(
	'SU'  => 1, // maandag
	'KA'  => 3, // woensdag (voorlopig)
	'SVW' => 6, // zaterdag (voorlopig)
);
const GROVIA_ABO_ZOMERSTOP      = array( 7 ); // juli, zoals ZOMERMAANDEN in de beheerapp
const GROVIA_ABO_UITVAL         = array();    // academiecode => [ 'Y-m-d', … ]
const GROVIA_ABO_TARIEVEN       = array(     // centen per training (ADR-025)
	'KA'  => array( 'speler' => 1275, 'keeper' => 1475 ),
	'SU'  => array( 'speler' => 1275, 'keeper' => 1475 ),
	'SVW' => array( 'speler' => 1275, 'keeper' => 1475 ),
);

/** Lesdata: de optie als die gevuld is, anders de startwaarde voor dertien maanden vanaf de lopende maand. */
function grovia_abo_lessen(): array {
	$optie = get_option( 'grovia_abo_lessen' );
	if ( is_array( $optie ) && $optie ) {
		return $optie;
	}
	return grovia_abo_genereer_lessen( GROVIA_ABO_TRAININGSDAGEN, GROVIA_ABO_ZOMERSTOP, GROVIA_ABO_UITVAL, wp_date( 'Y-m-d' ), 13 );
}

/** Tarieven: de optie als die gevuld is, anders de startwaarde. */
function grovia_abo_tarieven(): array {
	$optie = get_option( 'grovia_abo_tarieven' );
	return is_array( $optie ) && $optie ? $optie : GROVIA_ABO_TARIEVEN;
}

/** Academie, soort en prijs van een product, of null als het geen abonnementsproduct is. */
function grovia_abo_product( $product ): ?array {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$id    = $product->get_parent_id() ?: $product->get_id();
	$slugs = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'slugs' ) );
	$info  = is_wp_error( $slugs ) ? null : grovia_abo_product_info( $slugs );
	if ( null === $info ) {
		return null;
	}
	$prijs = grovia_abo_prijs_cent( grovia_abo_tarieven(), $info['academie'], $info['soort'] );
	return null === $prijs ? null : $info + array( 'prijs_cent' => $prijs );
}

/*
 * Verlenging: bedrag = trainingen in de maand × prijs. De verlenging draait op de 1e van de maand die hij betaalt,
 * dus de maand van vandaag. Het abonnement zelf houdt zijn basisbedrag; alleen de verlengingsorder verandert.
 */
add_filter(
	'wcs_renewal_order_created',
	function ( $order, $subscription ) {
		$maand   = wp_date( 'Y-m' );
		$lessen  = grovia_abo_lessen();
		$gewijzigd = false;

		foreach ( $order->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			$aantal = grovia_abo_trainingen( $lessen, $abo['academie'], $maand );
			$bedrag = grovia_abo_bedrag( $aantal, $abo['prijs_cent'] );
			$item->set_quantity( max( 1, $aantal ) ); // aantal 0 (zomerstop) tonen we als 1 regel van € 0
			$item->set_subtotal( $bedrag );
			$item->set_total( $bedrag );
			$item->save();
			$order->add_order_note(
				sprintf(
					'Grovia: %d training(en) in %s bij %s × € %s = € %s.',
					$aantal,
					$maand,
					$abo['academie'],
					number_format( $abo['prijs_cent'] / 100, 2, ',', '' ),
					number_format( (float) $bedrag, 2, ',', '' )
				)
			);
			$gewijzigd = true;
		}

		if ( $gewijzigd ) {
			$order->calculate_totals();
			$order->save();
		}
		return $order;
	},
	10,
	2
);

/** Wat de start-up fee van dit abonnement vandaag betaalt: [ 'maand' => 'Y-m', 'aantal' => n ]. */
function grovia_abo_startup_vandaag( array $abo ): array {
	return grovia_abo_startup( grovia_abo_lessen(), $abo['academie'], wp_date( 'Y-m-d' ) );
}

/*
 * Start-up fee: de resterende trainingen van de lopende maand (vanaf vandaag) × prijs; is er deze maand niets meer,
 * dan de trainingen van de volgende maand. Met "Charge on the next billing date" is dit de eerste betaling.
 */
add_filter(
	'woocommerce_subscriptions_product_sign_up_fee',
	function ( $fee, $product ) {
		$abo = grovia_abo_product( $product );
		if ( null === $abo ) {
			return $fee;
		}
		return grovia_abo_bedrag( grovia_abo_startup_vandaag( $abo )['aantal'], $abo['prijs_cent'] );
	},
	10,
	2
);

/*
 * Eerste verlenging pas na de maand die de start-up fee al betaalt: bij een start-up fee voor de volgende maand, en
 * bij afsluiten op de 1e (dan dekt de start-up fee de hele maand). Zonder dit zou die maand twee keer betaald worden.
 * In de winkelwagen (toont "First renewal" goed en geeft de datum door aan het abonnement) ...
 */
add_filter(
	'wcs_recurring_cart_next_payment_date',
	function ( $datum, $recurring_cart, $product ) {
		$abo = grovia_abo_product( $product );
		if ( null === $abo || ! is_string( $datum ) ) {
			return $datum;
		}
		return grovia_abo_volgende_betaling( $datum, grovia_abo_startup_vandaag( $abo )['maand'] ) ?? $datum;
	},
	20,
	3
);

/* ... en als vangnet op het abonnement zelf, direct na het aanmaken bij het afrekenen. */
add_action(
	'woocommerce_checkout_subscription_created',
	function ( $subscription ) {
		foreach ( $subscription->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			$gedekt = grovia_abo_startup_vandaag( $abo )['maand'];
			$nieuw  = grovia_abo_volgende_betaling( (string) $subscription->get_date( 'next_payment' ), $gedekt );
			if ( null !== $nieuw ) {
				$subscription->update_dates( array( 'next_payment' => $nieuw ) );
				$subscription->add_order_note( sprintf( 'Grovia: start-up fee dekt %s, eerste verlenging verschoven naar %s.', $gedekt, substr( $nieuw, 0, 10 ) ) );
			}
			return;
		}
	}
);
