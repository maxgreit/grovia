<?php
/**
 * Tests voor het wachtwoord bij het afsluiten van een abonnement (GRO-143), het pure deel.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_checkout_account.php
 */

define( 'ABSPATH', __DIR__ );
function add_filter() {}
function add_action() {}
require __DIR__ . '/../../plugins/grovia-abonnementen/checkout-account.php';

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

gelijk( 'Kies een wachtwoord voor je account.', grovia_abo_wachtwoord_fout( '' ), 'leeg wachtwoord' );
gelijk( 'Kies een wachtwoord van minstens 8 tekens.', grovia_abo_wachtwoord_fout( 'kort123' ), 'zeven tekens is te kort' );
gelijk( null, grovia_abo_wachtwoord_fout( 'voetbal1' ), 'acht tekens is goed' );
gelijk( null, grovia_abo_wachtwoord_fout( 'élèveçàü' ), 'acht tekens met accenten telt per teken' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
