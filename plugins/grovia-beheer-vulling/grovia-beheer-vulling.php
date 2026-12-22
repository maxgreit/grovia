<?php
/**
 * Plugin Name: Grovia Beheer Vulling (tijdelijk)
 * Description: Stuurt de bestaande bestellingen en abonnementen met een knop naar de beheerapp (GRO-148). Leest alleen: geen cron, geen haken op de checkout of bestellingen. Na gebruik deactiveren en verwijderen.
 * Version: 1.0.0
 * Author: Grovia
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Alles hieronder is alleen nodig in wp-admin (ook admin-ajax.php); bezoekers van de site laden niets.
if ( is_admin() ) {
	require_once __DIR__ . '/opname.php';
	require_once __DIR__ . '/verzamelen-wp.php';
	require_once __DIR__ . '/versturen-wp.php';
	require_once __DIR__ . '/pagina-wp.php';
}

// Werkt met HPOS: bestellingen gaan via wc_get_order(s).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
