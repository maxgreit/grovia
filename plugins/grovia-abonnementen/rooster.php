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
 * Wat de start-up fee betaalt: de resterende trainingen van deze maand vanaf vandaag (inclusief), of, als er
 * deze maand niets meer is, alle trainingen van de eerstvolgende maand met trainingen (besluit Max, 7 december).
 *
 * @param array<string,string[]> $lessen   Academiecode => datums.
 * @param string                 $academie Academiecode.
 * @param string                 $vandaag  Y-m-d.
 * @return array{maand:string,aantal:int} De maand die de start-up fee dekt en het aantal trainingen.
 */
function grovia_abo_startup( array $lessen, string $academie, string $vandaag ): array {
	$maand  = substr( $vandaag, 0, 7 );
	$aantal = grovia_abo_trainingen( $lessen, $academie, $maand, $vandaag );
	if ( $aantal > 0 ) {
		return array( 'maand' => $maand, 'aantal' => $aantal );
	}
	$volgende = new DateTimeImmutable( $maand . '-01' );
	for ( $i = 1; $i <= 12; $i++ ) {
		$kandidaat = $volgende->modify( "+{$i} months" )->format( 'Y-m' );
		$aantal    = grovia_abo_trainingen( $lessen, $academie, $kandidaat );
		if ( $aantal > 0 ) {
			return array( 'maand' => $kandidaat, 'aantal' => $aantal );
		}
	}
	return array( 'maand' => $maand, 'aantal' => 0 );
}

/**
 * De eerste verlenging hoort op de 1e van de maand ná de maand die de start-up fee al betaalt. Valt de geplande
 * volgende betaling daarvoor (of in die maand), dan de nieuwe datum met dezelfde tijd; anders null.
 *
 * @param string $volgende     Geplande volgende betaling, 'Y-m-d H:i:s' (GMT); '' of '0' als er geen is.
 * @param string $gedekte_maand Y-m die de start-up fee betaalt.
 */
function grovia_abo_volgende_betaling( string $volgende, string $gedekte_maand ): ?string {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $volgende ) || substr( $volgende, 0, 7 ) > $gedekte_maand ) {
		return null;
	}
	$eerste = ( new DateTimeImmutable( $gedekte_maand . '-01' ) )->modify( '+1 month' )->format( 'Y-m-d' );
	return $eerste . substr( $volgende, 10 );
}

/**
 * Welke maand een verlenging betaalt, en of de volgende betaling mee moet schuiven (GRO-149).
 *
 * Ligt de geplande betaling nog in de toekomst, dan is dit een vervroegde verlenging: hij betaalt de maand van die
 * datum en de volgende betaling gaat een maand verder. Subscriptions schuift een datum in de toekomst zelf niet door,
 * dus zonder dit werd die maand nog een keer betaald. Bij een gewone of late verlenging: de maand van vandaag.
 *
 * @param string $gepland Geplande volgende betaling, 'Y-m-d H:i:s' (lokale tijd), of '' als er geen is.
 * @param string $nu      'Y-m-d H:i:s' (lokale tijd).
 * @return array{maand:string,volgende:?string} De nieuwe volgende betaling (lokale tijd), of null: niets wijzigen.
 */
function grovia_abo_verlengmaand( string $gepland, string $nu ): array {
	if ( '' === $gepland || $gepland <= $nu ) {
		return array( 'maand' => substr( $nu, 0, 7 ), 'volgende' => null );
	}
	$maand = substr( $gepland, 0, 7 );
	return array( 'maand' => $maand, 'volgende' => grovia_abo_volgende_betaling( $gepland, $maand ) );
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

/* ---------- Startdatum (GRO-134): nu, of per de 1e van de volgende maand met trainingen ---------- */

/** De startdatum bij een keuze: 'nu' = vandaag, 'Y-m-01' = die dag (is die al voorbij, dan vandaag). */
function grovia_abo_startdatum( string $keuze, string $vandaag ): string {
	if ( preg_match( '/^\d{4}-\d{2}-01$/', $keuze ) && $keuze > $vandaag ) {
		return $keuze;
	}
	return $vandaag;
}

/**
 * De keuzes voor de start: 'nu', en de 1e van de eerstvolgende maand met trainingen. Valt "nu" al in die maand (geen
 * trainingen meer deze maand), dan alleen 'nu'.
 *
 * @return array<int,array{keuze:string,maand:string,aantal:int,eerste:?string}>
 */
function grovia_abo_startopties( array $lessen, string $academie, string $vandaag ): array {
	$optie = function ( string $keuze ) use ( $lessen, $academie, $vandaag ): array {
		$vanaf  = grovia_abo_startdatum( $keuze, $vandaag );
		$start  = grovia_abo_startup( $lessen, $academie, $vanaf );
		$eerste = null;
		foreach ( (array) ( $lessen[ $academie ] ?? array() ) as $datum ) {
			if ( $datum >= $vanaf && 0 === strpos( $datum, $start['maand'] ) ) {
				$eerste = $datum;
				break;
			}
		}
		return array( 'keuze' => $keuze, 'maand' => $start['maand'], 'aantal' => $start['aantal'], 'eerste' => $eerste );
	};
	$nu = $optie( 'nu' );
	if ( $nu['maand'] > substr( $vandaag, 0, 7 ) ) {
		return array( $nu ); // geen trainingen meer deze maand: "nu" is al de volgende maand met trainingen
	}
	$volgende = ( new DateTimeImmutable( substr( $vandaag, 0, 7 ) . '-01' ) )->modify( '+1 month' );
	for ( $i = 0; $i < 12; $i++ ) {
		$maand = $volgende->modify( "+{$i} months" )->format( 'Y-m' );
		if ( grovia_abo_trainingen( $lessen, $academie, $maand ) > 0 ) {
			return array( $nu, $optie( $maand . '-01' ) ); // eerstvolgende maand met trainingen (zomerstop overslaan)
		}
	}
	return array( $nu );
}

/** Is de keuze een van de aangeboden keuzes? */
function grovia_abo_startkeuze_geldig( string $keuze, array $opties ): bool {
	return in_array( $keuze, array_column( $opties, 'keuze' ), true );
}
