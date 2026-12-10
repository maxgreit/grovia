<?php
/**
 * Tests voor de mislukte incasso (GRO-110): storno herkennen, tekst voor de ouder en mail aan Grovia.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_incasso.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-abonnementen/rooster.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/overzicht.php';
require __DIR__ . '/../../plugins/grovia-abonnementen/incasso.php';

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

// Storno herkennen.
gelijk( true, grovia_abo_is_storno( 'processing', 'on-hold', 'mollie_wc_gateway_directdebit' ), 'betaalde SEPA-order naar in de wacht' );
gelijk( true, grovia_abo_is_storno( 'completed', 'on-hold', 'mollie_wc_gateway_ideal' ), 'afgeronde iDEAL-order naar in de wacht' );
gelijk( false, grovia_abo_is_storno( 'pending', 'on-hold', 'mollie_wc_gateway_directdebit' ), 'SEPA in behandeling bij Mollie is geen storno' );
gelijk( false, grovia_abo_is_storno( 'processing', 'refunded', 'mollie_wc_gateway_directdebit' ), 'terugbetaling door Grovia is geen storno' );
gelijk( false, grovia_abo_is_storno( 'processing', 'on-hold', 'bacs' ), 'andere betaalmethode telt niet' );

// Tekst voor de ouder.
gelijk( 'De incasso van december 2026 (€ 38,25) is mislukt.', grovia_abo_incasso_tekst( '2026-12', 3825, false ), 'mislukt' );
gelijk( 'De incasso van januari 2027 (€ 51,00) is teruggeboekt.', grovia_abo_incasso_tekst( '2027-01', 5100, true ), 'storno' );

// Mail aan Grovia.
$mail = grovia_abo_incasso_mail(
	array(
		'kind'           => 'Testkind',
		'academie'       => 'Schagen United Academie',
		'maand'          => '2027-01',
		'cent'           => 5100,
		'storno'         => false,
		'abonnement'     => 1839,
		'order'          => 1840,
		'abonnement_url' => 'https://test.grovia.nl/a',
		'order_url'      => 'https://test.grovia.nl/o',
	)
);
gelijk( 'Mislukte incasso: Testkind', $mail['onderwerp'], 'onderwerp mislukt' );
gelijk( true, str_contains( $mail['tekst'], 'Order: #1840 (https://test.grovia.nl/o)' ), 'mail noemt de order met link' );
gelijk( true, str_contains( $mail['tekst'], 'De incasso van januari 2027 (€ 51,00) is mislukt.' ), 'mail begint met de melding' );
$storno = grovia_abo_incasso_mail( array( 'storno' => true, 'kind' => 'Testkind', 'academie' => 'Kolping Academie', 'maand' => '2027-01', 'cent' => 5100, 'abonnement' => 1, 'order' => 2, 'abonnement_url' => '', 'order_url' => '' ) );
gelijk( 'Storno: Testkind', $storno['onderwerp'], 'onderwerp storno' );
gelijk( true, str_contains( $storno['tekst'], 'is teruggeboekt.' ), 'mail bij storno zegt teruggeboekt' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
