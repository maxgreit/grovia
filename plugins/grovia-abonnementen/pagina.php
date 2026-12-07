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
