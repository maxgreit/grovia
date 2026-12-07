<?php
/**
 * Tests voor het rekendeel van Mijn account (GRO-111): bedragen, verwachte incasso, status en trainingen.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_overzicht.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/rooster.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/overzicht.php';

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

// Bedragen en prijstekst.
gelijk( '€ 63,75', grovia_abo_euro( 6375 ), 'euro met komma' );
gelijk( '€ 1.275,00', grovia_abo_euro( 127500 ), 'duizendtallen met punt' );
gelijk( '€ 0,00', grovia_abo_euro( 0 ), 'nul' );
gelijk( '€ 12,75 per training', grovia_abo_prijs_tekst( 1275 ), 'prijstekst' );

// Verwachte incasso.
gelijk( array( 'aantal' => 4, 'cent' => 5100, 'tekst' => '4 trainingen × € 12,75 = € 51,00' ), grovia_abo_verwacht( $lessen, 'SU', '2027-01', 1275 ), 'januari SU speler' );
gelijk( array( 'aantal' => 5, 'cent' => 7375, 'tekst' => '5 trainingen × € 14,75 = € 73,75' ), grovia_abo_verwacht( $lessen, 'KA', '2026-12', 1475 ), 'december KA keeper' );
gelijk( array( 'aantal' => 1, 'cent' => 1275, 'tekst' => '1 training × € 12,75 = € 12,75' ), grovia_abo_verwacht( array( 'SU' => array( '2027-02-01' ) ), 'SU', '2027-02', 1275 ), 'enkelvoud bij één training' );
gelijk( array( 'aantal' => 0, 'cent' => 0, 'tekst' => 'zomerstop, geen trainingen' ), grovia_abo_verwacht( $lessen, 'SU', '2027-07', 1275 ), 'juli zomerstop' );

// Status.
gelijk( array( 'Actief', 'goed' ), grovia_abo_status( 'active' ), 'actief' );
gelijk( array( 'Wacht op betaling', 'let' ), grovia_abo_status( 'pending' ), 'wacht op eerste betaling' );
gelijk( array( 'In de wacht', 'let' ), grovia_abo_status( 'on-hold' ), 'in de wacht (bijv. mislukte incasso)' );
gelijk( array( 'Opgezegd', 'oranje' ), grovia_abo_status( 'pending-cancel' ), 'opgezegd, loopt nog af' );
gelijk( array( 'Gestopt', '' ), grovia_abo_status( 'cancelled' ), 'gestopt' );
gelijk( array( 'Geen abonnement', '' ), grovia_abo_status( '' ), 'geen abonnement' );

// Datums.
gelijk( 'vrijdag 1 januari 2027', grovia_abo_datum_lang( '2027-01-01' ), 'lange datum' );
gelijk( '6 jan', grovia_abo_datum_kort( '2027-01-06' ), 'korte datum' );
gelijk( 'januari 2027', grovia_abo_maand_naam( '2027-01' ), 'maandnaam' );

// Trainingen van een maand met status.
gelijk(
	array(
		array( 'datum' => '2027-01-06', 'kort' => 'wo 6 jan', 'status' => 'Geweest' ),
		array( 'datum' => '2027-01-13', 'kort' => 'wo 13 jan', 'status' => 'Vandaag' ),
		array( 'datum' => '2027-01-20', 'kort' => 'wo 20 jan', 'status' => 'Gepland' ),
		array( 'datum' => '2027-01-27', 'kort' => 'wo 27 jan', 'status' => 'Gepland' ),
	),
	grovia_abo_trainingen_lijst( $lessen, 'KA', '2027-01', '2027-01-13' ),
	'trainingen januari KA, vandaag 13 januari'
);

// Volgende incasso over alle kinderen: de vroegste datum, opgeteld.
$kinderen = array(
	array( 'naam' => 'Sam', 'volgende' => '2027-01-01', 'verwacht' => array( 'aantal' => 4, 'cent' => 5100, 'tekst' => '4 trainingen × € 12,75 = € 51,00' ) ),
	array( 'naam' => 'Lot', 'volgende' => '2027-01-01', 'verwacht' => array( 'aantal' => 4, 'cent' => 5900, 'tekst' => '4 trainingen × € 14,75 = € 59,00' ) ),
	array( 'naam' => 'Daan', 'volgende' => '', 'verwacht' => null ),
	array( 'naam' => 'Mila', 'volgende' => '2027-02-01', 'verwacht' => array( 'aantal' => 4, 'cent' => 5100, 'tekst' => '' ) ),
);
$incasso = grovia_abo_volgende_incasso( $kinderen );
gelijk( '2027-01-01', $incasso['datum'], 'vroegste incassodatum' );
gelijk( 11000, $incasso['cent'], 'totaal van die datum' );
gelijk( array( 'Sam', 'Lot' ), array_column( $incasso['regels'], 'naam' ), 'regels van die datum' );
gelijk( null, grovia_abo_volgende_incasso( array( array( 'naam' => 'Daan', 'volgende' => '', 'verwacht' => null ) ) ), 'geen incasso gepland' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
