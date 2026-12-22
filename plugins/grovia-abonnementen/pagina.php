<?php
/**
 * Rekendeel van de abonnementspagina per academie (GRO-133): maandtabel, kalender en jaarprijs.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_pagina.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_JAAR_TRAININGEN = 40;
const GROVIA_ABO_JAARTARIEVEN    = array( 'speler' => 1150, 'keeper' => 1350 ); // centen per training (ADR-025)

/**
 * Een aantal maanden vanaf $van, met het aantal trainingen uit de lesdata.
 *
 * @return array<int,array{maand:string,naam:string,aantal:int,zomerstop:bool}>
 */
function grovia_abo_maanden_tabel( array $lessen, string $academie, string $van, int $aantal ): array {
	$uit   = array();
	$begin = new DateTimeImmutable( $van . '-01' );
	for ( $i = 0; $i < $aantal; $i++ ) {
		$maand = $begin->modify( "+{$i} months" )->format( 'Y-m' );
		$n     = grovia_abo_trainingen( $lessen, $academie, $maand );
		$uit[] = array(
			'maand'     => $maand,
			'naam'      => ucfirst( grovia_abo_maand_naam( $maand ) ),
			'aantal'    => $n,
			'zomerstop' => 0 === $n,
		);
	}
	return $uit;
}

/**
 * Kalender van een maand (maandag eerst), met per dag of er een training is.
 *
 * @param string   $maand        Y-m.
 * @param string[] $lesdatums    Datums (Y-m-d) met een training.
 * @param string   $vandaag      Y-m-d.
 * @return array{naam:string,weken:array<int,array<int,?array{dag:int,training:bool,geweest:bool,vandaag:bool}>>}
 */
function grovia_abo_kalender( string $maand, array $lesdatums, string $vandaag ): array {
	$eerste = new DateTimeImmutable( $maand . '-01' );
	$dagen  = (int) $eerste->format( 't' );
	$lessen = array_flip( $lesdatums );
	$vakjes = array_fill( 0, (int) $eerste->format( 'N' ) - 1, null );
	for ( $d = 1; $d <= $dagen; $d++ ) {
		$datum    = sprintf( '%s-%02d', $maand, $d );
		$vakjes[] = array(
			'dag'      => $d,
			'training' => isset( $lessen[ $datum ] ),
			'geweest'  => $datum < $vandaag,
			'vandaag'  => $datum === $vandaag,
		);
	}
	while ( count( $vakjes ) % 7 ) {
		$vakjes[] = null;
	}
	return array( 'naam' => ucfirst( grovia_abo_maand_naam( $maand ) ), 'weken' => array_chunk( $vakjes, 7 ) );
}

/** Jaarabonnement: 40 trainingen × de jaarprijs per training (centen). */
function grovia_abo_jaarbedrag( int $prijs_cent ): int {
	return GROVIA_ABO_JAAR_TRAININGEN * $prijs_cent;
}

/**
 * Uitleg onder "Nu te betalen" (GRO-147): waarom het bedrag zo is.
 *
 * @param array{keuze:string,maand:string,aantal:int} $start Startkeuze uit grovia_abo_startopties().
 * @param int    $prijs_cent Prijs per training.
 * @param string $vandaag    Y-m-d.
 */
function grovia_abo_uitleg_nu( array $start, int $prijs_cent, string $vandaag ): string {
	if ( $start['aantal'] < 1 ) {
		return 'Er staan nog geen trainingen gepland.';
	}
	$maand    = fn( string $m ): string => GROVIA_ABO_MAANDEN[ (int) substr( $m, 5, 2 ) - 1 ];
	$aantal   = $start['aantal'] . ( 1 === $start['aantal'] ? ' training' : ' trainingen' );
	if ( substr( $vandaag, 0, 7 ) === $start['maand'] ) {
		$begin = 'Nog';
	} else {
		$begin = 'nu' === $start['keuze'] ? 'Deze maand zijn er geen trainingen meer. Je start met' : 'Je start met';
	}
	$volgende = ( new DateTimeImmutable( $start['maand'] . '-01' ) )->modify( '+1 month' )->format( 'Y-m' );
	return sprintf(
		'%s %s in %s × %s. Vanaf 1 %s betaal je elke 1e van de maand de trainingen van die maand.',
		$begin,
		$aantal,
		$maand( $start['maand'] ),
		grovia_abo_euro( $prijs_cent ),
		$maand( $volgende )
	);
}

/** Uitleg onder "Nu te betalen" bij een jaarabonnement (GRO-147). */
function grovia_abo_uitleg_jaar( int $prijs_cent ): string {
	return sprintf( '%d trainingen × %s, voor twaalf maanden. Je betaalt het jaar in één keer.', GROVIA_ABO_JAAR_TRAININGEN, grovia_abo_euro( $prijs_cent ) );
}
