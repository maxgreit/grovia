<?php
/**
 * Tests voor de omlijsting van Mijn account (GRO-142): clubkleuren, menu met kinderen en de bovenliggende pagina.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_omlijsting.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/academiestijl.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/omlijsting.php';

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

// Welke clubkleuren: die van het eerste kind op alfabet met een abonnement.
gelijk( 'SU', grovia_abo_account_academie( array( 'Sem' => 'KA', 'Mila' => 'SU' ) ), 'eerste kind op alfabet' );
gelijk( 'KA', grovia_abo_account_academie( array( 'Anna' => '', 'Mila' => 'KA', 'Sem' => 'SU' ) ), 'eerste kind zonder abonnement telt niet' );
gelijk( 'SU', grovia_abo_account_academie( array( 'daan' => 'SU', 'Mila' => 'KA' ) ), 'alfabet zonder hoofdletters' );
gelijk( 'KA', grovia_abo_account_academie( array( 'Kind 10' => 'SU', 'Kind 9' => 'KA' ) ), 'natuurlijke volgorde' );
gelijk( '', grovia_abo_account_academie( array( 'Mila' => '' ) ), 'geen abonnement: Grovia-huisstijl' );
gelijk( '', grovia_abo_account_academie( array() ), 'geen kinderen: Grovia-huisstijl' );

// Menu met kinderen.
$items    = array( 'dashboard' => 'Overzicht', 'kinderen' => 'Kinderen', 'subscriptions' => 'Abonnementen', 'customer-logout' => 'Uitloggen' );
$kinderen = array( array( 'id' => 'a1', 'naam' => 'Mila' ), array( 'id' => 'b2', 'naam' => 'Sem' ) );
$regels   = grovia_abo_menu_regels( $items, $kinderen, 'dashboard', '' );
gelijk( array( 'Overzicht', 'Kinderen', 'Mila', 'Sem', 'Abonnementen', 'Uitloggen' ), array_column( $regels, 'label' ), 'kinderen onder Kinderen' );
gelijk( array( true, false, false, false, false, false ), array_column( $regels, 'aan' ), 'overzicht aan' );
gelijk( array( false, false, false, false, false, true ), array_column( $regels, 'scheiding' ), 'lijn boven Uitloggen' );
gelijk( array( '', '', 'a1', 'b2', '', '' ), array_column( $regels, 'kind' ), 'kindregels dragen het id' );
$regels = grovia_abo_menu_regels( $items, $kinderen, 'kinderen', 'b2' );
gelijk( array( false, false, false, true, false, false ), array_column( $regels, 'aan' ), 'kindpagina: het kind aan, Kinderen niet' );
$regels = grovia_abo_menu_regels( $items, $kinderen, 'kinderen', '' );
gelijk( array( false, true, false, false, false, false ), array_column( $regels, 'aan' ), 'Kinderen aan op de lijst' );
gelijk( array( 'Overzicht', 'Uitloggen' ), array_column( grovia_abo_menu_regels( array( 'dashboard' => 'Overzicht', 'customer-logout' => 'Uitloggen' ), $kinderen, 'dashboard', '' ), 'label' ), 'zonder Kinderen geen kindregels' );

// Pagina's die niet in het menu staan.
gelijk( 'dashboard', grovia_abo_menu_ouder( '' ), 'geen endpoint is het overzicht' );
gelijk( 'subscriptions', grovia_abo_menu_ouder( 'view-subscription' ), 'abonnement hoort bij Abonnementen' );
gelijk( 'orders', grovia_abo_menu_ouder( 'view-order' ), 'bestelling hoort bij Bestellingen' );
gelijk( 'edit-account', grovia_abo_menu_ouder( 'edit-account' ), 'menu-item blijft zichzelf' );

// Clubkleuren (gedeeld met GRO-141).
gelijk( '--oranje:#FEDF32;--oranje-hover:#F0CF14;--op-accent:#000000;--accent-zacht:#FFF9D6;--tweede:#1A1A1A', grovia_abo_academie_css_vars( 'SU' ), 'css-variabelen Schagen United' );
gelijk( '#FF5C00', grovia_abo_academie_stijl( 'XX' )['accent'], 'onbekende academie: Grovia-oranje' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles ok\n";
exit( $fouten ? 1 : 0 );
