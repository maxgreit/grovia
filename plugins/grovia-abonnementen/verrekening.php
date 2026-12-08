<?php
/**
 * Verrekening bij uitval (GRO-121): rekendeel.
 *
 * Per abonnement houdt de plugin bij welke lesdatums gefactureerd zijn (per maand) en welke al verrekend zijn. Valt
 * een gefactureerde les later uit, dan gaat die prijs één keer van de eerstvolgende incasso met trainingen af. Een
 * les die uitvalt vóór de incasso van zijn maand, is nooit gefactureerd en levert dus niets op.
 *
 * Puur PHP, zonder WordPress (tests/php/test_abonnementen_verrekening.php). De hooks staan in verrekening-wp.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De lesdatums van een maand, eventueel vanaf een datum (startbedrag: vanaf vandaag).
 *
 * @param string[] $lesdatums Y-m-d.
 * @return string[]
 */
function grovia_abo_datums_in_maand( array $lesdatums, string $maand, ?string $vanaf ): array {
	$uit = array_filter(
		$lesdatums,
		fn( $d ) => is_string( $d ) && 0 === strpos( $d, $maand . '-' ) && ( null === $vanaf || $d >= $vanaf )
	);
	sort( $uit );
	return array_values( $uit );
}

/** Gefactureerde datums van een maand vastleggen; dezelfde maand opnieuw (order opnieuw opgebouwd) overschrijft. */
function grovia_abo_gefactureerd_bij( array $gefactureerd, string $maand, array $datums ): array {
	$datums = array_values( array_unique( $datums ) );
	sort( $datums );
	$gefactureerd[ $maand ] = $datums;
	ksort( $gefactureerd );
	return $gefactureerd;
}

/**
 * Datums die nog verrekend moeten worden bij de incasso van $voor_maand: gefactureerd in een eerdere maand, inmiddels
 * uitgevallen en nog niet verrekend. Oudste eerst.
 *
 * @param array<string,string[]> $gefactureerd Maand => datums.
 * @param array<string,string>   $uitgevallen  Datum => reden.
 * @param string[]               $verrekend    Datums.
 * @return string[]
 */
function grovia_abo_te_verrekenen( array $gefactureerd, array $uitgevallen, array $verrekend, string $voor_maand ): array {
	$uit = array();
	foreach ( $gefactureerd as $maand => $datums ) {
		if ( $maand >= $voor_maand ) {
			continue;
		}
		foreach ( (array) $datums as $datum ) {
			if ( isset( $uitgevallen[ $datum ] ) && ! in_array( $datum, $verrekend, true ) ) {
				$uit[] = $datum;
			}
		}
	}
	sort( $uit );
	return array_values( array_unique( $uit ) );
}

/** Nooit meer korting dan de trainingen van deze maand: de rest schuift door naar de volgende incasso. */
function grovia_abo_korting_deze_maand( array $te_verrekenen, int $trainingen_deze_maand ): array {
	return array_slice( $te_verrekenen, 0, max( 0, $trainingen_deze_maand ) );
}

/** "Korting: 1 training uitgevallen (wo 16 dec: Veld afgekeurd)". */
function grovia_abo_korting_tekst( array $datums, array $uitgevallen ): string {
	$delen = array();
	foreach ( $datums as $datum ) {
		$dag     = substr( GROVIA_ABO_DAGEN[ (int) ( new DateTimeImmutable( $datum ) )->format( 'N' ) ], 0, 2 );
		$delen[] = $dag . ' ' . grovia_abo_datum_kort( $datum ) . ': ' . ( $uitgevallen[ $datum ] ?? 'uitgevallen' );
	}
	$n = count( $datums );
	return sprintf( 'Korting: %d %s uitgevallen (%s)', $n, 1 === $n ? 'training' : 'trainingen', implode( '; ', $delen ) );
}

/** Verrekende datums bijwerken (uniek, gesorteerd). */
function grovia_abo_verrekend_bij( array $verrekend, array $nieuw ): array {
	$uit = array_values( array_unique( array_merge( $verrekend, $nieuw ) ) );
	sort( $uit );
	return $uit;
}
