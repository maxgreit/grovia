<?php
/**
 * Kindprofielen per ouder (GRO-109): toevoegen, zoeken, wijzigen en verwijderen.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_profielen.php).
 * Een profiel: [ 'id', 'naam', 'geboortedatum' (Y-m-d), 'vereniging', 'team' ]. De lijst staat bij de ouder
 * (user meta `grovia_kinderen`); een kind zoeken in de eigen lijst ís de eigenaarscontrole: een id van een
 * andere ouder bestaat voor deze ouder niet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_PROFIELVELDEN = array( 'naam', 'geboortedatum', 'vereniging', 'team' );

/** Alleen de profielvelden, als getrimde tekst. */
function grovia_abo_kind_velden( array $velden ): array {
	$uit = array();
	foreach ( GROVIA_ABO_PROFIELVELDEN as $veld ) {
		$uit[ $veld ] = trim( (string) ( $velden[ $veld ] ?? '' ) );
	}
	return $uit;
}

/** Foutmelding voor een profiel, of null als het in orde is. */
function grovia_abo_kind_velden_fout( array $velden, string $vandaag ): ?string {
	$v    = grovia_abo_kind_velden( $velden );
	$fout = grovia_abo_kind_fout( $v['naam'], $v['geboortedatum'], $vandaag );
	if ( null !== $fout ) {
		return $fout;
	}
	if ( '' === $v['vereniging'] ) {
		return 'Vul de vereniging in.';
	}
	if ( '' === $v['team'] ) {
		return 'Vul het team in.';
	}
	return null;
}

/** Het kind met deze id in de eigen lijst, of null. */
function grovia_abo_kind_zoek( array $kinderen, string $id ): ?array {
	if ( '' === $id ) {
		return null;
	}
	foreach ( $kinderen as $kind ) {
		if ( ( $kind['id'] ?? '' ) === $id ) {
			return $kind;
		}
	}
	return null;
}

/**
 * Kind toevoegen. Staat er al een kind met dezelfde naam (hoofdletterongevoelig) en geboortedatum, dan wordt dat
 * kind bijgewerkt in plaats van een dubbel profiel te maken.
 *
 * @return array{0:array,1:string} De nieuwe lijst en de id van het kind.
 */
function grovia_abo_kind_toevoegen( array $kinderen, array $velden, string $nieuw_id ): array {
	$v = grovia_abo_kind_velden( $velden );
	foreach ( $kinderen as $i => $kind ) {
		if ( mb_strtolower( $kind['naam'] ) === mb_strtolower( $v['naam'] ) && $kind['geboortedatum'] === $v['geboortedatum'] ) {
			$kinderen[ $i ] = array( 'id' => $kind['id'] ) + $v;
			return array( $kinderen, $kind['id'] );
		}
	}
	$kinderen[] = array( 'id' => $nieuw_id ) + $v;
	return array( $kinderen, $nieuw_id );
}

/** Kind wijzigen; null als het kind niet in de eigen lijst staat. */
function grovia_abo_kind_wijzigen( array $kinderen, string $id, array $velden ): ?array {
	foreach ( $kinderen as $i => $kind ) {
		if ( ( $kind['id'] ?? '' ) === $id && '' !== $id ) {
			$kinderen[ $i ] = array( 'id' => $id ) + grovia_abo_kind_velden( $velden );
			return $kinderen;
		}
	}
	return null;
}

/**
 * Kind verwijderen; null als het niet in de eigen lijst staat of nog een actief abonnement heeft.
 *
 * @param string[] $met_abonnement Ids van kinderen met een actief (of gepauzeerd) abonnement.
 */
function grovia_abo_kind_verwijderen( array $kinderen, string $id, array $met_abonnement ): ?array {
	if ( null === grovia_abo_kind_zoek( $kinderen, $id ) || in_array( $id, $met_abonnement, true ) ) {
		return null;
	}
	return array_values( array_filter( $kinderen, fn( $k ) => $k['id'] !== $id ) );
}

/** Y-m-d als dd-mm-jjjj, of '' bij een ongeldige datum. */
function grovia_abo_datum_nl( string $datum ): string {
	$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $datum );
	return ( $d && $d->format( 'Y-m-d' ) === $datum ) ? $d->format( 'd-m-Y' ) : '';
}
