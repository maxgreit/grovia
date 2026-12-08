<?php
/**
 * Tests voor het inlezen van lessen en tarieven uit de beheerapp (GRO-132).
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_sync.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/sync.php';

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

$goed = array(
	'gemaakt_op'   => '2026-12-08T09:00:00+00:00',
	'lessen'       => array( 'KA' => array( '2026-12-09', '2026-12-16' ), 'SU' => array() ),
	'tarieven'     => array( 'KA' => array( 'speler' => 1275, 'keeper' => 1475 ) ),
	'jaartarieven' => array( 'KA' => array( 'speler' => 1150 ) ),
);

// Controleren.
$kopie = grovia_abo_sync_controleer( $goed );
gelijk( array( 'KA' => array( '2026-12-09', '2026-12-16' ) ), $kopie['lessen'], 'lessen overgenomen, lege academie weggelaten' );
gelijk( array( 'KA' => array( 'speler' => 1275, 'keeper' => 1475 ) ), $kopie['tarieven'], 'tarieven overgenomen' );
gelijk( array( 'KA' => array( 'speler' => 1150 ) ), $kopie['jaartarieven'], 'jaartarieven overgenomen' );
gelijk( null, grovia_abo_sync_controleer( null ), 'geen antwoord: weigeren' );
gelijk( null, grovia_abo_sync_controleer( 'kapot' ), 'geen array: weigeren' );
gelijk( null, grovia_abo_sync_controleer( array( 'lessen' => array() ) + $goed ), 'geen enkele les: weigeren (liever de oude kopie)' );
gelijk( null, grovia_abo_sync_controleer( array( 'lessen' => array( 'KA' => array( '2026-13-40' ) ) ) + $goed ), 'ongeldige datum: weigeren' );
gelijk( null, grovia_abo_sync_controleer( array( 'tarieven' => array( 'KA' => array( 'speler' => -5 ) ) ) + $goed ), 'negatief tarief: weigeren' );
gelijk( null, grovia_abo_sync_controleer( array( 'tarieven' => array( 'KA' => array( 'trainer' => 100 ) ) ) + $goed ), 'onbekende soort: weigeren' );
gelijk( null, grovia_abo_sync_controleer( array( 'tarieven' => array( 'KA' => array( 'speler' => '12,75' ) ) ) + $goed ), 'bedrag als tekst: weigeren' );
gelijk( null, grovia_abo_sync_controleer( array( 'lessen' => array( 'ka; drop' => array( '2026-12-09' ) ) ) + $goed ), 'rare academiecode: weigeren' );
unset( $goed['jaartarieven'] );
gelijk( array(), grovia_abo_sync_controleer( $goed )['jaartarieven'], 'jaartarieven mogen ontbreken' );

// Aanvullen met de startwaarde: per academie, de kopie wint.
$standaard_lessen = array( 'KA' => array( '2026-12-02' ), 'SU' => array( '2026-12-07' ) );
gelijk(
	array( 'KA' => array( '2026-12-09' ), 'SU' => array( '2026-12-07' ) ),
	grovia_abo_aanvullen( array( 'KA' => array( '2026-12-09' ) ), $standaard_lessen, false ),
	'lessen: academie uit de kopie vervangt, ontbrekende uit de startwaarde'
);
$standaard_tarieven = array( 'KA' => array( 'speler' => 1275, 'keeper' => 1475 ), 'SU' => array( 'speler' => 1275, 'keeper' => 1475 ) );
gelijk(
	array( 'KA' => array( 'speler' => 1300, 'keeper' => 1475 ), 'SU' => array( 'speler' => 1275, 'keeper' => 1475 ) ),
	grovia_abo_aanvullen( array( 'KA' => array( 'speler' => 1300 ) ), $standaard_tarieven, true ),
	'tarieven: per soort aangevuld'
);
gelijk( array( 'SU' ), grovia_abo_ontbreekt( array( 'KA' => array( 1 ) ), array( 'KA', 'SU' ) ), 'ontbrekende academies' );

// Hoe oud is de kopie?
gelijk( true, grovia_abo_sync_verouderd( null, 1000, 3600 ), 'nooit gesynchroniseerd: verouderd' );
gelijk( false, grovia_abo_sync_verouderd( 1000, 2000, 3600 ), 'binnen de grens: actueel' );
gelijk( true, grovia_abo_sync_verouderd( 1000, 5000, 3600 ), 'over de grens: verouderd' );

// Uitgevallen lessen (GRO-121).
$met_uitval = $goed + array( 'jaartarieven' => array() );
$met_uitval['uitgevallen'] = array( 'KA' => array( '2026-12-16' => 'Veld afgekeurd' ) );
gelijk( array( 'KA' => array( '2026-12-16' => 'Veld afgekeurd' ) ), grovia_abo_sync_controleer( $met_uitval )['uitgevallen'], 'uitgevallen overgenomen' );
$met_uitval['uitgevallen'] = array( 'KA' => array( '16-12-2026' => 'x' ) );
gelijk( null, grovia_abo_sync_controleer( $met_uitval ), 'uitgevallen met ongeldige datum: weigeren' );
gelijk( array(), grovia_abo_sync_controleer( $goed )['uitgevallen'], 'uitgevallen mag ontbreken' );

// Pauzes (GRO-112).
gelijk( array(), grovia_abo_sync_controleer( $goed )['pauzes'], 'pauzes mogen ontbreken' );
$met_pauze           = $goed;
$pauze               = array( 'id' => 3, 'woo_abonnement_id' => 1835, 'van' => '2026-12-21', 'tot' => '2027-01-17', 'status' => 'goedgekeurd', 'toelichting' => null );
$met_pauze['pauzes'] = array( $pauze );
gelijk( array( $pauze ), grovia_abo_sync_controleer( $met_pauze )['pauzes'], 'pauze overgenomen' );
$met_pauze['pauzes'] = array( array( 'status' => 'onbekend' ) + $pauze );
gelijk( null, grovia_abo_sync_controleer( $met_pauze ), 'pauze met onbekende status: weigeren' );
$met_pauze['pauzes'] = array( array( 'tot' => '17-01-2027' ) + $pauze );
gelijk( null, grovia_abo_sync_controleer( $met_pauze ), 'pauze met ongeldige datum: weigeren' );

// Seizoen loopt bijna af.
gelijk( array( 'KA' ), grovia_abo_lessen_tot_kort( array( 'KA' => array( '2027-07-01' ), 'SU' => array( '2027-09-06' ) ), '2027-08-01' ), 'laatste les voor de grens' );
gelijk( array(), grovia_abo_lessen_tot_kort( array( 'KA' => array( '2027-09-01' ) ), '2027-08-01' ), 'genoeg lessen' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
