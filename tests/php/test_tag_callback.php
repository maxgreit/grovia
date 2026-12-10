<?php
/**
 * Tests voor grovia_generate_ixly_tag() met nep-WordPress (GRO-113): welke tags een
 * nieuw abonnement, een verlenging en een gewone inschrijving opleveren.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_tag_callback.php
 */

ini_set( 'error_log', '/dev/null' );

// --- Nep-WordPress ----------------------------------------------------------------
$GLOBALS['tags']       = array(); // alle bestaande tagnamen, index = ID - 1
$GLOBALS['toegewezen'] = array(); // tagnamen die aan het contact zijn toegewezen
$GLOBALS['orders']     = array();
$GLOBALS['categorieen'] = array(); // product-ID => slugs
$GLOBALS['verlengingen'] = array(); // order-ID => abonnement (nep)

define( 'GROVIA_IXLY_AANMELDING_URL', 'https://azure/ixly' );
define( 'GROVIA_MOLLIE_BETAALLINK_URL', 'https://azure/mollie' );
$GLOBALS['azure'] = array(); // [url, payload] per Azure-aanroep

function add_action( ...$args ) {}
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 200; }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function get_site_url() { return 'https://test'; }
function is_wp_error( $x ) { return false; }
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_list_pluck( $lijst, $veld ) { return array_map( fn( $t ) => $t->$veld, $lijst ); }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? false; }
function get_the_terms( $id, $tax ) {
	return array_map( fn( $s ) => (object) array( 'slug' => $s ), $GLOBALS['categorieen'][ $id ] ?? array() );
}
function wp_remote_get( $url, $args = array() ) {
	parse_str( parse_url( $url, PHP_URL_QUERY ), $q );
	$batch = array();
	foreach ( array_slice( $GLOBALS['tags'], (int) ( $q['offset'] ?? 0 ), 25, true ) as $i => $naam ) {
		$batch[] = array( 'ID' => $i + 1, 'name' => $naam );
	}
	return array( 'body' => json_encode( array( 'data' => array( 'tags' => $batch ) ) ) );
}
function wp_remote_post( $url, $args = array() ) {
	$body = json_decode( $args['body'], true );
	if ( str_starts_with( $url, 'https://azure/' ) ) {
		$GLOBALS['azure'][] = array( $url, $body );
		return array( 'body' => '{}', 'code' => 200 );
	}
	if ( str_contains( $url, '/tag/add' ) ) {
		foreach ( $body['tags'] as $t ) {
			if ( ! in_array( $t, $GLOBALS['tags'], true ) ) {
				$GLOBALS['tags'][] = $t;
			}
		}
	} elseif ( str_contains( $url, '/tag-assign/' ) ) {
		foreach ( $body['tags'] as $id ) {
			$GLOBALS['toegewezen'][] = $GLOBALS['tags'][ $id - 1 ];
		}
	}
	return array( 'body' => '{}' );
}
function wcs_order_contains_renewal( $order ) { return isset( $GLOBALS['verlengingen'][ $order->get_id() ] ); }
function wcs_get_subscriptions_for_renewal_order( $order ) {
	return isset( $GLOBALS['verlengingen'][ $order->get_id() ] ) ? array( $GLOBALS['verlengingen'][ $order->get_id() ] ) : array();
}

class NepDatum extends DateTime {
	public function date( $f ) { return $this->format( $f ); }
}
class NepProduct {
	public function __construct( public int $id ) {}
	public function get_name() { return 'Product ' . $this->id; }
	public function get_slug() { return 'product-' . $this->id; }
	public function is_type( $t ) { return false; }
	public function get_parent_id() { return 0; }
	public function get_id() { return $this->id; }
}
class NepRegel {
	public function __construct( public int $product_id, public array $meta ) {}
	public function get_product() { return new NepProduct( $this->product_id ); }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
}
class NepOrder {
	public function __construct( public int $id, public string $datum, public array $regels, public array $meta = array(), public bool $betaald = true ) {}
	public function get_id() { return $this->id; }
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function get_billing_email() { return 'ouder@example.org'; }
	public function get_billing_first_name() { return 'Ouder'; }
	public function get_billing_last_name() { return 'Jansen'; }
	public function get_customer_id() { return 5; }
	public function get_total() { return '38.25'; }
	public function get_items() { return $this->regels; }
	public function get_date_created() { return new NepDatum( $this->datum ); }
	public function get_date_paid() { return $this->betaald ? new NepDatum( $this->datum ) : null; }
}
class NepAbonnement {
	public function __construct( public array $ids ) {}
	public function get_related_orders( $soort, $typen ) { return $this->ids; }
}

require __DIR__ . '/../../plugins/grovia-automations/grovia-automations.php';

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
function draai( int $order_id ): array {
	$GLOBALS['toegewezen'] = array();
	grovia_generate_ixly_tag( array( 'order_id' => $order_id, 'contact_id' => 7 ) );
	$t = $GLOBALS['toegewezen'];
	sort( $t );
	return $t;
}

// Producten
$GLOBALS['categorieen'] = array(
	1808 => array( 'abonnement', 'schagen-united', 'voetbaltraining' ), // SU-abonnement
	1900 => array( 'abonnement', 'svw27-academie', 'voetbaltraining' ), // SVW-abonnement
	1500 => array( 'schagen-united', 'voetbaltraining' ),               // SU cyclus
	1600 => array( 'abonnement', 'minimove', 'voetbaltraining' ),       // MM-abonnement
);
$abo = fn( $naam, $pid = 1808 ) => new NepRegel( $pid, array( 'Naam kind' => $naam ) );
$o   = &$GLOBALS['orders'];

// 1. Nieuw abonnement, één kind: WA-tag en AB-tag.
$o[1838] = new NepOrder( 1838, '2026-12-08 10:00', array( $abo( 'Lisa Jansen' ) ), array( 'Naam kind' => 'Lisa Jansen' ) );
gelijk( array( 'SUAB2627_lisa-jansen_1838', 'WA_SU_VT' ), draai( 1838 ), 'nieuw abonnement: WA_SU_VT en SUAB2627_<naam>_<order>' );

// 2. Twee kinderen in één bestelling, geen order-meta: twee AB-tags, één WA-tag.
$o[1841] = new NepOrder( 1841, '2026-12-08 10:00', array( $abo( 'Lisa Jansen' ), $abo( 'Tom Jansen' ) ) );
gelijk( array( 'SUAB2627_lisa-jansen_1841', 'SUAB2627_tom-jansen_1841', 'WA_SU_VT' ), draai( 1841 ), 'twee kinderen: elk een eigen tag, één WA-tag' );

// 3. Verlenging in hetzelfde seizoen: niets.
$o[1840] = new NepOrder( 1840, '2027-01-08 03:00', array( $abo( 'Lisa Jansen' ) ), array( 'Naam kind' => 'Lisa Jansen' ), false );
$GLOBALS['verlengingen'][1840] = new NepAbonnement( array( 1838, 1840 ) );
gelijk( array(), draai( 1840 ), 'verlenging in hetzelfde seizoen (SEPA, nog niet betaald): geen tags' );

// 4. Eerste verlenging in een nieuw seizoen: alleen de AB-tag, geen WA-tag.
$o[1850] = new NepOrder( 1850, '2027-04-08 03:00', array( $abo( 'Lisa Jansen' ) ) );
$o[1860] = new NepOrder( 1860, '2027-05-08 03:00', array( $abo( 'Lisa Jansen' ) ) );
$GLOBALS['verlengingen'][1860] = new NepAbonnement( array( 1838, 1840, 1850, 1860 ) );
gelijk( array( 'SUAB2728_lisa-jansen_1860' ), draai( 1860 ), 'eerste verlenging in nieuw seizoen: alleen de testtag' );

// 5. Verlenging zonder te vinden vorige order: niets (veilige kant).
$o[1870] = new NepOrder( 1870, '2027-06-08 03:00', array( $abo( 'Lisa Jansen' ) ) );
$GLOBALS['verlengingen'][1870] = new NepAbonnement( array() );
gelijk( array(), draai( 1870 ), 'verlenging zonder vorige order: geen tags' );

// 6. Gewone cyclusinschrijving: zoals voorheen.
$o[1880] = new NepOrder( 1880, '2026-12-08 10:00', array( new NepRegel( 1500, array( 'pa_inschrijving' => 'cyclus-2' ) ) ), array( 'Naam kind' => 'Kick Govers' ) );
gelijk( array( 'SUC22627_kick-govers_1880', 'WA_SU_VT' ), draai( 1880 ), 'gewone cyclus-2: ongewijzigd' );

// 7. Abonnement én cyclus in één bestelling.
$o[1890] = new NepOrder( 1890, '2026-12-08 10:00', array( $abo( 'Lisa Jansen' ), new NepRegel( 1500, array( 'pa_inschrijving' => 'cyclus-1' ) ) ), array( 'Naam kind' => 'Lisa Jansen' ) );
gelijk( array( 'SUAB2627_lisa-jansen_1890', 'SUC12627_lisa-jansen_1890', 'WA_SU_VT' ), draai( 1890 ), 'abonnement en cyclus samen' );

// 8. SVW-abonnement krijgt de test (V2); MiniMove-abonnement niet.
$o[1900] = new NepOrder( 1900, '2026-12-08 10:00', array( $abo( 'Sam de Vries', 1900 ) ) );
gelijk( array( 'SVWAB2627_sam-de-vries_1900', 'WA_SVW_VT' ), draai( 1900 ), 'SVW-abonnement: testtag en WA-tag' );
$o[1910] = new NepOrder( 1910, '2026-12-08 10:00', array( $abo( 'Noor Bakker', 1600 ) ) );
gelijk( array( 'WA_MM_VT' ), draai( 1910 ), 'MiniMove-abonnement: alleen WA-tag' );

// --- Router -------------------------------------------------------------------------
function router( string $tag ): array {
	$GLOBALS['azure'] = array();
	grovia_test_router( array( 'tag_name' => $tag, 'contact_id' => 7 ) );
	return $GLOBALS['azure'];
}

$r = router( 'SVWAB2627_sam-de-vries_1900' );
gelijk( 'https://azure/ixly', $r[0][0] ?? null, 'router: SVW-abonnement gaat naar Ixly' );
gelijk( array( 'SVW', 'Sam de Vries' ), array( $r[0][1]['school_code'] ?? null, $r[0][1]['naam_kind'] ?? null ), 'router: school SVW, naam kind uit de orderregel' );

$r = router( 'SUAB2627_tom-jansen_1841' );
gelijk( array( 'https://azure/ixly', 'Tom Jansen' ), array( $r[0][0] ?? null, $r[0][1]['naam_kind'] ?? null ), 'router: tweede kind van twee, AB zonder betaallink' );

$r = router( 'SUC22627_kick-govers_1880' );
gelijk( 'https://azure/mollie', $r[0][0] ?? null, 'router: C2 blijft een betaallink' );

gelijk( array(), router( 'XXC12627_iemand_1880' ), 'router: onbekende school stopt' );

echo "\n" . ( $fouten ? "{$fouten} FOUT(EN)\n" : "alles ok\n" );
exit( $fouten ? 1 : 0 );
