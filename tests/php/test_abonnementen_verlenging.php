<?php
/**
 * Tests voor de maand van een verlenging (GRO-149). Laadt de hele plugin met nagebootste WordPress-functies, zodat de
 * echte hooks wcs_renewal_order_created en woocommerce_order_status_cancelled draaien.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_abonnementen_verlenging.php
 */

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$hooks  = array();
$opties = array();
$nu     = 0;
$zone   = new DateTimeZone( 'Europe/Amsterdam' );
$sub    = null;
$orders = array();

function add_filter( $naam, $functie, $prio = 10, $args = 1 ) {
	$GLOBALS['hooks'][ $naam ][ $prio ][] = $functie;
}
function add_action( $naam, $functie, $prio = 10, $args = 1 ) {
	add_filter( $naam, $functie, $prio, $args );
}
function add_shortcode() {}
function register_activation_hook() {}
function register_deactivation_hook() {}
function get_option( $naam ) {
	return $GLOBALS['opties'][ $naam ] ?? false;
}
function wp_date( $vorm, $tijd = null ) {
	return ( new DateTimeImmutable( '@' . ( $tijd ?? $GLOBALS['nu'] ) ) )->setTimezone( $GLOBALS['zone'] )->format( $vorm );
}
function get_gmt_from_date( $datum ) {
	return ( new DateTimeImmutable( $datum, $GLOBALS['zone'] ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
}
function get_date_from_gmt( $datum, $vorm ) {
	return wp_date( $vorm, strtotime( $datum . ' UTC' ) );
}
function wp_get_post_terms() {
	return array( 'abonnement', 'kolping-academie', 'voetbaltraining' );
}
function is_wp_error() {
	return false;
}
function wc_get_order( $id ) {
	return $GLOBALS['orders'][ $id ] ?? null;
}
function wcs_get_subscriptions_for_renewal_order() {
	return array( $GLOBALS['sub'] );
}

class WC_Product {
	public function get_id() { return 1806; }
	public function get_parent_id() { return 0; }
}
class WC_Order_Item_Fee {
	public $totaal = 0;
	public function set_name( $n ) {}
	public function set_tax_status( $s ) {}
	public function set_amount( $b ) {}
	public function set_total( $b ) { $this->totaal = (float) $b; }
}
class Regel {
	public $aantal = 1;
	public $totaal = 0;
	public function get_product() { return new WC_Product(); }
	public function set_quantity( $n ) { $this->aantal = $n; }
	public function set_subtotal( $b ) {}
	public function set_total( $b ) { $this->totaal = (float) $b; }
	public function save() {}
}
class Basis {
	public $meta = array();
	public $notities = array();
	public function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
	public function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
	public function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
	public function add_order_note( $n ) { $this->notities[] = $n; }
	public function save() {}
}
class WC_Order extends Basis {
	public $id;
	public $regel;
	public $kosten = array();
	public function __construct( $id ) { $this->id = $id; $this->regel = new Regel(); }
	public function get_id() { return $this->id; }
	public function get_items() { return array( $this->regel ); }
	public function add_item( $i ) { $this->kosten[] = $i; }
	public function calculate_totals() {}
	public function get_date_created() { return null; }
}
class WC_Subscription extends Basis {
	public $periode = 'month';
	public $datums = array();
	public function get_id() { return 1877; }
	public function get_billing_period() { return $this->periode; }
	public function get_time( $soort ) { return isset( $this->datums[ $soort ] ) ? strtotime( $this->datums[ $soort ] . ' UTC' ) : 0; }
	public function update_dates( $d ) {
		$nieuw = array_merge( $this->datums, $d );
		if ( isset( $nieuw['end'], $nieuw['next_payment'] ) && $nieuw['next_payment'] >= $nieuw['end'] ) {
			throw new Exception( 'next_payment na end' ); // zoals Subscriptions
		}
		$this->datums = $nieuw;
	}
	public function delete_date( $soort ) { unset( $this->datums[ $soort ] ); }
}

require __DIR__ . '/../../plugins/grovia-abonnementen/grovia-abonnementen.php';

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
function doe( string $hook, ...$args ) {
	ksort( $GLOBALS['hooks'][ $hook ] );
	foreach ( $GLOBALS['hooks'][ $hook ] as $functies ) {
		foreach ( $functies as $functie ) {
			$functie( ...$args );
		}
	}
}
function klok( string $lokaal ): void {
	$GLOBALS['nu'] = ( new DateTimeImmutable( $lokaal, $GLOBALS['zone'] ) )->getTimestamp();
}
function abonnement( string $volgende_lokaal ): WC_Subscription {
	$GLOBALS['sub'] = new WC_Subscription();
	if ( '' !== $volgende_lokaal ) {
		$GLOBALS['sub']->datums['next_payment'] = get_gmt_from_date( $volgende_lokaal );
	}
	return $GLOBALS['sub'];
}
function verleng( WC_Subscription $s, int $id ): WC_Order {
	$GLOBALS['orders'][ $id ] = new WC_Order( $id );
	doe( 'wcs_renewal_order_created', $GLOBALS['orders'][ $id ], $s );
	return $GLOBALS['orders'][ $id ];
}

// Rekendeel.
gelijk( array( 'maand' => '2027-02', 'volgende' => '2027-03-01 04:00:00' ), grovia_abo_verlengmaand( '2027-02-01 04:00:00', '2026-12-22 21:36:00' ), 'vervroegd: maand van de geplande betaling' );
gelijk( array( 'maand' => '2027-02', 'volgende' => null ), grovia_abo_verlengmaand( '2027-02-01 04:00:00', '2027-02-01 04:00:00' ), 'op de geplande tijd: gewone verlenging' );
gelijk( array( 'maand' => '2027-03', 'volgende' => null ), grovia_abo_verlengmaand( '2027-02-01 04:00:00', '2027-03-04 10:00:00' ), 'te laat: de maand van vandaag' );
gelijk( array( 'maand' => '2026-12', 'volgende' => null ), grovia_abo_verlengmaand( '', '2026-12-22 21:36:00' ), 'geen geplande betaling: de maand van vandaag' );
gelijk( '2027-01-01 04:00:00', grovia_abo_verlengmaand( '2026-12-01 04:00:00', '2026-11-20 10:00:00' )['volgende'], 'over de jaargrens' );

// Het geval van Max: start per 1 januari, volgende betaling 1 februari, verlengd op 22 december.
klok( '2026-12-22 21:36:00' );
$s     = abonnement( '2027-02-01 04:00:00' );
$order = verleng( $s, 1 );
gelijk( 'Grovia: 4 training(en) in 2027-02 bij KA × € 12,75 = € 51,00.', $order->notities[0], 'verlenging rekent februari' );
gelijk( '2027-03-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'volgende betaling naar 1 maart' );
gelijk( array( '2027-02' ), array_keys( $s->meta['_grovia_gefactureerd'] ), 'februari vastgelegd als gefactureerd' );
gelijk( '2027-02', grovia_abo_order_maand( $order ), 'de order weet dat hij februari betaalt' );

// Nog een keer: maart (5 woensdagen); de betaling blijft om 04:00, ook na de overgang naar zomertijd.
$tweede = verleng( $s, 2 );
gelijk( 63.75, $tweede->regel->totaal, 'tweede verlenging rekent maart' );
gelijk( '2027-04-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'volgende betaling naar 1 april, zelfde tijd' );

// Annuleren: alleen de laatste kan terug.
doe( 'woocommerce_order_status_cancelled', 1 );
gelijk( '2027-04-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'eerste geannuleerd na een tweede: datum blijft' );
gelijk( true, str_contains( end( $s->notities ), 'Controleer de volgende betaling' ), 'met een notitie' );
doe( 'woocommerce_order_status_cancelled', 2 );
gelijk( '2027-03-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'tweede geannuleerd: terug naar 1 maart' );

// Gewone verlenging op de 1e: zoals voorheen, Subscriptions schuift zelf door.
klok( '2027-02-01 04:00:05' );
$s     = abonnement( '2027-02-01 04:00:00' );
$order = verleng( $s, 3 );
gelijk( 51.0, $order->regel->totaal, 'gewone verlenging rekent februari' );
gelijk( '2027-02-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'gewone verlenging: datum niet aangeraakt' );
gelijk( false, isset( $order->meta['_grovia_vervroegd'] ), 'gewone verlenging is niet vervroegd' );

// Uitval in een betaalde maand gaat van de vervroegde verlenging af.
klok( '2027-01-20 12:00:00' );
$opties['grovia_abo_uitgevallen'] = array( 'KA' => array( '2027-01-13' => 'Veld afgekeurd' ) );
$s                                = abonnement( '2027-02-01 04:00:00' );
$s->meta['_grovia_gefactureerd']  = array( '2027-01' => array( '2027-01-06', '2027-01-13', '2027-01-20', '2027-01-27' ) );
$order                            = verleng( $s, 4 );
gelijk( -12.75, $order->kosten[0]->totaal ?? null, 'uitval in januari verrekend met de verlenging over februari' );
$opties = array();

// Opgezegd per 1 maart: na de laatste maand komt er geen betaling meer.
klok( '2027-01-20 12:00:00' );
$s                = abonnement( '2027-02-01 04:00:00' );
$s->datums['end'] = get_gmt_from_date( '2027-03-01 00:00:00' );
verleng( $s, 5 );
gelijk( '', grovia_abo_volgende_lokaal( $s ), 'opgezegd: geen volgende betaling meer' );
gelijk( get_gmt_from_date( '2027-03-01 04:00:00' ), $s->meta['_grovia_volgende_voor_opzeg'], 'opgezegd: datum bewaard voor intrekken' );
doe( 'woocommerce_order_status_cancelled', 5 );
gelijk( '2027-02-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'opgezegd en geannuleerd: datum terug' );

// Jaarabonnement (ook de overstap): datum blijft.
$s          = abonnement( '2028-01-01 04:00:00' );
$s->periode = 'year';
verleng( $s, 6 );
gelijk( '2028-01-01 04:00:00', grovia_abo_volgende_lokaal( $s ), 'jaarabonnement: datum niet aangeraakt' );

echo $fouten ? "\n{$fouten} fout(en)\n" : "\nalles groen\n";
exit( $fouten ? 1 : 0 );
