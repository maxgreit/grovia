<?php
/**
 * Pure functies voor de keten na een bestelling (GRO-113): abonnement en verlenging
 * herkennen, naam kind per orderregel en de tagbasis lezen. Geen WordPress nodig,
 * zodat tests/php/test_keten.php ze los kan testen.
 */

// Schoolcodes in de tagbasis. Langste eerst, zodat SVW niet als 'SV' gelezen wordt.
// Gelijk houden met \$school_map in grovia-automations.php.
const GROVIA_SCHOOLCODES = array( 'SVW', 'SU', 'KA', 'MM' );

// Fasecode voor een abonnement (product met categorie 'abonnement').
const GROVIA_FASE_ABONNEMENT = 'AB';

/**
 * Naam kind als slug voor in een tag: 'Lisa Jansen' → 'lisa-jansen'.
 */
function grovia_naam_slug( $naam ) {
	$naam = iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', $naam );
	$naam = strtolower( $naam );
	$naam = preg_replace( '/[^a-z0-9]+/', '-', $naam );
	return trim( $naam, '-' );
}

/**
 * Hoort een orderregel bij een abonnement? Herkend aan de productcategorie
 * 'abonnement' (abonnementsproducten hebben geen pa_inschrijving).
 */
function grovia_is_abonnementsregel( array $categorie_slugs ): bool {
	return in_array( 'abonnement', $categorie_slugs, true );
}

/**
 * Fasecode voor een orderregel: 'AB' bij een abonnement, anders via de fase-map op de
 * pa_inschrijving-waarde, anders ''.
 */
function grovia_fase_voor_regel( array $categorie_slugs, string $inschrijving, array $fase_map ): string {
	if ( grovia_is_abonnementsregel( $categorie_slugs ) ) {
		return GROVIA_FASE_ABONNEMENT;
	}
	if ( '' !== $inschrijving && isset( $fase_map[ $inschrijving ] ) ) {
		return $fase_map[ $inschrijving ];
	}
	return '';
}

/**
 * Naam kind voor de tag van één regel. De regel-meta 'Naam kind' wint (abonnementen
 * zetten die per kind); anders de order-meta, het oude gedrag bij inschrijvingen.
 */
function grovia_naam_kind_voor_regel( string $regel_naam, string $order_naam ): string {
	$regel_naam = trim( $regel_naam );
	return '' !== $regel_naam ? $regel_naam : trim( $order_naam );
}

/**
 * De naam kind die bij een naam-slug uit de tag hoort. Bij twee kinderen in één
 * bestelling staat de order-meta niet ingevuld; de regels hebben elk hun eigen naam.
 * Zonder match: de order-meta.
 *
 * @param string[] $regel_namen 'Naam kind' van elke orderregel.
 */
function grovia_naam_kind_bij_slug( array $regel_namen, string $naam_slug, string $order_naam ): string {
	if ( '' !== $naam_slug ) {
		foreach ( $regel_namen as $naam ) {
			$naam = trim( (string) $naam );
			if ( '' !== $naam && grovia_naam_slug( $naam ) === $naam_slug ) {
				return $naam;
			}
		}
	}
	return trim( $order_naam );
}

/**
 * Seizoensregel voor verlengingen (GRO-113, V1): een verlenging start de test alleen
 * als ze in een ander seizoen valt dan de vorige betaalde order van hetzelfde
 * abonnement. Zonder vorige order geen test: liever een gemiste test dan een dubbele.
 */
function grovia_verlenging_start_test( string $seizoen_verlenging, ?string $seizoen_vorige ): bool {
	if ( null === $seizoen_vorige || '' === $seizoen_vorige ) {
		return false;
	}
	return $seizoen_verlenging !== $seizoen_vorige;
}

/**
 * De meest recente betaalde order van een abonnement die vóór de gegeven order is
 * aangemaakt. Op aanmaakdatum, niet op betaaldatum: een SEPA-verlenging is bij de
 * callback vaak nog niet betaald.
 *
 * @param array $gerelateerd [ order_id => [ 'aangemaakt' => unix-tijd, 'betaald' => bool ] ]
 */
function grovia_vorige_order_id( array $gerelateerd, int $huidig_id ): ?int {
	if ( ! isset( $gerelateerd[ $huidig_id ] ) ) {
		return null;
	}
	$grens    = $gerelateerd[ $huidig_id ]['aangemaakt'];
	$beste_id = null;
	$beste_ts = null;
	foreach ( $gerelateerd as $id => $order ) {
		if ( (int) $id === $huidig_id || empty( $order['betaald'] ) || $order['aangemaakt'] >= $grens ) {
			continue;
		}
		if ( null === $beste_ts || $order['aangemaakt'] > $beste_ts ) {
			$beste_id = (int) $id;
			$beste_ts = $order['aangemaakt'];
		}
	}
	return $beste_id;
}

/**
 * Leest een tagbasis {school}{fase}{seizoen}, bijv. 'SVWAB2627'. De school is de
 * langste bekende code waar de basis mee begint (niet meer de eerste twee letters,
 * want SVW heeft er drie). Null als het geen geldige basis is.
 *
 * @return array{school: string, fase: string, seizoen: string}|null
 */
function grovia_parse_tag_basis( string $tag_basis ): ?array {
	$seizoen = substr( $tag_basis, -4 );
	if ( strlen( $tag_basis ) < 5 || ! ctype_digit( $seizoen ) ) {
		return null;
	}
	foreach ( GROVIA_SCHOOLCODES as $school ) {
		if ( 0 === strpos( $tag_basis, $school ) ) {
			$fase = substr( $tag_basis, strlen( $school ), -4 );
			if ( '' === $fase || false === $fase ) {
				return null;
			}
			return array( 'school' => $school, 'fase' => $fase, 'seizoen' => $seizoen );
		}
	}
	return null;
}
