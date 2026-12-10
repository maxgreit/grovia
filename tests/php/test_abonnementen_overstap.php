<?php
/**
 * Tests voor de overstap van maand naar jaar (GRO-139).
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_overstap.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/jaar.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/overstap.php';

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

// Start van het jaar: de 1e van de eerstvolgende maand.
gelijk( '2027-01-01', grovia_abo_overstap_jaarstart( '2026-12-10', '2027-01-01' ), 'midden december: 1 januari' );
gelijk( '2027-01-01', grovia_abo_overstap_jaarstart( '2026-12-31', '2027-01-01' ), 'laatste dag van de maand' );
gelijk( '2027-01-01', grovia_abo_overstap_jaarstart( '2026-12-01', '2027-01-01' ), 'op de 1e (incasso december al gedaan)' );
gelijk( '2027-01-01', grovia_abo_overstap_jaarstart( '2026-12-10', '' ), 'zonder volgende incasso' );
gelijk( '2027-02-01', grovia_abo_overstap_jaarstart( '2026-12-10', '2027-02-01' ), 'januari al betaald (start per 1 januari): pas februari' );
gelijk( '2027-01-01', grovia_abo_overstap_jaarstart( '2026-12-10', '2026-12-15 03:00:00' ), 'oude incassodatum telt niet' );
gelijk( '2028-01-01', grovia_abo_jaar_einde( grovia_abo_overstap_jaarstart( '2026-12-10', '2027-01-01' ) ), 'volgende verlenging = start + 12 maanden' );

// Wanneer niet.
$goed = array( 'status' => 'active', 'jaar' => false, 'opgezegd' => false, 'pauze' => false, 'open' => false, 'volgende' => '2027-01-01', 'overstap' => false );
gelijk( null, grovia_abo_overstap_blokkade( $goed ), 'actief maandabonnement mag' );
gelijk( 'Dit is al een jaarabonnement.', grovia_abo_overstap_blokkade( array( 'jaar' => true ) + $goed ), 'al jaar' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'opgezegd' => true ) + $goed ) ), 'opgezegd blokkeert' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'pauze' => true ) + $goed ) ), 'pauze blokkeert' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'open' => true, 'status' => 'on-hold' ) + $goed ) ), 'open betaling blokkeert' );
gelijk( 'Er staat nog een betaling open. Betaal die eerst; daarna kun je overstappen.', grovia_abo_overstap_blokkade( array( 'open' => true, 'status' => 'on-hold' ) + $goed ), 'open betaling gaat voor status' );
gelijk( 'Dit abonnement is opgezegd. Trek de opzegging eerst in als je wilt overstappen.', grovia_abo_overstap_blokkade( array( 'status' => 'pending-cancel', 'opgezegd' => true ) + $goed ), 'opgezegd (pending-cancel) noemt de opzegging' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'status' => 'pending' ) + $goed ) ), 'eerste betaling niet binnen blokkeert' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'volgende' => '' ) + $goed ) ), 'geen volgende incasso blokkeert' );
gelijk( true, is_string( grovia_abo_overstap_blokkade( array( 'overstap' => true ) + $goed ) ), 'tweede keer overstappen blokkeert' );

// Bedragen.
gelijk( array( 'jaar' => 46000, 'korting' => 0, 'te_betalen' => 46000 ), grovia_abo_overstap_bedragen( 46000, 1275, 0 ), 'zonder tegoed' );
gelijk( array( 'jaar' => 46000, 'korting' => 2550, 'te_betalen' => 43450 ), grovia_abo_overstap_bedragen( 46000, 1275, 2 ), 'twee trainingen tegoed tegen de maandprijs' );
gelijk( array( 'jaar' => 54000, 'korting' => 1475, 'te_betalen' => 52525 ), grovia_abo_overstap_bedragen( 54000, 1475, 1 ), 'keeper' );
gelijk( array( 'jaar' => 1000, 'korting' => 1000, 'te_betalen' => 0 ), grovia_abo_overstap_bedragen( 1000, 1275, 5 ), 'korting nooit meer dan het jaarbedrag' );
gelijk( array( 'jaar' => 46000, 'korting' => 0, 'te_betalen' => 46000 ), grovia_abo_overstap_bedragen( 46000, 1275, -1 ), 'negatief tegoed telt niet' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nAlles goed\n";
exit( $fouten ? 1 : 0 );
