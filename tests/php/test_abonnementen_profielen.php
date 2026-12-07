<?php
/**
 * Tests voor de kindprofielen (GRO-109): toevoegen, zoeken, wijzigen, verwijderen en de eigenaarscontrole.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_profielen.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/kind.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/profielen.php';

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

$sam = array( 'naam' => 'Sam de Vries', 'geboortedatum' => '2015-05-01', 'vereniging' => 'Kolping Boys', 'team' => 'JO11-1' );
$lot = array( 'naam' => 'Lot de Vries', 'geboortedatum' => '2017-03-02', 'vereniging' => 'Kolping Boys', 'team' => 'JO9-2' );

// Toevoegen.
[ $kinderen, $id_sam ] = grovia_abo_kind_toevoegen( array(), $sam, 'k-1' );
gelijk( 'k-1', $id_sam, 'nieuw kind krijgt de nieuwe id' );
gelijk( array( array( 'id' => 'k-1' ) + $sam ), $kinderen, 'kind staat in de lijst met id' );
[ $kinderen, $id_lot ] = grovia_abo_kind_toevoegen( $kinderen, $lot, 'k-2' );
gelijk( 2, count( $kinderen ), 'tweede kind erbij' );
[ $kinderen, $id_nog ] = grovia_abo_kind_toevoegen( $kinderen, array( 'naam' => ' sam de vries ', 'team' => 'JO12-1' ) + $sam, 'k-3' );
gelijk( 'k-1', $id_nog, 'zelfde naam en geboortedatum: bestaand kind, geen dubbel profiel' );
gelijk( 2, count( $kinderen ), 'nog steeds twee kinderen' );
gelijk( 'JO12-1', grovia_abo_kind_zoek( $kinderen, 'k-1' )['team'], 'bestaand kind krijgt het nieuwe team' );

// Zoeken = eigenaarscontrole: een id die niet in de eigen lijst staat, bestaat niet voor deze ouder.
gelijk( 'Lot de Vries', grovia_abo_kind_zoek( $kinderen, 'k-2' )['naam'], 'eigen kind gevonden' );
gelijk( null, grovia_abo_kind_zoek( $kinderen, 'k-99' ), 'id van een ander (of verzonnen) niet gevonden' );
gelijk( null, grovia_abo_kind_zoek( $kinderen, '' ), 'lege id niet gevonden' );

// Wijzigen.
$gewijzigd = grovia_abo_kind_wijzigen( $kinderen, 'k-2', array( 'team' => 'JO10-1' ) + $lot );
gelijk( 'JO10-1', grovia_abo_kind_zoek( $gewijzigd, 'k-2' )['team'], 'team gewijzigd' );
gelijk( 'k-2', grovia_abo_kind_zoek( $gewijzigd, 'k-2' )['id'], 'id blijft gelijk' );
gelijk( null, grovia_abo_kind_wijzigen( $kinderen, 'k-99', $lot ), 'kind van een ander wijzigen kan niet' );

// Verwijderen.
gelijk( null, grovia_abo_kind_verwijderen( $kinderen, 'k-1', array( 'k-1' ) ), 'kind met een actief abonnement verwijderen kan niet' );
gelijk( array( 'k-1' ), array_column( grovia_abo_kind_verwijderen( $kinderen, 'k-2', array( 'k-1' ) ), 'id' ), 'kind zonder abonnement verwijderd' );
gelijk( null, grovia_abo_kind_verwijderen( $kinderen, 'k-99', array() ), 'kind van een ander verwijderen kan niet' );

// Velden controleren.
gelijk( null, grovia_abo_kind_velden_fout( $sam, '2026-12-07' ), 'volledig profiel in orde' );
gelijk( 'Vul de vereniging in.', grovia_abo_kind_velden_fout( array( 'vereniging' => '' ) + $sam, '2026-12-07' ), 'vereniging verplicht' );
gelijk( 'Vul het team in.', grovia_abo_kind_velden_fout( array( 'team' => ' ' ) + $sam, '2026-12-07' ), 'team verplicht' );
gelijk( 'Vul een geldige geboortedatum in.', grovia_abo_kind_velden_fout( array( 'geboortedatum' => '2015-13-01' ) + $sam, '2026-12-07' ), 'geboortedatum gecontroleerd' );

// Weergave.
gelijk( '01-05-2015', grovia_abo_datum_nl( '2015-05-01' ), 'geboortedatum als dd-mm-jjjj' );
gelijk( '', grovia_abo_datum_nl( 'onzin' ), 'ongeldige datum leeg' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
