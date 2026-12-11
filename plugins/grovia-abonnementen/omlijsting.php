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
 * De academie waarvan heel Mijn account de kleuren krijgt (besluit Max 2026-12-11): die van het eerste kind op
 * alfabet dat een abonnement heeft. Kinderen zitten vrijwel altijd bij één club; zo is elke pagina in één kleur.
 * Geen kind met een abonnement: '' (Grovia-huisstijl).
 *
 * @param array<string,string> $academies Naam van het kind => academiecode van zijn abonnement ('' zonder abonnement).
 */
function grovia_abo_account_academie( array $academies ): string {
	uksort( $academies, fn( $a, $b ) => strnatcasecmp( (string) $a, (string) $b ) );
	foreach ( $academies as $code ) {
		if ( '' !== $code ) {
			return $code;
		}
	}
	return '';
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
