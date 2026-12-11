<?php
/**
 * Account met eigen wachtwoord bij het afsluiten van een abonnement (GRO-143).
 *
 * Subscriptions maakt bij een abonnement al verplicht een account aan, maar met een gegenereerd wachtwoord. Deze
 * plugin zet bij een abonnement in de winkelwagen (en alleen dan, en alleen uitgelogd) een verplicht wachtwoordveld
 * in het accountdeel van de checkout, met een duidelijk blok "Je account" erboven. De instelling "generate password"
 * van WooCommerce blijft ongemoeid: gastafrekenen van andere producten en het registreren via Mijn account
 * veranderen niet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_WACHTWOORD_MIN = 8;

/** Foutmelding voor een gekozen wachtwoord, of null als het goed is. */
function grovia_abo_wachtwoord_fout( string $wachtwoord ): ?string {
	if ( '' === $wachtwoord ) {
		return 'Kies een wachtwoord voor je account.';
	}
	if ( mb_strlen( $wachtwoord ) < GROVIA_ABO_WACHTWOORD_MIN ) {
		return 'Kies een wachtwoord van minstens ' . GROVIA_ABO_WACHTWOORD_MIN . ' tekens.';
	}
	return null;
}

/** Of de checkout een account met wachtwoord moet vragen: uitgelogd en een abonnement in de winkelwagen. */
function grovia_abo_vraagt_wachtwoord(): bool {
	return ! is_user_logged_in() && in_array( true, grovia_abo_winkelwagen(), true );
}

/* Het wachtwoordveld in het accountdeel van de checkout. WC_Checkout geeft het door aan wc_create_new_customer. */
add_filter(
	'woocommerce_checkout_fields',
	function ( $velden ) {
		if ( ! grovia_abo_vraagt_wachtwoord() ) {
			return $velden;
		}
		$velden['account']['account_password'] = array(
			'type'              => 'password',
			'label'             => 'Kies een wachtwoord',
			'required'          => true,
			'autocomplete'      => 'new-password',
			'class'             => array( 'form-row-wide' ),
			'description'       => 'Minstens ' . GROVIA_ABO_WACHTWOORD_MIN . ' tekens. Je logt in met het e-mailadres hierboven.',
			'custom_attributes' => array( 'minlength' => (string) GROVIA_ABO_WACHTWOORD_MIN ),
			'priority'          => 10,
		);
		return $velden;
	},
	20
);

/* Het blok "Je account" boven het wachtwoordveld. */
add_action(
	'woocommerce_before_checkout_registration_form',
	function () {
		if ( ! grovia_abo_vraagt_wachtwoord() ) {
			return;
		}
		if ( 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) {
			// Opent het inlogformulier bovenaan de checkout (checkout.js van WooCommerce) en scrolt ernaartoe.
			$inloggen = '<a href="#" class="showlogin" onclick="window.scrollTo({top:0,behavior:\'smooth\'})">Log in</a>';
		} else {
			$inloggen = '<a href="' . esc_url( wp_login_url( wc_get_checkout_url() ) ) . '">Log in</a>';
		}
		echo '<div class="grovia-abo-account">';
		echo '<h3>Je account</h3>';
		echo '<p>Met een abonnement krijg je een account bij Grovia. Daarin zie je de trainingen en betalingen per kind, vraag je een pauze aan, zeg je op en betaal je een mislukte incasso. Kies hieronder je wachtwoord; je logt in met je e-mailadres.</p>';
		echo '<p class="grovia-abo-account-inloggen">Al een account? ' . $inloggen . ' (je winkelwagen blijft bewaard).</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}
);

/* Wachtwoord controleren, ook als de browser het minlength-attribuut overslaat. */
add_action(
	'woocommerce_after_checkout_validation',
	function ( $data, $fouten ) {
		if ( ! grovia_abo_vraagt_wachtwoord() ) {
			return;
		}
		$wachtwoord = (string) ( $data['account_password'] ?? '' );
		$fout       = grovia_abo_wachtwoord_fout( $wachtwoord );
		if ( '' !== $wachtwoord && null !== $fout ) { // Leeg meldt WooCommerce zelf al (verplicht veld).
			$fouten->add( 'validation', $fout );
		}
	},
	10,
	2
);

/* Opmaak van het blok, alleen op de checkout. */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! grovia_abo_vraagt_wachtwoord() ) {
			return;
		}
		wp_register_style( 'grovia-abo-checkout', false, array(), '0.15.0' );
		wp_enqueue_style( 'grovia-abo-checkout' );
		wp_add_inline_style(
			'grovia-abo-checkout',
			// Kleuren zoals de checkout van Elementor (labels rgba(255,255,255,.85), knop #ff5c00).
			'.grovia-abo-account{margin:30px 0 12px;padding:18px 20px;border:2px solid #ff5c00;border-radius:12px}'
			. '.grovia-abo-account h3{margin:0 0 8px}'
			. '.grovia-abo-account p{margin:0 0 8px;color:rgba(255,255,255,.85)}'
			. '.grovia-abo-account p:last-child{margin-bottom:0}'
			. '.grovia-abo-account a{text-decoration:underline;font-weight:600}'
			. '.woocommerce-account-fields .create-account{display:block!important}'
		);
	}
);
