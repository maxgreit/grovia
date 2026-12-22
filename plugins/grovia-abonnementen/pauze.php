<?php
/**
 * Pauze en opzeggen (GRO-112): rekendeel.
 *
 * Een pauze is een periode in weken (hoogstens 13) die Grovia goedkeurt in de beheerapp. Het abonnement blijft
 * actief; de trainingen in een goedgekeurde pauze tellen voor dat abonnement niet mee. Ligt de pauze in een maand
 * die al betaald is, dan gaan die trainingen van de volgende incasso af, net als uitval (GRO-121).
 * Opzeggen: een maand opzegtermijn per de 1e (wie in december opzegt, betaalt januari nog en stopt per 1 februari).
 *
 * Puur PHP, zonder WordPress (tests/php/test_abonnementen_pauze.php). De hooks staan in pauze-wp.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_PAUZE_MAX_WEKEN = 13;

/** Laatste dag van een pauze van $weken weken vanaf $van (Y-m-d). */
function grovia_abo_pauze_tot( string $van, int $weken ): string {
	return ( new DateTimeImmutable( $van ) )->modify( '+' . ( 7 * $weken - 1 ) . ' days' )->format( 'Y-m-d' );
}

/**
 * De trainingen waarop een pauze kan beginnen: vanaf vandaag, maar niet vóór de start van het abonnement (GRO-150), want
 * voor die trainingen is niet betaald. $start is '' als er geen startdatum bekend is.
 */
function grovia_abo_pauze_trainingen( array $lesdatums, string $vandaag, string $start ): array {
	$vanaf = max( $vandaag, $start );
	return array_values( array_filter( $lesdatums, fn( $d ) => $d >= $vanaf ) );
}

/** Foutmelding bij een aanvraag, of null als hij klopt. $van moet een toekomstige training van dit abonnement zijn. */
function grovia_abo_pauze_fout( string $van, int $weken, string $vandaag, array $lesdatums, string $start ): ?string {
	if ( $weken < 1 || $weken > GROVIA_ABO_PAUZE_MAX_WEKEN ) {
		return 'Kies 1 tot en met ' . GROVIA_ABO_PAUZE_MAX_WEKEN . ' weken.';
	}
	if ( $van >= $vandaag && $van < $start && in_array( $van, $lesdatums, true ) ) {
		return 'Het abonnement gaat in op ' . grovia_abo_datum_lang( $start ) . '. Kies een training vanaf die datum.';
	}
	if ( ! in_array( $van, grovia_abo_pauze_trainingen( $lesdatums, $vandaag, $start ), true ) ) {
		return 'Kies een training in de toekomst als begin.';
	}
	return null;
}

/** Valt een datum in een goedgekeurde pauze? */
function grovia_abo_in_pauze( string $datum, array $pauzes ): bool {
	foreach ( $pauzes as $p ) {
		if ( 'goedgekeurd' === ( $p['status'] ?? '' ) && $p['van'] <= $datum && $datum <= $p['tot'] ) {
			return true;
		}
	}
	return false;
}

/** De lesdatums zonder die in een goedgekeurde pauze. */
function grovia_abo_zonder_pauze( array $datums, array $pauzes ): array {
	return array_values( array_filter( $datums, fn( $d ) => ! grovia_abo_in_pauze( $d, $pauzes ) ) );
}

/** Gefactureerde datums die in een goedgekeurde pauze vallen, als uitval met reden "Pauze" (voor de verrekening). */
function grovia_abo_pauze_als_uitval( array $gefactureerde_datums, array $pauzes ): array {
	$uit = array();
	foreach ( $gefactureerde_datums as $d ) {
		if ( grovia_abo_in_pauze( $d, $pauzes ) ) {
			$uit[ $d ] = 'Pauze';
		}
	}
	return $uit;
}

/** "Pauze ma 21 dec t/m zo 3 jan". */
function grovia_abo_pauze_tekst( array $pauze ): string {
	$kort = fn( $d ) => substr( GROVIA_ABO_DAGEN[ (int) ( new DateTimeImmutable( $d ) )->format( 'N' ) ], 0, 2 ) . ' ' . grovia_abo_datum_kort( $d );
	return 'Pauze ' . $kort( $pauze['van'] ) . ' t/m ' . $kort( $pauze['tot'] );
}

/** 'gepland', 'nu' of 'voorbij'. */
function grovia_abo_pauze_fase( array $pauze, string $vandaag ): string {
	if ( $vandaag < $pauze['van'] ) {
		return 'gepland';
	}
	return $vandaag <= $pauze['tot'] ? 'nu' : 'voorbij';
}

/** Einddatum bij opzeggen vandaag: de 1e van de maand na de volgende (een maand opzegtermijn per de 1e). */
function grovia_abo_opzeg_einde( string $vandaag ): string {
	return ( new DateTimeImmutable( substr( $vandaag, 0, 7 ) . '-01' ) )->modify( '+2 months' )->format( 'Y-m-d' );
}
