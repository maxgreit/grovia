<?php
/**
 * Abonnementen en losse orders naar de beheerapp (GRO-117, ontwerp 2026-12-10).
 *
 * WordPress stuurt; de beheerapp haalt niets op via de WooCommerce-API (WAF van Vimexx). Twee routes, met de
 * WordPress-sleutel uit koppeling.php:
 *   POST /api/intern/wordpress/abonnementen  per abonnement: stand, ouder, kind, start- en verlengingsorders
 *   POST /api/intern/wordpress/orders        per losse order (cyclus, strippenkaart, …): de regels met het kind
 *
 * Bij een wijziging plant de plugin een losse WP-cron-taak die meteen draait, zodat de checkout nooit wacht op de
 * beheerapp. Elke nacht gaan alle abonnementen en de losse orders van de laatste 400 dagen nog eens mee: wat in de
 * beheerapp ontbreekt of afwijkt, staat de volgende ochtend weer goed. De knop "Alles naar de beheerapp" doet die run
 * meteen (eerste vulling).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_BEHEER_DAGEN_TERUG = 400; // losse orders in de nachtelijke run: ruim een seizoen

/** Categorie-slugs van het product op een orderregel (bij een variatie: van het hoofdproduct). */
function grovia_abo_beheer_categorieen( $item ): array {
	$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
	if ( ! $product ) {
		return array();
	}
	$slugs = wp_get_post_terms( $product->get_parent_id() ?: $product->get_id(), 'product_cat', array( 'fields' => 'slugs' ) );
	return is_wp_error( $slugs ) ? array() : $slugs;
}

/** Slug van het product op een orderregel. */
function grovia_abo_beheer_product_slug( $item ): string {
	$product = $item->get_product();
	if ( ! $product ) {
		return sanitize_title( $item->get_name() );
	}
	$hoofd = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
	return $hoofd ? (string) $hoofd->get_slug() : sanitize_title( $item->get_name() );
}

/** De ouder van een order of abonnement. */
function grovia_abo_beheer_ouder( $order ): array {
	return array(
		'woo_klant_id' => (int) $order->get_customer_id(),
		'voornaam'     => (string) $order->get_billing_first_name(),
		'achternaam'   => (string) $order->get_billing_last_name(),
		'email'        => (string) $order->get_billing_email(),
		'telefoon'     => (string) $order->get_billing_phone(),
	);
}

/** Korting op een order in centen: de negatieve kostenregels (verrekening bij uitval, GRO-121) plus kortingsbonnen. */
function grovia_abo_beheer_korting( $order ): int {
	$korting = grovia_abo_beheer_cent( $order->get_total_discount() );
	foreach ( $order->get_fees() as $fee ) {
		$bedrag = (float) $fee->get_total();
		if ( $bedrag < 0 ) {
			$korting += grovia_abo_beheer_cent( -$bedrag );
		}
	}
	return $korting;
}

/** Datum van een WC_DateTime of null als timestamp. */
function grovia_abo_beheer_tijd( $datum ): ?int {
	return $datum ? (int) $datum->getTimestamp() : null;
}

/** Momentopname van een abonnement, of null als het geen Grovia-abonnement is. */
function grovia_abo_beheer_opname_abonnement( $abonnement ): ?array {
	$regel = null;
	foreach ( $abonnement->get_items() as $item ) {
		$regel = $item;
		break;
	}
	if ( ! $regel ) {
		return null;
	}
	$categorieen = grovia_abo_beheer_categorieen( $regel );
	$info        = grovia_abo_product_info( $categorieen );
	if ( null === $info ) {
		return null;
	}

	$profiel = grovia_abo_kind_zoek( grovia_abo_kinderen( (int) $abonnement->get_customer_id() ), (string) $regel->get_meta( '_grovia_kind_id' ) );
	$kind    = grovia_abo_beheer_kind(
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
			'bedrag_cent'  => max( 0, grovia_abo_beheer_cent( $order->get_total() ) ),
			'korting_cent' => grovia_abo_beheer_korting( $order ),
			'status'       => (string) $order->get_status(),
			'besteld_op'   => grovia_abo_beheer_moment( grovia_abo_beheer_tijd( $order->get_date_created() ) ),
			'betaald_op'   => grovia_abo_beheer_moment( grovia_abo_beheer_tijd( $order->get_date_paid() ) ),
		);
	}

	$start = (int) $abonnement->get_time( 'start' );
	return array(
		'woo_abonnement_id'    => (int) $abonnement->get_id(),
		'status'               => (string) $abonnement->get_status(),
		'vorm'                 => grovia_abo_beheer_vorm( (string) $abonnement->get_billing_period() ),
		'academie_code'        => $info['academie'],
		'soort'                => $info['soort'],
		'start_op'             => wp_date( 'Y-m-d', $start ?: time() ),
		'volgende_betaling_op' => $abonnement->get_time( 'next_payment' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'next_payment' ) ) : null,
		'eind_op'              => $abonnement->get_time( 'end' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'end' ) ) : null,
		'gewijzigd_op'         => grovia_abo_beheer_moment( grovia_abo_beheer_tijd( $abonnement->get_date_modified() ) ?? time() ),
		'ouder'                => grovia_abo_beheer_ouder( $abonnement ),
		'kind'                 => $kind,
		'betalingen'           => $betalingen,
	);
}

/** Hoort deze order bij een abonnement (start, verlenging, wissel)? Die gaan mee met het abonnement. */
function grovia_abo_beheer_is_abonnementsorder( $order ): bool {
	return function_exists( 'wcs_order_contains_subscription' )
		&& wcs_order_contains_subscription( $order, array( 'parent', 'renewal', 'resubscribe', 'switch' ) );
}

/** Momentopname van een losse order, of null (abonnementsorder, of geen regels). */
function grovia_abo_beheer_opname_order( $order ): ?array {
	if ( ! $order || 'shop_order' !== $order->get_type() || grovia_abo_beheer_is_abonnementsorder( $order ) ) {
		return null;
	}
	// Kindvelden van de checkout staan op de order; vereniging en team op de regel (functions.php).
	$order_kind = array(
		'naam'          => (string) $order->get_meta( 'Naam kind' ),
		'geboortedatum' => (string) $order->get_meta( 'Geboortedatum kind' ),
	);
	$regels     = array();
	foreach ( $order->get_items() as $item_id => $item ) {
		$categorieen = grovia_abo_beheer_categorieen( $item );
		$profiel     = grovia_abo_kind_zoek( grovia_abo_kinderen( (int) $order->get_customer_id() ), (string) $item->get_meta( '_grovia_kind_id' ) );
		$kind        = grovia_abo_beheer_kind(
			$profiel,
			$order_kind + array(
				'club' => (string) $item->get_meta( 'Vereniging' ),
				'team' => (string) $item->get_meta( 'Team' ),
			)
		);
		$regels[]    = array(
			'woo_regel_id'  => (int) $item_id,
			'product'       => grovia_abo_beheer_product_slug( $item ),
			'inschrijving'  => (string) $item->get_meta( 'pa_inschrijving' ),
			'academie_code' => grovia_abo_beheer_academie( $categorieen ),
			'soort'         => grovia_abo_beheer_soort( $categorieen, (string) $item->get_meta( 'Speler of keeper' ) ),
			'bedrag_cent'   => max( 0, grovia_abo_beheer_cent( $item->get_total() ) ),
			'kind'          => $kind,
		);
	}
	if ( ! $regels ) {
		return null;
	}
	$gemaakt = grovia_abo_beheer_tijd( $order->get_date_created() ) ?? time();
	return array(
		'woo_order_id' => (int) $order->get_id(),
		'status'       => (string) $order->get_status(),
		'besteld_op'   => grovia_abo_beheer_moment( $gemaakt ),
		'betaald_op'   => grovia_abo_beheer_moment( grovia_abo_beheer_tijd( $order->get_date_paid() ) ),
		'gewijzigd_op' => grovia_abo_beheer_moment( grovia_abo_beheer_tijd( $order->get_date_modified() ) ?? $gemaakt ),
		'ouder'        => grovia_abo_beheer_ouder( $order ),
		'regels'       => array_slice( $regels, 0, GROVIA_ABO_BEHEER_PORTIE ),
	);
}

/**
 * Opnames versturen, in porties. Geeft null als alles is aangekomen, anders een korte fout. Fouten per item
 * (alleen het id, geen namen) komen in de PHP-log.
 *
 * @param string $soort 'abonnementen' of 'orders' (route en sleutel in de body).
 */
function grovia_abo_beheer_verstuur( string $soort, array $opnames ): ?string {
	if ( ! grovia_abo_koppeling_aan() ) {
		return 'koppeling niet ingesteld in wp-config.php';
	}
	$fout = null;
	foreach ( grovia_abo_beheer_porties( $opnames ) as $portie ) {
		$antwoord = wp_remote_post(
			rtrim( GROVIA_BEHEER_URL, '/' ) . '/api/intern/wordpress/' . $soort,
			array(
				'timeout' => 30,
				'headers' => array( 'X-Grovia-Sleutel' => GROVIA_BEHEER_SLEUTEL, 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( $soort => $portie ) ),
			)
		);
		$code = is_wp_error( $antwoord ) ? 0 : (int) wp_remote_retrieve_response_code( $antwoord );
		if ( 200 !== $code ) {
			$fout = is_wp_error( $antwoord ) ? 'niet bereikbaar: ' . $antwoord->get_error_message() : "HTTP {$code}";
			continue;
		}
		$uitslag = json_decode( wp_remote_retrieve_body( $antwoord ), true );
		foreach ( (array) ( $uitslag['fouten'] ?? array() ) as $item ) {
			$fout = 'niet alles verwerkt';
			error_log( 'grovia-abonnementen: beheerapp weigerde ' . wp_json_encode( $item ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
	}
	if ( $fout ) {
		error_log( "grovia-abonnementen: versturen naar de beheerapp ({$soort}) mislukt: {$fout}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}
	return $fout;
}

/* ---------- Bij een wijziging: één losse taak, die meteen draait ---------- */

/** Een abonnement of losse order inplannen om te versturen. Dubbele planningen voegt WP-cron samen. */
function grovia_abo_beheer_plan( string $soort, int $id ): void {
	if ( $id > 0 && grovia_abo_koppeling_aan() && ! wp_next_scheduled( 'grovia_abo_beheer_stuur', array( $soort, $id ) ) ) {
		wp_schedule_single_event( time(), 'grovia_abo_beheer_stuur', array( $soort, $id ) );
	}
}

add_action(
	'grovia_abo_beheer_stuur',
	function ( $soort, $id ) {
		if ( 'abonnement' === $soort ) {
			$abonnement = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( (int) $id ) : null;
			$opname     = $abonnement ? grovia_abo_beheer_opname_abonnement( $abonnement ) : null;
			if ( $opname ) {
				grovia_abo_beheer_verstuur( 'abonnementen', array( $opname ) );
			}
			return;
		}
		$opname = grovia_abo_beheer_opname_order( wc_get_order( (int) $id ) );
		if ( $opname ) {
			grovia_abo_beheer_verstuur( 'orders', array( $opname ) );
		}
	},
	10,
	2
);

foreach ( array(
	'woocommerce_checkout_subscription_created',
	'woocommerce_subscription_status_updated',
	'woocommerce_subscription_renewal_payment_complete',
	'woocommerce_subscription_renewal_payment_failed',
	'woocommerce_subscription_date_updated',
) as $haak ) {
	add_action(
		$haak,
		function ( $abonnement ) {
			if ( is_object( $abonnement ) ) {
				grovia_abo_beheer_plan( 'abonnement', (int) $abonnement->get_id() );
			}
		}
	);
}

/* Een orderstatus verandert: bij een abonnementsorder het abonnement opnieuw, anders de losse order. */
add_action(
	'woocommerce_order_status_changed',
	function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return;
		}
		if ( grovia_abo_beheer_is_abonnementsorder( $order ) ) {
			foreach ( wcs_get_subscriptions_for_order( $order, array( 'order_type' => 'any' ) ) as $abonnement ) {
				grovia_abo_beheer_plan( 'abonnement', (int) $abonnement->get_id() );
			}
			return;
		}
		grovia_abo_beheer_plan( 'order', (int) $order_id );
	}
);

/* ---------- Elke nacht (en met de knop): alles ---------- */

/** Status van de laatste volledige run: [ 'gelukt', 'poging', 'fout', 'aantal' ]. */
function grovia_abo_beheer_status(): array {
	$status = get_option( 'grovia_abo_beheer' );
	return ( is_array( $status ) ? $status : array() ) + array( 'gelukt' => null, 'poging' => null, 'fout' => null, 'aantal' => 0 );
}

/** Alle abonnementen en de losse orders van de laatste 400 dagen versturen. Geeft null bij succes, anders de fout. */
function grovia_abo_beheer_alles(): ?string {
	if ( ! grovia_abo_koppeling_aan() ) {
		return 'koppeling niet ingesteld in wp-config.php';
	}
	$status           = grovia_abo_beheer_status();
	$status['poging'] = time();
	$fout             = null;
	$aantal           = 0;

	if ( function_exists( 'wcs_get_subscriptions' ) ) {
		for ( $pagina = 1; ; $pagina++ ) {
			$abonnementen = wcs_get_subscriptions(
				array(
					'subscription_status'    => 'any',
					'subscriptions_per_page' => GROVIA_ABO_BEHEER_PORTIE,
					'paged'                  => $pagina,
				)
			);
			if ( ! $abonnementen ) {
				break;
			}
			$opnames = array_values( array_filter( array_map( 'grovia_abo_beheer_opname_abonnement', array_values( $abonnementen ) ) ) );
			$aantal += count( $opnames );
			$fout    = grovia_abo_beheer_verstuur( 'abonnementen', $opnames ) ?? $fout;
		}
	}

	for ( $pagina = 1; ; $pagina++ ) {
		$ids = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => '>' . ( time() - GROVIA_ABO_BEHEER_DAGEN_TERUG * DAY_IN_SECONDS ),
				'limit'        => GROVIA_ABO_BEHEER_PORTIE,
				'paged'        => $pagina,
				'return'       => 'ids',
			)
		);
		if ( ! $ids ) {
			break;
		}
		$opnames = array_values( array_filter( array_map( fn( $id ) => grovia_abo_beheer_opname_order( wc_get_order( $id ) ), $ids ) ) );
		$aantal += count( $opnames );
		$fout    = ( $opnames ? grovia_abo_beheer_verstuur( 'orders', $opnames ) : null ) ?? $fout;
	}

	$status['fout']   = $fout;
	$status['aantal'] = $aantal;
	if ( null === $fout ) {
		$status['gelukt'] = $status['poging'];
	}
	update_option( 'grovia_abo_beheer', $status, false );
	return $fout;
}

add_action( 'grovia_abo_beheer_nacht', 'grovia_abo_beheer_alles' );
add_action(
	'init',
	function () {
		if ( grovia_abo_koppeling_aan() && ! wp_next_scheduled( 'grovia_abo_beheer_nacht' ) ) {
			// 03:00 Nederlandse tijd, ruim na de verlengingen van middernacht.
			$volgende = new DateTime( 'tomorrow 03:00', wp_timezone() );
			wp_schedule_event( $volgende->getTimestamp(), 'daily', 'grovia_abo_beheer_nacht' );
		}
	}
);

/* Knop "Alles naar de beheerapp" (alleen voor beheerders): de nachtelijke run nu. */
add_action(
	'admin_post_grovia_abo_beheer_vul',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang.' );
		}
		check_admin_referer( 'grovia_abo_beheer_vul' );
		set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$fout = grovia_abo_beheer_alles();
		wp_safe_redirect( add_query_arg( 'grovia_abo_beheer', $fout ? 'fout' : 'ok', wp_get_referer() ?: admin_url() ) );
		exit;
	}
);

/** Een regel over de laatste volledige run. */
function grovia_abo_beheer_tekst(): string {
	$status = grovia_abo_beheer_status();
	$tekst  = $status['gelukt']
		? sprintf( 'Laatst alles verstuurd: %s (%d abonnementen en orders).', wp_date( 'j F Y H:i', (int) $status['gelukt'] ), (int) $status['aantal'] )
		: 'Nog nooit alles verstuurd.';
	if ( $status['fout'] ) {
		$tekst .= ' Laatste poging: ' . $status['fout'] . ' (details in de PHP-log).';
	}
	return $tekst;
}

/* Stand en knop in WooCommerce → Instellingen → Abonnementen. */
add_filter(
	'woocommerce_subscription_settings',
	function ( $instellingen ) {
		if ( ! grovia_abo_koppeling_aan() ) {
			return $instellingen;
		}
		$knop           = sprintf(
			'<a class="button" href="%s">Alles naar de beheerapp</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=grovia_abo_beheer_vul' ), 'grovia_abo_beheer_vul' ) )
		);
		$instellingen[] = array(
			'name' => 'Grovia: abonnementen en orders naar de beheerapp',
			'type' => 'title',
			'desc' => esc_html( grovia_abo_beheer_tekst() ) . '<br><br>' . $knop,
			'id'   => 'grovia_abo_beheer_titel',
		);
		$instellingen[] = array( 'type' => 'sectionend', 'id' => 'grovia_abo_beheer_titel' );
		return $instellingen;
	},
	20
);

/* Melding in wp-admin: na de knop, en als de laatste volledige run ouder is dan twee dagen. */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! grovia_abo_koppeling_aan() ) {
			return;
		}
		$knop = sanitize_key( wp_unslash( $_GET['grovia_abo_beheer'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $knop ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				'ok' === $knop ? 'success' : 'error',
				esc_html( ( 'ok' === $knop ? 'Alles verstuurd naar de beheerapp. ' : 'Versturen naar de beheerapp mislukt. ' ) . grovia_abo_beheer_tekst() )
			);
			return;
		}
		$status = grovia_abo_beheer_status();
		if ( $status['poging'] && grovia_abo_sync_verouderd( $status['gelukt'], time(), GROVIA_ABO_SYNC_MELDING ) ) {
			printf( '<div class="notice notice-warning"><p>Grovia Abonnementen: %s</p></div>', esc_html( grovia_abo_beheer_tekst() ) );
		}
	}
);

register_deactivation_hook(
	dirname( __FILE__ ) . '/grovia-abonnementen.php',
	function () {
		wp_clear_scheduled_hook( 'grovia_abo_beheer_nacht' );
	}
);
