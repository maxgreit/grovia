<?php
/**
 * Deelnemersexport (GRO-145): het pure deel, zonder WordPress, zodat het los te testen is
 * (tests/php/test_export.php). Kolommen, filters uit het formulier, kind en soort bepalen, sorteren en ontdubbelen.
 *
 * Een deelnemer is een platte array met de sleutels uit grovia_export_kolommen(); verzamelen-wp.php vult die uit
 * WooCommerce. Datums staan erin als Y-m-d (of Y-m-d H:i bij de besteldatum), bedragen als float.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Academie bij de productcategorie (zelfde codes als de beheerapp, beheer-opname.php). */
const GROVIA_EXPORT_ACADEMIES = array(
	'kolping-academie' => 'KA',
	'schagen-united'   => 'SU',
	'svw27-academie'   => 'SVW',
	'minimove'         => 'MM',
);

/** Standaardstatussen: wat meedoet. Orders zonder wc- ervoor, zoals WooCommerce ze in de database zet. */
const GROVIA_EXPORT_ORDERSTATUSSEN      = array( 'processing', 'completed', 'on-hold' );
const GROVIA_EXPORT_ABONNEMENTSTATUSSEN = array( 'active', 'on-hold', 'pending-cancel' );

/**
 * Alle kolommen in de volgorde van de export.
 * - vast:  altijd in de export (de gegevens die Max per evenement wil).
 * - aan:   standaard aangevinkt bij de extra kolommen.
 * - type:  tekst, datum, getal of bedrag (voor Excel).
 */
function grovia_export_kolommen(): array {
	return array(
		'ouder_naam'        => array( 'label' => 'Naam ouder', 'vast' => true, 'type' => 'tekst' ),
		'kind_naam'         => array( 'label' => 'Naam kind', 'vast' => true, 'type' => 'tekst' ),
		'telefoon'          => array( 'label' => 'Telefoonnummer', 'vast' => true, 'type' => 'tekst' ),
		'email'             => array( 'label' => 'E-mailadres', 'vast' => true, 'type' => 'tekst' ),
		'adres'             => array( 'label' => 'Adres', 'vast' => true, 'type' => 'tekst' ),
		'postcode'          => array( 'label' => 'Postcode', 'vast' => true, 'type' => 'tekst' ),
		'plaats'            => array( 'label' => 'Plaats', 'vast' => true, 'type' => 'tekst' ),
		'vereniging'        => array( 'label' => 'Vereniging', 'vast' => true, 'type' => 'tekst' ),
		'team'              => array( 'label' => 'Team', 'vast' => true, 'type' => 'tekst' ),
		'geboortedatum'     => array( 'label' => 'Geboortedatum', 'vast' => true, 'type' => 'datum' ),
		'soort'             => array( 'label' => 'Speler of keeper', 'vast' => true, 'type' => 'tekst' ),
		'klantnotitie'      => array( 'label' => 'Klantnotitie', 'vast' => true, 'type' => 'tekst' ),
		'product'           => array( 'label' => 'Product', 'aan' => true, 'type' => 'tekst' ),
		'variant'           => array( 'label' => 'Variant / inschrijving', 'aan' => true, 'type' => 'tekst' ),
		'academie'          => array( 'label' => 'Academie', 'aan' => true, 'type' => 'tekst' ),
		'nummer'            => array( 'label' => 'Order- of abonnementsnummer', 'aan' => true, 'type' => 'getal' ),
		'bron'              => array( 'label' => 'Order of abonnement', 'type' => 'tekst' ),
		'status'            => array( 'label' => 'Status', 'aan' => true, 'type' => 'tekst' ),
		'besteld_op'        => array( 'label' => 'Besteldatum', 'aan' => true, 'type' => 'datum' ),
		'leeftijd'          => array( 'label' => 'Leeftijd (vandaag)', 'type' => 'getal' ),
		'geboortejaar'      => array( 'label' => 'Geboortejaar', 'type' => 'getal' ),
		'ouder_voornaam'    => array( 'label' => 'Voornaam ouder', 'type' => 'tekst' ),
		'ouder_achternaam'  => array( 'label' => 'Achternaam ouder', 'type' => 'tekst' ),
		'land'              => array( 'label' => 'Land', 'type' => 'tekst' ),
		'klantnummer'       => array( 'label' => 'Klantnummer', 'type' => 'getal' ),
		'aantal'            => array( 'label' => 'Aantal', 'type' => 'getal' ),
		'bedrag'            => array( 'label' => 'Bedrag (incl. btw)', 'type' => 'bedrag' ),
		'betaalmethode'     => array( 'label' => 'Betaalmethode', 'type' => 'tekst' ),
		'betaald_op'        => array( 'label' => 'Betaaldatum', 'type' => 'datum' ),
		'abo_vorm'          => array( 'label' => 'Maand of jaar (abonnement)', 'type' => 'tekst' ),
		'abo_start'         => array( 'label' => 'Startdatum abonnement', 'type' => 'datum' ),
		'abo_volgende'      => array( 'label' => 'Volgende betaling', 'type' => 'datum' ),
		'abo_eind'          => array( 'label' => 'Einddatum abonnement', 'type' => 'datum' ),
		'shirtmaat'         => array( 'label' => 'Shirtmaat', 'type' => 'tekst' ),
		'broekmaat'         => array( 'label' => 'Broekmaat', 'type' => 'tekst' ),
		'sokkenmaat'        => array( 'label' => 'Sokkenmaat', 'type' => 'tekst' ),
		'fysio'             => array( 'label' => 'Fysio-toestemming', 'type' => 'tekst' ),
		'overig'            => array( 'label' => 'Overige gegevens van de bestelling', 'type' => 'tekst' ),
	);
}

/** De sleutels van de vaste kolommen. */
function grovia_export_vaste_kolommen(): array {
	return array_keys( array_filter( grovia_export_kolommen(), fn( $k ) => ! empty( $k['vast'] ) ) );
}

/** De extra kolommen die standaard aan staan. */
function grovia_export_standaard_extra(): array {
	return array_keys( array_filter( grovia_export_kolommen(), fn( $k ) => empty( $k['vast'] ) && ! empty( $k['aan'] ) ) );
}

/** De kolommen van een export: de vaste plus de gekozen extra's, in de vaste volgorde; onbekende sleutels vallen weg. */
function grovia_export_gekozen_kolommen( array $extra ): array {
	$uit = array();
	foreach ( grovia_export_kolommen() as $sleutel => $kolom ) {
		if ( ! empty( $kolom['vast'] ) || in_array( $sleutel, $extra, true ) ) {
			$uit[] = $sleutel;
		}
	}
	return $uit;
}

/** Sorteermogelijkheden: sleutel => label. */
function grovia_export_sorteringen(): array {
	return array(
		'kind_naam'     => 'Naam kind',
		'ouder_naam'    => 'Naam ouder',
		'team'          => 'Vereniging en team',
		'geboortedatum' => 'Geboortedatum (oudste eerst)',
		'besteld_op'    => 'Besteldatum (nieuwste eerst)',
		'product'       => 'Product en variant',
	);
}

/**
 * De filters uit het formulier, gecontroleerd en met standaardwaarden.
 *
 * @param array $invoer       Het verzoek (al ontdaan van slashes).
 * @param array $order_st     Toegestane orderstatussen (zonder wc-).
 * @param array $abonnement_st Toegestane abonnementstatussen (zonder wc-).
 */
function grovia_export_filters( array $invoer, array $order_st, array $abonnement_st ): array {
	$producten = array();
	$variaties = array();
	foreach ( (array) ( $invoer['producten'] ?? array() ) as $waarde ) {
		if ( preg_match( '/^([pv]):(\d+)$/', (string) $waarde, $m ) && (int) $m[2] > 0 ) {
			if ( 'p' === $m[1] ) {
				$producten[] = (int) $m[2];
			} else {
				$variaties[] = (int) $m[2];
			}
		}
	}

	$academie = strtoupper( (string) ( $invoer['academie'] ?? '' ) );
	if ( ! in_array( $academie, GROVIA_EXPORT_ACADEMIES, true ) ) {
		$academie = '';
	}

	$alleen = fn( $lijst, $mag ) => array_values( array_intersect( array_map( 'strval', (array) $lijst ), $mag ) );
	$gekozen = isset( $invoer['verzonden'] );

	$sortering = (string) ( $invoer['sortering'] ?? 'kind_naam' );
	if ( ! array_key_exists( $sortering, grovia_export_sorteringen() ) ) {
		$sortering = 'kind_naam';
	}

	$extra = array_values(
		array_intersect(
			array_map( 'strval', (array) ( $invoer['kolommen'] ?? ( $gekozen ? array() : grovia_export_standaard_extra() ) ) ),
			array_keys( grovia_export_kolommen() )
		)
	);

	return array(
		'producten'         => array_values( array_unique( $producten ) ),
		'variaties'         => array_values( array_unique( $variaties ) ),
		'academie'          => $academie,
		'orderstatussen'    => $gekozen ? $alleen( $invoer['orderstatussen'] ?? array(), $order_st ) : array_values( array_intersect( GROVIA_EXPORT_ORDERSTATUSSEN, $order_st ) ),
		'abonnementstatussen' => $gekozen ? $alleen( $invoer['abonnementstatussen'] ?? array(), $abonnement_st ) : array_values( array_intersect( GROVIA_EXPORT_ABONNEMENTSTATUSSEN, $abonnement_st ) ),
		'van'               => grovia_export_datum( (string) ( $invoer['van'] ?? '' ) ),
		'tot'               => grovia_export_datum( (string) ( $invoer['tot'] ?? '' ) ),
		'sortering'         => $sortering,
		'per_kind'          => $gekozen ? ! empty( $invoer['per_kind'] ) : false,
		'kolommen'          => $extra,
	);
}

/** Foutmelding bij de filters, of null. Zonder product of academie zou de export alle bestellingen bevatten. */
function grovia_export_filters_fout( array $filters ): ?string {
	if ( ! $filters['producten'] && ! $filters['variaties'] && '' === $filters['academie'] ) {
		return 'Kies een product of een academie.';
	}
	if ( ! $filters['orderstatussen'] && ! $filters['abonnementstatussen'] ) {
		return 'Kies minstens één status.';
	}
	if ( '' !== $filters['van'] && '' !== $filters['tot'] && $filters['van'] > $filters['tot'] ) {
		return 'De begindatum ligt na de einddatum.';
	}
	return null;
}

/** Academiecode bij de categorie-slugs van een product, of ''. */
function grovia_export_academie( array $categorie_slugs ): string {
	foreach ( GROVIA_EXPORT_ACADEMIES as $slug => $code ) {
		if ( in_array( $slug, $categorie_slugs, true ) ) {
			return $code;
		}
	}
	return '';
}

/**
 * Speler of keeper: de keuze op de regel ("Speler of keeper") gaat voor, dan de categorie, dan de productnaam.
 * '' als het product geen training is.
 */
function grovia_export_soort( array $categorie_slugs, string $keuze, string $productnaam = '' ): string {
	$keuze = strtolower( trim( $keuze ) );
	if ( in_array( $keuze, array( 'speler', 'keeper' ), true ) ) {
		return ucfirst( $keuze );
	}
	if ( in_array( 'keeperstraining', $categorie_slugs, true ) ) {
		return 'Keeper';
	}
	if ( in_array( 'voetbaltraining', $categorie_slugs, true ) ) {
		return 'Speler';
	}
	if ( in_array( 'abonnement', $categorie_slugs, true ) ) {
		return false !== stripos( $productnaam, 'keeper' ) ? 'Keeper' : 'Speler';
	}
	return '';
}

/** Een datum uit de checkout of het profiel als Y-m-d ("2016-05-04", "04-05-2016", "04/05/2016"), anders ''. */
function grovia_export_datum( string $waarde ): string {
	$waarde = trim( $waarde );
	foreach ( array( 'Y-m-d', 'd-m-Y', 'd/m/Y', 'j-n-Y' ) as $vorm ) {
		$datum = DateTime::createFromFormat( '!' . $vorm, $waarde );
		if ( $datum && $datum->format( $vorm ) === $waarde ) {
			return $datum->format( 'Y-m-d' );
		}
	}
	return '';
}

/** Leeftijd in jaren op de peildatum (Y-m-d), of null zonder geldige geboortedatum. */
function grovia_export_leeftijd( string $geboortedatum, string $peildatum ): ?int {
	$geboren = grovia_export_datum( $geboortedatum );
	if ( '' === $geboren || $geboren > $peildatum ) {
		return null;
	}
	return ( new DateTime( $geboren ) )->diff( new DateTime( $peildatum ) )->y;
}

/**
 * Het kind van een regel. Het profiel van de ouder (grovia_kinderen, via _grovia_kind_id) gaat voor: dat wordt bij
 * elke bestelling bijgewerkt. Daarna de velden op de regel (abonnementen), dan die op de order (checkoutblok).
 *
 * @param array|null $profiel [ naam, geboortedatum, vereniging, team ] of null.
 * @param array      $regel   [ naam, geboortedatum, vereniging, team ] van de orderregel.
 * @param array      $order   [ naam, geboortedatum ] van de order.
 */
function grovia_export_kind( ?array $profiel, array $regel, array $order ): array {
	$kies = function ( string $veld ) use ( $profiel, $regel, $order ): string {
		foreach ( array( $profiel ?? array(), $regel, $order ) as $bron ) {
			$waarde = trim( (string) ( $bron[ $veld ] ?? '' ) );
			if ( '' !== $waarde ) {
				return $waarde;
			}
		}
		return '';
	};
	$geboren = $kies( 'geboortedatum' );
	return array(
		'kind_naam'     => $kies( 'naam' ),
		'geboortedatum' => grovia_export_datum( $geboren ) ?: $geboren,
		'vereniging'    => $kies( 'vereniging' ),
		'team'          => $kies( 'team' ),
	);
}

/** Straat met toevoeging, als één regel. */
function grovia_export_adres( string $regel1, string $regel2 ): string {
	return trim( trim( $regel1 ) . ' ' . trim( $regel2 ) );
}

/** Afgeleide kolommen bij een deelnemer: leeftijd en geboortejaar. */
function grovia_export_aanvullen( array $deelnemer, string $vandaag ): array {
	$geboren                   = grovia_export_datum( (string) ( $deelnemer['geboortedatum'] ?? '' ) );
	$deelnemer['leeftijd']     = grovia_export_leeftijd( $geboren, $vandaag );
	$deelnemer['geboortejaar'] = '' !== $geboren ? (int) substr( $geboren, 0, 4 ) : null;
	return $deelnemer;
}

/** Vergelijkingssleutel: zonder hoofdletters en dubbele spaties. */
function grovia_export_sleutel( string $tekst ): string {
	return strtolower( (string) preg_replace( '/\s+/', ' ', trim( $tekst ) ) );
}

/**
 * Eén regel per kind en product/variant: bij dubbelen (bv. twee keer besteld) blijft de nieuwste.
 * Zonder kindnaam telt de ouder plus het nummer, zodat zulke regels niet samenvallen.
 */
function grovia_export_ontdubbel( array $deelnemers ): array {
	$uit = array();
	foreach ( $deelnemers as $d ) {
		$kind  = grovia_export_sleutel( (string) ( $d['kind_naam'] ?? '' ) );
		$wie   = '' !== $kind
			? $kind . '|' . ( $d['geboortedatum'] ?? '' ) . '|' . grovia_export_sleutel( (string) ( $d['email'] ?? '' ) )
			: 'nr' . ( $d['nummer'] ?? '' ) . '|' . ( $d['regel_id'] ?? '' );
		$sleutel = ( $d['product'] ?? '' ) . '|' . ( $d['variant'] ?? '' ) . '|' . $wie;
		if ( ! isset( $uit[ $sleutel ] ) || (string) ( $d['besteld_op'] ?? '' ) > (string) ( $uit[ $sleutel ]['besteld_op'] ?? '' ) ) {
			$uit[ $sleutel ] = $d;
		}
	}
	return array_values( $uit );
}

/** Sorteren op een van de sorteringen; gelijke waarden daarna op naam kind. */
function grovia_export_sorteer( array $deelnemers, string $sortering ): array {
	$tekst = fn( $d, $veld ) => grovia_export_sleutel( (string) ( $d[ $veld ] ?? '' ) );
	usort(
		$deelnemers,
		function ( $a, $b ) use ( $sortering, $tekst ) {
			switch ( $sortering ) {
				case 'besteld_op':
					$uit = strcmp( (string) ( $b['besteld_op'] ?? '' ), (string) ( $a['besteld_op'] ?? '' ) );
					break;
				case 'geboortedatum':
					// Zonder geboortedatum achteraan.
					$ga  = (string) ( $a['geboortedatum'] ?? '' ) ?: '9999';
					$gb  = (string) ( $b['geboortedatum'] ?? '' ) ?: '9999';
					$uit = strcmp( $ga, $gb );
					break;
				case 'team':
					$uit = strnatcmp( $tekst( $a, 'vereniging' ) . '|' . $tekst( $a, 'team' ), $tekst( $b, 'vereniging' ) . '|' . $tekst( $b, 'team' ) );
					break;
				case 'product':
					$uit = strnatcmp( $tekst( $a, 'product' ) . '|' . $tekst( $a, 'variant' ), $tekst( $b, 'product' ) . '|' . $tekst( $b, 'variant' ) );
					break;
				case 'ouder_naam':
					$uit = strcmp( $tekst( $a, 'ouder_achternaam' ) . $tekst( $a, 'ouder_naam' ), $tekst( $b, 'ouder_achternaam' ) . $tekst( $b, 'ouder_naam' ) );
					break;
				default:
					$uit = 0;
			}
			return 0 !== $uit ? $uit : strcmp( $tekst( $a, 'kind_naam' ), $tekst( $b, 'kind_naam' ) );
		}
	);
	return $deelnemers;
}

/** Overige regelgegevens als "Sleutel: waarde; …", zonder interne (met _) en al gebruikte velden. */
function grovia_export_overig( array $meta, array $al_gebruikt ): string {
	$delen = array();
	foreach ( $meta as $sleutel => $waarde ) {
		$sleutel = (string) $sleutel;
		if ( '' === $sleutel || '_' === $sleutel[0] || in_array( $sleutel, $al_gebruikt, true ) || 0 === strpos( $sleutel, 'pa_' ) ) {
			continue;
		}
		$waarde = is_scalar( $waarde ) ? trim( (string) $waarde ) : '';
		if ( '' !== $waarde ) {
			$delen[] = $sleutel . ': ' . $waarde;
		}
	}
	return implode( '; ', $delen );
}

/** Een bestandsnaam zonder rare tekens: deelnemers-<onderwerp>-<datum>.<ext>. */
function grovia_export_bestandsnaam( string $onderwerp, string $datum, string $extensie ): string {
	$onderwerp = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '-', iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $onderwerp ) ?: '' ) );
	$onderwerp = trim( substr( trim( $onderwerp, '-' ), 0, 60 ), '-' );
	return 'deelnemers' . ( '' !== $onderwerp ? '-' . $onderwerp : '' ) . '-' . $datum . '.' . $extensie;
}

/**
 * De cellen van een deelnemer voor de gekozen kolommen, met type: [ [waarde, type], … ].
 * Datums blijven Y-m-d; de schrijvers maken er een Excel-datum of dd-mm-jjjj van.
 */
function grovia_export_cellen( array $deelnemer, array $kolommen ): array {
	$alle = grovia_export_kolommen();
	$uit  = array();
	foreach ( $kolommen as $sleutel ) {
		$waarde = $deelnemer[ $sleutel ] ?? '';
		$type   = $alle[ $sleutel ]['type'] ?? 'tekst';
		if ( 'datum' === $type ) {
			$waarde = substr( (string) $waarde, 0, 10 );
			if ( '' === grovia_export_datum( $waarde ) ) {
				$type = 'tekst'; // Een onleesbare datum gaat als tekst mee, niet weg.
			}
		}
		$uit[] = array( null === $waarde ? '' : $waarde, $type );
	}
	return $uit;
}
