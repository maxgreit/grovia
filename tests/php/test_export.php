<?php
/**
 * Tests voor de deelnemersexport (GRO-145), het pure deel: kolommen, filters, kind, soort, sorteren,
 * ontdubbelen, CSV en xlsx.
 *
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_export.php
 */

define( 'ABSPATH', __DIR__ );
require __DIR__ . '/../../plugins/grovia-export/kolommen.php';
require __DIR__ . '/../../plugins/grovia-export/schrijvers.php';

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

// Kolommen: de vaste kolommen zijn precies wat Max vroeg, in die volgorde.
gelijk(
	array( 'ouder_naam', 'kind_naam', 'telefoon', 'email', 'adres', 'postcode', 'plaats', 'vereniging', 'team', 'geboortedatum', 'soort', 'klantnotitie' ),
	grovia_export_vaste_kolommen(),
	'vaste kolommen'
);
gelijk( array( 'ouder_naam', 'kind_naam', 'telefoon', 'email', 'adres', 'postcode', 'plaats', 'vereniging', 'team', 'geboortedatum', 'soort', 'klantnotitie', 'product', 'bedrag' ), grovia_export_gekozen_kolommen( array( 'bedrag', 'product', 'bestaat-niet' ) ), 'extra kolommen in vaste volgorde, onbekende weg' );
gelijk( grovia_export_vaste_kolommen(), grovia_export_gekozen_kolommen( array() ), 'zonder extra: alleen de vaste' );

// Filters.
$order_st = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled' );
$abo_st   = array( 'active', 'on-hold', 'pending-cancel', 'cancelled', 'expired' );
$f        = grovia_export_filters( array(), $order_st, $abo_st );
gelijk( array( 'processing', 'completed', 'on-hold' ), $f['orderstatussen'], 'standaard orderstatussen' );
gelijk( array( 'active', 'on-hold', 'pending-cancel' ), $f['abonnementstatussen'], 'standaard abonnementstatussen' );
gelijk( grovia_export_standaard_extra(), $f['kolommen'], 'standaard extra kolommen' );
gelijk( 'Kies een product of een academie.', grovia_export_filters_fout( $f ), 'zonder product en academie geen export' );

$f = grovia_export_filters(
	array(
		'verzonden'      => 1,
		'producten'      => array( 'p:12', 'v:34', 'p:12', 'x:5', 'p:abc', 'p:0' ),
		'academie'       => 'ka',
		'orderstatussen' => array( 'completed', 'verzonnen' ),
		'van'            => '2026-09-01',
		'tot'            => '01-12-2026',
		'sortering'      => 'onzin',
		'per_kind'       => '1',
		'kolommen'       => array( 'bedrag' ),
	),
	$order_st,
	$abo_st
);
gelijk( array( 12 ), $f['producten'], 'producten uit p:-waarden, ontdubbeld' );
gelijk( array( 34 ), $f['variaties'], 'variaties uit v:-waarden' );
gelijk( 'KA', $f['academie'], 'academie in hoofdletters' );
gelijk( array( 'completed' ), $f['orderstatussen'], 'alleen bestaande statussen' );
gelijk( array(), $f['abonnementstatussen'], 'verzonden zonder abonnementstatus = geen' );
gelijk( '2026-12-01', $f['tot'], 'datum d-m-Y wordt Y-m-d' );
gelijk( 'kind_naam', $f['sortering'], 'onbekende sortering valt terug' );
gelijk( true, $f['per_kind'], 'per kind' );
gelijk( null, grovia_export_filters_fout( $f ), 'geldige filters' );
gelijk( '', grovia_export_filters( array( 'academie' => 'XX' ), $order_st, $abo_st )['academie'], 'onbekende academie weg' );
gelijk( 'De begindatum ligt na de einddatum.', grovia_export_filters_fout( array( 'van' => '2026-12-02', 'tot' => '2026-12-01' ) + $f ), 'van na tot' );
gelijk( 'Kies minstens één status.', grovia_export_filters_fout( array( 'orderstatussen' => array() ) + $f ), 'geen status' );

// Academie en soort.
gelijk( 'SVW', grovia_export_academie( array( 'abonnement', 'svw27-academie' ) ), 'academie uit categorie' );
gelijk( '', grovia_export_academie( array( 'evenement' ) ), 'geen academie' );
gelijk( 'Keeper', grovia_export_soort( array( 'voetbaltraining' ), 'keeper' ), 'keuze op de regel gaat voor' );
gelijk( 'Keeper', grovia_export_soort( array( 'keeperstraining' ), '' ), 'keeperstraining' );
gelijk( 'Speler', grovia_export_soort( array( 'voetbaltraining' ), '' ), 'voetbaltraining' );
gelijk( 'Keeper', grovia_export_soort( array( 'abonnement' ), '', 'Abonnement keeper – Kolping' ), 'abonnement keeper uit de naam' );
gelijk( 'Speler', grovia_export_soort( array( 'abonnement' ), '', 'Abonnement speler – Kolping' ), 'abonnement speler' );
gelijk( '', grovia_export_soort( array( 'evenement' ), '' ), 'geen training' );

// Datum en leeftijd.
gelijk( '2016-05-04', grovia_export_datum( '04-05-2016' ), 'datum d-m-Y' );
gelijk( '2016-05-04', grovia_export_datum( '4-5-2016' ), 'datum j-n-Y' );
gelijk( '', grovia_export_datum( '31-02-2016' ), 'onmogelijke datum' );
gelijk( 10, grovia_export_leeftijd( '2016-05-04', '2026-12-11' ), 'leeftijd' );
gelijk( 9, grovia_export_leeftijd( '2016-12-12', '2026-12-11' ), 'leeftijd vlak voor verjaardag' );
gelijk( null, grovia_export_leeftijd( '', '2026-12-11' ), 'leeftijd zonder datum' );

// Kind: profiel gaat voor, dan regel, dan order.
gelijk(
	array( 'kind_naam' => 'Sam', 'geboortedatum' => '2016-05-04', 'vereniging' => 'Kolping', 'team' => 'JO11-2' ),
	grovia_export_kind( array( 'naam' => 'Sam', 'geboortedatum' => '2016-05-04', 'vereniging' => 'Kolping', 'team' => 'JO11-2' ), array( 'naam' => 'Sammie', 'vereniging' => 'Oud', 'team' => 'JO10' ), array() ),
	'profiel gaat voor'
);
gelijk(
	array( 'kind_naam' => 'Noa', 'geboortedatum' => '2015-01-02', 'vereniging' => 'SU', 'team' => 'MO12-1' ),
	grovia_export_kind( null, array( 'naam' => '', 'vereniging' => 'SU', 'team' => 'MO12-1' ), array( 'naam' => 'Noa', 'geboortedatum' => '02-01-2015' ) ),
	'zonder profiel: regel en order, datum genormaliseerd'
);
gelijk( 'begin 2015', grovia_export_kind( null, array( 'geboortedatum' => 'begin 2015' ), array() )['geboortedatum'], 'onleesbare datum blijft staan' );

gelijk( 'Dorpsstraat 1 A', grovia_export_adres( ' Dorpsstraat 1 ', 'A' ), 'adres met toevoeging' );
$aangevuld = grovia_export_aanvullen( array( 'geboortedatum' => '2016-05-04' ), '2026-12-11' );
gelijk( array( 10, 2016 ), array( $aangevuld['leeftijd'], $aangevuld['geboortejaar'] ), 'leeftijd en geboortejaar' );

// Ontdubbelen en sorteren.
$lijst = array(
	array( 'kind_naam' => 'Sam de Vries', 'geboortedatum' => '2016-05-04', 'email' => 'a@x.nl', 'product' => 'Cyclus', 'variant' => '1', 'besteld_op' => '2026-09-01 10:00', 'nummer' => 1, 'team' => 'JO11-2', 'vereniging' => 'Kolping' ),
	array( 'kind_naam' => 'sam  de vries', 'geboortedatum' => '2016-05-04', 'email' => 'A@x.nl', 'product' => 'Cyclus', 'variant' => '1', 'besteld_op' => '2026-09-05 10:00', 'nummer' => 2, 'team' => 'JO11-2', 'vereniging' => 'Kolping' ),
	array( 'kind_naam' => 'Sam de Vries', 'geboortedatum' => '2016-05-04', 'email' => 'a@x.nl', 'product' => 'Cyclus', 'variant' => '2', 'besteld_op' => '2026-10-01 10:00', 'nummer' => 3, 'team' => 'JO11-2', 'vereniging' => 'Kolping' ),
	array( 'kind_naam' => '', 'product' => 'Cyclus', 'variant' => '1', 'besteld_op' => '2026-09-02 10:00', 'nummer' => 4, 'regel_id' => 40 ),
	array( 'kind_naam' => '', 'product' => 'Cyclus', 'variant' => '1', 'besteld_op' => '2026-09-03 10:00', 'nummer' => 5, 'regel_id' => 50 ),
	array( 'kind_naam' => 'Anna', 'geboortedatum' => '2014-02-02', 'product' => 'Cyclus', 'variant' => '1', 'besteld_op' => '2026-08-01 10:00', 'nummer' => 6, 'team' => 'JO13-1', 'vereniging' => 'Kolping' ),
);
$enkel = grovia_export_ontdubbel( $lijst );
gelijk( 5, count( $enkel ), 'dubbel kind per variant samengevoegd, andere variant en naamloze blijven' );
gelijk( 2, $enkel[0]['nummer'], 'de nieuwste bestelling blijft' );
gelijk( array( '', '', 'Anna', 'Sam de Vries', 'sam  de vries', 'Sam de Vries' ), array_column( grovia_export_sorteer( $lijst, 'kind_naam' ), 'kind_naam' ), 'sorteren op naam kind' );
gelijk( array( 3, 2, 5, 4, 1, 6 ), array_column( grovia_export_sorteer( $lijst, 'besteld_op' ), 'nummer' ), 'sorteren op besteldatum, nieuwste eerst' );
gelijk( 6, grovia_export_sorteer( $lijst, 'geboortedatum' )[0]['nummer'], 'oudste kind eerst' );
gelijk( array( 1, 2, 3, 6, 4, 5 ), array_column( grovia_export_sorteer( $lijst, 'team' ), 'nummer' ), 'sorteren op team: JO11 voor JO13, zonder team achteraan' );

// Overige regelgegevens.
gelijk( 'Allergie: noten; Rugnummer: 7', grovia_export_overig( array( 'Naam kind' => 'Sam', '_grovia_kind_id' => 'x', 'pa_inschrijving' => 'c1', 'Allergie' => 'noten', 'Leeg' => ' ', 'Rugnummer' => 7, 'Lijst' => array( 1 ) ), array( 'Naam kind' ) ), 'overige gegevens' );

// Bestandsnaam.
gelijk( 'deelnemers-kolping-academie-cyclus-2-2026-12-11.xlsx', grovia_export_bestandsnaam( 'Kolping Academie, Cyclus 2', '2026-12-11', 'xlsx' ), 'bestandsnaam' );
gelijk( 'deelnemers-2026-12-11.csv', grovia_export_bestandsnaam( '', '2026-12-11', 'csv' ), 'bestandsnaam zonder onderwerp' );

// Cellen.
$cellen = grovia_export_cellen( array( 'geboortedatum' => '2016-05-04', 'besteld_op' => '2026-09-01 10:00', 'bedrag' => 38.25 ), array( 'geboortedatum', 'besteld_op', 'bedrag', 'team' ) );
gelijk( array( array( '2016-05-04', 'datum' ), array( '2026-09-01', 'datum' ), array( 38.25, 'bedrag' ), array( '', 'tekst' ) ), $cellen, 'cellen met type' );
gelijk( array( array( 'begin 2015', 'tekst' ) ), grovia_export_cellen( array( 'geboortedatum' => 'begin 2015' ), array( 'geboortedatum' ) ), 'onleesbare datum als tekst' );

// CSV.
gelijk( '04-05-2016', grovia_export_csv_cel( '2016-05-04', 'datum' ), 'csv datum' );
gelijk( '38,25', grovia_export_csv_cel( 38.25, 'bedrag' ), 'csv bedrag met komma' );
gelijk( "'=HYPERLINK(\"x\")", grovia_export_csv_cel( '=HYPERLINK("x")', 'tekst' ), 'formule onschadelijk' );
gelijk( "'@SUM(A1)", grovia_export_csv_cel( '@SUM(A1)', 'tekst' ), 'at-teken onschadelijk' );
gelijk( "'-cmd", grovia_export_csv_cel( '-cmd', 'tekst' ), 'min met tekst onschadelijk' );
gelijk( '+31612345678', grovia_export_csv_cel( '+31612345678', 'tekst' ), 'telefoonnummer met + blijft' );
gelijk( '+31 6 12345678', grovia_export_csv_cel( '+31 6 12345678', 'tekst' ), 'telefoonnummer met spaties blijft' );
$csv = grovia_export_csv( array( 'Naam', 'Notitie' ), array( array( array( 'Sam "S" de Vries', 'tekst' ), array( "regel 1\r\nregel 2; nog wat", 'tekst' ) ) ) );
gelijk( "\xEF\xBB\xBF\"Naam\";\"Notitie\"\r\n\"Sam \"\"S\"\" de Vries\";\"regel 1\nregel 2; nog wat\"\r\n", $csv, 'csv met BOM, puntkomma, quotes en regeleinde in een cel' );
$terug = str_getcsv( explode( "\r\n", substr( $csv, 3 ) )[1], ';', '"', '' );
gelijk( array( 'Sam "S" de Vries', "regel 1\nregel 2; nog wat" ), $terug, 'csv leest terug' );

// xlsx.
gelijk( 'A', grovia_export_kolomletter( 0 ), 'kolom A' );
gelijk( 'Z', grovia_export_kolomletter( 25 ), 'kolom Z' );
gelijk( 'AA', grovia_export_kolomletter( 26 ), 'kolom AA' );
gelijk( 'AM', grovia_export_kolomletter( 38 ), 'kolom AM' );
gelijk( 45000, grovia_export_excel_datum( '2023-03-15' ), 'Excel-datum' );
gelijk( "a&amp;b &lt;c&gt;", grovia_export_xml( "a&b <c>\x01" ), 'xml escapen en stuurtekens weg' );

$pad = tempnam( sys_get_temp_dir(), 'gx' );
$fout = grovia_export_xlsx(
	$pad,
	'Kolping: cyclus [2]',
	array( 'Naam kind', 'Telefoonnummer', 'Geboortedatum', 'Bedrag', 'Nummer' ),
	array(
		array( array( 'Sam & Co', 'tekst' ), array( '0612345678', 'tekst' ), array( '2016-05-04', 'datum' ), array( 38.25, 'bedrag' ), array( 1819, 'getal' ) ),
		array( array( '=1+1', 'tekst' ), array( '', 'tekst' ), array( 'begin 2015', 'tekst' ), array( '', 'bedrag' ), array( 1820, 'getal' ) ),
	)
);
gelijk( null, $fout, 'xlsx geschreven' );
$zip = new ZipArchive();
gelijk( true, $zip->open( $pad ), 'xlsx is een zip' );
foreach ( array( '[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml', 'docProps/core.xml' ) as $deel ) {
	$xml = $zip->getFromName( $deel );
	gelijk( true, false !== $xml && false !== simplexml_load_string( $xml ), "geldige XML in {$deel}" );
}
$blad = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
gelijk( true, false !== strpos( $blad, '<t xml:space="preserve">0612345678</t>' ), 'telefoonnummer als tekst met 0' );
gelijk( true, false !== strpos( $blad, '<c r="C2" s="2"><v>' . grovia_export_excel_datum( '2016-05-04' ) . '</v></c>' ), 'geboortedatum als Excel-datum' );
gelijk( true, false !== strpos( $blad, '<c r="D2" s="3"><v>38.25</v></c>' ), 'bedrag als getal' );
gelijk( true, false !== strpos( $blad, '<t xml:space="preserve">=1+1</t>' ) && false === strpos( $blad, '<f>' ), 'formuletekst blijft tekst' );
gelijk( true, false !== strpos( $blad, 'Sam &amp; Co' ), 'ampersand ge-escaped' );
gelijk( true, false !== strpos( $blad, '<autoFilter ref="A1:E3"/>' ), 'filter op de kopjes' );
gelijk( true, false !== strpos( $zip->getFromName( 'xl/workbook.xml' ), 'name="Kolping  cyclus  2"' ), 'bladnaam zonder verboden tekens' );
$zip->close();
unlink( $pad );

echo $fouten ? "\n{$fouten} FOUT(EN)\n" : "\nAlles ok\n";
exit( $fouten ? 1 : 0 );
