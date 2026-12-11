<?php
/**
 * Deelnemersexport (GRO-145): de deelnemers uit WooCommerce halen.
 *
 * Eén deelnemer per orderregel. Bij een abonnementsproduct komt de regel van het abonnement zelf in de lijst (één
 * abonnement per kind, GRO-108); de start- en verlengingsorders van abonnementen tellen niet mee, anders stond een
 * kind er elke maand opnieuw in. Bij andere producten (cyclus, strippenkaart, evenement) de regel van de order.
 *
 * De regels zoeken gaat met één query op de orderregels (_product_id / _variation_id); dat werkt met en zonder
 * HPOS, want WooCommerce bewaart orderregels altijd in woocommerce_order_items.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Regelvelden die al een eigen kolom hebben (de rest gaat naar "Overige gegevens"). */
const GROVIA_EXPORT_BEKENDE_REGELMETA = array(
	'Naam kind',
	'Geboortedatum kind',
	'Vereniging',
	'Team',
	'Speler of keeper',
	'Shirtmaat',
	'Broekmaat',
	'Sokkenmaat',
);

/** Categorie-slugs van een product (bij een variatie: van het hoofdproduct), per verzoek onthouden. */
function grovia_export_categorieen( int $product_id ): array {
	static $cache = array();
	if ( $product_id <= 0 ) {
		return array();
	}
	if ( ! isset( $cache[ $product_id ] ) ) {
		$slugs                  = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) );
		$cache[ $product_id ] = is_wp_error( $slugs ) ? array() : $slugs;
	}
	return $cache[ $product_id ];
}

/** Naam van een academiecode, uit de productcategorie (valt terug op de code). */
function grovia_export_academie_naam( string $code ): string {
	static $namen = null;
	if ( null === $namen ) {
		$namen = array();
		foreach ( GROVIA_EXPORT_ACADEMIES as $slug => $c ) {
			$term         = get_term_by( 'slug', $slug, 'product_cat' );
			$namen[ $c ] = $term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : $c;
		}
	}
	return $namen[ $code ] ?? $code;
}

/** Product-id's van alle producten in de categorie van een academie. */
function grovia_export_producten_van_academie( string $code ): array {
	$slug = array_search( $code, GROVIA_EXPORT_ACADEMIES, true );
	if ( false === $slug ) {
		return array();
	}
	return array_map(
		'intval',
		wc_get_products(
			array(
				'category' => array( $slug ),
				'status'   => array( 'publish', 'private', 'draft', 'pending' ),
				'limit'    => -1,
				'return'   => 'ids',
			)
		)
	);
}

/**
 * Alle orderregels (regel-id => order-id) van de gekozen producten en variaties.
 *
 * @param int[] $producten Hoofdproducten: alle variaties tellen mee.
 * @param int[] $variaties Losse variaties.
 */
function grovia_export_regels( array $producten, array $variaties ): array {
	global $wpdb;
	$producten = array_values( array_filter( array_map( 'intval', $producten ) ) );
	$variaties = array_values( array_filter( array_map( 'intval', $variaties ) ) );
	if ( ! $producten && ! $variaties ) {
		return array();
	}
	$voorwaarden = array();
	if ( $producten ) {
		$voorwaarden[] = 'p.meta_value IN (' . implode( ',', $producten ) . ')';
	}
	if ( $variaties ) {
		$voorwaarden[] = 'v.meta_value IN (' . implode( ',', $variaties ) . ')';
	}
	// Alleen gehele getallen in de IN-lijsten (intval hierboven), dus geen prepare nodig.
	$sql = "SELECT i.order_item_id, i.order_id
		FROM {$wpdb->prefix}woocommerce_order_items i
		JOIN {$wpdb->prefix}woocommerce_order_itemmeta p ON p.order_item_id = i.order_item_id AND p.meta_key = '_product_id'
		LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta v ON v.order_item_id = i.order_item_id AND v.meta_key = '_variation_id'
		WHERE i.order_item_type = 'line_item' AND (" . implode( ' OR ', $voorwaarden ) . ')
		ORDER BY i.order_id, i.order_item_id';
	$uit = array();
	foreach ( (array) $wpdb->get_results( $sql ) as $rij ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$uit[ (int) $rij->order_item_id ] = (int) $rij->order_id;
	}
	return $uit;
}

/** Is dit een order die bij een abonnement hoort (start, verlenging, wissel)? Die tellen via het abonnement mee. */
function grovia_export_is_abonnementsorder( $order ): bool {
	return function_exists( 'wcs_order_contains_subscription' )
		&& wcs_order_contains_subscription( $order, array( 'parent', 'renewal', 'resubscribe', 'switch' ) );
}

/** Kindprofiel van de ouder bij een id uit _grovia_kind_id, of null. */
function grovia_export_profiel( int $klant_id, string $kind_id ): ?array {
	if ( $klant_id <= 0 || '' === $kind_id ) {
		return null;
	}
	$kinderen = get_user_meta( $klant_id, 'grovia_kinderen', true );
	foreach ( is_array( $kinderen ) ? $kinderen : array() as $kind ) {
		if ( is_array( $kind ) && (string) ( $kind['id'] ?? '' ) === $kind_id ) {
			return $kind;
		}
	}
	return null;
}

/** Statusnaam zoals WooCommerce hem toont. */
function grovia_export_statusnaam( $object ): string {
	$status = (string) $object->get_status();
	if ( 'shop_subscription' === $object->get_type() && function_exists( 'wcs_get_subscription_status_name' ) ) {
		return (string) wcs_get_subscription_status_name( $status );
	}
	return (string) wc_get_order_status_name( $status );
}

/** Variant van een regel als leesbare tekst ("Inschrijving: Cyclus 2"), of ''. */
function grovia_export_variant( $item ): string {
	$variatie = (int) $item->get_variation_id();
	if ( $variatie <= 0 ) {
		return '';
	}
	$product = wc_get_product( $variatie );
	if ( $product && function_exists( 'wc_get_formatted_variation' ) ) {
		return trim( wp_strip_all_tags( wc_get_formatted_variation( $product, true, false, false ) ) );
	}
	return (string) $item->get_meta( 'pa_inschrijving' );
}

/** Datum van een WC_DateTime in de tijdzone van de site, of ''. */
function grovia_export_wc_datum( $datum, string $vorm = 'Y-m-d' ): string {
	return $datum ? wp_date( $vorm, $datum->getTimestamp() ) : '';
}

/** Valt een datum (Y-m-d…) binnen van/tot (beide optioneel, inclusief)? */
function grovia_export_in_periode( string $datum, string $van, string $tot ): bool {
	$dag = substr( $datum, 0, 10 );
	return ( '' === $van || $dag >= $van ) && ( '' === $tot || $dag <= $tot );
}

/** Eén deelnemer uit een orderregel van een order of abonnement. */
function grovia_export_deelnemer( $object, $item, int $regel_id ): array {
	$is_abonnement = 'shop_subscription' === $object->get_type();
	$product_id    = (int) $item->get_product_id();
	$categorieen   = grovia_export_categorieen( $product_id );
	$hoofd         = $product_id > 0 ? wc_get_product( $product_id ) : null;
	$productnaam   = $hoofd ? html_entity_decode( $hoofd->get_name(), ENT_QUOTES, 'UTF-8' ) : (string) $item->get_name();
	$academie      = grovia_export_academie( $categorieen );

	$ouder_order = $is_abonnement && $object->get_parent_id() ? wc_get_order( $object->get_parent_id() ) : null;
	$notitie     = trim( (string) $object->get_customer_note() );
	if ( '' === $notitie && $ouder_order ) {
		$notitie = trim( (string) $ouder_order->get_customer_note() );
	}
	$order_meta = $ouder_order ?: $object; // kindvelden en fysio staan op de (start)order

	$kind = grovia_export_kind(
		grovia_export_profiel( (int) $object->get_customer_id(), (string) $item->get_meta( '_grovia_kind_id' ) ),
		array(
			'naam'          => (string) $item->get_meta( 'Naam kind' ),
			'geboortedatum' => (string) $item->get_meta( 'Geboortedatum kind' ),
			'vereniging'    => (string) $item->get_meta( 'Vereniging' ),
			'team'          => (string) $item->get_meta( 'Team' ),
		),
		array(
			'naam'          => (string) $order_meta->get_meta( 'Naam kind' ),
			'geboortedatum' => (string) $order_meta->get_meta( 'Geboortedatum kind' ),
		)
	);

	$regelmeta = array();
	foreach ( $item->get_meta_data() as $meta ) {
		$regelmeta[ $meta->key ] = $meta->value;
	}

	$fysio = (string) $order_meta->get_meta( '_grovia_fysio_toestemming' );
	$voor  = trim( (string) $object->get_billing_first_name() );
	$achter = trim( (string) $object->get_billing_last_name() );

	$deelnemer = array(
		'regel_id'         => $regel_id,
		'ouder_naam'       => trim( $voor . ' ' . $achter ),
		'ouder_voornaam'   => $voor,
		'ouder_achternaam' => $achter,
		'telefoon'         => trim( (string) $object->get_billing_phone() ),
		'email'            => trim( (string) $object->get_billing_email() ),
		'adres'            => grovia_export_adres( (string) $object->get_billing_address_1(), (string) $object->get_billing_address_2() ),
		'postcode'         => strtoupper( trim( (string) $object->get_billing_postcode() ) ),
		'plaats'           => trim( (string) $object->get_billing_city() ),
		'land'             => (string) $object->get_billing_country(),
		'soort'            => grovia_export_soort( $categorieen, (string) $item->get_meta( 'Speler of keeper' ), $productnaam ),
		'klantnotitie'     => $notitie,
		'product'          => $productnaam,
		'variant'          => grovia_export_variant( $item ),
		'academie'         => '' !== $academie ? grovia_export_academie_naam( $academie ) : '',
		'academie_code'    => $academie,
		'nummer'           => (int) $object->get_id(),
		'bron'             => $is_abonnement ? 'Abonnement' : 'Order',
		'status'           => grovia_export_statusnaam( $object ),
		'besteld_op'       => grovia_export_wc_datum( $object->get_date_created(), 'Y-m-d H:i' ),
		'klantnummer'      => (int) $object->get_customer_id() ?: '',
		'aantal'           => (int) $item->get_quantity(),
		'bedrag'           => round( (float) $item->get_total() + (float) $item->get_total_tax(), 2 ),
		'betaalmethode'    => (string) $object->get_payment_method_title(),
		'betaald_op'       => grovia_export_wc_datum( ( $ouder_order ?: $object )->get_date_paid() ),
		'shirtmaat'        => (string) $item->get_meta( 'Shirtmaat' ),
		'broekmaat'        => (string) $item->get_meta( 'Broekmaat' ),
		'sokkenmaat'       => (string) $item->get_meta( 'Sokkenmaat' ),
		'fysio'            => 'ja' === $fysio ? 'Ja' : ( 'nee' === $fysio ? 'Nee' : '' ),
		'overig'           => grovia_export_overig( $regelmeta, GROVIA_EXPORT_BEKENDE_REGELMETA ),
		'abo_vorm'         => '',
		'abo_start'        => '',
		'abo_volgende'     => '',
		'abo_eind'         => '',
	) + $kind;

	if ( $is_abonnement ) {
		$tijd                      = fn( string $soort ) => $object->get_time( $soort ) ? wp_date( 'Y-m-d', $object->get_time( $soort ) ) : '';
		$deelnemer['abo_vorm']     = 'year' === $object->get_billing_period() ? 'Jaar' : 'Maand';
		$deelnemer['abo_start']    = $tijd( 'start' );
		$deelnemer['abo_volgende'] = $tijd( 'next_payment' );
		$deelnemer['abo_eind']     = $tijd( 'end' );
	}
	return $deelnemer;
}

/**
 * Alle deelnemers bij de filters (zie grovia_export_filters), al gesorteerd en zo nodig ontdubbeld.
 * Geeft [ 'deelnemers' => …, 'orders' => aantal bekeken orders en abonnementen ].
 */
function grovia_export_verzamel( array $filters ): array {
	$producten = $filters['producten'];
	$variaties = $filters['variaties'];
	if ( ! $producten && ! $variaties && '' !== $filters['academie'] ) {
		$producten = grovia_export_producten_van_academie( $filters['academie'] );
	}

	$per_order = array();
	foreach ( grovia_export_regels( $producten, $variaties ) as $regel_id => $order_id ) {
		$per_order[ $order_id ][] = $regel_id;
	}

	$deelnemers = array();
	$vandaag    = wp_date( 'Y-m-d' );
	$bekeken    = 0;
	foreach ( $per_order as $order_id => $regel_ids ) {
		$object = wc_get_order( $order_id );
		if ( ! $object ) {
			continue;
		}
		$type   = $object->get_type();
		$status = (string) $object->get_status();
		if ( 'shop_subscription' === $type ) {
			if ( ! in_array( $status, $filters['abonnementstatussen'], true ) ) {
				continue;
			}
			$datum = $object->get_time( 'start' ) ? wp_date( 'Y-m-d', $object->get_time( 'start' ) ) : grovia_export_wc_datum( $object->get_date_created() );
		} elseif ( 'shop_order' === $type ) {
			if ( ! in_array( $status, $filters['orderstatussen'], true ) || grovia_export_is_abonnementsorder( $object ) ) {
				continue;
			}
			$datum = grovia_export_wc_datum( $object->get_date_created() );
		} else {
			continue; // terugbetalingen en andere typen
		}
		if ( ! grovia_export_in_periode( $datum, $filters['van'], $filters['tot'] ) ) {
			continue;
		}

		$items = $object->get_items();
		foreach ( $regel_ids as $regel_id ) {
			if ( ! isset( $items[ $regel_id ] ) ) {
				continue;
			}
			$deelnemer = grovia_export_deelnemer( $object, $items[ $regel_id ], $regel_id );
			if ( '' !== $filters['academie'] && $deelnemer['academie_code'] !== $filters['academie'] ) {
				continue;
			}
			$deelnemers[] = grovia_export_aanvullen( $deelnemer, $vandaag );
		}
		// Geheugen sparen bij grote exports.
		if ( 0 === ++$bekeken % 200 && function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	if ( $filters['per_kind'] ) {
		$deelnemers = grovia_export_ontdubbel( $deelnemers );
	}
	return array(
		'deelnemers' => grovia_export_sorteer( $deelnemers, $filters['sortering'] ),
		'orders'     => count( $per_order ),
	);
}

/**
 * De producten voor de keuzelijst: per product id, naam, academie, of het een abonnement is, en de variaties.
 * Ook concepten en privéproducten (een afgelopen cyclus staat vaak niet meer gepubliceerd).
 */
function grovia_export_productlijst(): array {
	$uit = array();
	foreach ( wc_get_products( array( 'status' => array( 'publish', 'private', 'draft', 'pending' ), 'limit' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $product ) {
		$categorieen = grovia_export_categorieen( $product->get_id() );
		$variaties   = array();
		if ( $product->is_type( 'variable' ) || $product->is_type( 'variable-subscription' ) ) {
			foreach ( $product->get_children() as $kind_id ) {
				$variatie = wc_get_product( $kind_id );
				if ( $variatie ) {
					$variaties[] = array(
						'id'   => (int) $kind_id,
						'naam' => trim( wp_strip_all_tags( wc_get_formatted_variation( $variatie, true, false, false ) ) ) ?: '#' . $kind_id,
					);
				}
			}
		}
		$uit[] = array(
			'id'         => (int) $product->get_id(),
			'naam'       => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
			'status'     => (string) $product->get_status(),
			'academie'   => grovia_export_academie( $categorieen ),
			'abonnement' => in_array( 'abonnement', $categorieen, true ) || ( class_exists( 'WC_Subscriptions_Product' ) && WC_Subscriptions_Product::is_subscription( $product ) ),
			'variaties'  => $variaties,
		);
	}
	return $uit;
}
