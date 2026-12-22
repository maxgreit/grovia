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
require __DIR__ . '/../../plugins/grovia-abonnementen/academiestijl.php';

$fouten = 0;
const GROVIA_ABO_ACADEMIE_NAMEN_TEST = array( 'KA' => 'Kolping Academie', 'SU' => 'Schagen United Academie', 'SVW' => "SVW'27 Academie" ); // zoals mijnaccount.php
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

// Uitleg onder "Nu te betalen" (GRO-147): SU traint op maandag, juli is zomerstop.
$uitleg = fn( string $vandaag, int $keuze, int $prijs ) => grovia_abo_uitleg_nu( grovia_abo_startopties( $lessen, 'SU', $vandaag )[ $keuze ], $prijs, $vandaag );
gelijk( 'Nog 1 training in december × € 14,75. Vanaf 1 januari betaal je elke 1e van de maand de trainingen van die maand.', $uitleg( '2026-12-22', 0, 1475 ), 'keeper, nog één training deze maand' );
gelijk( 'Nog 3 trainingen in december × € 12,75. Vanaf 1 januari betaal je elke 1e van de maand de trainingen van die maand.', $uitleg( '2026-12-14', 0, 1275 ), 'speler, meer trainingen deze maand' );
gelijk( 'Je start met 4 trainingen in januari × € 12,75. Vanaf 1 februari betaal je elke 1e van de maand de trainingen van die maand.', $uitleg( '2026-12-22', 1, 1275 ), 'start per de 1e' );
gelijk( 'Deze maand zijn er geen trainingen meer. Je start met 4 trainingen in januari × € 12,75. Vanaf 1 februari betaal je elke 1e van de maand de trainingen van die maand.', $uitleg( '2026-12-29', 0, 1275 ), 'geen trainingen meer deze maand: de volgende maand' );
gelijk( 'Deze maand zijn er geen trainingen meer. Je start met 5 trainingen in augustus × € 12,75. Vanaf 1 september betaal je elke 1e van de maand de trainingen van die maand.', $uitleg( '2027-06-29', 0, 1275 ), 'zomerstop overgeslagen' );
gelijk( 'Er staan nog geen trainingen gepland.', grovia_abo_uitleg_nu( array( 'keuze' => 'nu', 'maand' => '2026-12', 'aantal' => 0 ), 1275, '2026-12-22' ), 'geen lessen bekend' );
gelijk( '40 trainingen × € 13,50, voor twaalf maanden. Je betaalt het jaar in één keer.', grovia_abo_uitleg_jaar( 1350 ), 'jaarabonnement keeper' );

// Clubkleuren per academie (GRO-141), uit academie.js van de mock-up.
gelijk( '#FEDF32', grovia_abo_academie_stijl( 'SU' )['accent'], 'Schagen United geel' );
gelijk( '#E63812', grovia_abo_academie_stijl( 'KA' )['accent'], 'Kolping rood' );
gelijk( '#1F3C88', grovia_abo_academie_stijl( 'KA' )['tweede'], 'Kolping tweede kleur blauw' );
gelijk( '#518F34', grovia_abo_academie_stijl( 'SVW' )['accent'], "SVW'27 groen" );
gelijk( '#FF5C00', grovia_abo_academie_stijl( 'XX' )['accent'], 'onbekende academie: Grovia-oranje' );
foreach ( array( 'SU', 'KA', 'SVW' ) as $code ) {
	$s = grovia_abo_academie_stijl( $code );
	gelijk( true, str_starts_with( $s['logo'], 'https://grovia.nl/wp-content/uploads/' ) && str_starts_with( $s['hero'], 'https://grovia.nl/wp-content/uploads/' ), "{$code}: logo en hero uit de mediabibliotheek" );
	gelijk( $s['naam'], GROVIA_ABO_ACADEMIE_NAMEN_TEST[ $code ], "{$code}: naam gelijk aan Mijn account" );
}
gelijk( '--oranje:#E63812;--oranje-hover:#C92F0E;--op-accent:#FFFFFF;--accent-zacht:#FDEBE6;--tweede:#1F3C88', grovia_abo_academie_css_vars( 'KA' ), 'CSS-variabelen voor Kolping' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
