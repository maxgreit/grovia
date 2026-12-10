<?php
/**
 * Tests voor de pure functies in grovia-keten.php (GRO-113): abonnement herkennen,
 * naam kind per orderregel, seizoensregel voor verlengingen en het lezen van de tagbasis.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_keten.php
 */

require __DIR__ . '/../../plugins/grovia-automations/grovia-keten.php';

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

$fase_map = array( 'cyclus-1' => 'C1', 'cyclus-2' => 'C2' );

// Abonnement herkennen aan de categorie.
gelijk( true, grovia_is_abonnementsregel( array( 'abonnement', 'schagen-united', 'voetbaltraining' ) ), 'categorie abonnement = abonnementsregel' );
gelijk( false, grovia_is_abonnementsregel( array( 'schagen-united', 'voetbaltraining' ) ), 'zonder abonnement geen abonnementsregel' );
gelijk( false, grovia_is_abonnementsregel( array() ), 'geen categorieën: geen abonnementsregel' );

// Fasecode per regel.
gelijk( 'AB', grovia_fase_voor_regel( array( 'abonnement', 'schagen-united' ), '', $fase_map ), 'abonnement krijgt fase AB' );
gelijk( 'AB', grovia_fase_voor_regel( array( 'abonnement' ), 'cyclus-1', $fase_map ), 'abonnement wint van een inschrijvingsattribuut' );
gelijk( 'C2', grovia_fase_voor_regel( array( 'schagen-united' ), 'cyclus-2', $fase_map ), 'gewone cyclus-2 blijft C2' );
gelijk( '', grovia_fase_voor_regel( array( 'schagen-united' ), 'onbekend', $fase_map ), 'onbekende inschrijving: geen fase' );
gelijk( '', grovia_fase_voor_regel( array( 'schagen-united' ), '', $fase_map ), 'geen inschrijving en geen abonnement: geen fase' );

// Naam kind per regel.
gelijk( 'Lisa Jansen', grovia_naam_kind_voor_regel( 'Lisa Jansen', '' ), 'naam uit de regel' );
gelijk( 'Lisa Jansen', grovia_naam_kind_voor_regel( ' Lisa Jansen ', 'Tom Jansen' ), 'regelnaam wint van de ordernaam, getrimd' );
gelijk( 'Tom Jansen', grovia_naam_kind_voor_regel( '', ' Tom Jansen' ), 'zonder regelnaam de ordernaam (oud gedrag)' );
gelijk( '', grovia_naam_kind_voor_regel( '  ', '' ), 'beide leeg: leeg' );

// Naam kind terugvinden bij een slug (router, twee kinderen in één bestelling).
gelijk( 'Tom Jansen', grovia_naam_kind_bij_slug( array( 'Lisa Jansen', 'Tom Jansen' ), 'tom-jansen', '' ), 'router vindt de naam van het tweede kind' );
gelijk( 'Kick Govers', grovia_naam_kind_bij_slug( array( '' ), 'kick-govers', 'Kick Govers' ), 'zonder regelnamen de ordernaam' );
gelijk( 'Kick Govers', grovia_naam_kind_bij_slug( array( 'Lisa Jansen' ), 'onbekend', 'Kick Govers' ), 'geen match: de ordernaam' );

// Seizoensregel voor verlengingen (V1).
gelijk( false, grovia_verlenging_start_test( '2627', '2627' ), 'verlenging in hetzelfde seizoen: geen test' );
gelijk( true, grovia_verlenging_start_test( '2728', '2627' ), 'eerste verlenging in een nieuw seizoen: test' );
gelijk( false, grovia_verlenging_start_test( '2728', null ), 'vorige order onbekend: geen test (veilige kant)' );
gelijk( false, grovia_verlenging_start_test( '2728', '' ), 'vorig seizoen leeg: geen test' );

// Vorige betaalde order van hetzelfde abonnement.
$gerelateerd = array(
	100 => array( 'aangemaakt' => 1000, 'betaald' => true ),  // ouderorder
	110 => array( 'aangemaakt' => 2000, 'betaald' => true ),  // verlenging 1
	115 => array( 'aangemaakt' => 2500, 'betaald' => false ), // mislukte verlenging
	120 => array( 'aangemaakt' => 3000, 'betaald' => false ), // deze verlenging (nog niet betaald, SEPA)
	130 => array( 'aangemaakt' => 4000, 'betaald' => true ),  // latere order
);
gelijk( 110, grovia_vorige_order_id( $gerelateerd, 120 ), 'vorige = meest recente betaalde order vóór deze' );
gelijk( 100, grovia_vorige_order_id( $gerelateerd, 110 ), 'eerste verlenging: de ouderorder' );
gelijk( null, grovia_vorige_order_id( $gerelateerd, 100 ), 'ouderorder heeft geen vorige' );
gelijk( null, grovia_vorige_order_id( $gerelateerd, 999 ), 'onbekende order: null' );
gelijk( null, grovia_vorige_order_id( array(), 120 ), 'geen gerelateerde orders: null' );

// Tagbasis lezen.
gelijk( array( 'school' => 'SU', 'fase' => 'C1', 'seizoen' => '2627' ), grovia_parse_tag_basis( 'SUC12627' ), 'SUC12627' );
gelijk( array( 'school' => 'KA', 'fase' => 'AB', 'seizoen' => '2627' ), grovia_parse_tag_basis( 'KAAB2627' ), 'KAAB2627' );
gelijk( array( 'school' => 'SVW', 'fase' => 'AB', 'seizoen' => '2627' ), grovia_parse_tag_basis( 'SVWAB2627' ), 'SVWAB2627 (drie letters)' );
gelijk( array( 'school' => 'SVW', 'fase' => 'C1', 'seizoen' => '2627' ), grovia_parse_tag_basis( 'SVWC12627' ), 'SVWC12627' );
gelijk( array( 'school' => 'MM', 'fase' => 'C1SK4', 'seizoen' => '2627' ), grovia_parse_tag_basis( 'MMC1SK42627' ), 'MMC1SK42627' );
gelijk( null, grovia_parse_tag_basis( 'XXC12627' ), 'onbekende school: null' );
gelijk( null, grovia_parse_tag_basis( 'SU2627' ), 'geen fase: null' );
gelijk( null, grovia_parse_tag_basis( 'SUC1ABCD' ), 'seizoen niet numeriek: null' );
gelijk( null, grovia_parse_tag_basis( 'Assessment2627' ), 'guard-tag is geen tagbasis' );
gelijk( null, grovia_parse_tag_basis( '' ), 'lege basis: null' );

echo "\n" . ( $fouten ? "{$fouten} FOUT(EN)\n" : "alles ok\n" );
exit( $fouten ? 1 : 0 );
