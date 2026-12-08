<?php
/**
 * Tests voor de startdatum (GRO-134): nu of per de 1e van de volgende maand met trainingen.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_start.php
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

// SU traint op maandag; juli is zomerstop.
$lessen = grovia_abo_genereer_lessen( array( 'SU' => 1 ), array( 7 ), array(), '2026-12-01', 13 );

// Startdatum uit de keuze.
gelijk( '2026-12-08', grovia_abo_startdatum( 'nu', '2026-12-08' ), 'nu = vandaag' );
gelijk( '2027-01-01', grovia_abo_startdatum( '2027-01-01', '2026-12-08' ), 'per de 1e = die dag' );
gelijk( '2027-01-05', grovia_abo_startdatum( '2027-01-01', '2027-01-05' ), 'per de 1e die al voorbij is: vandaag' );
gelijk( '2026-12-08', grovia_abo_startdatum( 'onzin', '2026-12-08' ), 'onbekende keuze: nu' );

// Keuzes op 8 december: nu (14, 21, 28 dec) of per 1 januari (4, 11, 18, 25 jan).
$opties = grovia_abo_startopties( $lessen, 'SU', '2026-12-08' );
gelijk( array( 'nu', '2027-01-01' ), array_column( $opties, 'keuze' ), 'twee keuzes' );
gelijk( array( '2026-12', 3, '2026-12-14' ), array( $opties[0]['maand'], $opties[0]['aantal'], $opties[0]['eerste'] ), 'nu: december, 3 trainingen vanaf 14 dec' );
gelijk( array( '2027-01', 4, '2027-01-04' ), array( $opties[1]['maand'], $opties[1]['aantal'], $opties[1]['eerste'] ), 'per 1 januari: hele januari' );

// Na de laatste training van de maand is "nu" al de volgende maand: dan één keuze.
$opties = grovia_abo_startopties( $lessen, 'SU', '2026-12-29' );
gelijk( array( 'nu' ), array_column( $opties, 'keuze' ), 'geen trainingen meer deze maand: alleen nu' );
gelijk( '2027-01', $opties[0]['maand'], 'nu = januari' );

// De volgende maand met trainingen: over de zomerstop heen.
$opties = grovia_abo_startopties( $lessen, 'SU', '2027-06-10' );
gelijk( array( 'nu', '2027-08-01' ), array_column( $opties, 'keuze' ), 'juni: volgende keuze slaat juli (zomerstop) over' );

// Is een keuze toegestaan?
$opties = grovia_abo_startopties( $lessen, 'SU', '2026-12-08' );
gelijk( true, grovia_abo_startkeuze_geldig( 'nu', $opties ), 'nu mag' );
gelijk( true, grovia_abo_startkeuze_geldig( '2027-01-01', $opties ), 'aangeboden maand mag' );
gelijk( false, grovia_abo_startkeuze_geldig( '2027-03-01', $opties ), 'niet aangeboden maand mag niet' );
gelijk( false, grovia_abo_startkeuze_geldig( '2027-01-11', $opties ), 'losse training mag niet' );

// Startbedrag en eerste incasso bij een start per de 1e van de volgende maand.
$start = grovia_abo_startup( $lessen, 'SU', grovia_abo_startdatum( '2027-01-01', '2026-12-08' ) );
gelijk( array( 'maand' => '2027-01', 'aantal' => 4 ), $start, 'startbedrag: hele januari' );
gelijk( '2027-02-01 10:00:00', grovia_abo_volgende_betaling( '2027-01-01 10:00:00', $start['maand'] ), 'eerste incasso: 1 februari' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
