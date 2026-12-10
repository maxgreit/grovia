<?php
/**
 * Abonnementspagina per academie (GRO-133): één pagina in de stijl van de mock-up voor speler en keeper. Achter de
 * schermen blijven het twee producten; de keuze in de pagina zet het juiste product in het bestelformulier.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speler- en keeperproduct van een academie (gepubliceerd).
 *
 * @return array{speler:?WC_Product,keeper:?WC_Product}
 */
function grovia_abo_academie_producten( string $academie ): array {
	$uit = array( 'speler' => null, 'keeper' => null );
	foreach ( wc_get_products( array( 'category' => array( 'abonnement' ), 'status' => 'publish', 'limit' => -1 ) ) as $product ) {
		$info = grovia_abo_product( $product );
		if ( $info && $info['academie'] === $academie && null === $uit[ $info['soort'] ] ) {
			$uit[ $info['soort'] ] = $product;
		}
	}
	return $uit;
}

/** Id van het maandplan van een product (WooCommerce Subscriptions, plannen); anders het eerste plan. */
function grovia_abo_plan_id( WC_Product $product ): string {
	$id = grovia_abo_plan_id_voor( $product, 'month' );
	if ( '' !== $id ) {
		return $id;
	}
	$plannen = $product->get_meta( '_wcsatt_schemes' );
	return is_array( $plannen ) && isset( $plannen[0]['id'] ) ? (string) $plannen[0]['id'] : '';
}

/**
 * Alles wat de pagina per soort toont: prijs, startbedrag en jaarprijs.
 *
 * @return array{id:int,plan:string,jaarplan:string,prijs_cent:int,start_maand:string,start_aantal:int,start_cent:int,jaar_prijs_cent:int,jaar_cent:int,starts:array}
 */
function grovia_abo_soort_gegevens( WC_Product $product ): array {
	$abo   = grovia_abo_product( $product );
	$start = grovia_abo_startup_vandaag( $abo );
	$jaarp = grovia_abo_jaarprijs( $abo['academie'], $abo['soort'] );
	return array(
		'id'              => $product->get_id(),
		'plan'            => grovia_abo_plan_id( $product ),
		'jaarplan'        => grovia_abo_plan_id_voor( $product, 'year' ), // GRO-125; '' = (nog) geen jaarplan op het product
		'prijs_cent'      => $abo['prijs_cent'],
		'start_maand'     => $start['maand'],
		'start_aantal'    => $start['aantal'],
		'start_cent'      => $start['aantal'] * $abo['prijs_cent'],
		'jaar_prijs_cent' => $jaarp,
		'jaar_cent'       => grovia_abo_jaarbedrag( $jaarp ),
		// GRO-134: nu, of per de 1e van de volgende maand met trainingen; per keuze startbedrag en eerste incasso.
		'starts'          => array_map(
			fn( $o ) => $o + array(
				'cent'           => $o['aantal'] * $abo['prijs_cent'],
				'eerste_incasso' => ( new DateTimeImmutable( $o['maand'] . '-01' ) )->modify( '+1 month' )->format( 'Y-m' ),
				// GRO-125: bij een jaarabonnement loopt het jaar vanaf deze start; dan de eerste verlenging.
				'jaar_start'     => grovia_abo_startdatum( $o['keuze'], wp_date( 'Y-m-d' ) ),
				'jaar_einde'     => grovia_abo_jaar_einde( grovia_abo_startdatum( $o['keuze'], wp_date( 'Y-m-d' ) ) ),
			),
			grovia_abo_startopties_voor( $abo )
		),
	);
}

/** "maandag" voor de academie, uit de eerste les in de lesdata; leeg als er geen lessen zijn. */
function grovia_abo_trainingsdag( array $lessen, string $academie ): string {
	$eerste = $lessen[ $academie ][0] ?? null;
	return $eerste ? GROVIA_ABO_DAGEN[ (int) ( new DateTimeImmutable( $eerste ) )->format( 'N' ) ] : '';
}

/* Het keeperproduct heeft geen eigen pagina: door naar de academiepagina met keeper gekozen. */
add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'is_product' ) || ! is_product() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			return;
		}
		$abo = grovia_abo_product( wc_get_product( get_queried_object_id() ) );
		if ( null === $abo || 'keeper' !== $abo['soort'] ) {
			return;
		}
		$speler = grovia_abo_academie_producten( $abo['academie'] )['speler'];
		if ( $speler ) {
			wp_safe_redirect( add_query_arg( 'soort', 'keeper', get_permalink( $speler->get_id() ) ) );
			exit;
		}
	},
	5
);

/* Eigen sjabloon voor abonnementsproducten; andere producten houden het sjabloon van het thema. */
add_filter(
	'template_include',
	function ( $sjabloon ) {
		if ( function_exists( 'is_product' ) && is_product() && null !== grovia_abo_product( wc_get_product( get_queried_object_id() ) ) ) {
			return __DIR__ . '/templates/abonnement.php';
		}
		return $sjabloon;
	},
	99
);

/* Knoptekst op de abonnementspagina, zoals in de mock-up. */
add_filter(
	'woocommerce_product_single_add_to_cart_text',
	fn( $tekst, $product = null ) => null === grovia_abo_product( $product ) ? $tekst : 'Abonnement afsluiten',
	20,
	2
);
