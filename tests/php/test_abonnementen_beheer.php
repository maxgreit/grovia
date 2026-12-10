<?php
/**
 * Tests voor de momentopnames naar de beheerapp (GRO-117), het pure deel.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_beheer.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/beheer-opname.php';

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

// Academie.
gelijk( 'SU', grovia_abo_beheer_academie( array( 'voetbaltraining', 'schagen-united' ) ), 'academie uit de categorie' );
gelijk( 'MM', grovia_abo_beheer_academie( array( 'minimove' ) ), 'MiniMove telt mee voor losse orders' );
gelijk( null, grovia_abo_beheer_academie( array( 'evenement' ) ), 'geen academie' );

// Soort.
gelijk( 'keeper', grovia_abo_beheer_soort( array( 'voetbaltraining' ), 'Keeper' ), 'keuze op de regel gaat voor' );
gelijk( 'keeper', grovia_abo_beheer_soort( array( 'keeperstraining' ), '' ), 'keeperstraining' );
gelijk( 'speler', grovia_abo_beheer_soort( array( 'voetbaltraining' ), '' ), 'voetbaltraining' );
gelijk( null, grovia_abo_beheer_soort( array( 'evenement' ), '' ), 'geen training' );

// Datum.
gelijk( '2016-05-04', grovia_abo_beheer_datum( '2016-05-04' ), 'datum Y-m-d' );
gelijk( '2016-05-04', grovia_abo_beheer_datum( '04-05-2016' ), 'datum d-m-Y' );
gelijk( '', grovia_abo_beheer_datum( '31-02-2016' ), 'onmogelijke datum' );
gelijk( '', grovia_abo_beheer_datum( 'mei 2016' ), 'tekst' );

// Bedrag.
gelijk( 3825, grovia_abo_beheer_cent( '38.25' ), 'bedrag als tekst' );
gelijk( 1275, grovia_abo_beheer_cent( 12.75 ), 'bedrag als getal, zonder afrondingsfout' );

// Kind.
$profiel = array( 'id' => 'abc-1', 'naam' => ' Jan de Vries ', 'geboortedatum' => '2016-05-04', 'vereniging' => 'SU', 'team' => 'JO11-1' );
gelijk(
	array( 'uuid' => 'abc-1', 'naam' => 'Jan de Vries', 'geboortedatum' => '2016-05-04', 'club' => 'SU', 'team' => 'JO11-1' ),
	grovia_abo_beheer_kind( $profiel, array( 'naam' => 'Anders' ) ),
	'profiel gaat voor de checkoutvelden'
);
gelijk(
	array( 'uuid' => '', 'naam' => 'Piet', 'geboortedatum' => '2015-01-02', 'club' => 'KA', 'team' => '' ),
	grovia_abo_beheer_kind( null, array( 'naam' => 'Piet', 'geboortedatum' => '02-01-2015', 'club' => 'KA' ) ),
	'zonder profiel: checkoutvelden, datum omgezet'
);
gelijk( null, grovia_abo_beheer_kind( null, array( 'naam' => '  ' ) ), 'geen naam: geen kind' );

// Vorm, moment, porties.
gelijk( 'jaar', grovia_abo_beheer_vorm( 'year' ), 'jaarabonnement' );
gelijk( 'maand', grovia_abo_beheer_vorm( 'month' ), 'maandabonnement' );
gelijk( '2026-12-01T09:00:00Z', grovia_abo_beheer_moment( 1796115600 ), 'moment in UTC' );
gelijk( null, grovia_abo_beheer_moment( null ), 'geen moment' );
gelijk( array( 50, 50, 1 ), array_map( 'count', grovia_abo_beheer_porties( range( 1, 101 ) ) ), 'porties van 50' );
gelijk( array(), grovia_abo_beheer_porties( array() ), 'niets te versturen' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nAlles goed\n";
exit( $fouten ? 1 : 0 );
