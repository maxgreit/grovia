<?php
/**
 * Tests voor abonnement én cyclus op één pagina (GRO-146): welk product een cyclusproduct is, en welke vorm open staat.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_cyclus.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/rooster.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/cyclus.php';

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

// Cyclusproduct van SVW: academiecategorie plus voetbal- of keeperstraining.
gelijk( array( 'academie' => 'SVW', 'soort' => 'speler' ), grovia_abo_cyclus_info( array( 'svw27-academie', 'voetbaltraining', 'formulier' ) ), 'SVW-cyclus speler' );
gelijk( array( 'academie' => 'SVW', 'soort' => 'keeper' ), grovia_abo_cyclus_info( array( 'svw27-academie', 'keeperstraining' ) ), 'SVW-cyclus keeper' );

// Geen cyclusproduct.
gelijk( null, grovia_abo_cyclus_info( array( 'svw27-academie', 'voetbaltraining', 'abonnement' ) ), 'abonnementsproduct is geen cyclus' );
gelijk( null, grovia_abo_cyclus_info( array( 'svw27-academie', 'voetbaltraining', 'proef-training' ) ), 'proeftraining is geen cyclus' );
gelijk( null, grovia_abo_cyclus_info( array( 'svw27-academie', 'evenement' ) ), 'evenement is geen cyclus' );
gelijk( null, grovia_abo_cyclus_info( array( 'svw27-academie' ) ), 'zonder voetbal- of keeperstraining geen cyclus' );
gelijk( null, grovia_abo_cyclus_info( array( 'minimove', 'voetbaltraining' ) ), 'MiniMove doet niet mee' );

// Alleen academies met de keuze (nu SVW); Kolping en Schagen United houden hun eigen cyclusproducten.
gelijk( null, grovia_abo_cyclus_info( array( 'kolping-academie', 'voetbaltraining' ) ), 'Kolping zonder keuze' );
gelijk( null, grovia_abo_cyclus_info( array( 'schagen-united', 'keeperstraining' ) ), 'Schagen United zonder keuze' );

// Welke vorm open staat.
gelijk( 'abonnement', grovia_abo_vorm( '', 0, array( 11, 12 ) ), 'standaard abonnement' );
gelijk( 'cyclus', grovia_abo_vorm( 'cyclus', 0, array( 11, 12 ) ), '?vorm=cyclus' );
gelijk( 'cyclus', grovia_abo_vorm( '', 12, array( 11, 12 ) ), 'na een fout in het cyclusformulier' );
gelijk( 'abonnement', grovia_abo_vorm( '', 99, array( 11, 12 ) ), 'na een fout in het abonnementsformulier' );
gelijk( 'abonnement', grovia_abo_vorm( 'cyclus', 0, array() ), 'zonder cyclusproduct altijd abonnement' );
gelijk( 'abonnement', grovia_abo_vorm( 'iets', 0, array( 11 ) ), 'onbekende vorm' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nAlles ok\n";
exit( $fouten ? 1 : 0 );
