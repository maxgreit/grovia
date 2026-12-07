<?php
/**
 * Tests voor het rekendeel van de abonnementspagina (GRO-133): maandtabel, kalender en jaarprijs.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_pagina.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/rooster.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/overzicht.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/pagina.php';

$fouten = 0;
function gelijk( $verwacht, $uitkomst, string $omschrijving ): void {
	global $fouten;
	if ( $verwacht === $uitkomst ) {
		echo "ok   {$omschrijving}\n";
		return;
	}
	$fouten++;
	echo "FOUT {$omschrijving}: verwacht " . var_export( $verwacht, true ) . ', kreeg ' . var_export( $uitkomst, true ) . "\n";
}

$lessen = grovia_abo_genereer_lessen( array( 'SU' => 1, 'KA' => 3 ), array( 7 ), array(), '2026-12-01', 13 );

// Maandtabel: zes maanden vanaf de lopende maand, met het aantal trainingen.
$tabel = grovia_abo_maanden_tabel( $lessen, 'SU', '2027-05', 4 );
gelijk( array( '2027-05', '2027-06', '2027-07', '2027-08' ), array_column( $tabel, 'maand' ), 'maanden achter elkaar, ook over de zomer' );
gelijk( array( 5, 4, 0, 5 ), array_column( $tabel, 'aantal' ), 'aantal trainingen per maand (maandag), juli zomerstop' );
gelijk( 'Mei 2027', $tabel[0]['naam'], 'maandnaam met hoofdletter' );
gelijk( array( false, false, true, false ), array_column( $tabel, 'zomerstop' ), 'zomerstop gemarkeerd' );
gelijk( array( '2026-12', '2027-01' ), array_column( grovia_abo_maanden_tabel( $lessen, 'KA', '2026-12', 2 ), 'maand' ), 'jaargrens' );

// Kalender van een maand, maandag eerst.
$kal = grovia_abo_kalender( '2027-02', $lessen['SU'], '2027-02-08' );
gelijk( 'Februari 2027', $kal['naam'], 'kalendernaam' );
gelijk( 4, count( $kal['weken'] ), 'februari 2027 beslaat vier weken (begint op maandag)' );
gelijk( array( 'dag' => 1, 'training' => true, 'geweest' => true, 'vandaag' => false ), $kal['weken'][0][0], '1 februari is een geweest training' );
gelijk( array( 'dag' => 8, 'training' => true, 'geweest' => false, 'vandaag' => true ), $kal['weken'][1][0], '8 februari is vandaag en een training' );
gelijk( array( 'dag' => 9, 'training' => false, 'geweest' => false, 'vandaag' => false ), $kal['weken'][1][1], '9 februari geen training' );
$kal = grovia_abo_kalender( '2026-12', $lessen['KA'], '2026-12-07' );
gelijk( array( null, 'dag' ), array( $kal['weken'][0][0], array_keys( $kal['weken'][0][1] )[0] ), 'december 2026 begint op dinsdag: maandag leeg' );
gelijk( 7, count( $kal['weken'][ count( $kal['weken'] ) - 1 ] ), 'laatste week aangevuld tot zeven vakjes' );
gelijk( 3, count( $kal['weken'][4] ) - count( array_filter( $kal['weken'][4] ) ), 'laatste week van december: na do 31 drie lege vakjes' );

// Jaarabonnement (ADR-025): 40 trainingen.
gelijk( 46000, grovia_abo_jaarbedrag( 1150 ), 'jaar speler € 460' );
gelijk( 54000, grovia_abo_jaarbedrag( 1350 ), 'jaar keeper € 540' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
