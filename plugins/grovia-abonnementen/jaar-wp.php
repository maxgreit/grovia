<?php
/**
 * Jaarabonnement in WordPress (GRO-125).
 *
 * Het jaarabonnement is een tweede abonnementsplan (jaarlijks, niet uitgelijnd) op dezelfde speler- en keeperproducten.
 * Een abonnement is een jaarabonnement als zijn facturatieperiode 'year' is; een product in de winkelwagen als het
 * gekozen plan jaarlijks is. Het bedrag komt niet uit het plan maar uit de plugin: 40 × de jaarprijs per training
 * (beheerapp, GRO-132), zodat een prijswijziging doorwerkt zoals bij het maandabonnement.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is dit een jaarabonnement? Werkt voor een abonnement (WC_Subscription), een product in de winkelwagen met het
 * gekozen plan, en een regel uit de winkelwagen.
 *
 * @param WC_Subscription|WC_Product|array|null $iets
 */
function grovia_abo_is_jaar( $iets ): bool {
	if ( is_array( $iets ) ) {
		// Regel in de winkelwagen: het gekozen plan ('1_year', …), anders het product met dat plan.
		$plan = (string) ( $iets['wcsatt_data']['active_subscription_scheme'] ?? '' );
		if ( preg_match( '/(^|_)year(_|$)/', $plan ) ) {
			return true;
		}
		return isset( $iets['data'] ) && grovia_abo_is_jaar( $iets['data'] );
	}
	if ( is_object( $iets ) && is_a( $iets, 'WC_Subscription' ) ) {
		return grovia_abo_is_jaar_periode( (string) $iets->get_billing_period() );
	}
	if ( $iets instanceof WC_Product && class_exists( 'WC_Subscriptions_Product' ) && WC_Subscriptions_Product::is_subscription( $iets ) ) {
		return grovia_abo_is_jaar_periode( (string) WC_Subscriptions_Product::get_period( $iets ) );
	}
	return false;
}

/** Jaarbedrag in centen voor een academie en soort: 40 × de jaarprijs per training. */
function grovia_abo_jaar_cent( array $abo ): int {
	return grovia_abo_jaarbedrag( grovia_abo_jaarprijs( $abo['academie'], $abo['soort'] ) );
}

/** "€ 460 per jaar (40 × € 11,50)". */
function grovia_abo_jaar_tekst( array $abo ): string {
	$prijs = grovia_abo_jaarprijs( $abo['academie'], $abo['soort'] );
	return sprintf( '%s per jaar (%d × %s)', grovia_abo_euro( grovia_abo_jaarbedrag( $prijs ) ), GROVIA_ABO_JAAR_TRAININGEN, grovia_abo_euro( $prijs ) );
}

/**
 * Id van het abonnementsplan van een product met deze periode ('month' of 'year'); '' als het product dat plan niet
 * heeft. Een plan zonder periode in de opslag telt als maandplan (zo stonden de producten vóór GRO-125).
 */
function grovia_abo_plan_id_voor( WC_Product $product, string $periode ): string {
	$plannen = $product->get_meta( '_wcsatt_schemes' );
	foreach ( is_array( $plannen ) ? $plannen : array() as $sleutel => $plan ) {
		$p  = (string) ( $plan['subscription_period'] ?? 'month' );
		$id = (string) ( $plan['id'] ?? $sleutel );
		if ( $p === $periode && '' !== $id ) {
			return $id;
		}
	}
	return '';
}

/*
 * Prijs in de winkelwagen (ook de terugkerende): bij een jaarplan 40 × de jaarprijs. Na Subscriptions (die zet de prijs
 * van het plan), daarom een late prioriteit. Het jaarplan moet in het product op "prijs van het product" staan.
 */
add_action(
	'woocommerce_before_calculate_totals',
	function ( $cart ) {
		if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $regel ) {
			$abo = isset( $regel['data'] ) ? grovia_abo_product( $regel['data'] ) : null;
			if ( null !== $abo && grovia_abo_is_jaar( $regel ) ) {
				$regel['data']->set_price( grovia_abo_bedrag( 1, grovia_abo_jaar_cent( $abo ) ) );
			}
		}
	},
	1000
);

/**
 * Verlenging van een jaarabonnement: één regel van 40 × de jaarprijs van vandaag. Geen verrekening bij uitval
 * (besluit Grovia). Aangeroepen vanuit de verlenging in grovia-abonnementen.php.
 */
function grovia_abo_jaar_verlenging( $order, $item, array $abo ): void {
	$cent   = grovia_abo_jaar_cent( $abo );
	$bedrag = grovia_abo_bedrag( 1, $cent );
	$item->set_quantity( 1 );
	$item->set_subtotal( $bedrag );
	$item->set_total( $bedrag );
	$item->save();
	$wat = function_exists( 'grovia_abo_overstap_bezig' ) && grovia_abo_overstap_bezig() ? 'overstap naar jaarabonnement' : 'verlenging jaarabonnement'; // GRO-139
	$order->add_order_note( sprintf( 'Grovia: %s bij %s, %s.', $wat, $abo['academie'], grovia_abo_jaar_tekst( $abo ) ) );
}

/** Eerste verlenging van een jaarabonnement ('Y-m-d H:i:s', GMT): twaalf maanden na de (gekozen) start. */
function grovia_abo_jaar_eerste_verlenging( string $keuze ): string {
	$start = grovia_abo_startdatum( $keuze, wp_date( 'Y-m-d' ) );
	return get_gmt_from_date( grovia_abo_jaar_einde( $start ) . ' ' . wp_date( 'H:i:s' ) );
}
