<?php
/**
 * Plugin Name: Grovia Export
 * Description: Deelnemers per product exporteren naar Excel (xlsx) of CSV (GRO-145): cyclus, abonnement of los evenement, filterbaar op academie, status en periode, met vaste kolommen (ouder, kind, contact, adres, vereniging, team, geboortedatum, speler/keeper, klantnotitie) en extra kolommen naar keuze. Alleen voor beheerders.
 * Version: 1.0.0
 * Author: Grovia
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_EXPORT_VERSIE = '1.0.0';

require_once __DIR__ . '/kolommen.php';
require_once __DIR__ . '/schrijvers.php';
require_once __DIR__ . '/verzamelen-wp.php';
require_once __DIR__ . '/pagina-wp.php';

// Werkt met HPOS: orders gaan via wc_get_order, regels via woocommerce_order_items.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
