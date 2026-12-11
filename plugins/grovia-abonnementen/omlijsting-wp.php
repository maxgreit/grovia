<?php
/**
 * Omlijsting van Mijn account in WordPress (GRO-142): titelbalk, menu met de kinderen en de stijl van de mock-up
 * (docs/mockups-abonnementen/account.html) over alle pagina's van Mijn account, ook die van WooCommerce zelf.
 * Geen sjablonen van WooCommerce overschreven: het menu loopt via de hook woocommerce_account_navigation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wat de omlijsting van deze pagina nodig heeft: de kinderen, het kind op de kindpagina en de academie van de kleuren
 * (die van het eerste kind op alfabet met een abonnement, op elke pagina dezelfde).
 *
 * @return array{kinderen:array,kind:?array,academie:string}
 */
function grovia_abo_omlijsting(): array {
	static $uit = null;
	if ( null !== $uit ) {
		return $uit;
	}
	$user_id  = get_current_user_id();
	$kinderen = grovia_abo_kinderen( $user_id );
	$kind     = null;
	if ( is_wc_endpoint_url( 'kinderen' ) && '' !== grovia_abo_invoer( 'kind' ) ) {
		$kind = grovia_abo_kind_zoek( $kinderen, grovia_abo_invoer( 'kind' ) ); // alleen eigen kinderen
	}
	$academies = array();
	foreach ( $kinderen as $k ) {
		$abonnement = grovia_abo_kind_abonnement( $user_id, $k['id'] );
		$info       = $abonnement ? grovia_abo_abonnement_info( $abonnement ) : null;
		// Naam plus id als sleutel: twee kinderen met dezelfde naam blijven allebei staan.
		$academies[ $k['naam'] . "\0" . $k['id'] ] = $info ? $info['academie'] : '';
	}
	$uit = array(
		'kinderen' => $kinderen,
		'kind'     => $kind,
		'academie' => grovia_abo_account_academie( $academies ),
	);
	return $uit;
}

function grovia_abo_is_mijnaccount(): bool {
	return function_exists( 'is_account_page' ) && is_account_page();
}

/* Body-klassen: grovia-mijnaccount op alle pagina's van Mijn account, grovia-aca als er clubkleuren zijn. */
add_filter(
	'body_class',
	function ( $klassen ) {
		if ( ! grovia_abo_is_mijnaccount() ) {
			return $klassen;
		}
		$klassen[] = 'grovia-mijnaccount';
		if ( is_user_logged_in() && '' !== grovia_abo_omlijsting()['academie'] ) {
			$klassen[] = 'grovia-aca';
		}
		return $klassen;
	}
);

/* Stijl van Mijn account, met de clubkleuren als CSS-variabelen op body. */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! grovia_abo_is_mijnaccount() ) {
			return;
		}
		wp_enqueue_style( 'grovia-mijnaccount', plugins_url( 'assets/mijnaccount.css', __FILE__ ), array( 'grovia-abonnementen' ), (string) filemtime( __DIR__ . '/assets/mijnaccount.css' ) );
		$academie = is_user_logged_in() ? grovia_abo_omlijsting()['academie'] : '';
		if ( '' !== $academie ) {
			$stijl = grovia_abo_academie_stijl( $academie );
			$vars  = grovia_abo_academie_css_vars( $academie );
			if ( '' !== $stijl['hero'] ) {
				$vars .= ';--hero:url("' . esc_url_raw( $stijl['hero'] ) . '")';
			}
			wp_add_inline_style( 'grovia-mijnaccount', 'body.grovia-aca{' . $vars . '}' );
		}
	},
	20
);

/** Titelbalk boven Mijn account, zoals in de mock-up: kruimel, titel en een regel tekst. Met clubkleuren het clublogo. */
function grovia_abo_band( string $titel, string $tekst, array $kruimel ): void {
	$academie = is_user_logged_in() ? grovia_abo_omlijsting()['academie'] : '';
	$logo     = '' !== $academie ? grovia_abo_academie_stijl( $academie )['logo'] : '';
	echo '<header class="grovia-band"><div class="in">';
	if ( '' !== $logo ) {
		printf( '<img class="grovia-band-logo" src="%s" alt="%s">', esc_url( $logo ), esc_attr( grovia_abo_academie_stijl( $academie )['naam'] ) );
	}
	echo '<div class="kruimel"><a href="' . esc_url( home_url( '/' ) ) . '">Home</a>';
	foreach ( $kruimel as $stap ) {
		echo ' / ' . ( '' !== $stap[1] ? '<a href="' . esc_url( $stap[1] ) . '">' . esc_html( $stap[0] ) . '</a>' : '<span>' . esc_html( $stap[0] ) . '</span>' );
	}
	echo '</div>';
	echo '<h1>' . esc_html( $titel ) . '</h1>';
	if ( '' !== $tekst ) {
		echo '<p>' . esc_html( $tekst ) . '</p>';
	}
	echo '</div></header>';
}

/** Menu van Mijn account met de kinderen eronder; vervangt navigation.php van WooCommerce via dezelfde hook. */
function grovia_abo_navigatie(): void {
	$o        = grovia_abo_omlijsting();
	$items    = wc_get_account_menu_items();
	$endpoint = (string) WC()->query->get_current_endpoint();
	$actief   = grovia_abo_menu_ouder( $endpoint );
	$kind     = $o['kind'];

	// Titelbalk.
	$kruimel = array( array( 'Mijn account', 'dashboard' === $actief ? '' : wc_get_page_permalink( 'myaccount' ) ) );
	if ( 'dashboard' !== $actief && isset( $items[ $actief ] ) ) {
		$kruimel[] = array( $items[ $actief ], $kind || $endpoint !== $actief ? wc_get_account_endpoint_url( $actief ) : '' );
	}
	if ( $kind ) {
		$kruimel[] = array( $kind['naam'], '' );
	}
	$voornaam = wp_get_current_user()->first_name;
	grovia_abo_band(
		'Mijn account',
		( $voornaam ? "Hallo {$voornaam}. " : '' ) . 'Hier zie je de abonnementen van je kinderen en wat je wanneer betaalt.',
		$kruimel
	);

	do_action( 'woocommerce_before_account_navigation' );
	echo '<nav class="woocommerce-MyAccount-navigation grovia-menu" aria-label="Mijn account">';
	foreach ( grovia_abo_menu_regels( $items, $o['kinderen'], $actief, $kind['id'] ?? '' ) as $r ) {
		if ( $r['scheiding'] ) {
			echo '<div class="sep" aria-hidden="true"></div>';
		}
		$url = '' === $r['kind'] ? wc_get_account_endpoint_url( $r['sleutel'] ) : grovia_abo_kindpagina_url( $r['kind'] );
		printf(
			'<a class="%s" href="%s"%s>%s</a>',
			esc_attr( trim( ( '' === $r['kind'] ? 'woocommerce-MyAccount-navigation-link--' . $r['sleutel'] : 'kindlink' ) . ( $r['aan'] ? ' aan is-active' : '' ) ) ),
			esc_url( $url ),
			$r['aan'] ? ' aria-current="page"' : '',
			esc_html( $r['label'] )
		);
	}
	echo '</nav>';
	do_action( 'woocommerce_after_account_navigation' );
}

add_action(
	'wp',
	function () {
		if ( ! grovia_abo_is_mijnaccount() ) {
			return;
		}
		remove_action( 'woocommerce_account_navigation', 'woocommerce_account_navigation' );
		add_action( 'woocommerce_account_navigation', 'grovia_abo_navigatie' );
	}
);

/* Inloggen en wachtwoord vergeten: dezelfde titelbalk, zodat de kop van de site leesbaar blijft. */
add_action( 'woocommerce_before_customer_login_form', fn() => grovia_abo_band( 'Inloggen', 'Log in om de abonnementen van je kinderen te bekijken.', array( array( 'Mijn account', '' ) ) ) );
add_action( 'woocommerce_before_lost_password_form', fn() => grovia_abo_band( 'Wachtwoord vergeten', 'Vul je e-mailadres in, dan sturen we je een link om een nieuw wachtwoord te kiezen.', array( array( 'Mijn account', wc_get_page_permalink( 'myaccount' ) ) ) ) );
add_action( 'woocommerce_before_reset_password_form', fn() => grovia_abo_band( 'Nieuw wachtwoord', 'Kies een nieuw wachtwoord voor je account.', array( array( 'Mijn account', wc_get_page_permalink( 'myaccount' ) ) ) ) );
