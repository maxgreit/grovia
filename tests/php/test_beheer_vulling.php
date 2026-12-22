<?php
/**
 * Tests voor de tijdelijke vulling van de beheerapp (GRO-148): gelijk aan de opname van grovia-abonnementen, tellen,
 * de sleutelcontrole en het versturen per portie. WooCommerce is hier nagebootst; alle namen zijn verzonnen.
 *
 *   php tests/php/test_beheer_vulling.php
 *   php tests/php/test_beheer_vulling.php --json   # alleen de opgebouwde orders, om tegen de beheerapp te houden
 */

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

function add_action() {}
function add_filter() {}
function register_deactivation_hook() {}
function is_wp_error( $w ) { return false; }
function get_user_meta( $id, $sleutel, $een ) { return 7 === $id ? array( array( 'id' => 'kind-1', 'naam' => 'Sam Voorbeeld', 'geboortedatum' => '2016-05-04', 'vereniging' => 'SV Test', 'team' => 'JO11-1' ) ) : ''; }
function wp_get_post_terms( $id, $tax, $args ) { return array( 'kolping-academie', 'voetbaltraining' ); }
function wc_get_product( $id ) { return new Nep( array( 'slug' => 'voetbaltraining-kolping', 'id' => $id, 'parent_id' => 0 ) ); }

/** Nagebootst WooCommerce-object: get_x() geeft $velden['x']; elke schrijfactie is een fout. */
class Nep {
	public function __construct( private array $velden ) {}
	public function __call( $naam, $args ) {
		if ( 'get_meta' === $naam ) {
			return $this->velden['meta'][ $args[0] ] ?? '';
		}
		if ( 0 !== strpos( $naam, 'get_' ) ) {
			throw new Exception( "onverwachte aanroep {$naam}: de vulling mag alleen lezen" );
		}
		return $this->velden[ substr( $naam, 4 ) ] ?? null;
	}
}

$map = __DIR__ . '/../../plugins/';
require $map . 'grovia-abonnementen/beheer-opname.php';
require $map . 'grovia-abonnementen/profielen.php';
require $map . 'grovia-abonnementen/rooster.php';
const GROVIA_ABO_KINDEREN_META = 'grovia_kinderen';
function grovia_abo_kinderen( int $id ): array { $k = get_user_meta( $id, GROVIA_ABO_KINDEREN_META, true ); return is_array( $k ) ? $k : array(); }
require $map . 'grovia-abonnementen/beheer-sync-wp.php';
require $map . 'grovia-beheer-vulling/opname.php';
require $map . 'grovia-beheer-vulling/verzamelen-wp.php';
require $map . 'grovia-beheer-vulling/versturen-wp.php';

$fouten = 0;
function gelijk( $verwacht, $uitkomst, string $omschrijving ): void {
	global $fouten;
	if ( $verwacht === $uitkomst ) {
		echo "ok   {$omschrijving}\n";
		return;
	}
	$fouten++;
	echo "FOUT {$omschrijving}: verwacht " . var_export( $verwacht, true ) . ', kreeg ' . var_export( $uitkomst, true ) . "\n";
}

function nep_order( int $id, int $klant, array $order_meta, array $regel_meta, string $status = 'completed' ): Nep {
	return new Nep( array(
		'id' => $id, 'type' => 'shop_order', 'status' => $status, 'customer_id' => $klant,
		'billing_first_name' => 'Robin', 'billing_last_name' => 'Voorbeeld', 'billing_email' => "ouder{$id}@voorbeeld.nl", 'billing_phone' => '0600000000',
		'date_created' => new DateTime( '2026-09-01T10:00:00Z' ), 'date_paid' => 'completed' === $status ? new DateTime( '2026-09-01T10:05:00Z' ) : null, 'date_modified' => new DateTime( '2026-09-02T10:00:00Z' ),
		'meta' => $order_meta,
		'items' => array( $id * 10 => new Nep( array( 'product' => new Nep( array( 'id' => 5, 'parent_id' => 4, 'slug' => 'variatie' ) ), 'name' => 'Voetbaltraining', 'total' => '160.00', 'meta' => $regel_meta ) ) ),
	) );
}

$orders = array(
	101 => nep_order( 101, 0, array( 'Naam kind' => 'Kim Voorbeeld', 'Geboortedatum kind' => '04-05-2016' ), array( 'pa_inschrijving' => 'cyclus-1', 'Vereniging' => 'SV Test', 'Team' => 'JO11-2' ) ),
	102 => nep_order( 102, 7, array(), array( '_grovia_kind_id' => 'kind-1', 'pa_inschrijving' => 'cyclus-2' ) ),
	103 => nep_order( 103, 0, array(), array(), 'cancelled' ),
);
$opnames = array_map( 'grovia_vul_opname_order', $orders );
if ( in_array( '--json', $argv, true ) ) {
	echo json_encode( array( 'orders' => array_values( $opnames ) ) );
	exit;
}

// Zelfde opname als de plugin die bij de livegang komt: dan werkt die dezelfde rijen bij.
gelijk( array_map( 'grovia_abo_beheer_opname_order', $orders ), $opnames, 'orders gelijk aan grovia-abonnementen' );
gelijk( null, $opnames[103]['regels'][0]['kind'], 'bestelling zonder kind gaat mee zonder kind' );
gelijk( null, grovia_vul_opname_order( false ), 'verdwenen bestelling overslaan' );
foreach ( array( array( 'abonnement', 'schagen-united', 'keeperstraining' ), array( 'abonnement', 'minimove' ), array( 'svw27-academie' ) ) as $c ) {
	gelijk( grovia_abo_product_info( $c ), grovia_vul_product_info( $c ), 'productinfo gelijk: ' . implode( ',', $c ) );
	gelijk( grovia_abo_beheer_academie( $c ), grovia_vul_academie( $c ), 'academie gelijk: ' . implode( ',', $c ) );
}

// Tellen.
$t = grovia_vul_lege_telling();
foreach ( $opnames + array( 104 => null ) as $o ) {
	$t = grovia_vul_tel( $t, 'orders', $o );
}
gelijk( array( 'opgenomen' => 3, 'niet_van_toepassing' => 1, 'regels' => 3, 'regels_zonder_kind' => 1, 'per_maand' => array( '2026-09' => 32000 ) ), $t, 'tellen: geannuleerd telt niet in de omzet' );
$t = grovia_vul_tel( grovia_vul_lege_telling(), 'abonnementen', array( 'betalingen' => array( array( 'status' => 'completed', 'betaald_op' => '2026-10-01T00:00:00Z', 'bedrag_cent' => 3825 ), array( 'status' => 'failed', 'betaald_op' => null, 'bedrag_cent' => 3825 ) ) ) );
gelijk( array( '2026-10' => 3825 ), $t['per_maand'], 'tellen: abonnement alleen de betaalde orders' );

// Sleutel.
gelijk( null, grovia_vul_sleutel_fout( 'grovia.nl', 'live', null ), 'grovia.nl zonder wp-config mag' );
gelijk( true, is_string( grovia_vul_sleutel_fout( 'grovia.nl', '', null ) ), 'lege sleutel niet' );
gelijk( null, grovia_vul_sleutel_fout( 'test.grovia.nl', 'test', 'test' ), 'test met de eigen sleutel mag' );
gelijk( true, is_string( grovia_vul_sleutel_fout( 'test.grovia.nl', 'live', 'test' ) ), 'live-sleutel op test wordt geweigerd' );
gelijk( true, is_string( grovia_vul_sleutel_fout( 'test.grovia.nl', 'live', null ) ), 'test zonder wp-config wordt geweigerd' );

// Versturen.
$ok = fn( $n ) => array( 200, json_encode( array( 'nieuw' => $n, 'bijgewerkt' => 0, 'overgeslagen' => 0, 'fouten' => array() ) ) );
$r  = grovia_vul_verstuur( 'orders', $opnames, 's', fn( $soort, $o ) => $ok( count( $o ) ) );
gelijk( array( 3, array(), null ), array( $r['nieuw'], $r['fouten'], $r['stop'] ), 'hele portie in één keer' );
$afkeur = json_encode( array( 'detail' => array( array( 'type' => 'string_pattern_mismatch', 'loc' => array( 'body', 'orders', 0, 'ouder', 'email' ), 'input' => 'geheim@voorbeeld' ) ) ) );
$r      = grovia_vul_verstuur( 'orders', $opnames, 's', fn( $soort, $o ) => in_array( 102, array_column( $o, 'woo_order_id' ), true ) ? array( 422, $afkeur ) : $ok( count( $o ) ) );
gelijk( 2, $r['nieuw'], 'na een 422 gaan de goede bestellingen los mee' );
gelijk( array( array( 'nummer' => 102, 'reden' => 'afgekeurd veld: ouder.email (string_pattern_mismatch)' ) ), $r['fouten'], 'afgekeurde bestelling met veld, zonder de waarde' );
$keren = 0;
$r     = grovia_vul_verstuur( 'orders', $opnames, 's', function () use ( &$keren ) { ++$keren; return array( 401, '' ); } );
gelijk( array( 1, 'sleutel geweigerd (HTTP 401)' ), array( $keren, $r['stop'] ), 'verkeerde sleutel: meteen stoppen' );
gelijk( 'onverwacht antwoord van de beheerapp', grovia_vul_verstuur( 'orders', $opnames, 's', fn() => array( 200, '<html>' ) )['stop'], 'html in plaats van json: stoppen' );

// Alleen lezen: geen schrijvende WordPress- of WooCommerce-aanroepen en geen haken buiten de eigen pagina.
$code = '';
foreach ( glob( $map . 'grovia-beheer-vulling/*.php' ) as $bestand ) {
	$code .= file_get_contents( $bestand );
}
gelijk( 0, preg_match_all( '/->save|update_|add_option|delete_|set_transient|wp_insert|wp_schedule|\$wpdb|->set_|add_order_note|wp_mail/', $code ), 'geen schrijvende aanroepen' );
preg_match_all( "/add_action\(\s*'([^']+)'/", $code, $haken );
sort( $haken[1] );
gelijk( array( 'admin_menu', 'before_woocommerce_init', 'wp_ajax_grovia_vul_nummers', 'wp_ajax_grovia_vul_portie' ), $haken[1], 'alleen de eigen pagina en ajax-stappen' );

echo $fouten ? "\n{$fouten} FOUT(EN)\n" : "\nAlles ok\n";
exit( $fouten ? 1 : 0 );
