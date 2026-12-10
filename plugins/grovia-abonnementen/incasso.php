<?php
/**
 * Mislukte incasso (GRO-110): rekendeel.
 *
 * Een SEPA-incasso mislukt pas na enkele dagen, of wordt tot 8 weken later teruggeboekt (storno). In beide gevallen
 * staat de order daarna op Mislukt en het abonnement op In de wacht: geen nieuwe incasso tot de ouder de openstaande
 * order betaald heeft (met iDEAL, via de betaallink). Subscriptions probeert niet zelf opnieuw (besluit Max, 10 december).
 *
 * Puur PHP, zonder WordPress (tests/php/test_abonnementen_incasso.php). De hooks staan in incasso-wp.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Is deze statuswissel van een order een storno? Een betaalde Mollie-order die op In de wacht gaat: zo meldt de
 * Mollie-plugin een terugboeking. Andere betaalmethoden en andere wissels tellen niet.
 */
function grovia_abo_is_storno( string $van, string $naar, string $betaalmethode ): bool {
	return in_array( $van, array( 'processing', 'completed' ), true )
		&& 'on-hold' === $naar
		&& 0 === strpos( $betaalmethode, 'mollie_wc_gateway_' );
}

/** "De incasso van december 2026 (€ 38,25) is mislukt." of "… is teruggeboekt." */
function grovia_abo_incasso_tekst( string $maand, int $cent, bool $storno ): string {
	return sprintf(
		'De incasso van %s (%s) %s.',
		grovia_abo_maand_naam( $maand ),
		grovia_abo_euro( $cent ),
		$storno ? 'is teruggeboekt' : 'is mislukt'
	);
}

/**
 * Mail aan Grovia bij een mislukte incasso of storno.
 *
 * @param array{kind:string,academie:string,maand:string,cent:int,storno:bool,abonnement:int,order:int,abonnement_url:string,order_url:string} $g
 * @return array{onderwerp:string,tekst:string}
 */
function grovia_abo_incasso_mail( array $g ): array {
	$wat = $g['storno'] ? 'Storno' : 'Mislukte incasso';
	return array(
		'onderwerp' => sprintf( '%s: %s', $wat, $g['kind'] ),
		'tekst'     => sprintf(
			"%s\n\nKind: %s\nAcademie: %s\nBedrag: %s\nAbonnement: #%d (%s)\nOrder: #%d (%s)\n\n"
			. "Het abonnement staat In de wacht: er volgt geen nieuwe incasso tot de ouder betaald heeft. "
			. "De ouder heeft een mail met een betaallink gekregen en ziet de betaling ook in Mijn account.\n",
			grovia_abo_incasso_tekst( $g['maand'], $g['cent'], $g['storno'] ),
			$g['kind'],
			$g['academie'],
			grovia_abo_euro( $g['cent'] ),
			$g['abonnement'],
			$g['abonnement_url'],
			$g['order'],
			$g['order_url']
		),
	);
}
