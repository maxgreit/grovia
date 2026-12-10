<?php
/**
 * Omlijsting van Mijn account (GRO-142): welke clubkleuren, het menu met de kinderen en de kruimel, naar
 * docs/mockups-abonnementen/account.html.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_omlijsting.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * De academie waarvan Mijn account de kleuren krijgt: op een kindpagina die van het kind, anders de academie waar
 * alle lopende abonnementen van de ouder bij horen. Meerdere academies of geen abonnement: '' (Grovia-huisstijl).
 *
 * @param string[] $codes     Academiecodes van de lopende abonnementen van de ouder.
 * @param string   $kind_code Academiecode van het kind op de kindpagina; '' buiten een kindpagina of zonder abonnement.
 */
function grovia_abo_account_academie( array $codes, string $kind_code = '' ): string {
	if ( '' !== $kind_code ) {
		return $kind_code;
	}
	$uniek = array_values( array_unique( array_filter( $codes, 'strlen' ) ) );
	return 1 === count( $uniek ) ? $uniek[0] : '';
}

/**
 * Het menu van Mijn account met onder "Kinderen" een regel per kind, zoals in de mock-up.
 *
 * @param array<string,string> $items       Sleutel => label, zoals wc_get_account_menu_items().
 * @param array[]              $kinderen    Kindprofielen (id, naam).
 * @param string               $actief      Huidige sleutel van het menu.
 * @param string               $actief_kind Id van het kind op de kindpagina, anders ''.
 * @return array[] Regels met sleutel, label, kind ('' of het id), aan (bool) en scheiding (bool: lijn erboven).
 */
function grovia_abo_menu_regels( array $items, array $kinderen, string $actief, string $actief_kind ): array {
	$regels = array();
	foreach ( $items as $sleutel => $label ) {
		$regels[] = array(
			'sleutel'   => (string) $sleutel,
			'label'     => (string) $label,
			'kind'      => '',
			// Op een kindpagina is het kind aan, niet "Kinderen".
			'aan'       => $sleutel === $actief && ! ( 'kinderen' === $sleutel && '' !== $actief_kind ),
			'scheiding' => 'customer-logout' === $sleutel,
		);
		if ( 'kinderen' !== $sleutel ) {
			continue;
		}
		foreach ( $kinderen as $kind ) {
			$regels[] = array(
				'sleutel'   => 'kinderen',
				'label'     => (string) $kind['naam'],
				'kind'      => (string) $kind['id'],
				'aan'       => (string) $kind['id'] === $actief_kind,
				'scheiding' => false,
			);
		}
	}
	return $regels;
}

/** Bij welk menu-item een pagina hoort die zelf niet in het menu staat (detail van een abonnement of bestelling). */
function grovia_abo_menu_ouder( string $endpoint ): string {
	$ouders = array(
		'view-subscription' => 'subscriptions',
		'view-order'        => 'orders',
		'add-payment-method' => 'payment-methods',
	);
	if ( '' === $endpoint ) {
		return 'dashboard';
	}
	return $ouders[ $endpoint ] ?? $endpoint;
}
