<?php
/**
 * Overstap van maand- naar jaarabonnement (GRO-139): rekendeel.
 *
 * Besluiten Max (10 december): het jaar begint op de 1e van de eerstvolgende maand; de lopende, al betaalde maand loopt
 * als maand af. Bij de overstap wordt direct 40 × de jaarprijs geïncasseerd, min het open tegoed uit uitval (GRO-121),
 * als aparte regel die de ouder vóór het bevestigen ziet. Geen omrekening naar rato door Subscriptions.
 *
 * Puur PHP, zonder WordPress (tests/php/test_abonnementen_overstap.php). De hooks staan in overstap-wp.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Startdatum van het jaar: de 1e van de eerstvolgende maand. Is de volgende maandincasso later (start-up fee betaalde
 * al een latere maand, GRO-134), dan die datum: een betaalde maand wordt nooit twee keer betaald.
 *
 * @param string $volgende_incasso Y-m-d van de volgende maandincasso, of ''.
 */
function grovia_abo_overstap_jaarstart( string $vandaag, string $volgende_incasso ): string {
	$eerste = ( new DateTimeImmutable( substr( $vandaag, 0, 7 ) . '-01' ) )->modify( '+1 month' )->format( 'Y-m-d' );
	return '' !== $volgende_incasso && substr( $volgende_incasso, 0, 10 ) > $eerste ? substr( $volgende_incasso, 0, 10 ) : $eerste;
}

/**
 * Waarom de overstap nu niet kan, of null als hij kan.
 *
 * @param array{status:string,jaar:bool,opgezegd:bool,pauze:bool,open:bool,volgende:string,overstap:bool} $s
 *        status van Subscriptions, al een jaarabonnement, opgezegd (einddatum), een aangevraagde of goedgekeurde
 *        pauze die nog loopt of komt, een openstaande (mislukte) order, de volgende incasso (Y-m-d of ''), en of er
 *        al een overstap loopt.
 */
function grovia_abo_overstap_blokkade( array $s ): ?string {
	if ( $s['jaar'] ) {
		return 'Dit is al een jaarabonnement.';
	}
	if ( $s['overstap'] ) {
		return 'De overstap naar een jaarabonnement is al aangevraagd.';
	}
	if ( $s['open'] ) {
		return 'Er staat nog een betaling open. Betaal die eerst; daarna kun je overstappen.';
	}
	if ( $s['opgezegd'] ) {
		return 'Dit abonnement is opgezegd. Trek de opzegging eerst in als je wilt overstappen.';
	}
	if ( 'active' !== $s['status'] ) {
		return 'Overstappen kan alleen bij een actief abonnement.';
	}
	if ( $s['pauze'] ) {
		return 'Er loopt een pauze of pauzeaanvraag. Overstappen kan als die voorbij is.';
	}
	if ( '' === $s['volgende'] ) {
		return 'Er staat geen volgende incasso gepland. Neem contact op met Grovia.';
	}
	return null;
}

/**
 * Bedragen bij de overstap (centen): jaarbedrag, korting voor het open tegoed (nooit meer dan het jaarbedrag) en wat er
 * te betalen is.
 *
 * @return array{jaar:int,korting:int,te_betalen:int}
 */
function grovia_abo_overstap_bedragen( int $jaar_cent, int $prijs_cent, int $tegoed_trainingen ): array {
	$korting = min( $jaar_cent, max( 0, $tegoed_trainingen ) * $prijs_cent );
	return array( 'jaar' => $jaar_cent, 'korting' => $korting, 'te_betalen' => $jaar_cent - $korting );
}
