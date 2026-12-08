<?php
/**
 * Tests voor de verrekening bij uitval (GRO-121).
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_verrekening.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/overzicht.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/verrekening.php';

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

$lessen = array( '2026-12-02', '2026-12-09', '2026-12-16', '2026-12-23', '2026-12-30', '2027-01-06', '2027-01-13' );

// Welke datums worden in een maand gefactureerd?
gelijk( array( '2026-12-09', '2026-12-16', '2026-12-23', '2026-12-30' ), grovia_abo_datums_in_maand( $lessen, '2026-12', '2026-12-08' ), 'startbedrag: vanaf vandaag' );
gelijk( array( '2027-01-06', '2027-01-13' ), grovia_abo_datums_in_maand( $lessen, '2027-01', null ), 'verlenging: hele maand' );

// Bijhouden per maand; opnieuw opbouwen overschrijft dezelfde maand.
$g = grovia_abo_gefactureerd_bij( array(), '2026-12', array( '2026-12-16', '2026-12-09' ) );
gelijk( array( '2026-12' => array( '2026-12-09', '2026-12-16' ) ), $g, 'gefactureerd gesorteerd per maand' );
$g = grovia_abo_gefactureerd_bij( $g, '2027-01', array( '2027-01-06' ) );
$g = grovia_abo_gefactureerd_bij( $g, '2027-01', array( '2027-01-06', '2027-01-13' ) );
gelijk( array( '2027-01-06', '2027-01-13' ), $g['2027-01'], 'zelfde maand opnieuw: overschreven, niet dubbel' );

// Wat moet verrekend worden bij de verlenging van februari?
$uitgevallen = array( '2026-12-16' => 'Veld afgekeurd', '2027-01-13' => 'Onweer', '2027-02-03' => 'Sneeuw', '2026-11-04' => 'Oud' );
gelijk( array( '2026-12-16', '2027-01-13' ), grovia_abo_te_verrekenen( $g, $uitgevallen, array(), '2027-02' ), 'gefactureerd en uitgevallen, eerdere maanden' );
gelijk( array( '2027-01-13' ), grovia_abo_te_verrekenen( $g, $uitgevallen, array( '2026-12-16' ), '2027-02' ), 'al verrekend: niet nog eens' );
gelijk( array( '2026-12-16' ), grovia_abo_te_verrekenen( $g, $uitgevallen, array(), '2027-01' ), 'de maand die nu gefactureerd wordt telt niet mee' );
gelijk( array(), grovia_abo_te_verrekenen( array( '2026-12' => array( '2026-12-09' ) ), $uitgevallen, array(), '2027-02' ), 'uitgevallen vóór de incasso: nooit gefactureerd, dus niets terug' );

// Hoeveel past er in deze maand? Nooit meer korting dan trainingen; de rest schuift door.
gelijk( array( '2026-12-16', '2027-01-13' ), grovia_abo_korting_deze_maand( array( '2026-12-16', '2027-01-13' ), 4 ), 'past: alles' );
gelijk( array( '2026-12-16' ), grovia_abo_korting_deze_maand( array( '2026-12-16', '2027-01-13' ), 1 ), 'past niet: oudste eerst' );
gelijk( array(), grovia_abo_korting_deze_maand( array( '2026-12-16' ), 0 ), 'zomerstop: schuift door' );

// Omschrijving op de order.
gelijk( 'Korting: 1 training uitgevallen (wo 16 dec: Veld afgekeurd)', grovia_abo_korting_tekst( array( '2026-12-16' ), $uitgevallen ), 'tekst enkelvoud' );
gelijk( 'Korting: 2 trainingen uitgevallen (wo 16 dec: Veld afgekeurd; wo 13 jan: Onweer)', grovia_abo_korting_tekst( array( '2026-12-16', '2027-01-13' ), $uitgevallen ), 'tekst meervoud' );

// Verrekend bijhouden.
gelijk( array( '2026-12-16', '2027-01-13' ), grovia_abo_verrekend_bij( array( '2027-01-13' ), array( '2026-12-16', '2027-01-13' ) ), 'verrekend: uniek en gesorteerd' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
