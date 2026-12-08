<?php
/**
 * Koppeling met de beheerapp (GRO-132): lessen en tarieven ophalen en als kopie in WordPress bewaren.
 *
 * In wp-config.php:
 *   define( 'GROVIA_BEHEER_URL', 'https://intern.grovia.nl' );
 *   define( 'GROVIA_BEHEER_SLEUTEL', '…' ); // eigen WordPress-sleutel, staat ook in Azure (GROVIA_WORDPRESS_SLEUTEL)
 *
 * De incasso rekent met de kopie (opties grovia_abo_lessen, grovia_abo_tarieven, grovia_abo_jaartarieven). Mislukt
 * het ophalen, dan blijft de laatste goede kopie staan.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_SYNC_VOOR_VERLENGING = 6 * HOUR_IN_SECONDS; // vlak voor een verlenging opnieuw als ouder dan dit
const GROVIA_ABO_SYNC_MELDING         = 2 * DAY_IN_SECONDS;  // melding in wp-admin als de kopie ouder is dan dit

/** Is de koppeling ingesteld in wp-config.php? */
function grovia_abo_koppeling_aan(): bool {
	return defined( 'GROVIA_BEHEER_URL' ) && defined( 'GROVIA_BEHEER_SLEUTEL' ) && GROVIA_BEHEER_URL && GROVIA_BEHEER_SLEUTEL;
}

/** Status van de laatste synchronisatie: [ 'gelukt' => timestamp|null, 'poging' => timestamp|null, 'fout' => ?string ]. */
function grovia_abo_sync_status(): array {
	$status = get_option( 'grovia_abo_sync' );
	return ( is_array( $status ) ? $status : array() ) + array( 'gelukt' => null, 'poging' => null, 'fout' => null );
}

/** Ophalen, controleren en opslaan. Geeft null bij succes, anders de fout. */
function grovia_abo_synchroniseer(): ?string {
	if ( ! grovia_abo_koppeling_aan() ) {
		return 'koppeling niet ingesteld in wp-config.php';
	}
	$status           = grovia_abo_sync_status();
	$status['poging'] = time();

	$antwoord = wp_remote_get(
		rtrim( GROVIA_BEHEER_URL, '/' ) . '/api/intern/wordpress',
		array(
			'timeout' => 20,
			'headers' => array( 'X-Grovia-Sleutel' => GROVIA_BEHEER_SLEUTEL, 'Accept' => 'application/json' ),
		)
	);
	$code  = is_wp_error( $antwoord ) ? 0 : (int) wp_remote_retrieve_response_code( $antwoord );
	$kopie = 200 === $code ? grovia_abo_sync_controleer( json_decode( wp_remote_retrieve_body( $antwoord ), true ) ) : null;

	if ( null === $kopie ) {
		$status['fout'] = is_wp_error( $antwoord )
			? 'niet bereikbaar: ' . $antwoord->get_error_message()
			: ( 200 === $code ? 'antwoord afgekeurd (leeg of onvolledig)' : "HTTP {$code}" );
		update_option( 'grovia_abo_sync', $status, false );
		error_log( 'grovia-abonnementen: synchroniseren mislukt: ' . $status['fout'] ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		return $status['fout'];
	}

	update_option( 'grovia_abo_lessen', $kopie['lessen'], false );
	update_option( 'grovia_abo_tarieven', $kopie['tarieven'], false );
	update_option( 'grovia_abo_jaartarieven', $kopie['jaartarieven'], false );
	update_option( 'grovia_abo_uitgevallen', $kopie['uitgevallen'], false );
	update_option( 'grovia_abo_pauzes', $kopie['pauzes'], false );
	$status['gelukt'] = $status['poging'];
	$status['fout']   = null;
	update_option( 'grovia_abo_sync', $status, false );
	return null;
}

/* Elk uur synchroniseren (WP-cron). */
add_action( 'grovia_abo_sync', 'grovia_abo_synchroniseer' );
add_action(
	'init',
	function () {
		if ( grovia_abo_koppeling_aan() && ! wp_next_scheduled( 'grovia_abo_sync' ) ) {
			wp_schedule_event( time() + 60, 'hourly', 'grovia_abo_sync' );
		}
	}
);

/* Vlak voor een verlenging: een verse kopie als de laatste ouder is dan 6 uur. Mislukt het, dan de oude kopie. */
add_action(
	'woocommerce_scheduled_subscription_payment',
	function () {
		$status = grovia_abo_sync_status();
		// Niet bij elke verlenging opnieuw proberen als de beheerapp net onbereikbaar bleek (dan elke keer 20 s wachten).
		if ( grovia_abo_koppeling_aan()
			&& grovia_abo_sync_verouderd( $status['gelukt'], time(), GROVIA_ABO_SYNC_VOOR_VERLENGING )
			&& grovia_abo_sync_verouderd( $status['poging'], time(), 15 * MINUTE_IN_SECONDS ) ) {
			grovia_abo_synchroniseer();
		}
	},
	0
);

/* Knop "Nu synchroniseren" (alleen voor beheerders). */
add_action(
	'admin_post_grovia_abo_sync',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Geen toegang.' );
		}
		check_admin_referer( 'grovia_abo_sync' );
		$fout = grovia_abo_synchroniseer();
		wp_safe_redirect( add_query_arg( 'grovia_abo_sync', $fout ? 'fout' : 'ok', wp_get_referer() ?: admin_url() ) );
		exit;
	}
);

/** Een regel over de stand van de koppeling, voor de instellingen en de melding. */
function grovia_abo_sync_tekst(): string {
	if ( ! grovia_abo_koppeling_aan() ) {
		return 'Niet ingesteld: de plugin rekent met de vaste startwaarden. Zet GROVIA_BEHEER_URL en GROVIA_BEHEER_SLEUTEL in wp-config.php.';
	}
	$status = grovia_abo_sync_status();
	$tekst  = $status['gelukt']
		? 'Laatst gesynchroniseerd: ' . wp_date( 'j F Y H:i', (int) $status['gelukt'] ) . '.'
		: 'Nog nooit gesynchroniseerd.';
	if ( $status['fout'] ) {
		$tekst .= ' Laatste poging mislukt (' . $status['fout'] . ').';
	}
	$ontbreekt = array_merge(
		grovia_abo_ontbreekt( (array) get_option( 'grovia_abo_lessen', array() ), array_keys( GROVIA_ABO_TRAININGSDAGEN ) ),
		grovia_abo_ontbreekt( (array) get_option( 'grovia_abo_tarieven', array() ), array_keys( GROVIA_ABO_TARIEVEN ) )
	);
	if ( $status['gelukt'] && $ontbreekt ) {
		$tekst .= ' Startwaarde gebruikt voor: ' . implode( ', ', array_unique( $ontbreekt ) ) . ' (geen lessen of tarief in de beheerapp).';
	}
	$bijna_op = grovia_abo_lessen_tot_kort( (array) get_option( 'grovia_abo_lessen', array() ), wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS ) );
	if ( $status['gelukt'] && $bijna_op ) {
		$tekst .= ' Lessen lopen binnen 60 dagen af voor: ' . implode( ', ', $bijna_op ) . ' (volgend seizoen in de beheerapp zetten: startdata).';
	}
	return $tekst;
}

/* Stand en knop in WooCommerce → Instellingen → Abonnementen. */
add_filter(
	'woocommerce_subscription_settings',
	function ( $instellingen ) {
		$knop = sprintf(
			'<a class="button" href="%s">Nu synchroniseren</a>',
			esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=grovia_abo_sync' ), 'grovia_abo_sync' ) )
		);
		$instellingen[] = array(
			'name' => 'Grovia: lessen en tarieven uit de beheerapp',
			'type' => 'title',
			'desc' => esc_html( grovia_abo_sync_tekst() ) . '<br><br>' . ( grovia_abo_koppeling_aan() ? $knop : '' ),
			'id'   => 'grovia_abo_sync_titel',
		);
		$instellingen[] = array( 'type' => 'sectionend', 'id' => 'grovia_abo_sync_titel' );
		return $instellingen;
	}
);

/* Melding in wp-admin: na de knop, en als de kopie te oud is. */
add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$knop = sanitize_key( wp_unslash( $_GET['grovia_abo_sync'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( $knop ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				'ok' === $knop ? 'success' : 'error',
				esc_html( ( 'ok' === $knop ? 'Lessen en tarieven bijgewerkt. ' : 'Synchroniseren mislukt. ' ) . grovia_abo_sync_tekst() )
			);
			return;
		}
		$bijna_op = grovia_abo_lessen_tot_kort( (array) get_option( 'grovia_abo_lessen', array() ), wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS ) );
		if ( grovia_abo_koppeling_aan() && ( $bijna_op || grovia_abo_sync_verouderd( grovia_abo_sync_status()['gelukt'], time(), GROVIA_ABO_SYNC_MELDING ) ) ) {
			printf( '<div class="notice notice-warning"><p>Grovia Abonnementen: %s</p></div>', esc_html( grovia_abo_sync_tekst() ) );
		}
	}
);

/* Bij het uitzetten van de plugin de cron opruimen. */
register_deactivation_hook(
	dirname( __FILE__ ) . '/grovia-abonnementen.php',
	function () {
		wp_clear_scheduled_hook( 'grovia_abo_sync' );
	}
);
