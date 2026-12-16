<?php
/**
 * Abonnement én cyclus op één pagina (GRO-146). Bij de academies hieronder biedt de abonnementspagina bovenaan de keuze
 * Abonnement of Per cyclus; per cyclus toont het gewone variatieformulier van het cyclusproduct van die academie.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_cyclus.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Academies met de keuze. Kolping en Schagen United houden voorlopig hun eigen cyclusproducten (besluit Max 2026-12-16). */
const GROVIA_ABO_MET_CYCLUS = array( 'SVW' );

/* Een product in een van deze categorieën is geen cyclusproduct van de academie. */
const GROVIA_ABO_GEEN_CYCLUS = array( 'abonnement', 'proef-training', 'evenement', 'minimove' );

/**
 * Academie en soort van een cyclusproduct, of null als het geen cyclusproduct is van een academie met de keuze.
 *
 * @param string[] $categorie_slugs Categorieën van het product.
 * @return array{academie:string,soort:string}|null
 */
function grovia_abo_cyclus_info( array $categorie_slugs ): ?array {
	if ( array_intersect( GROVIA_ABO_GEEN_CYCLUS, $categorie_slugs ) ) {
		return null;
	}
	if ( ! array_intersect( array( 'voetbaltraining', 'keeperstraining' ), $categorie_slugs ) ) {
		return null;
	}
	foreach ( GROVIA_ABO_ACADEMIE_CATEGORIEEN as $slug => $code ) {
		if ( in_array( $slug, $categorie_slugs, true ) && in_array( $code, GROVIA_ABO_MET_CYCLUS, true ) ) {
			return array(
				'academie' => $code,
				'soort'    => in_array( 'keeperstraining', $categorie_slugs, true ) ? 'keeper' : 'speler',
			);
		}
	}
	return null;
}

/**
 * Welke vorm de pagina open toont: 'cyclus' als daarom gevraagd is (?vorm=cyclus) of als het verstuurde formulier dat
 * van een cyclusproduct was (na een fout), anders 'abonnement'. Zonder cyclusproduct altijd 'abonnement'.
 *
 * @param int[] $cyclus_ids Ids van de cyclusproducten op de pagina.
 */
function grovia_abo_vorm( string $gevraagd, int $verstuurd, array $cyclus_ids ): string {
	if ( ! $cyclus_ids ) {
		return 'abonnement';
	}
	return 'cyclus' === $gevraagd || in_array( $verstuurd, $cyclus_ids, true ) ? 'cyclus' : 'abonnement';
}
