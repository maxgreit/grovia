<?php
/**
 * Verrekening bij uitval (GRO-121): bijhouden wat gefactureerd is, korting op de verlenging, en een lijst met tegoed
 * van abonnementen zonder volgende incasso (dat tegoed wordt niet vergoed; besluit Max, 8 december).
 *
 * Meta op het abonnement:
 *   _grovia_gefactureerd  maand (Y-m) => lesdatums die in rekening zijn gebracht
 *   _grovia_verrekend     lesdatums waarvoor al korting is gegeven
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Uitgevallen lessen van een academie uit de kopie van de beheerapp: datum => reden. */
function grovia_abo_uitgevallen( string $academie ): array {
	$optie = get_option( 'grovia_abo_uitgevallen' );
	return is_array( $optie ) && isset( $optie[ $academie ] ) && is_array( $optie[ $academie ] ) ? $optie[ $academie ] : array();
}

/**
 * Uitval voor één abonnement: de uitgevallen lessen van de academie plus de betaalde trainingen die in een (later)
 * goedgekeurde pauze vallen, met reden "Pauze" (GRO-112). Uitval gaat voor.
 */
function grovia_abo_uitval_voor( $subscription, string $academie, array $gefactureerd ): array {
	$betaald = array();
	foreach ( $gefactureerd as $datums ) {
		$betaald = array_merge( $betaald, (array) $datums );
	}
	return grovia_abo_uitgevallen( $academie ) + grovia_abo_pauze_als_uitval( $betaald, grovia_abo_pauzes_van( $subscription ) );
}

/** Gefactureerde datums van een maand op het abonnement vastleggen. */
function grovia_abo_leg_gefactureerd_vast( $subscription, string $maand, array $datums ): void {
	$huidig = $subscription->get_meta( '_grovia_gefactureerd' );
	$subscription->update_meta_data( '_grovia_gefactureerd', grovia_abo_gefactureerd_bij( is_array( $huidig ) ? $huidig : array(), $maand, $datums ) );
	$subscription->save();
}

/** Nog openstaand tegoed (datums) van een abonnement, voor de lijst. */
function grovia_abo_open_tegoed( $subscription, string $academie ): array {
	$gefactureerd = $subscription->get_meta( '_grovia_gefactureerd' );
	$gefactureerd = is_array( $gefactureerd ) ? $gefactureerd : array();
	$verrekend    = $subscription->get_meta( '_grovia_verrekend' );
	return grovia_abo_te_verrekenen(
		$gefactureerd,
		grovia_abo_uitval_voor( $subscription, $academie, $gefactureerd ),
		is_array( $verrekend ) ? $verrekend : array(),
		'9999-12'
	);
}

/**
 * Bij een verlenging: eerst de korting voor eerder gefactureerde lessen die uitvielen, dan deze maand vastleggen.
 * Wordt aangeroepen vanuit de verlenging in grovia-abonnementen.php (per abonnementsregel).
 */
function grovia_abo_verreken_bij_verlenging( $order, $subscription, array $abo, string $maand, int $aantal, array $lessen ): void {
	$gefactureerd = $subscription->get_meta( '_grovia_gefactureerd' );
	$verrekend    = $subscription->get_meta( '_grovia_verrekend' );
	$gefactureerd = is_array( $gefactureerd ) ? $gefactureerd : array();
	$verrekend    = is_array( $verrekend ) ? $verrekend : array();
	$uitgevallen  = grovia_abo_uitval_voor( $subscription, $abo['academie'], $gefactureerd );

	$korting = grovia_abo_korting_deze_maand( grovia_abo_te_verrekenen( $gefactureerd, $uitgevallen, $verrekend, $maand ), $aantal );
	if ( $korting ) {
		$bedrag = count( $korting ) * $abo['prijs_cent'];
		$regel  = new WC_Order_Item_Fee();
		$regel->set_name( grovia_abo_korting_tekst( $korting, $uitgevallen ) );
		$regel->set_tax_status( 'none' );
		$regel->set_amount( (string) ( -$bedrag / 100 ) );
		$regel->set_total( (string) ( -$bedrag / 100 ) );
		$order->add_item( $regel );
		$order->add_order_note( sprintf( 'Grovia: %s, € %s.', grovia_abo_korting_tekst( $korting, $uitgevallen ), number_format( $bedrag / 100, 2, ',', '' ) ) );
		$order->update_meta_data( '_grovia_korting_datums', $korting ); // terug als deze order geannuleerd wordt
		$subscription->update_meta_data( '_grovia_verrekend', grovia_abo_verrekend_bij( $verrekend, $korting ) );
	}
	$subscription->update_meta_data(
		'_grovia_gefactureerd',
		grovia_abo_gefactureerd_bij( $gefactureerd, $maand, grovia_abo_datums_in_maand( $lessen[ $abo['academie'] ] ?? array(), $maand, null ) )
	);
	$subscription->save();
}

/* Wordt een verlengingsorder met korting geannuleerd, dan is de korting niet gebruikt: weer openzetten. */
add_action(
	'woocommerce_order_status_cancelled',
	function ( $order_id ) {
		$order   = wc_get_order( $order_id );
		$korting = $order ? $order->get_meta( '_grovia_korting_datums' ) : null;
		if ( ! is_array( $korting ) || ! $korting || ! function_exists( 'wcs_get_subscriptions_for_renewal_order' ) ) {
			return;
		}
		foreach ( wcs_get_subscriptions_for_renewal_order( $order ) as $subscription ) {
			$verrekend = $subscription->get_meta( '_grovia_verrekend' );
			$subscription->update_meta_data( '_grovia_verrekend', array_values( array_diff( is_array( $verrekend ) ? $verrekend : array(), $korting ) ) );
			$subscription->save();
			$subscription->add_order_note( sprintf( 'Grovia: verlenging #%d geannuleerd, korting voor %d training(en) staat weer open.', $order->get_id(), count( $korting ) ) );
		}
		$order->delete_meta_data( '_grovia_korting_datums' );
		$order->save();
	}
);

/*
 * Startbedrag: vastleggen welke lessen het abonnement bij het afsluiten betaalt (na de verschuiving van de 1e verlenging).
 * Niet bij een jaarabonnement: daar wordt uitval niet verrekend (GRO-125), dus komt het ook nooit in "Tegoed uit uitval".
 */
add_action(
	'woocommerce_checkout_subscription_created',
	function ( $subscription ) {
		if ( grovia_abo_is_jaar( $subscription ) ) {
			return;
		}
		foreach ( $subscription->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			$keuze  = (string) ( $item->get_meta( '_grovia_start_keuze' ) ?: 'nu' ); // GRO-134
			$vanaf  = grovia_abo_startdatum( $keuze, wp_date( 'Y-m-d' ) );
			$maand  = grovia_abo_startup_voor( $abo, $keuze )['maand'];
			$datums = grovia_abo_datums_in_maand( grovia_abo_lessen()[ $abo['academie'] ] ?? array(), $maand, substr( $vanaf, 0, 7 ) === $maand ? $vanaf : null );
			grovia_abo_leg_gefactureerd_vast( $subscription, $maand, $datums );
			return;
		}
	},
	20
);

/* Lijst "Tegoed uit uitval": abonnementen zonder volgende incasso met nog niet verrekende korting. */
add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Tegoed uit uitval', 'Tegoed uit uitval', 'manage_woocommerce', 'grovia-tegoed', 'grovia_abo_tegoed_pagina' );
	},
	60
);

function grovia_abo_tegoed_pagina(): void {
	$abonnementen = function_exists( 'wcs_get_subscriptions' )
		? wcs_get_subscriptions( array( 'subscription_status' => array( 'cancelled', 'expired', 'on-hold', 'pending-cancel' ), 'subscriptions_per_page' => -1 ) )
		: array();
	echo '<div class="wrap"><h1>Tegoed uit uitval</h1>';
	echo '<p>Abonnementen zonder volgende incasso met trainingen die betaald zijn maar uitvielen. Dit tegoed wordt niet automatisch vergoed. Gepauzeerde abonnementen krijgen het bij de volgende incasso alsnog.</p>';
	echo '<table class="widefat striped"><thead><tr><th>Abonnement</th><th>Kind</th><th>Academie</th><th>Status</th><th>Uitgevallen trainingen</th><th>Bedrag</th></tr></thead><tbody>';
	$rijen = 0;
	foreach ( $abonnementen as $abonnement ) {
		foreach ( $abonnement->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			$open = grovia_abo_open_tegoed( $abonnement, $abo['academie'] );
			if ( ! $open ) {
				continue;
			}
			$rijen++;
			printf(
				'<tr><td><a href="%s">#%d</a></td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_url( $abonnement->get_edit_order_url() ),
				(int) $abonnement->get_id(),
				esc_html( (string) $item->get_meta( 'Naam kind' ) ),
				esc_html( GROVIA_ABO_ACADEMIE_NAMEN[ $abo['academie'] ] ?? $abo['academie'] ),
				esc_html( wcs_get_subscription_status_name( $abonnement->get_status() ) ),
				esc_html( grovia_abo_korting_tekst( $open, grovia_abo_uitval_voor( $abonnement, $abo['academie'], (array) $abonnement->get_meta( '_grovia_gefactureerd' ) ) ) ),
				esc_html( grovia_abo_euro( count( $open ) * $abo['prijs_cent'] ) )
			);
		}
	}
	if ( ! $rijen ) {
		echo '<tr><td colspan="6">Geen openstaand tegoed.</td></tr>';
	}
	echo '</tbody></table></div>';
}
