<?php
/**
 * Momentopnames voor de beheerapp (GRO-117): de pure delen, zonder WordPress, zodat ze los te testen zijn
 * (tests/php/test_abonnementen_beheer.php). Het verzamelen en versturen staat in beheer-sync-wp.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_BEHEER_PORTIE = 50; // zoals MAX_PORTIE in de beheerapp

/** Academie bij de productcategorieën, ook MiniMove (losse orders). */
const GROVIA_ABO_BEHEER_ACADEMIES = array(
	'kolping-academie' => 'KA',
	'schagen-united'   => 'SU',
	'svw27-academie'   => 'SVW',
	'minimove'         => 'MM',
);

/** Academiecode bij de categorie-slugs van een product, of null. */
function grovia_abo_beheer_academie( array $categorie_slugs ): ?string {
	foreach ( GROVIA_ABO_BEHEER_ACADEMIES as $slug => $code ) {
		if ( in_array( $slug, $categorie_slugs, true ) ) {
			return $code;
		}
	}
	return null;
}

/**
 * Speler of keeper: de keuze op de regel ("Speler of keeper", ADR-019) gaat voor, anders de categorie.
 * Null als het product geen training is.
 */
function grovia_abo_beheer_soort( array $categorie_slugs, string $keuze ): ?string {
	$keuze = strtolower( trim( $keuze ) );
	if ( in_array( $keuze, array( 'speler', 'keeper' ), true ) ) {
		return $keuze;
	}
	if ( in_array( 'keeperstraining', $categorie_slugs, true ) ) {
		return 'keeper';
	}
	return in_array( 'voetbaltraining', $categorie_slugs, true ) || in_array( 'abonnement', $categorie_slugs, true ) ? 'speler' : null;
}

/** Een datum uit de checkout of het profiel als Y-m-d ("2016-05-04" of "04-05-2016"), anders ''. */
function grovia_abo_beheer_datum( string $waarde ): string {
	$waarde = trim( $waarde );
	foreach ( array( 'Y-m-d', 'd-m-Y', 'd/m/Y' ) as $vorm ) {
		$datum = DateTime::createFromFormat( '!' . $vorm, $waarde );
		if ( $datum && $datum->format( $vorm ) === $waarde ) {
			return $datum->format( 'Y-m-d' );
		}
	}
	return '';
}

/** Een WooCommerce-bedrag ("38.25" of 38.25) in centen. */
function grovia_abo_beheer_cent( $bedrag ): int {
	return (int) round( (float) $bedrag * 100 );
}

/**
 * Het kind voor de beheerapp: uit het profiel als de uuid bekend is, anders de velden van de regel of order.
 * Null als er geen naam is.
 *
 * @param array|null $profiel [ id, naam, geboortedatum, vereniging, team ] uit grovia_kinderen, of null.
 * @param array      $velden  [ naam, geboortedatum, club, team ] van de regel of order.
 */
function grovia_abo_beheer_kind( ?array $profiel, array $velden ): ?array {
	$bron = $profiel
		? array(
			'uuid'          => (string) ( $profiel['id'] ?? '' ),
			'naam'          => (string) ( $profiel['naam'] ?? '' ),
			'geboortedatum' => (string) ( $profiel['geboortedatum'] ?? '' ),
			'club'          => (string) ( $profiel['vereniging'] ?? '' ),
			'team'          => (string) ( $profiel['team'] ?? '' ),
		)
		: array(
			'uuid'          => '',
			'naam'          => (string) ( $velden['naam'] ?? '' ),
			'geboortedatum' => (string) ( $velden['geboortedatum'] ?? '' ),
			'club'          => (string) ( $velden['club'] ?? '' ),
			'team'          => (string) ( $velden['team'] ?? '' ),
		);
	$bron['naam'] = trim( $bron['naam'] );
	if ( '' === $bron['naam'] ) {
		return null;
	}
	$bron['geboortedatum'] = grovia_abo_beheer_datum( $bron['geboortedatum'] );
	$bron['club']          = trim( $bron['club'] );
	$bron['team']          = trim( $bron['team'] );
	return $bron;
}

/** Vorm van het abonnement uit de factuurperiode van Subscriptions. */
function grovia_abo_beheer_vorm( string $periode ): string {
	return 'year' === $periode ? 'jaar' : 'maand';
}

/** Een tijdstip (timestamp, of null) als ISO 8601 in UTC, of null. */
function grovia_abo_beheer_moment( ?int $tijd ): ?string {
	return $tijd ? gmdate( 'Y-m-d\TH:i:s\Z', $tijd ) : null;
}

/** Een lijst in porties voor één verzoek per portie. */
function grovia_abo_beheer_porties( array $items, int $grootte = GROVIA_ABO_BEHEER_PORTIE ): array {
	return array_chunk( array_values( $items ), max( 1, $grootte ) );
}
