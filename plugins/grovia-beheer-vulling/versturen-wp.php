<?php
/**
 * De twee ajax-stappen van de pagina (GRO-148): de nummers ophalen, en een portie controleren of versturen.
 * De sleutel komt per verzoek van de pagina en wordt nergens bewaard.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_VUL_URL   = 'https://intern.grovia.nl';
const GROVIA_VUL_NONCE = 'grovia_vul';

/** Eén verzoek naar de beheerapp: [ HTTP-code (0 = niet bereikbaar), body of foutmelding ]. */
function grovia_vul_post( string $soort, array $opnames, string $sleutel ): array {
	$antwoord = wp_remote_post(
		GROVIA_VUL_URL . '/api/intern/wordpress/' . $soort,
		array(
			'timeout'     => 60, // de eerste keer kan de beheerapp nog moeten opstarten
			'redirection' => 0,
			'headers'     => array( 'X-Grovia-Sleutel' => $sleutel, 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode( array( $soort => $opnames ) ),
		)
	);
	return is_wp_error( $antwoord )
		? array( 0, $antwoord->get_error_message() )
		: array( (int) wp_remote_retrieve_response_code( $antwoord ), (string) wp_remote_retrieve_body( $antwoord ) );
}

/**
 * Een portie versturen. Keurt de beheerapp de portie af (422), dan elke opname apart, zodat één afwijkende bestelling
 * de rest niet tegenhoudt.
 *
 * @param array<int,array> $opnames Nummer => opname.
 * @return array{nieuw:int,bijgewerkt:int,overgeslagen:int,fouten:array,stop:?string}
 */
function grovia_vul_verstuur( string $soort, array $opnames, string $sleutel, ?callable $post = null ): array {
	$post = $post ?? 'grovia_vul_post';
	$uit  = array( 'nieuw' => 0, 'bijgewerkt' => 0, 'overgeslagen' => 0, 'fouten' => array(), 'stop' => null );
	if ( ! $opnames ) {
		return $uit;
	}
	list( $code, $body ) = $post( $soort, array_values( $opnames ), $sleutel );
	if ( 200 === $code ) {
		$antwoord = json_decode( $body, true );
		if ( ! is_array( $antwoord ) || ! isset( $antwoord['nieuw'], $antwoord['fouten'] ) ) {
			$uit['stop'] = 'onverwacht antwoord van de beheerapp';
			return $uit;
		}
		foreach ( array( 'nieuw', 'bijgewerkt', 'overgeslagen' ) as $sleutelnaam ) {
			$uit[ $sleutelnaam ] = (int) ( $antwoord[ $sleutelnaam ] ?? 0 );
		}
		foreach ( (array) $antwoord['fouten'] as $fout ) {
			$uit['fouten'][] = array(
				'nummer' => (int) ( $fout['woo_order_id'] ?? $fout['woo_abonnement_id'] ?? 0 ),
				'reden'  => (string) ( $fout['fout'] ?? '' ),
			);
		}
		return $uit;
	}
	if ( 422 !== $code ) {
		$uit['stop'] = 0 === $code ? 'niet bereikbaar: ' . $body : grovia_vul_reden( $code, $body );
		return $uit;
	}
	if ( 1 === count( $opnames ) ) {
		$uit['fouten'][] = array( 'nummer' => (int) array_key_first( $opnames ), 'reden' => grovia_vul_reden( $code, $body ) );
		return $uit;
	}
	foreach ( $opnames as $nummer => $opname ) {
		$deel = grovia_vul_verstuur( $soort, array( $nummer => $opname ), $sleutel, $post );
		foreach ( array( 'nieuw', 'bijgewerkt', 'overgeslagen' ) as $sleutelnaam ) {
			$uit[ $sleutelnaam ] += $deel[ $sleutelnaam ];
		}
		$uit['fouten'] = array_merge( $uit['fouten'], $deel['fouten'] );
		if ( $deel['stop'] ) {
			$uit['stop'] = $deel['stop'];
			break;
		}
	}
	return $uit;
}

/** Alleen beheerders, met een geldige nonce. */
function grovia_vul_controleer_toegang(): void {
	check_ajax_referer( GROVIA_VUL_NONCE );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Geen toegang.', 403 );
	}
	if ( ! function_exists( 'wc_get_orders' ) ) {
		wp_send_json_error( 'WooCommerce staat uit.', 400 );
	}
}

/* Stap 1: welke nummers zijn er, en wanneer is er voor het laatst een bestelling gewijzigd? */
add_action(
	'wp_ajax_grovia_vul_nummers',
	function () {
		grovia_vul_controleer_toegang();
		$orders = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
				'date_created' => '>' . ( time() - GROVIA_VUL_DAGEN_TERUG * DAY_IN_SECONDS ),
				'limit'        => -1,
				'orderby'      => 'ID',
				'order'        => 'ASC',
				'return'       => 'ids',
			)
		);
		$abonnementen = array();
		if ( function_exists( 'wcs_get_subscription_statuses' ) ) {
			// Niet via wcs_get_subscriptions met 'paged': die negeert de pagina en geeft steeds dezelfde abonnementen.
			$abonnementen = wc_get_orders(
				array(
					'type'    => 'shop_subscription',
					'status'  => array_keys( wcs_get_subscription_statuses() ),
					'limit'   => -1,
					'orderby' => 'ID',
					'order'   => 'ASC',
					'return'  => 'ids',
				)
			);
		}
		$laatste   = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 1, 'orderby' => 'modified', 'order' => 'DESC' ) );
		$gewijzigd = $laatste ? $laatste[0]->get_date_modified() : null;
		wp_send_json_success(
			array(
				'orders'       => array_map( 'intval', $orders ),
				'abonnementen' => array_map( 'intval', $abonnementen ),
				'gewijzigd'    => $gewijzigd ? wp_date( 'j F Y H:i:s', $gewijzigd->getTimestamp() ) . ' (#' . $laatste[0]->get_id() . ')' : 'geen',
			)
		);
	}
);

/* Stap 2: een portie lezen en tellen, en alleen bij modus "versturen" ook versturen. */
add_action(
	'wp_ajax_grovia_vul_portie',
	function () {
		grovia_vul_controleer_toegang();
		// phpcs:disable WordPress.Security.NonceVerification -- gecontroleerd in grovia_vul_controleer_toegang().
		$soort     = 'abonnementen' === ( $_POST['soort'] ?? '' ) ? 'abonnementen' : 'orders';
		$versturen = 'versturen' === ( $_POST['modus'] ?? '' );
		$nummers   = array_slice( array_filter( array_map( 'intval', explode( ',', (string) ( $_POST['nummers'] ?? '' ) ) ) ), 0, GROVIA_VUL_PORTIE );
		$sleutel   = trim( (string) wp_unslash( $_POST['sleutel'] ?? '' ) );
		// phpcs:enable
		if ( $versturen ) {
			$fout = grovia_vul_sleutel_fout(
				(string) wp_parse_url( home_url(), PHP_URL_HOST ),
				$sleutel,
				defined( 'GROVIA_BEHEER_SLEUTEL' ) ? (string) GROVIA_BEHEER_SLEUTEL : null
			);
			if ( $fout ) {
				wp_send_json_error( $fout, 400 );
			}
		}
		set_time_limit( 300 );

		$telling = grovia_vul_lege_telling();
		$opnames = array();
		$btw     = 0;
		foreach ( $nummers as $nummer ) {
			if ( 'abonnementen' === $soort ) {
				$abonnement = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( $nummer ) : null;
				$opname     = $abonnement ? grovia_vul_opname_abonnement( $abonnement ) : null;
			} else {
				$order  = wc_get_order( $nummer );
				$opname = grovia_vul_opname_order( $order );
				// De opname neemt het regelbedrag zonder btw; de beheerapp leest het als inclusief. Is dit 0, dan klopt dat.
				$btw   += $opname ? grovia_vul_cent( $order->get_total_tax() ) : 0;
			}
			$telling = grovia_vul_tel( $telling, $soort, $opname );
			if ( $opname ) {
				$opnames[ $nummer ] = $opname;
			}
		}
		$telling['per_maand'] = (object) $telling['per_maand'];
		wp_send_json_success(
			array(
				'telling'   => $telling,
				'btw_cent'  => $btw,
				'resultaat' => $versturen ? grovia_vul_verstuur( $soort, $opnames, $sleutel ) : null,
			)
		);
	}
);
