<?php
/**
 * Tests voor het rekendeel van plugins/grovia-abonnementen (GRO-107).
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_rooster.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/rooster.php';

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

$academies = array( 'SU' => 1, 'KA' => 3, 'SVW' => 6 );
$zomerstop = array( 7 );
$uitval    = array( 'KA' => array( '2027-01-13' ) );
$lessen    = grovia_abo_genereer_lessen( $academies, $zomerstop, $uitval, '2026-12-01', 13 );

// Lessen genereren.
gelijk( array( 'SU', 'KA', 'SVW' ), array_keys( $lessen ), 'elke academie krijgt lessen' );
gelijk( '2026-12-02', $lessen['KA'][0], 'eerste les KA is woensdag 2 december' );
gelijk( true, in_array( '2027-01-06', $lessen['KA'], true ), 'woensdag 6 januari is een les' );
gelijk( false, in_array( '2027-01-13', $lessen['KA'], true ), 'uitvaldatum 13 januari is geen les' );
gelijk( '2027-12-27', end( $lessen['SU'] ), 'dertien maanden: laatste les SU in december 2027' );

// Trainingen per maand.
gelijk( 5, grovia_abo_trainingen( $lessen, 'KA', '2026-12' ), 'december 2026 KA (woensdag) heeft vijf trainingen' );
gelijk( 4, grovia_abo_trainingen( $lessen, 'SU', '2027-01' ), 'januari 2027 SU (maandag) heeft vier trainingen' );
gelijk( 3, grovia_abo_trainingen( $lessen, 'KA', '2027-01' ), 'januari 2027 KA: vier woensdagen min één uitval' );
gelijk( 0, grovia_abo_trainingen( $lessen, 'SVW', '2027-07' ), 'juli is zomerstop' );
gelijk( 4, grovia_abo_trainingen( $lessen, 'SVW', '2027-02' ), 'februari 2027 SVW (zaterdag) heeft vier trainingen' );
gelijk( 0, grovia_abo_trainingen( $lessen, 'XX', '2027-02' ), 'onbekende academie heeft geen trainingen' );

// Resterende trainingen (start-up fee).
gelijk( 3, grovia_abo_trainingen( $lessen, 'KA', '2026-12', '2026-12-16' ), 'vanaf 16 december (inclusief) nog 16, 23 en 30' );
gelijk( 2, grovia_abo_trainingen( $lessen, 'KA', '2026-12', '2026-12-17' ), 'vanaf 17 december nog 23 en 30' );
gelijk( 0, grovia_abo_trainingen( $lessen, 'KA', '2026-12', '2026-12-31' ), 'na de laatste training van de maand niets meer' );

// Product herkennen.
gelijk( array( 'academie' => 'KA', 'soort' => 'speler' ), grovia_abo_product_info( array( 'abonnement', 'kolping-academie', 'voetbaltraining', 'formulier' ) ), 'abonnement speler Kolping' );
gelijk( array( 'academie' => 'SVW', 'soort' => 'keeper' ), grovia_abo_product_info( array( 'abonnement', 'svw27-academie', 'keeperstraining' ) ), 'abonnement keeper SVW' );
gelijk( array( 'academie' => 'SU', 'soort' => 'speler' ), grovia_abo_product_info( array( 'schagen-united', 'abonnement' ) ), 'zonder soortcategorie is het speler' );
gelijk( null, grovia_abo_product_info( array( 'kolping-academie', 'voetbaltraining', 'formulier' ) ), 'cyclusproduct is geen abonnement' );
gelijk( null, grovia_abo_product_info( array( 'abonnement', 'minimove' ) ), 'abonnement zonder bekende academie telt niet' );

// Prijs en bedrag.
$tarieven = array( 'KA' => array( 'speler' => 1275, 'keeper' => 1475 ) );
gelijk( 1475, grovia_abo_prijs_cent( $tarieven, 'KA', 'keeper' ), 'keeperprijs Kolping' );
gelijk( null, grovia_abo_prijs_cent( $tarieven, 'SU', 'speler' ), 'geen tarief bekend' );
gelijk( '63.75', grovia_abo_bedrag( 5, 1275 ), 'vijf trainingen speler' );
gelijk( '59.00', grovia_abo_bedrag( 4, 1475 ), 'vier trainingen keeper' );
gelijk( '0.00', grovia_abo_bedrag( 0, 1275 ), 'zomerstop kost niets' );

// Start-up fee: rest van de maand, of de volgende maand met trainingen als er deze maand niets meer is.
gelijk( array( 'maand' => '2026-12', 'aantal' => 4 ), grovia_abo_startup( $lessen, 'KA', '2026-12-07' ), '7 december KA: 9, 16, 23 en 30 december' );
gelijk( array( 'maand' => '2027-01', 'aantal' => 4 ), grovia_abo_startup( $lessen, 'SU', '2026-12-31' ), 'na de laatste training: de trainingen van januari' );
gelijk( array( 'maand' => '2027-08', 'aantal' => 5 ), grovia_abo_startup( $lessen, 'SU', '2027-06-30' ), 'na de laatste training van juni slaat de start-up fee de zomerstop over' );
gelijk( array( 'maand' => '2027-02', 'aantal' => 4 ), grovia_abo_startup( $lessen, 'SU', '2027-02-01' ), 'afsluiten op maandag 1 februari: de hele maand' );
gelijk( array( 'maand' => '2026-12', 'aantal' => 0 ), grovia_abo_startup( $lessen, 'XX', '2026-12-07' ), 'onbekende academie: niets' );

// Eerste verlenging na de maand die de start-up fee al betaalt.
gelijk( null, grovia_abo_volgende_betaling( '2027-01-01 03:00:00', '2026-12' ), 'start-up fee december, verlenging 1 januari: klopt al' );
gelijk( '2027-02-01 03:00:00', grovia_abo_volgende_betaling( '2027-01-01 03:00:00', '2027-01' ), 'start-up fee januari: eerste verlenging pas 1 februari' );
gelijk( '2027-03-01 03:00:00', grovia_abo_volgende_betaling( '2027-02-01 03:00:00', '2027-02' ), 'afsluiten op de 1e: geen tweede betaling voor dezelfde maand' );
gelijk( '2027-09-01 03:00:00', grovia_abo_volgende_betaling( '2027-07-01 03:00:00', '2027-08' ), 'start-up fee augustus: eerste verlenging 1 september' );
gelijk( null, grovia_abo_volgende_betaling( '', '2027-01' ), 'geen volgende betaling: niets aanpassen' );
gelijk( null, grovia_abo_volgende_betaling( '0', '2027-01' ), 'Subscriptions geeft 0 zonder volgende betaling: niets aanpassen' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
