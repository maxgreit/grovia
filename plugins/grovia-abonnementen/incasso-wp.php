<?php
/**
 * Mislukte incasso (GRO-110): hooks.
 *
 * - Subscriptions probeert een mislukte incasso niet opnieuw: elke SEPA-poging duurt dagen en kost bij een mislukking
 *   opnieuw stornokosten. De ouder krijgt de standaardmail van Subscriptions met een betaallink (Customer Renewal
 *   Invoice) en betaalt met iDEAL; daarna is het abonnement weer actief.
 * - Een storno (Mollie zet een betaalde order op In de wacht) wordt hetzelfde afgehandeld: de order gaat op Mislukt.
 * - Grovia krijgt per mislukte order één mail (GROVIA_PAUZE_MAIL, anders het beheerdersadres).
 * - Mijn account toont de openstaande order met een knop Nu betalen (mijnaccount.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Geen automatische nieuwe pogingen, ook niet als iemand de instelling aanzet. */
add_filter( 'wcs_is_retry_enabled', '__return_false', 100 );

/** Is deze order (startbedrag of verlenging) van een abonnement van deze plugin? Geeft dat abonnement terug. */
function grovia_abo_abonnement_van_order( $order ) {
	if ( ! $order instanceof WC_Order || ! function_exists( 'wcs_get_subscriptions_for_order' ) ) {
		return null;
	}
	foreach ( wcs_get_subscriptions_for_order( $order, array( 'order_type' => array( 'parent', 'renewal' ) ) ) as $abonnement ) {
		if ( null !== grovia_abo_abonnement_info( $abonnement ) ) {
			return $abonnement;
		}
	}
	return null;
}

/** De mislukte order die de ouder nog moet betalen, of null. Alleen bij een abonnement In de wacht. */
function grovia_abo_open_order( $abonnement ) {
	if ( ! $abonnement || ! $abonnement->has_status( 'on-hold' ) ) {
		return null;
	}
	$orders = $abonnement->get_related_orders( 'all', array( 'parent', 'renewal' ) );
	usort( $orders, fn( $a, $b ) => $b->get_date_created() <=> $a->get_date_created() );
	foreach ( $orders as $order ) {
		if ( $order->has_status( 'failed' ) && $order->needs_payment() ) {
			return $order;
		}
	}
	return null;
}

/** Bedrag in centen, de maand die de order betaalt (Y-m) en of het een storno was. */
function grovia_abo_open_order_info( $order ): array {
	return array(
		'cent'   => (int) round( (float) $order->get_total() * 100 ),
		'maand'  => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m' ) : wp_date( 'Y-m' ),
		'storno' => (bool) $order->get_meta( '_grovia_storno' ),
		'url'    => $order->get_checkout_payment_url(),
	);
}

/* Storno: een betaalde Mollie-order gaat op In de wacht. Op Mislukt zetten, zodat Subscriptions het afhandelt als een mislukte incasso. */
add_action(
	'woocommerce_order_status_changed',
	function ( $order_id, $van, $naar, $order ) {
		if ( ! $order instanceof WC_Order || ! grovia_abo_is_storno( (string) $van, (string) $naar, (string) $order->get_payment_method() ) ) {
			return;
		}
		if ( null === grovia_abo_abonnement_van_order( $order ) ) {
			return;
		}
		$order->update_meta_data( '_grovia_storno', 1 );
		$order->delete_meta_data( '_grovia_incasso_gemeld' ); // een eerder gemelde, later betaalde order opnieuw melden
		$order->update_status( 'failed', 'Grovia: storno (incasso teruggeboekt), order staat weer open voor betaling.' );
	},
	20,
	4
);

/* Mislukte incasso (of storno): Grovia één keer mailen per order en een notitie op het abonnement. */
add_action(
	'woocommerce_subscription_renewal_payment_failed',
	function ( $abonnement, $order ) {
		$info = $abonnement ? grovia_abo_abonnement_info( $abonnement ) : null;
		if ( null === $info || ! $order instanceof WC_Order || $order->get_meta( '_grovia_incasso_gemeld' ) ) {
			return;
		}
		$kind = '';
		foreach ( $abonnement->get_items() as $item ) {
			$kind = (string) $item->get_meta( 'Naam kind' );
		}
		$o    = grovia_abo_open_order_info( $order );
		$mail = grovia_abo_incasso_mail(
			array(
				'kind'           => '' !== $kind ? $kind : 'onbekend',
				'academie'       => GROVIA_ABO_ACADEMIE_NAMEN[ $info['academie'] ] ?? $info['academie'],
				'maand'          => $o['maand'],
				'cent'           => $o['cent'],
				'storno'         => $o['storno'],
				'abonnement'     => (int) $abonnement->get_id(),
				'order'          => (int) $order->get_id(),
				'abonnement_url' => $abonnement->get_edit_order_url(),
				'order_url'      => $order->get_edit_order_url(),
			)
		);
		$verstuurd = wp_mail( defined( 'GROVIA_PAUZE_MAIL' ) ? GROVIA_PAUZE_MAIL : get_option( 'admin_email' ), $mail['onderwerp'], $mail['tekst'] );
		$order->update_meta_data( '_grovia_incasso_gemeld', wp_date( 'Y-m-d H:i:s' ) );
		$order->save();
		$abonnement->add_order_note( sprintf( 'Grovia: %s %s; geen nieuwe poging, de ouder betaalt via de betaallink.', grovia_abo_incasso_tekst( $o['maand'], $o['cent'], $o['storno'] ), $verstuurd ? 'Grovia is gemaild' : 'De mail aan Grovia kon niet worden verstuurd' ) );
	},
	20,
	2
);
