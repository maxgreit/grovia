<?php
/**
 * Momentopnames voor de beheerapp (GRO-148), het pure deel zonder WordPress.
 *
 * Kopie van beheer-opname.php (en een paar hulpfuncties) uit grovia-abonnementen, met een eigen voorvoegsel: die plugin
 * staat nog niet op grovia.nl, en op test.grovia.nl staan ze naast elkaar. tests/php/test_beheer_vulling.php controleert
 * dat beide hetzelfde opleveren.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_VUL_PORTIE = 50; // zoals MAX_PORTIE in de beheerapp

/** Academie bij de productcategorieën, ook MiniMove (losse orders). */
const GROVIA_VUL_ACADEMIES = array(
	'kolping-academie' => 'KA',
	'schagen-united'   => 'SU',
	'svw27-academie'   => 'SVW',
	'minimove'         => 'MM',
);

/** Academiecode bij de categorie-slugs van een product, of null. */
function grovia_vul_academie( array $categorie_slugs ): ?string {
	foreach ( GROVIA_VUL_ACADEMIES as $slug => $code ) {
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
function grovia_vul_soort( array $categorie_slugs, string $keuze ): ?string {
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
function grovia_vul_datum( string $waarde ): string {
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
function grovia_vul_cent( $bedrag ): int {
	return (int) round( (float) $bedrag * 100 );
}

/**
 * Het kind voor de beheerapp: uit het profiel als de uuid bekend is, anders de velden van de regel of order.
 * Null als er geen naam is.
 *
 * @param array|null $profiel [ id, naam, geboortedatum, vereniging, team ] uit grovia_kinderen, of null.
 * @param array      $velden  [ naam, geboortedatum, club, team ] van de regel of order.
 */
function grovia_vul_kind( ?array $profiel, array $velden ): ?array {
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
	$bron['geboortedatum'] = grovia_vul_datum( $bron['geboortedatum'] );
	$bron['club']          = trim( $bron['club'] );
	$bron['team']          = trim( $bron['team'] );
	return $bron;
}

/** Vorm van het abonnement uit de factuurperiode van Subscriptions. */
function grovia_vul_vorm( string $periode ): string {
	return 'year' === $periode ? 'jaar' : 'maand';
}

/** Een tijdstip (timestamp, of null) als ISO 8601 in UTC, of null. */
function grovia_vul_moment( ?int $tijd ): ?string {
	return $tijd ? gmdate( 'Y-m-d\TH:i:s\Z', $tijd ) : null;
}

/** Productcategorie => academiecode (zelfde codes als grovia-automations.php en de beheerapp). */
const GROVIA_VUL_ABO_CATEGORIEEN = array(
	'kolping-academie' => 'KA',
	'schagen-united'   => 'SU',
	'svw27-academie'   => 'SVW',
);

/**
 * Academie en soort van een abonnementsproduct, of null als het geen abonnement is.
 *
 * @param string[] $categorie_slugs Slugs van de productcategorieën.
 * @return array{academie:string,soort:string}|null
 */
function grovia_vul_product_info( array $categorie_slugs ): ?array {
	if ( ! in_array( 'abonnement', $categorie_slugs, true ) ) {
		return null;
	}
	foreach ( GROVIA_VUL_ABO_CATEGORIEEN as $slug => $code ) {
		if ( in_array( $slug, $categorie_slugs, true ) ) {
			return array(
				'academie' => $code,
				'soort'    => in_array( 'keeperstraining', $categorie_slugs, true ) ? 'keeper' : 'speler',
			);
		}
	}
	return null;
}

/** Het kind met deze id in de eigen lijst, of null. */
function grovia_vul_kind_zoek( array $kinderen, string $id ): ?array {
	if ( '' === $id ) {
		return null;
	}
	foreach ( $kinderen as $kind ) {
		if ( ( $kind['id'] ?? '' ) === $id ) {
			return $kind;
		}
	}
	return null;
}

/** Lege telling van een run. */
function grovia_vul_lege_telling(): array {
	return array( 'opgenomen' => 0, 'niet_van_toepassing' => 0, 'regels' => 0, 'regels_zonder_kind' => 0, 'per_maand' => array() );
}

/**
 * Een opname meetellen: aantallen, en de omzet per maand zoals de beheerapp die berekent (betaald, op betaaldatum).
 * Alleen aantallen en totalen, geen namen.
 */
function grovia_vul_tel( array $telling, string $soort, ?array $opname ): array {
	if ( null === $opname ) {
		++$telling['niet_van_toepassing'];
		return $telling;
	}
	++$telling['opgenomen'];
	$bij = function ( string $status, ?string $betaald_op, int $cent ) use ( &$telling ): void {
		if ( $betaald_op && in_array( $status, array( 'processing', 'completed' ), true ) ) {
			$maand                          = substr( $betaald_op, 0, 7 );
			$telling['per_maand'][ $maand ] = ( $telling['per_maand'][ $maand ] ?? 0 ) + $cent;
		}
	};
	if ( 'abonnementen' === $soort ) {
		foreach ( $opname['betalingen'] as $betaling ) {
			$bij( $betaling['status'], $betaling['betaald_op'], $betaling['bedrag_cent'] );
		}
		return $telling;
	}
	foreach ( $opname['regels'] as $regel ) {
		++$telling['regels'];
		if ( null === $regel['kind'] ) {
			++$telling['regels_zonder_kind'];
		}
		$bij( $opname['status'], $opname['betaald_op'], $regel['bedrag_cent'] );
	}
	return $telling;
}

/**
 * Mag er vanaf deze site met deze sleutel verstuurd worden? Null = ja, anders de reden.
 *
 * De sleutel bepaalt in de beheerapp of gegevens echt of test zijn (ADR-039). De live-sleutel op test.grovia.nl zou
 * testgegevens als echt opslaan; daarom moet de sleutel op een andere site dan grovia.nl gelijk zijn aan die in wp-config.php.
 */
function grovia_vul_sleutel_fout( string $host, string $sleutel, ?string $eigen_sleutel ): ?string {
	if ( '' === $sleutel ) {
		return 'Vul de sleutel in.';
	}
	if ( $eigen_sleutel ) {
		return hash_equals( $eigen_sleutel, $sleutel ) ? null : 'Deze sleutel is niet die van deze site (wp-config.php).';
	}
	return in_array( strtolower( $host ), array( 'grovia.nl', 'www.grovia.nl' ), true )
		? null
		: 'Op deze site staat geen sleutel in wp-config.php; versturen kan dan alleen vanaf grovia.nl.';
}

/**
 * Leesbare reden bij een geweigerd verzoek. Bij een 422 noemt de beheerapp ook de ingevulde waarde; die kan een naam of
 * e-mailadres zijn en gaat dus niet mee, alleen het veld en het soort fout.
 */
function grovia_vul_reden( int $code, string $body ): string {
	if ( 401 === $code ) {
		return 'sleutel geweigerd (HTTP 401)';
	}
	$details = 422 === $code ? ( json_decode( $body, true )['detail'] ?? null ) : null;
	if ( ! is_array( $details ) || ! $details ) {
		return "HTTP {$code}";
	}
	$velden = array();
	foreach ( $details as $detail ) {
		$pad      = array_filter( (array) ( $detail['loc'] ?? array() ), fn( $deel ) => ! is_int( $deel ) && ! in_array( $deel, array( 'body', 'orders', 'abonnementen' ), true ) );
		$velden[] = implode( '.', $pad ) . ' (' . (string) ( $detail['type'] ?? 'onbekend' ) . ')';
	}
	return 'afgekeurd veld: ' . implode( ', ', array_unique( $velden ) );
}
