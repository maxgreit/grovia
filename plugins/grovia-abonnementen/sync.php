<?php
/**
 * Lessen en tarieven uit de beheerapp inlezen (GRO-132): controleren en aanvullen.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_sync.php). Het ophalen zelf
 * staat in koppeling.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Het antwoord van /api/intern/wordpress controleren. Klopt er iets niet, dan null: de oude kopie blijft dan staan.
 *
 * @return array{lessen:array,tarieven:array,jaartarieven:array,uitgevallen:array}|null
 */
function grovia_abo_sync_controleer( $data ): ?array {
	if ( ! is_array( $data ) || ! isset( $data['lessen'], $data['tarieven'] ) || ! is_array( $data['lessen'] ) || ! is_array( $data['tarieven'] ) ) {
		return null;
	}
	$code = '/^[A-Z][A-Z0-9]{0,9}$/';

	$lessen = array();
	foreach ( $data['lessen'] as $academie => $datums ) {
		if ( ! is_string( $academie ) || ! preg_match( $code, $academie ) || ! is_array( $datums ) ) {
			return null;
		}
		foreach ( $datums as $datum ) {
			$d = is_string( $datum ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $datum ) : false;
			if ( ! $d || $d->format( 'Y-m-d' ) !== $datum ) {
				return null;
			}
		}
		if ( $datums ) {
			$lessen[ $academie ] = array_values( $datums );
		}
	}
	if ( ! $lessen ) {
		return null; // nergens een les: eerder een fout in de beheerapp dan een echte situatie
	}

	$uit = array( 'lessen' => $lessen );
	foreach ( array( 'tarieven', 'jaartarieven' ) as $sleutel ) {
		$uit[ $sleutel ] = array();
		foreach ( (array) ( $data[ $sleutel ] ?? array() ) as $academie => $per_soort ) {
			if ( ! is_string( $academie ) || ! preg_match( $code, $academie ) || ! is_array( $per_soort ) ) {
				return null;
			}
			foreach ( $per_soort as $soort => $cent ) {
				if ( ! in_array( $soort, array( 'speler', 'keeper' ), true ) || ! is_int( $cent ) || $cent < 0 || $cent > 100000 ) {
					return null;
				}
				$uit[ $sleutel ][ $academie ][ $soort ] = $cent;
			}
		}
	}
	// Uitgevallen lessen met reden (GRO-121): academie => datum => reden. Mag ontbreken.
	$uit['uitgevallen'] = array();
	foreach ( (array) ( $data['uitgevallen'] ?? array() ) as $academie => $per_datum ) {
		if ( ! is_string( $academie ) || ! preg_match( $code, $academie ) || ! is_array( $per_datum ) ) {
			return null;
		}
		foreach ( $per_datum as $datum => $reden ) {
			$d = is_string( $datum ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $datum ) : false;
			if ( ! $d || $d->format( 'Y-m-d' ) !== $datum || ! is_string( $reden ) ) {
				return null;
			}
			$uit['uitgevallen'][ $academie ][ $datum ] = substr( $reden, 0, 500 );
		}
	}
	return $uit;
}

/**
 * De kopie aanvullen met de startwaarde, per academie. Bij $diep ook per soort (tarieven); lessen per academie
 * worden in hun geheel vervangen.
 */
function grovia_abo_aanvullen( array $kopie, array $standaard, bool $diep ): array {
	foreach ( $standaard as $academie => $waarde ) {
		if ( ! isset( $kopie[ $academie ] ) ) {
			$kopie[ $academie ] = $waarde;
		} elseif ( $diep && is_array( $waarde ) ) {
			$kopie[ $academie ] += $waarde;
		}
	}
	return $kopie;
}

/** Academiecodes die niet in de kopie staan. */
function grovia_abo_ontbreekt( array $kopie, array $academies ): array {
	return array_values( array_diff( $academies, array_keys( $kopie ) ) );
}

/** Is de kopie ouder dan $grens seconden (of is er nooit gesynchroniseerd)? */
function grovia_abo_sync_verouderd( ?int $laatst, int $nu, int $grens ): bool {
	return null === $laatst || $nu - $laatst > $grens;
}

/** Academies waarvan de laatste les in de kopie vóór $grens (Y-m-d) ligt: het seizoen loopt bijna af. */
function grovia_abo_lessen_tot_kort( array $lessen, string $grens ): array {
	$uit = array();
	foreach ( $lessen as $academie => $datums ) {
		if ( is_array( $datums ) && $datums && max( $datums ) < $grens ) {
			$uit[] = $academie;
		}
	}
	return $uit;
}
