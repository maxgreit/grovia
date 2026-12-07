<?php
/**
 * Rekendeel van Grovia Abonnementen: lessen, aantal trainingen en bedragen.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_rooster.php).
 * De lesdata hebben hetzelfde model als de tabel `les` in de beheerapp: academie => lijst met datums (Y-m-d).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Productcategorie => academiecode (zelfde codes als grovia-automations.php en de beheerapp). */
const GROVIA_ABO_ACADEMIE_CATEGORIEEN = array(
	'kolping-academie' => 'KA',
	'schagen-united'   => 'SU',
	'svw27-academie'   => 'SVW',
);

/**
 * Lessen op de vaste trainingsdag per academie, vanaf de eerste van de maand van $vanaf.
 *
 * @param array<string,int>      $academies Academiecode => trainingsdag (1 = maandag … 7 = zondag).
 * @param int[]                  $zomerstop Maandnummers zonder trainingen.
 * @param array<string,string[]> $uitval    Academiecode => datums zonder training.
 * @param string                 $vanaf     Datum (Y-m-d); er wordt gerekend vanaf de eerste van die maand.
 * @param int                    $maanden   Aantal maanden.
 * @return array<string,string[]> Academiecode => oplopende datums.
 */
function grovia_abo_genereer_lessen( array $academies, array $zomerstop, array $uitval, string $vanaf, int $maanden ): array {
	$begin = new DateTimeImmutable( substr( $vanaf, 0, 7 ) . '-01' );
	$einde = $begin->modify( "+{$maanden} months" );

	$lessen = array();
	foreach ( $academies as $code => $weekdag ) {
		$lessen[ $code ] = array();
		$overslaan       = array_flip( $uitval[ $code ] ?? array() );
		for ( $dag = $begin; $dag < $einde; $dag = $dag->modify( '+1 day' ) ) {
			if ( (int) $dag->format( 'N' ) !== (int) $weekdag || in_array( (int) $dag->format( 'n' ), $zomerstop, true ) ) {
				continue;
			}
			$datum = $dag->format( 'Y-m-d' );
			if ( ! isset( $overslaan[ $datum ] ) ) {
				$lessen[ $code ][] = $datum;
			}
		}
	}
	return $lessen;
}

/**
 * Aantal trainingen van een academie in een maand, eventueel pas vanaf een datum (inclusief).
 *
 * @param array<string,string[]> $lessen   Academiecode => datums.
 * @param string                 $academie Academiecode.
 * @param string                 $maand    Y-m.
 * @param string|null            $vanaf    Y-m-d; null = de hele maand.
 */
function grovia_abo_trainingen( array $lessen, string $academie, string $maand, ?string $vanaf = null ): int {
	$aantal = 0;
	foreach ( $lessen[ $academie ] ?? array() as $datum ) {
		if ( substr( $datum, 0, 7 ) === $maand && ( null === $vanaf || $datum >= $vanaf ) ) {
			$aantal++;
		}
	}
	return $aantal;
}

/**
 * Academie en soort van een abonnementsproduct, of null als het geen abonnement is.
 *
 * @param string[] $categorie_slugs Slugs van de productcategorieën.
 * @return array{academie:string,soort:string}|null
 */
function grovia_abo_product_info( array $categorie_slugs ): ?array {
	if ( ! in_array( 'abonnement', $categorie_slugs, true ) ) {
		return null;
	}
	foreach ( GROVIA_ABO_ACADEMIE_CATEGORIEEN as $slug => $code ) {
		if ( in_array( $slug, $categorie_slugs, true ) ) {
			return array(
				'academie' => $code,
				'soort'    => in_array( 'keeperstraining', $categorie_slugs, true ) ? 'keeper' : 'speler',
			);
		}
	}
	return null;
}

/**
 * Prijs per training in centen, of null als er geen tarief is.
 *
 * @param array<string,array<string,int>> $tarieven Academiecode => soort => centen.
 */
function grovia_abo_prijs_cent( array $tarieven, string $academie, string $soort ): ?int {
	return isset( $tarieven[ $academie ][ $soort ] ) ? (int) $tarieven[ $academie ][ $soort ] : null;
}

/** Bedrag als WooCommerce-decimaal ("63.75") voor een aantal trainingen. */
function grovia_abo_bedrag( int $aantal, int $prijs_cent ): string {
	return number_format( $aantal * $prijs_cent / 100, 2, '.', '' );
}
