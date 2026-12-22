<?php
/**
 * Bestellingen en abonnementen uit WooCommerce lezen (GRO-148). Alleen lezen: hier staat geen enkele save of update.
 *
 * Zelfde momentopname als beheer-sync-wp.php in grovia-abonnementen (GRO-117), zodat de livegang (GRO-106) dezelfde
 * rijen in de beheerapp bijwerkt in plaats van dubbele te maken.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_VUL_DAGEN_TERUG = 400; // zelfde grens als de nachtelijke run van GRO-117

/** Kindprofielen van een ouder (user meta van grovia-abonnementen; op grovia.nl nog leeg). */
/** De kinderen van een ouder (lege lijst zonder account). */
function grovia_vul_kinderen( int $user_id ): array {
	if ( $user_id <= 0 ) {
		return array();
	}
	$kinderen = get_user_meta( $user_id, 'grovia_kinderen', true );
	return is_array( $kinderen ) ? array_values( $kinderen ) : array();
}

/** Categorie-slugs van het product op een orderregel (bij een variatie: van het hoofdproduct). */
function grovia_vul_categorieen( $item ): array {
	$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
	if ( ! $product ) {
		return array();
	}
	$slugs = wp_get_post_terms( $product->get_parent_id() ?: $product->get_id(), 'product_cat', array( 'fields' => 'slugs' ) );
	return is_wp_error( $slugs ) ? array() : $slugs;
}

/** Slug van het product op een orderregel. */
function grovia_vul_product_slug( $item ): string {
	$product = $item->get_product();
	if ( ! $product ) {
		return sanitize_title( $item->get_name() );
	}
	$hoofd = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
	return $hoofd ? (string) $hoofd->get_slug() : sanitize_title( $item->get_name() );
}

/** De ouder van een order of abonnement. */
function grovia_vul_ouder( $order ): array {
	return array(
		'woo_klant_id' => (int) $order->get_customer_id(),
		'voornaam'     => (string) $order->get_billing_first_name(),
		'achternaam'   => (string) $order->get_billing_last_name(),
		'email'        => (string) $order->get_billing_email(),
		'telefoon'     => (string) $order->get_billing_phone(),
	);
}

/** Korting op een order in centen: de negatieve kostenregels (verrekening bij uitval, GRO-121) plus kortingsbonnen. */
function grovia_vul_korting( $order ): int {
	$korting = grovia_vul_cent( $order->get_total_discount() );
	foreach ( $order->get_fees() as $fee ) {
		$bedrag = (float) $fee->get_total();
		if ( $bedrag < 0 ) {
			$korting += grovia_vul_cent( -$bedrag );
		}
	}
	return $korting;
}

/** Datum van een WC_DateTime of null als timestamp. */
function grovia_vul_tijd( $datum ): ?int {
	return $datum ? (int) $datum->getTimestamp() : null;
}

/** Momentopname van een abonnement, of null als het geen Grovia-abonnement is. */
function grovia_vul_opname_abonnement( $abonnement ): ?array {
	$regel = null;
	foreach ( $abonnement->get_items() as $item ) {
		$regel = $item;
		break;
	}
	if ( ! $regel ) {
		return null;
	}
	$categorieen = grovia_vul_categorieen( $regel );
	$info        = grovia_vul_product_info( $categorieen );
	if ( null === $info ) {
		return null;
	}

	$profiel = grovia_vul_kind_zoek( grovia_vul_kinderen( (int) $abonnement->get_customer_id() ), (string) $regel->get_meta( '_grovia_kind_id' ) );
	$kind    = grovia_vul_kind(
		$profiel,
		array(
			'naam'          => (string) $regel->get_meta( 'Naam kind' ),
			'geboortedatum' => (string) $regel->get_meta( 'Geboortedatum kind' ),
		)
	);
	if ( null === $kind ) {
		return null;
	}

	$betalingen = array();
	foreach ( $abonnement->get_related_orders( 'ids', array( 'parent', 'renewal' ) ) as $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			continue;
		}
		$betalingen[] = array(
			'woo_order_id' => (int) $order->get_id(),
			'soort'        => (int) $order->get_id() === (int) $abonnement->get_parent_id() ? 'start' : 'verlenging',
			'bedrag_cent'  => max( 0, grovia_vul_cent( $order->get_total() ) ),
			'korting_cent' => grovia_vul_korting( $order ),
			'status'       => (string) $order->get_status(),
			'besteld_op'   => grovia_vul_moment( grovia_vul_tijd( $order->get_date_created() ) ),
			'betaald_op'   => grovia_vul_moment( grovia_vul_tijd( $order->get_date_paid() ) ),
		);
	}

	$start = (int) $abonnement->get_time( 'start' );
	return array(
		'woo_abonnement_id'    => (int) $abonnement->get_id(),
		'status'               => (string) $abonnement->get_status(),
		'vorm'                 => grovia_vul_vorm( (string) $abonnement->get_billing_period() ),
		'academie_code'        => $info['academie'],
		'soort'                => $info['soort'],
		'start_op'             => wp_date( 'Y-m-d', $start ?: time() ),
		'volgende_betaling_op' => $abonnement->get_time( 'next_payment' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'next_payment' ) ) : null,
		'eind_op'              => $abonnement->get_time( 'end' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'end' ) ) : null,
		'gewijzigd_op'         => grovia_vul_moment( grovia_vul_tijd( $abonnement->get_date_modified() ) ?? time() ),
		'ouder'                => grovia_vul_ouder( $abonnement ),
		'kind'                 => $kind,
		'betalingen'           => $betalingen,
	);
}

/** Hoort deze order bij een abonnement (start, verlenging, wissel)? Die gaan mee met het abonnement. */
function grovia_vul_is_abonnementsorder( $order ): bool {
	return function_exists( 'wcs_order_contains_subscription' )
		&& wcs_order_contains_subscription( $order, array( 'parent', 'renewal', 'resubscribe', 'switch' ) );
}

/** Momentopname van een losse order, of null (abonnementsorder, of geen regels). */
function grovia_vul_opname_order( $order ): ?array {
	if ( ! $order || 'shop_order' !== $order->get_type() || grovia_vul_is_abonnementsorder( $order ) ) {
		return null;
	}
	// Kindvelden van de checkout staan op de order; vereniging en team op de regel (functions.php).
	$order_kind = array(
		'naam'          => (string) $order->get_meta( 'Naam kind' ),
		'geboortedatum' => (string) $order->get_meta( 'Geboortedatum kind' ),
	);
	$regels     = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		$categorieen = grovia_vul_categorieen( $item );
		$profiel     = grovia_vul_kind_zoek( grovia_vul_kinderen( (int) $order->get_customer_id() ), (string) $item->get_meta( '_grovia_kind_id' ) );
		$kind        = grovia_vul_kind(
			$profiel,
			$order_kind + array(
				'club' => (string) $item->get_meta( 'Vereniging' ),
				'team' => (string) $item->get_meta( 'Team' ),
			)
		);
		$regels[]    = array(
			'woo_regel_id'  => (int) $item_id,
			'product'       => grovia_vul_product_slug( $item ),
			'inschrijving'  => (string) $item->get_meta( 'pa_inschrijving' ),
			'academie_code' => grovia_vul_academie( $categorieen ),
			'soort'         => grovia_vul_soort( $categorieen, (string) $item->get_meta( 'Speler of keeper' ) ),
			'bedrag_cent'   => max( 0, grovia_vul_cent( $item->get_total() ) ),
			'kind'          => $kind,
		);
	}
	if ( ! $regels ) {
		return null;
	}
	$gemaakt = grovia_vul_tijd( $order->get_date_created() ) ?? time();
	return array(
		'woo_order_id' => (int) $order->get_id(),
		'status'       => (string) $order->get_status(),
		'besteld_op'   => grovia_vul_moment( $gemaakt ),
		'betaald_op'   => grovia_vul_moment( grovia_vul_tijd( $order->get_date_paid() ) ),
		'gewijzigd_op' => grovia_vul_moment( grovia_vul_tijd( $order->get_date_modified() ) ?? $gemaakt ),
		'ouder'        => grovia_vul_ouder( $order ),
		'regels'       => array_slice( $regels, 0, GROVIA_VUL_PORTIE ),
	);
}
