<?php
/**
 * Overstap van maand- naar jaarabonnement in WordPress (GRO-139).
 *
 * Een eigen wissel, geen "switch" van Subscriptions (die rekent zelf naar rato; dat staat hier uit). Hetzelfde
 * abonnement, kind en mandaat krijgt facturatieperiode 'year'; de volgende verlenging wordt de start van het jaar plus
 * twaalf maanden. Direct daarna maakt de plugin een verlengingsorder van 40 × de jaarprijs met het open tegoed uit uitval
 * als kortingsregel, en laat de betaalmethode van het abonnement die incasseren (Mollie: via het mandaat). Mislukt de
 * incasso, dan loopt het zoals elke mislukte incasso (GRO-110): In de wacht, betaallink naar de ouder.
 *
 * Meta op het abonnement: _grovia_overstap = [ datum, jaarstart, verlenging, order, korting_datums ].
 * Meta op de order: _grovia_overstap = 1 (en _grovia_korting_datums, zodat een geannuleerde order het tegoed teruggeeft).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bezig met een overstap? Dan noemt de verlengingsorder zich zo (zie grovia_abo_jaar_verlenging). */
function grovia_abo_overstap_bezig( ?bool $zet = null ): bool {
	static $bezig = false;
	if ( null !== $zet ) {
		$bezig = $zet;
	}
	return $bezig;
}

/** Heeft het product van dit abonnement een jaarplan? Zonder jaarplan biedt Grovia het jaar (nog) niet aan. */
function grovia_abo_overstap_aangeboden( $abonnement ): bool {
	foreach ( $abonnement->get_items() as $item ) {
		$product = $item->get_product();
		if ( $product && null !== grovia_abo_product( $product ) ) {
			$hoofd = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
			return '' !== grovia_abo_plan_id_voor( $product, 'year' ) || ( $hoofd && '' !== grovia_abo_plan_id_voor( $hoofd, 'year' ) );
		}
	}
	return false;
}

/** De gegevens voor grovia_abo_overstap_blokkade(). */
function grovia_abo_overstap_staat( $abonnement, array $info ): array {
	$vandaag = wp_date( 'Y-m-d' );
	$pauze   = false;
	foreach ( grovia_abo_pauzes_van( $abonnement ) as $p ) {
		if ( in_array( $p['status'] ?? '', array( 'aangevraagd', 'goedgekeurd' ), true ) && ( 'aangevraagd' === $p['status'] || $p['tot'] >= $vandaag ) ) {
			$pauze = true;
		}
	}
	$volgende = $abonnement->get_time( 'next_payment' );
	return array(
		'status'   => (string) $abonnement->get_status(),
		'jaar'     => ! empty( $info['jaar'] ),
		'opgezegd' => '' !== grovia_abo_opgezegd_per( $abonnement ) || $abonnement->has_status( 'pending-cancel' ),
		'pauze'    => $pauze,
		'open'     => null !== grovia_abo_open_order( $abonnement ),
		'volgende' => $volgende ? wp_date( 'Y-m-d', $volgende ) : '',
		'overstap' => is_array( $abonnement->get_meta( '_grovia_overstap' ) ),
	);
}

/**
 * Wat de ouder te zien krijgt en wat er bij bevestigen gebeurt: jaarbedrag, tegoed (datums en tekst), te betalen,
 * startdatum van het jaar en de volgende verlenging.
 */
function grovia_abo_overstap_voorstel( $abonnement, array $info ): array {
	$vandaag  = wp_date( 'Y-m-d' );
	$staat    = grovia_abo_overstap_staat( $abonnement, $info );
	$tegoed   = grovia_abo_open_tegoed( $abonnement, $info['academie'] );
	$gefact   = $abonnement->get_meta( '_grovia_gefactureerd' );
	$uitval   = grovia_abo_uitval_voor( $abonnement, $info['academie'], is_array( $gefact ) ? $gefact : array() );
	$jaar_abo = $info + array( 'jaar' => true );
	$bedragen = grovia_abo_overstap_bedragen( grovia_abo_jaar_cent( $jaar_abo ), $info['prijs_cent'], count( $tegoed ) );
	// Kan het tegoed niet helemaal op (bijna nooit: meer dan 40 trainingen), dan alleen de eerste datums.
	$tegoed   = array_slice( $tegoed, 0, $info['prijs_cent'] > 0 ? intdiv( $bedragen['korting'], $info['prijs_cent'] ) : 0 );
	$start    = grovia_abo_overstap_jaarstart( $vandaag, $staat['volgende'] );
	return array(
		'blokkade'      => grovia_abo_overstap_blokkade( $staat ),
		'jaar_tekst'    => grovia_abo_jaar_tekst( $jaar_abo ),
		'jaarprijs'     => grovia_abo_jaarprijs( $info['academie'], $info['soort'] ),
		'tegoed'        => $tegoed,
		'korting_tekst' => $tegoed ? grovia_abo_korting_tekst( $tegoed, $uitval ) : '',
		'bedragen'      => $bedragen,
		'jaarstart'     => $start,
		'verlenging'    => grovia_abo_jaar_einde( $start ),
		'lopend_tot'    => ( new DateTimeImmutable( $start ) )->modify( '-1 day' )->format( 'Y-m-d' ),
	);
}

/** Blok op de kindpagina: overstappen naar een jaarabonnement, met het overzicht vóór het bevestigen. */
function grovia_abo_overstap_tonen( $abonnement, array $info ): void {
	// Niet bij een jaarabonnement, een gestopt abonnement of een product zonder jaarplan.
	if ( ! empty( $info['jaar'] ) || ! $abonnement->has_status( GROVIA_ABO_LOPEND ) || ! grovia_abo_overstap_aangeboden( $abonnement ) ) {
		return;
	}
	$v = grovia_abo_overstap_voorstel( $abonnement, $info );
	$b = $v['bedragen'];
	echo '<div class="vlak" style="margin-top:12px"><h2>Overstappen naar een jaarabonnement</h2>';
	if ( null !== $v['blokkade'] ) {
		echo '<p class="sub">' . esc_html( $v['blokkade'] ) . '</p></div>';
		return;
	}
	echo '<details class="grovia-uitklap grovia-overstap"><summary>Bekijk de overstap</summary>';
	printf(
		'<p class="klein">Met een jaarabonnement betaal je 40 trainingen per jaar vooraf, tegen de lagere jaarprijs. Het jaar begint op %s. Tot die dag loopt het maandabonnement zoals het nu is; %s is al betaald.</p>',
		esc_html( grovia_abo_datum_lang( $v['jaarstart'] ) ),
		esc_html( grovia_abo_maand_naam( substr( $v['lopend_tot'], 0, 7 ) ) )
	);
	printf( '<div class="lijn"><span>Jaarabonnement (%d × %s)</span><b>%s</b></div>', (int) GROVIA_ABO_JAAR_TRAININGEN, esc_html( grovia_abo_euro( $v['jaarprijs'] ) ), esc_html( grovia_abo_euro( $b['jaar'] ) ) );
	if ( $b['korting'] > 0 ) {
		printf( '<div class="lijn korting"><span>%s</span><b>− %s</b></div>', esc_html( $v['korting_tekst'] ), esc_html( grovia_abo_euro( $b['korting'] ) ) );
	}
	printf( '<div class="lijn totaal"><span>Te betalen</span><b>%s</b></div>', esc_html( grovia_abo_euro( $b['te_betalen'] ) ) );
	printf( '<div class="lijn"><span>Jaar loopt</span><b>%s t/m %s</b></div>', esc_html( grovia_abo_datum_lang( $v['jaarstart'] ) ), esc_html( grovia_abo_datum_lang( ( new DateTimeImmutable( $v['verlenging'] ) )->modify( '-1 day' )->format( 'Y-m-d' ) ) ) );
	printf( '<div class="lijn"><span>Volgende verlenging</span><b>%s</b></div>', esc_html( grovia_abo_datum_lang( $v['verlenging'] ) ) );
	echo '<p class="klein" style="margin-top:8px">Het bedrag wordt direct afgeschreven met je machtiging. Daarna is er geen maandincasso meer. Een jaarabonnement kun je niet pauzeren en loopt het hele jaar; opzeggen kan uiterlijk een maand voor de verlenging. Terug naar een maandabonnement kan niet tussentijds.</p>';
	echo '<form method="post" class="grovia-formulier">';
	wp_nonce_field( 'grovia_abo_overstap', 'grovia_abo_nonce' );
	printf( '<input type="hidden" name="grovia_abo_actie" value="overstap"><input type="hidden" name="grovia_abonnement" value="%d">', (int) $abonnement->get_id() );
	printf( '<input type="hidden" name="grovia_overstap_bedrag" value="%d"><input type="hidden" name="grovia_overstap_start" value="%s">', (int) $b['te_betalen'], esc_attr( $v['jaarstart'] ) );
	echo '<label class="vinkje"><input type="checkbox" name="grovia_overstap_akkoord" value="1" required> Ik stap over naar een jaarabonnement en ga akkoord met de afschrijving.</label>';
	printf( '<div class="acties"><button type="submit" class="knop">Overstappen en %s betalen</button></div></form></details>', esc_html( grovia_abo_euro( $b['te_betalen'] ) ) );
	echo '</div>';
}

/**
 * De overstap uitvoeren. Geeft de order terug, of een foutmelding (string). Het abonnement en de order worden pas
 * gewijzigd als alle controles slagen.
 */
function grovia_abo_overstap_uitvoeren( $abonnement, array $info, int $verwacht_cent, string $verwacht_start ) {
	$v = grovia_abo_overstap_voorstel( $abonnement, $info );
	if ( null !== $v['blokkade'] ) {
		return $v['blokkade'];
	}
	if ( $v['bedragen']['te_betalen'] !== $verwacht_cent || $v['jaarstart'] !== $verwacht_start ) {
		return 'Het bedrag of de startdatum is intussen veranderd. Bekijk de overstap opnieuw.';
	}
	if ( ! function_exists( 'wcs_create_renewal_order' ) ) {
		return 'Overstappen lukt nu niet. Neem contact op met Grovia.';
	}
	// Zelfde tijdstip als de huidige maandincasso (lokale tijd), anders 03:00.
	$tijd = $abonnement->get_time( 'next_payment' ) ? wp_date( 'H:i:s', $abonnement->get_time( 'next_payment' ) ) : '03:00:00';

	// 1. Het abonnement wordt een jaarabonnement, met de volgende verlenging na het jaar.
	$abonnement->set_billing_period( 'year' );
	$abonnement->set_billing_interval( 1 );
	foreach ( $abonnement->get_items() as $item ) {
		if ( null !== grovia_abo_product( $item->get_product() ) ) {
			$bedrag = grovia_abo_bedrag( 1, $v['bedragen']['jaar'] );
			$item->set_quantity( 1 );
			$item->set_subtotal( $bedrag );
			$item->set_total( $bedrag );
			$item->save();
		}
	}
	$abonnement->calculate_totals();
	$abonnement->update_dates( array( 'next_payment' => get_gmt_from_date( $v['verlenging'] . ' ' . $tijd ) ) );
	if ( $v['tegoed'] ) {
		$verrekend = $abonnement->get_meta( '_grovia_verrekend' );
		$abonnement->update_meta_data( '_grovia_verrekend', grovia_abo_verrekend_bij( is_array( $verrekend ) ? $verrekend : array(), $v['tegoed'] ) );
	}
	$overstap = array(
		'datum'          => wp_date( 'Y-m-d' ),
		'jaarstart'      => $v['jaarstart'],
		'verlenging'     => $v['verlenging'],
		'korting_datums' => $v['tegoed'],
		'order'          => 0,
	);
	$abonnement->update_meta_data( '_grovia_overstap', $overstap );
	$abonnement->save();

	// 2. De order: 40 × de jaarprijs (filter wcs_renewal_order_created) en het tegoed als kortingsregel.
	grovia_abo_overstap_bezig( true );
	$order = wcs_create_renewal_order( $abonnement );
	grovia_abo_overstap_bezig( false );
	if ( is_wp_error( $order ) || ! $order ) {
		$abonnement->add_order_note( 'Grovia: overstap naar jaar, maar de order kon niet worden aangemaakt. Controleer het abonnement.' );
		return 'De overstap is vastgelegd, maar de betaling kon niet worden aangemaakt. Grovia neemt contact met je op.';
	}
	$order->update_meta_data( '_grovia_overstap', 1 );
	// Zoals Subscriptions bij een gewone verlenging: de betaalmethode van het abonnement op de order (anders incasseert niemand).
	if ( ! $abonnement->is_manual() ) {
		$order->set_payment_method( $abonnement->get_payment_method() );
		$order->set_payment_method_title( $abonnement->get_payment_method_title() );
	}
	if ( $v['bedragen']['korting'] > 0 ) {
		$regel = new WC_Order_Item_Fee();
		$regel->set_name( $v['korting_tekst'] );
		$regel->set_tax_status( 'none' );
		$regel->set_amount( (string) ( -$v['bedragen']['korting'] / 100 ) );
		$regel->set_total( (string) ( -$v['bedragen']['korting'] / 100 ) );
		$order->add_item( $regel );
		$order->update_meta_data( '_grovia_korting_datums', $v['tegoed'] ); // terug als deze order geannuleerd wordt
	}
	$order->calculate_totals();
	$order->add_order_note(
		sprintf(
			'Grovia: overstap van maand naar jaar. %s%s; te betalen %s. Jaar vanaf %s, verlenging %s.',
			$v['jaar_tekst'],
			$v['bedragen']['korting'] ? '; ' . $v['korting_tekst'] . ' (− ' . grovia_abo_euro( $v['bedragen']['korting'] ) . ')' : '',
			grovia_abo_euro( $v['bedragen']['te_betalen'] ),
			$v['jaarstart'],
			$v['verlenging']
		)
	);
	$order->save();
	$overstap['order'] = (int) $order->get_id();
	$abonnement->update_meta_data( '_grovia_overstap', $overstap );
	$abonnement->add_order_note( sprintf( 'Grovia: overgestapt naar een jaarabonnement door de ouder. Jaar vanaf %s, volgende verlenging %s, order #%d (%s).', $v['jaarstart'], $v['verlenging'], $order->get_id(), grovia_abo_euro( $v['bedragen']['te_betalen'] ) ) );
	$abonnement->save();

	// 3. Incasseren. Niets te betalen (tegoed dekt alles): meteen betaald. Handmatige verlenging: de ouder betaalt zelf.
	if ( 0 === $v['bedragen']['te_betalen'] ) {
		$order->payment_complete();
	} elseif ( ! $abonnement->is_manual() && class_exists( 'WC_Subscriptions_Payment_Gateways' ) ) {
		WC_Subscriptions_Payment_Gateways::trigger_gateway_renewal_payment_hook( $order );
	}
	return wc_get_order( $order->get_id() );
}

/* Formulier op de kindpagina: overstap bevestigen. */
add_action(
	'template_redirect',
	function () {
		if ( 'overstap' !== sanitize_key( wp_unslash( $_POST['grovia_abo_actie'] ?? '' ) ) || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		check_admin_referer( 'grovia_abo_overstap', 'grovia_abo_nonce' );
		$abonnement = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( absint( $_POST['grovia_abonnement'] ?? 0 ) ) : null;
		$terug      = wc_get_account_endpoint_url( 'kinderen' );
		foreach ( $abonnement ? $abonnement->get_items() : array() as $item ) {
			$kind_id = (string) $item->get_meta( '_grovia_kind_id' );
			if ( '' !== $kind_id ) {
				$terug = grovia_abo_kindpagina_url( $kind_id );
			}
		}
		$info = $abonnement ? grovia_abo_abonnement_info( $abonnement ) : null;
		if ( ! grovia_abo_van_ouder( $abonnement ) || null === $info || ! grovia_abo_overstap_aangeboden( $abonnement ) ) {
			wc_add_notice( 'Dit abonnement kun je hier niet wijzigen.', 'error' );
			wp_safe_redirect( $terug );
			exit;
		}
		if ( empty( $_POST['grovia_overstap_akkoord'] ) ) {
			wc_add_notice( 'Vink aan dat je akkoord gaat met de overstap.', 'error' );
			wp_safe_redirect( $terug );
			exit;
		}
		$uitkomst = grovia_abo_overstap_uitvoeren(
			$abonnement,
			$info,
			(int) ( $_POST['grovia_overstap_bedrag'] ?? -1 ),
			sanitize_text_field( wp_unslash( $_POST['grovia_overstap_start'] ?? '' ) )
		);
		if ( is_string( $uitkomst ) ) {
			wc_add_notice( $uitkomst, 'error' );
			wp_safe_redirect( $terug );
			exit;
		}
		$order = $uitkomst;
		if ( $order->needs_payment() && $abonnement->is_manual() ) {
			// Geen machtiging: meteen naar de betaalpagina (iDEAL).
			wc_add_notice( 'Je abonnement is omgezet naar een jaarabonnement. Betaal het jaarbedrag om de overstap af te ronden.', 'notice' );
			wp_safe_redirect( $order->get_checkout_payment_url() );
			exit;
		}
		wc_add_notice(
			$order->is_paid() && 0.0 === (float) $order->get_total()
				? 'Je abonnement is omgezet naar een jaarabonnement. Er hoeft niets betaald te worden.'
				: sprintf( 'Je abonnement is omgezet naar een jaarabonnement. %s wordt afgeschreven met je machtiging.', grovia_abo_euro( (int) round( (float) $order->get_total() * 100 ) ) ),
			'success'
		);
		wp_safe_redirect( $terug );
		exit;
	}
);

/*
 * Betaald: de volgende verlenging blijft na het jaar. Subscriptions rekent hem bij een betaalde verlenging normaal niet
 * opnieuw uit als hij in de toekomst ligt; dit is het vangnet.
 */
add_action(
	'woocommerce_subscription_renewal_payment_complete',
	function ( $abonnement, $order ) {
		if ( ! $order instanceof WC_Order || ! $order->get_meta( '_grovia_overstap' ) ) {
			return;
		}
		$overstap = $abonnement->get_meta( '_grovia_overstap' );
		if ( ! is_array( $overstap ) || empty( $overstap['verlenging'] ) ) {
			return;
		}
		$nu = $abonnement->get_time( 'next_payment' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'next_payment' ) ) : '';
		if ( $nu !== $overstap['verlenging'] ) {
			$abonnement->update_dates( array( 'next_payment' => get_gmt_from_date( $overstap['verlenging'] . ' 03:00:00' ) ) );
			$abonnement->save();
			$abonnement->add_order_note( sprintf( 'Grovia: volgende verlenging na de overstap teruggezet op %s.', $overstap['verlenging'] ) );
		}
	},
	20,
	2
);

/* Geen plan wisselen via Subscriptions (dat rekent naar rato): overstappen gaat via de kindpagina. */
foreach ( array( 'woocommerce_subscriptions_can_item_be_switched', 'woocommerce_subscriptions_can_item_be_switched_by_user' ) as $grovia_haak ) {
	add_filter(
		$grovia_haak,
		function ( $kan, $item ) {
			return is_object( $item ) && method_exists( $item, 'get_product' ) && null !== grovia_abo_product( $item->get_product() ) ? false : $kan;
		},
		100,
		2
	);
}
unset( $grovia_haak );
