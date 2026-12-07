<?php
/**
 * Tests voor het kind per abonnement (GRO-108): invoer controleren, winkelwagen, splitsen.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_kind.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/kind.php';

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

// Kindgegevens controleren.
gelijk( null, grovia_abo_kind_fout( 'Sam de Vries', '2015-05-01', '2026-12-07' ), 'naam en geboortedatum in orde' );
gelijk( 'Vul de naam van het kind in.', grovia_abo_kind_fout( '  ', '2015-05-01', '2026-12-07' ), 'lege naam' );
gelijk( 'Vul de geboortedatum van het kind in.', grovia_abo_kind_fout( 'Sam', '', '2026-12-07' ), 'lege geboortedatum' );
gelijk( 'Vul een geldige geboortedatum in.', grovia_abo_kind_fout( 'Sam', '2015-02-30', '2026-12-07' ), 'datum bestaat niet' );
gelijk( 'Vul een geldige geboortedatum in.', grovia_abo_kind_fout( 'Sam', '01-05-2015', '2026-12-07' ), 'verkeerd formaat' );
gelijk( 'Vul een geldige geboortedatum in.', grovia_abo_kind_fout( 'Sam', '2027-01-01', '2026-12-07' ), 'geboortedatum in de toekomst' );

// Abonnementen apart afrekenen.
gelijk( true, grovia_abo_mag_erbij( true, array() ), 'abonnement in een lege winkelwagen' );
gelijk( true, grovia_abo_mag_erbij( true, array( true ) ), 'tweede abonnement (tweede kind) mag erbij' );
gelijk( false, grovia_abo_mag_erbij( true, array( false ) ), 'abonnement bij een cyclus mag niet' );
gelijk( false, grovia_abo_mag_erbij( false, array( true ) ), 'cyclus bij een abonnement mag niet' );
gelijk( true, grovia_abo_mag_erbij( false, array( false ) ), 'cyclus bij een cyclus: zoals altijd' );
gelijk( true, grovia_abo_gemengd( array( true, false ) ), 'gemengde winkelwagen herkend' );
gelijk( false, grovia_abo_gemengd( array( true, true ) ), 'alleen abonnementen is niet gemengd' );
gelijk( false, grovia_abo_gemengd( array() ), 'lege winkelwagen is niet gemengd' );

// Splitsen: elke abonnementsregel een eigen terugkerende winkelwagen.
gelijk( '2026_12_07_monthly_synced_abc123', grovia_abo_eigen_sleutel( '2026_12_07_monthly_synced', 'abc123' ), 'regelsleutel achter de sleutel van Subscriptions' );
gelijk( false, grovia_abo_eigen_sleutel( 'x', 'a' ) === grovia_abo_eigen_sleutel( 'x', 'b' ), 'twee kinderen geven twee sleutels' );

// Kind op de bestelling (voor de bestaande keten): alleen als er precies één kind is.
gelijk( array( 'naam' => 'Sam', 'geboortedatum' => '2015-05-01' ), grovia_abo_kind_voor_bestelling( array( array( 'naam' => 'Sam', 'geboortedatum' => '2015-05-01' ) ) ), 'één kind: op de bestelling' );
gelijk( null, grovia_abo_kind_voor_bestelling( array( array( 'naam' => 'Sam', 'geboortedatum' => '2015-05-01' ), array( 'naam' => 'Lot', 'geboortedatum' => '2017-03-02' ) ) ), 'twee kinderen: niet op de bestelling (GRO-113)' );
gelijk( null, grovia_abo_kind_voor_bestelling( array() ), 'geen kind' );

// Hetzelfde kind niet twee keer (GRO-109).
$in_wagen = array( array( 'id' => 'k-1', 'naam' => 'Sam de Vries', 'geboortedatum' => '2015-05-01' ), array( 'naam' => 'Lot', 'geboortedatum' => '2017-03-02' ) );
gelijk( true, grovia_abo_kind_dubbel( $in_wagen, array( 'id' => 'k-1', 'naam' => 'Sam de Vries', 'geboortedatum' => '2015-05-01' ) ), 'zelfde id al in de winkelwagen' );
gelijk( true, grovia_abo_kind_dubbel( $in_wagen, array( 'naam' => ' lot ', 'geboortedatum' => '2017-03-02' ) ), 'zelfde naam en geboortedatum (nieuw kind) al in de winkelwagen' );
gelijk( true, grovia_abo_kind_dubbel( $in_wagen, array( 'id' => 'k-9', 'naam' => 'SAM DE VRIES', 'geboortedatum' => '2015-05-01' ) ), 'zelfde kind met andere id herkend op naam en geboortedatum' );
gelijk( false, grovia_abo_kind_dubbel( $in_wagen, array( 'naam' => 'Sam de Vries', 'geboortedatum' => '2016-05-01' ) ), 'zelfde naam, andere geboortedatum: ander kind' );
gelijk( false, grovia_abo_kind_dubbel( array(), array( 'id' => 'k-1', 'naam' => 'Sam', 'geboortedatum' => '2015-05-01' ) ), 'lege winkelwagen' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
