<?php
/**
 * Rekendeel van Mijn account (GRO-111): bedragen, verwachte incasso, status en trainingen.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_overzicht.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_MAANDEN = array( 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december' );
const GROVIA_ABO_DAGEN   = array( 1 => 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag', 'zondag' );

/** Bedrag in centen als "€ 1.275,00". */
function grovia_abo_euro( int $cent ): string {
	return '€ ' . number_format( $cent / 100, 2, ',', '.' );
}

/** "€ 12,75 per training". */
function grovia_abo_prijs_tekst( int $prijs_cent ): string {
	return grovia_abo_euro( $prijs_cent ) . ' per training';
}

/**
 * Verwachte incasso voor een maand: aantal trainingen × prijs.
 *
 * @return array{aantal:int,cent:int,tekst:string}
 */
function grovia_abo_verwacht( array $lessen, string $academie, string $maand, int $prijs_cent ): array {
	$aantal = grovia_abo_trainingen( $lessen, $academie, $maand );
	if ( 0 === $aantal ) {
		return array( 'aantal' => 0, 'cent' => 0, 'tekst' => 'zomerstop, geen trainingen' );
	}
	$cent = $aantal * $prijs_cent;
	return array(
		'aantal' => $aantal,
		'cent'   => $cent,
		'tekst'  => sprintf( '%d %s × %s = %s', $aantal, 1 === $aantal ? 'training' : 'trainingen', grovia_abo_euro( $prijs_cent ), grovia_abo_euro( $cent ) ),
	);
}

/**
 * Label en kleur bij een status van Subscriptions.
 *
 * @return array{0:string,1:string} Label en badgeklasse ('goed', 'let', 'oranje' of '').
 */
function grovia_abo_status( string $status ): array {
	$map = array(
		'active'         => array( 'Actief', 'goed' ),
		'pending'        => array( 'Wacht op betaling', 'let' ),
		'on-hold'        => array( 'In de wacht', 'let' ),
		'pending-cancel' => array( 'Opgezegd', 'oranje' ),
		'cancelled'      => array( 'Gestopt', '' ),
		'expired'        => array( 'Afgelopen', '' ),
	);
	return $map[ $status ] ?? array( 'Geen abonnement', '' );
}

/** "vrijdag 1 januari 2027". */
function grovia_abo_datum_lang( string $datum ): string {
	$d = new DateTimeImmutable( $datum );
	return sprintf( '%s %d %s %s', GROVIA_ABO_DAGEN[ (int) $d->format( 'N' ) ], (int) $d->format( 'j' ), GROVIA_ABO_MAANDEN[ (int) $d->format( 'n' ) - 1 ], $d->format( 'Y' ) );
}

/** "6 jan". */
function grovia_abo_datum_kort( string $datum ): string {
	$d = new DateTimeImmutable( $datum );
	return (int) $d->format( 'j' ) . ' ' . substr( GROVIA_ABO_MAANDEN[ (int) $d->format( 'n' ) - 1 ], 0, 3 );
}

/** "januari 2027" voor "2027-01". */
function grovia_abo_maand_naam( string $maand ): string {
	return GROVIA_ABO_MAANDEN[ (int) substr( $maand, 5, 2 ) - 1 ] . ' ' . substr( $maand, 0, 4 );
}

/**
 * Trainingen van een academie in een maand, met "Geweest", "Vandaag" of "Gepland".
 *
 * @return array<int,array{datum:string,kort:string,status:string}>
 */
function grovia_abo_trainingen_lijst( array $lessen, string $academie, string $maand, string $vandaag ): array {
	$uit = array();
	foreach ( $lessen[ $academie ] ?? array() as $datum ) {
		if ( substr( $datum, 0, 7 ) !== $maand ) {
			continue;
		}
		$dag   = substr( GROVIA_ABO_DAGEN[ (int) ( new DateTimeImmutable( $datum ) )->format( 'N' ) ], 0, 2 );
		$uit[] = array(
			'datum'  => $datum,
			'kort'   => $dag . ' ' . grovia_abo_datum_kort( $datum ),
			'status' => $datum < $vandaag ? 'Geweest' : ( $datum === $vandaag ? 'Vandaag' : 'Gepland' ),
		);
	}
	return $uit;
}

/**
 * De eerstvolgende incasso over alle kinderen: de vroegste datum en wat er dan wordt afgeschreven.
 *
 * @param array<int,array{naam:string,volgende:string,verwacht:?array}> $kinderen Per kind de volgende incassodatum (Y-m-d) en het verwachte bedrag.
 * @return array{datum:string,cent:int,regels:array}|null
 */
function grovia_abo_volgende_incasso( array $kinderen ): ?array {
	$met = array_filter( $kinderen, fn( $k ) => '' !== $k['volgende'] && null !== $k['verwacht'] );
	if ( ! $met ) {
		return null;
	}
	$datum  = min( array_column( $met, 'volgende' ) );
	$regels = array_values( array_filter( $met, fn( $k ) => $k['volgende'] === $datum ) );
	return array(
		'datum'  => $datum,
		'cent'   => array_sum( array_map( fn( $k ) => $k['verwacht']['cent'], $regels ) ),
		'regels' => $regels,
	);
}
