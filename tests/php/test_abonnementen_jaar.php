<?php
/**
 * Tests voor het jaarabonnement (GRO-125).
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_jaar.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/jaar.php';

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

// Periode.
gelijk( true, grovia_abo_is_jaar_periode( 'year' ), 'year is jaar' );
gelijk( false, grovia_abo_is_jaar_periode( 'month' ), 'month is geen jaar' );
gelijk( false, grovia_abo_is_jaar_periode( '' ), 'leeg is geen jaar' );

// Einde = verlengdatum: twaalf maanden na de start.
gelijk( '2027-12-10', grovia_abo_jaar_einde( '2026-12-10' ), 'midden in de maand' );
gelijk( '2028-01-01', grovia_abo_jaar_einde( '2027-01-01' ), 'per de 1e' );
gelijk( '2029-02-28', grovia_abo_jaar_einde( '2028-02-29' ), '29 februari wordt 28 februari' );
gelijk( '2028-02-28', grovia_abo_jaar_einde( '2027-02-28' ), '28 februari blijft 28 februari' );

// Maanden verder of terug, met de laatste dag als de dag niet bestaat.
gelijk( '2027-02-28', grovia_abo_maanden_verder( '2027-03-31', -1 ), '31 maart min een maand' );
gelijk( '2026-11-30', grovia_abo_maanden_verder( '2026-12-31', -1 ), '31 december min een maand' );
gelijk( '2027-01-15', grovia_abo_maanden_verder( '2026-12-15', 1 ), 'over de jaargrens' );

// Opzegdeadline: een maand voor de verlengdatum.
gelijk( '2027-11-10', grovia_abo_jaar_opzeg_deadline( '2027-12-10' ), 'deadline een maand ervoor' );
gelijk( '2027-12-01', grovia_abo_jaar_opzeg_deadline( '2028-01-01' ), 'deadline per de 1e' );

// Opzeggen: voor of op de deadline stopt het op de verlengdatum, daarna een jaar later.
gelijk( '2027-12-10', grovia_abo_jaar_opzeg_einde( '2027-03-01', '2027-12-10' ), 'ruim op tijd' );
gelijk( '2027-12-10', grovia_abo_jaar_opzeg_einde( '2027-11-10', '2027-12-10' ), 'op de deadline' );
gelijk( '2028-12-10', grovia_abo_jaar_opzeg_einde( '2027-11-11', '2027-12-10' ), 'een dag te laat: nog een jaar' );

// Trainingen in het jaar: vanaf de start, tot (niet t/m) het einde.
$lessen = array( 'SU' => array( '2026-12-07', '2026-12-14', '2027-06-28', '2027-12-13', '2027-12-14', '2027-12-20' ) );
gelijk( 3, grovia_abo_jaar_trainingen( $lessen, 'SU', '2026-12-14' ), 'start telt mee, einddatum niet' );
gelijk( 0, grovia_abo_jaar_trainingen( $lessen, 'KA', '2026-12-14' ), 'academie zonder lessen' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
