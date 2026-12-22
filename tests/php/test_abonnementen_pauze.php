<?php
/**
 * Tests voor pauze en opzeggen (GRO-112).
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_pauze.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/overzicht.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/pauze.php';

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

$lessen = array( '2026-12-14', '2026-12-21', '2026-12-28', '2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01' );

// Einde van een pauze: van + weken, t/m de dag ervoor.
gelijk( '2027-01-17', grovia_abo_pauze_tot( '2026-12-21', 4 ), '4 weken vanaf 21 dec: t/m 17 jan' );
gelijk( '2026-12-27', grovia_abo_pauze_tot( '2026-12-21', 1 ), '1 week' );

// Controle van een aanvraag.
gelijk( null, grovia_abo_pauze_fout( '2026-12-21', 4, '2026-12-08', $lessen, '2026-11-01' ), 'geldige aanvraag' );
gelijk( 'Kies 1 tot en met 13 weken.', grovia_abo_pauze_fout( '2026-12-21', 0, '2026-12-08', $lessen, '2026-11-01' ), '0 weken' );
gelijk( 'Kies 1 tot en met 13 weken.', grovia_abo_pauze_fout( '2026-12-21', 14, '2026-12-08', $lessen, '2026-11-01' ), 'meer dan 3 maanden' );
gelijk( 'Kies een training in de toekomst als begin.', grovia_abo_pauze_fout( '2026-12-07', 2, '2026-12-08', $lessen, '2026-11-01' ), 'begin in het verleden' );
gelijk( 'Kies een training in de toekomst als begin.', grovia_abo_pauze_fout( '2026-12-22', 2, '2026-12-08', $lessen, '2026-11-01' ), 'begin is geen training' );

// Abonnement dat later ingaat (GRO-150): trainingen vóór de start zijn niet betaald, dus geen begin van een pauze.
gelijk( array( '2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01' ), grovia_abo_pauze_trainingen( $lessen, '2026-12-15', '2027-01-01' ), 'start 1 januari: keuze vanaf januari' );
gelijk( '2027-01-04', grovia_abo_pauze_trainingen( $lessen, '2026-12-15', '2027-01-04' )[0], 'training op de startdag zelf telt mee' );
gelijk( '2026-12-21', grovia_abo_pauze_trainingen( $lessen, '2026-12-21', '2026-11-01' )[0], 'lopend abonnement: vanaf vandaag' );
gelijk( '2026-12-21', grovia_abo_pauze_trainingen( $lessen, '2026-12-15', '' )[0], 'geen startdatum bekend: vanaf vandaag' );
gelijk( 'Het abonnement gaat in op ' . grovia_abo_datum_lang( '2027-01-01' ) . '. Kies een training vanaf die datum.', grovia_abo_pauze_fout( '2026-12-21', 2, '2026-12-15', $lessen, '2027-01-01' ), 'server weigert een begin vóór de start' );
gelijk( null, grovia_abo_pauze_fout( '2027-01-04', 2, '2026-12-15', $lessen, '2027-01-01' ), 'eerste training na de start mag' );

// Welke trainingen tellen niet mee? Alleen goedgekeurde pauzes.
$pauzes = array(
	array( 'van' => '2026-12-21', 'tot' => '2027-01-03', 'status' => 'goedgekeurd' ),
	array( 'van' => '2027-01-18', 'tot' => '2027-01-24', 'status' => 'aangevraagd' ),
	array( 'van' => '2027-01-25', 'tot' => '2027-01-31', 'status' => 'afgewezen' ),
);
gelijk( true, grovia_abo_in_pauze( '2026-12-28', $pauzes ), 'in goedgekeurde pauze' );
gelijk( false, grovia_abo_in_pauze( '2027-01-18', $pauzes ), 'aangevraagd telt nog niet' );
gelijk( false, grovia_abo_in_pauze( '2027-01-25', $pauzes ), 'afgewezen telt niet' );
gelijk( array( '2026-12-14', '2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25', '2027-02-01' ), grovia_abo_zonder_pauze( $lessen, $pauzes ), 'trainingen zonder de pauze' );

// Pauze in een maand die al betaald is: als uitval verrekenen (reden "Pauze").
gelijk(
	array( '2026-12-21' => 'Pauze', '2026-12-28' => 'Pauze' ),
	grovia_abo_pauze_als_uitval( array( '2026-12-14', '2026-12-21', '2026-12-28' ), $pauzes ),
	'betaalde trainingen in de pauze'
);

// Wat ziet de ouder?
gelijk( 'Pauze ma 21 dec t/m zo 3 jan', grovia_abo_pauze_tekst( $pauzes[0] ), 'periode in tekst' );
gelijk( 'gepland', grovia_abo_pauze_fase( $pauzes[0], '2026-12-08' ), 'pauze in de toekomst' );
gelijk( 'nu', grovia_abo_pauze_fase( $pauzes[0], '2026-12-28' ), 'pauze loopt' );
gelijk( 'voorbij', grovia_abo_pauze_fase( $pauzes[0], '2027-01-04' ), 'pauze voorbij' );

// Opzeggen: een maand opzegtermijn per de 1e.
gelijk( '2027-02-01', grovia_abo_opzeg_einde( '2026-12-08' ), 'opzeggen in december: stop per 1 februari' );
gelijk( '2027-02-01', grovia_abo_opzeg_einde( '2026-12-31' ), 'ook op de laatste dag van de maand' );
gelijk( '2027-03-01', grovia_abo_opzeg_einde( '2027-01-01' ), 'op de 1e: twee maanden later' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
