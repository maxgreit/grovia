<?php
/**
 * Deelnemersexport (GRO-145): CSV en Excel (xlsx) schrijven. Puur PHP (alleen ZipArchive voor xlsx), los te
 * testen in tests/php/test_export.php.
 *
 * Een rij is een lijst cellen [ waarde, type ] uit grovia_export_cellen(); type is tekst, datum, getal of bedrag.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Een CSV-cel. Datums als dd-mm-jjjj, bedragen met een komma. Tekst die Excel als formule zou lezen (=, @, of
 * + en - gevolgd door iets anders dan een cijfer) krijgt een apostrof ervoor: zo kan een ouder via een veld als
 * de klantnotitie geen formule in de export van de beheerder zetten. Telefoonnummers als +316… blijven heel.
 */
function grovia_export_csv_cel( $waarde, string $type ): string {
	if ( 'datum' === $type && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $waarde, $m ) ) {
		return "{$m[3]}-{$m[2]}-{$m[1]}";
	}
	if ( 'bedrag' === $type && is_numeric( $waarde ) ) {
		return number_format( (float) $waarde, 2, ',', '' );
	}
	$tekst = str_replace( array( "\r\n", "\r" ), "\n", (string) $waarde );
	if ( preg_match( '/^(?:[=@\t]|[+-](?![\d\s(]))/', $tekst ) ) {
		$tekst = "'" . $tekst;
	}
	return $tekst;
}

/** De hele CSV: UTF-8 met BOM (Excel herkent dan de tekens), puntkomma als scheiding (Nederlandse Excel), CRLF. */
function grovia_export_csv( array $kopjes, array $rijen ): string {
	$regel = function ( array $cellen ): string {
		$delen = array();
		foreach ( $cellen as $cel ) {
			$delen[] = '"' . str_replace( '"', '""', $cel ) . '"';
		}
		return implode( ';', $delen ) . "\r\n";
	};
	$uit = "\xEF\xBB\xBF" . $regel( array_map( fn( $k ) => grovia_export_csv_cel( $k, 'tekst' ), $kopjes ) );
	foreach ( $rijen as $rij ) {
		$uit .= $regel( array_map( fn( $cel ) => grovia_export_csv_cel( $cel[0], $cel[1] ), $rij ) );
	}
	return $uit;
}

/** Tekst veilig voor XML: escapen en tekens weghalen die XML niet toestaat. */
function grovia_export_xml( string $tekst ): string {
	$tekst = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $tekst );
	return htmlspecialchars( $tekst, ENT_QUOTES | ENT_XML1, 'UTF-8' );
}

/** Kolomletter bij een index vanaf 0 (0 → A, 26 → AA). */
function grovia_export_kolomletter( int $index ): string {
	$letters = '';
	for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
		$letters = chr( 65 + ( $n - 1 ) % 26 ) . $letters;
	}
	return $letters;
}

/** Excel-serienummer van een Y-m-d-datum (dagen sinds 30-12-1899). */
function grovia_export_excel_datum( string $datum ): int {
	$basis = new DateTime( '1899-12-30', new DateTimeZone( 'UTC' ) );
	return (int) $basis->diff( new DateTime( $datum, new DateTimeZone( 'UTC' ) ) )->days;
}

/** Het werkblad als XML. Stijlen: 0 gewoon, 1 kopje (vet), 2 datum dd-mm-jjjj, 3 bedrag. */
function grovia_export_xlsx_blad( array $kopjes, array $rijen ): string {
	// Kolombreedte naar de langste waarde (tussen 8 en 60 tekens).
	$breedtes = array_map( fn( $k ) => mb_strlen( (string) $k ), $kopjes );
	foreach ( $rijen as $rij ) {
		foreach ( $rij as $i => $cel ) {
			$lengte         = 'datum' === $cel[1] ? 10 : mb_strlen( (string) $cel[0] );
			$breedtes[ $i ] = max( $breedtes[ $i ] ?? 0, min( $lengte, 60 ) );
		}
	}
	$laatste = grovia_export_kolomletter( max( 0, count( $kopjes ) - 1 ) );
	$aantal  = count( $rijen ) + 1;

	$xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
	$xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
	$xml .= '<dimension ref="A1:' . $laatste . $aantal . '"/>';
	$xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
	$xml .= '<cols>';
	foreach ( $breedtes as $i => $breedte ) {
		$xml .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . max( 8, $breedte + 2 ) . '" customWidth="1"/>';
	}
	$xml .= '</cols><sheetData>';

	$xml .= '<row r="1">';
	foreach ( $kopjes as $i => $kopje ) {
		$xml .= '<c r="' . grovia_export_kolomletter( $i ) . '1" t="inlineStr" s="1"><is><t>' . grovia_export_xml( (string) $kopje ) . '</t></is></c>';
	}
	$xml .= '</row>';

	foreach ( $rijen as $r => $rij ) {
		$nr   = $r + 2;
		$xml .= '<row r="' . $nr . '">';
		foreach ( $rij as $i => $cel ) {
			list( $waarde, $type ) = $cel;
			$ref = grovia_export_kolomletter( $i ) . $nr;
			if ( '' === $waarde || null === $waarde ) {
				continue;
			}
			if ( 'datum' === $type && '' !== grovia_export_datum( (string) $waarde ) ) {
				$xml .= '<c r="' . $ref . '" s="2"><v>' . grovia_export_excel_datum( (string) $waarde ) . '</v></c>';
			} elseif ( ( 'getal' === $type || 'bedrag' === $type ) && is_numeric( $waarde ) ) {
				$xml .= '<c r="' . $ref . '"' . ( 'bedrag' === $type ? ' s="3"' : '' ) . '><v>' . ( 0 + $waarde ) . '</v></c>';
			} else {
				// Tekst blijft tekst: telefoonnummers houden hun 0 en niets wordt een formule.
				$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . grovia_export_xml( (string) $waarde ) . '</t></is></c>';
			}
		}
		$xml .= '</row>';
	}
	$xml .= '</sheetData>';
	$xml .= '<autoFilter ref="A1:' . $laatste . $aantal . '"/>';
	$xml .= '</worksheet>';
	return $xml;
}

/**
 * Een xlsx-bestand schrijven naar $pad. Geeft null als het gelukt is, anders een korte fout.
 * Minimaal SpreadsheetML: één werkblad met inline tekst, vaste kopregel en een filter op de kopjes.
 */
function grovia_export_xlsx( string $pad, string $bladnaam, array $kopjes, array $rijen ): ?string {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return 'PHP mist ZipArchive; kies CSV.';
	}
	$bladnaam = trim( (string) preg_replace( '/[\[\]\*\?\/\\\\:]/', ' ', $bladnaam ) );
	$bladnaam = mb_substr( '' !== $bladnaam ? $bladnaam : 'Deelnemers', 0, 31 );

	$zip = new ZipArchive();
	if ( true !== $zip->open( $pad, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
		return 'Kon het Excel-bestand niet aanmaken.';
	}
	$zip->addFromString(
		'[Content_Types].xml',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
		. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
		. '<Default Extension="xml" ContentType="application/xml"/>'
		. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
		. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
		. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
		. '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
		. '</Types>'
	);
	$zip->addFromString(
		'_rels/.rels',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
		. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
		. '</Relationships>'
	);
	$zip->addFromString(
		'docProps/core.xml',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
		. '<dc:title>' . grovia_export_xml( $bladnaam ) . '</dc:title><dc:creator>Grovia Export</dc:creator>'
		. '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate( 'Y-m-d\TH:i:s\Z' ) . '</dcterms:created>'
		. '</cp:coreProperties>'
	);
	$zip->addFromString(
		'xl/workbook.xml',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
		. '<sheets><sheet name="' . grovia_export_xml( $bladnaam ) . '" sheetId="1" r:id="rId1"/></sheets>'
		. '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . grovia_export_xml( str_replace( "'", "''", $bladnaam ) ) . '\'!$A$1:$' . grovia_export_kolomletter( max( 0, count( $kopjes ) - 1 ) ) . '$' . ( count( $rijen ) + 1 ) . '</definedName></definedNames>'
		. '</workbook>'
	);
	$zip->addFromString(
		'xl/_rels/workbook.xml.rels',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
		. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
		. '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
		. '</Relationships>'
	);
	$zip->addFromString(
		'xl/styles.xml',
		'<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
		. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
		. '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd\-mm\-yyyy"/><numFmt numFmtId="165" formatCode="&quot;€&quot;\ #,##0.00"/></numFmts>'
		. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
		. '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
		. '<fill><patternFill patternType="solid"><fgColor rgb="FFE7EEF7"/><bgColor indexed="64"/></patternFill></fill></fills>'
		. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
		. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
		. '<cellXfs count="4">'
		. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
		. '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
		. '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		. '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
		. '</cellXfs>'
		. '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
		. '</styleSheet>'
	);
	$zip->addFromString( 'xl/worksheets/sheet1.xml', grovia_export_xlsx_blad( $kopjes, $rijen ) );
	return $zip->close() ? null : 'Kon het Excel-bestand niet opslaan.';
}
