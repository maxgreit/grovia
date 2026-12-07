<?php
/**
 * Kind per abonnement (GRO-108): invoer controleren, winkelwagen en splitsen.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_kind.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Foutmelding voor de kindgegevens, of null als ze in orde zijn.
 *
 * @param string $naam          Naam van het kind.
 * @param string $geboortedatum Y-m-d (zoals een datumveld in de browser het stuurt).
 * @param string $vandaag       Y-m-d.
 */
function grovia_abo_kind_fout( string $naam, string $geboortedatum, string $vandaag ): ?string {
	if ( '' === trim( $naam ) ) {
		return 'Vul de naam van het kind in.';
	}
	if ( '' === trim( $geboortedatum ) ) {
		return 'Vul de geboortedatum van het kind in.';
	}
	$datum = DateTimeImmutable::createFromFormat( '!Y-m-d', $geboortedatum );
	if ( false === $datum || $datum->format( 'Y-m-d' ) !== $geboortedatum || $geboortedatum > $vandaag ) {
		return 'Vul een geldige geboortedatum in.';
	}
	return null;
}

/**
 * Mag dit product bij de winkelwagen? Abonnementen worden apart afgerekend (besluit Max, 7 december).
 *
 * @param bool   $nieuw_is_abonnement Of het nieuwe product een abonnement is.
 * @param bool[] $in_winkelwagen      Per regel in de winkelwagen: is het een abonnement.
 */
function grovia_abo_mag_erbij( bool $nieuw_is_abonnement, array $in_winkelwagen ): bool {
	foreach ( $in_winkelwagen as $is_abonnement ) {
		if ( (bool) $is_abonnement !== $nieuw_is_abonnement ) {
			return false;
		}
	}
	return true;
}

/**
 * Bevat de winkelwagen zowel abonnementen als andere producten?
 *
 * @param bool[] $in_winkelwagen Per regel: is het een abonnement.
 */
function grovia_abo_gemengd( array $in_winkelwagen ): bool {
	return in_array( true, $in_winkelwagen, true ) && in_array( false, $in_winkelwagen, true );
}

/**
 * Sleutel van de terugkerende winkelwagen voor een abonnementsregel. Subscriptions maakt één abonnement per sleutel;
 * met de regelsleutel erachter krijgt elk kind een eigen abonnement, verlenging en incasso.
 */
function grovia_abo_eigen_sleutel( string $sleutel, string $regelsleutel ): string {
	return $sleutel . '_' . $regelsleutel;
}

/**
 * Kind voor de bestelling zelf ("Naam kind", "Geboortedatum kind"), die de bestaande keten leest. Alleen bij precies
 * één kind; met meer kinderen staan ze per regel en past GRO-113 de keten aan.
 *
 * @param array<int,array{naam:string,geboortedatum:string}> $kinderen Kinderen per abonnementsregel.
 * @return array{naam:string,geboortedatum:string}|null
 */
function grovia_abo_kind_voor_bestelling( array $kinderen ): ?array {
	return 1 === count( $kinderen ) ? array_values( $kinderen )[0] : null;
}

/**
 * Staat dit kind al in de winkelwagen? Op id, of op naam (hoofdletterongevoelig) en geboortedatum (GRO-109).
 *
 * @param array<int,array> $in_winkelwagen Kinderen van de abonnementsregels in de winkelwagen.
 * @param array            $kind           Het kind dat erbij komt.
 */
function grovia_abo_kind_dubbel( array $in_winkelwagen, array $kind ): bool {
	$naam = mb_strtolower( trim( (string) ( $kind['naam'] ?? '' ) ) );
	foreach ( $in_winkelwagen as $ander ) {
		if ( ! empty( $kind['id'] ) && ( $ander['id'] ?? '' ) === $kind['id'] ) {
			return true;
		}
		if ( mb_strtolower( trim( (string) ( $ander['naam'] ?? '' ) ) ) === $naam && ( $ander['geboortedatum'] ?? '' ) === ( $kind['geboortedatum'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}
