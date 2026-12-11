<?php
/**
 * Deelnemersexport (GRO-145): de pagina WooCommerce → Deelnemers exporteren, het voorbeeld, de download en het
 * exportlogboek. Alleen voor beheerders (manage_options; te verruimen met de filter grovia_export_capability).
 *
 * Het logboek bewaart wie, wanneer, welk formaat, hoeveel regels en welk product of welke academie: geen
 * persoonsgegevens van deelnemers.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_EXPORT_PAGINA    = 'grovia-export';
const GROVIA_EXPORT_NONCE     = 'grovia_export';
const GROVIA_EXPORT_LOG       = 'grovia_export_log';
const GROVIA_EXPORT_KEUZE     = 'grovia_export_keuze'; // laatste keuze per beheerder (user meta), zonder persoonsgegevens
const GROVIA_EXPORT_LOG_MAX   = 50;
const GROVIA_EXPORT_VOORBEELD = 25;

/** Het recht om te exporteren. */
function grovia_export_recht(): string {
	return (string) apply_filters( 'grovia_export_capability', 'manage_options' );
}

/** Orderstatussen zonder wc- (slug => naam), zonder concepten van de checkout. */
function grovia_export_orderstatussen(): array {
	$uit = array();
	foreach ( wc_get_order_statuses() as $slug => $naam ) {
		$slug = 0 === strpos( $slug, 'wc-' ) ? substr( $slug, 3 ) : $slug;
		if ( 'checkout-draft' !== $slug ) {
			$uit[ $slug ] = $naam;
		}
	}
	return $uit;
}

/** Abonnementstatussen zonder wc- (slug => naam); leeg zonder WooCommerce Subscriptions. */
function grovia_export_abonnementstatussen(): array {
	if ( ! function_exists( 'wcs_get_subscription_statuses' ) ) {
		return array();
	}
	$uit = array();
	foreach ( wcs_get_subscription_statuses() as $slug => $naam ) {
		$uit[ 0 === strpos( $slug, 'wc-' ) ? substr( $slug, 3 ) : $slug ] = $naam;
	}
	return $uit;
}

/** Filters uit een verzoek (of de laatst gebruikte keuze), gecontroleerd. */
function grovia_export_filters_uit( array $invoer ): array {
	return grovia_export_filters( $invoer, array_keys( grovia_export_orderstatussen() ), array_keys( grovia_export_abonnementstatussen() ) );
}

/** Korte omschrijving van de export voor bestandsnaam en logboek: productnamen of de academie. */
function grovia_export_onderwerp( array $filters ): string {
	$namen = array();
	foreach ( array_merge( $filters['producten'], $filters['variaties'] ) as $id ) {
		$product = wc_get_product( $id );
		if ( $product ) {
			$namen[] = html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' );
		}
	}
	if ( count( $namen ) > 3 ) {
		$namen = array_merge( array_slice( $namen, 0, 3 ), array( '+' . ( count( $namen ) - 3 ) ) );
	}
	if ( '' !== $filters['academie'] ) {
		array_unshift( $namen, grovia_export_academie_naam( $filters['academie'] ) );
	}
	return implode( ', ', $namen );
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page( 'woocommerce', 'Deelnemers exporteren', 'Deelnemers exporteren', grovia_export_recht(), GROVIA_EXPORT_PAGINA, 'grovia_export_toon_pagina' );
	},
	60
);

/** Melding voor de pagina als een download niet doorging. */
$GLOBALS['grovia_export_fout'] = null;

// De download moet vóór de eerste uitvoer van wp-admin, dus op admin_init.
add_action(
	'admin_init',
	function () {
		if ( ( $_GET['page'] ?? '' ) !== GROVIA_EXPORT_PAGINA || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$doe = sanitize_key( wp_unslash( $_POST['doe'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $doe, array( 'csv', 'xlsx' ), true ) ) {
			return;
		}
		if ( ! current_user_can( grovia_export_recht() ) ) {
			wp_die( 'Je hebt geen rechten om deelnemers te exporteren.', 403 );
		}
		check_admin_referer( GROVIA_EXPORT_NONCE );

		$filters = grovia_export_filters_uit( wp_unslash( $_POST ) );
		update_user_meta( get_current_user_id(), GROVIA_EXPORT_KEUZE, $filters );
		$fout = grovia_export_filters_fout( $filters );
		if ( null !== $fout ) {
			$GLOBALS['grovia_export_fout'] = $fout;
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$resultaat = grovia_export_verzamel( $filters );
		$kolommen  = grovia_export_gekozen_kolommen( $filters['kolommen'] );
		$alle      = grovia_export_kolommen();
		$kopjes    = array_map( fn( $k ) => $alle[ $k ]['label'], $kolommen );
		$rijen     = array_map( fn( $d ) => grovia_export_cellen( $d, $kolommen ), $resultaat['deelnemers'] );
		$onderwerp = grovia_export_onderwerp( $filters );
		$naam      = grovia_export_bestandsnaam( $onderwerp, wp_date( 'Y-m-d' ), $doe );

		if ( 'xlsx' === $doe ) {
			$pad  = wp_tempnam( $naam );
			$fout = grovia_export_xlsx( $pad, $onderwerp ?: 'Deelnemers', $kopjes, $rijen );
			if ( null !== $fout ) {
				@unlink( $pad ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$GLOBALS['grovia_export_fout'] = $fout;
				return;
			}
			$inhoud = (string) file_get_contents( $pad ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			@unlink( $pad ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
		} else {
			$inhoud = grovia_export_csv( $kopjes, $rijen );
			$mime   = 'text/csv; charset=UTF-8';
		}

		grovia_export_log( $doe, count( $rijen ), $onderwerp );

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . $naam . '"' );
		header( 'Content-Length: ' . strlen( $inhoud ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $inhoud; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
);

/** Een export in het logboek zetten (nieuwste eerst, maximaal GROVIA_EXPORT_LOG_MAX). */
function grovia_export_log( string $formaat, int $aantal, string $onderwerp ): void {
	$gebruiker = wp_get_current_user();
	$log       = get_option( GROVIA_EXPORT_LOG, array() );
	array_unshift(
		$log,
		array(
			'tijd'      => time(),
			'gebruiker' => $gebruiker ? $gebruiker->display_name : '',
			'formaat'   => $formaat,
			'aantal'    => $aantal,
			'onderwerp' => $onderwerp,
		)
	);
	update_option( GROVIA_EXPORT_LOG, array_slice( (array) $log, 0, GROVIA_EXPORT_LOG_MAX ), false );
}

/** De pagina. */
function grovia_export_toon_pagina(): void {
	if ( ! current_user_can( grovia_export_recht() ) ) {
		wp_die( 'Je hebt geen rechten om deelnemers te exporteren.', 403 );
	}

	$voorbeeld = null;
	$fout      = $GLOBALS['grovia_export_fout'];
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		check_admin_referer( GROVIA_EXPORT_NONCE );
		$filters = grovia_export_filters_uit( wp_unslash( $_POST ) );
		update_user_meta( get_current_user_id(), GROVIA_EXPORT_KEUZE, $filters );
		if ( null === $fout && 'voorbeeld' === sanitize_key( wp_unslash( $_POST['doe'] ?? '' ) ) ) {
			$fout = grovia_export_filters_fout( $filters );
			if ( null === $fout ) {
				$voorbeeld = grovia_export_verzamel( $filters );
			}
		}
	} else {
		$bewaard = get_user_meta( get_current_user_id(), GROVIA_EXPORT_KEUZE, true );
		$filters = is_array( $bewaard ) ? grovia_export_filters_uit( $bewaard + array( 'verzonden' => 1 ) ) : grovia_export_filters_uit( array() );
		// Producten en variaties staan in de bewaarde keuze als id's; terug naar de vorm van het formulier.
		if ( is_array( $bewaard ) ) {
			$filters['producten'] = array_map( 'intval', (array) ( $bewaard['producten'] ?? array() ) );
			$filters['variaties'] = array_map( 'intval', (array) ( $bewaard['variaties'] ?? array() ) );
		}
	}

	$order_st      = grovia_export_orderstatussen();
	$abonnement_st = grovia_export_abonnementstatussen();
	$producten     = grovia_export_productlijst();
	$alle_kolommen = grovia_export_kolommen();
	$xlsx_kan      = class_exists( 'ZipArchive' );

	// Producten per academie voor de keuzelijst; abonnementen vooraan binnen elke groep.
	$groepen = array();
	foreach ( $producten as $p ) {
		$groepen[ $p['academie'] ][] = $p;
	}
	$volgorde = array_merge( array_values( GROVIA_EXPORT_ACADEMIES ), array( '' ) );
	?>
	<div class="wrap grovia-export">
		<h1>Deelnemers exporteren</h1>
		<p>Kies een of meer producten (een cyclus, abonnement of evenement), of alleen een academie. De export bevat altijd naam ouder, naam kind, telefoonnummer, e-mailadres, adres, vereniging, team, geboortedatum, speler of keeper en de klantnotitie. Bij een abonnement komen de abonnementen zelf in de lijst, één regel per kind.</p>
		<p class="description">Deze export bevat persoonsgegevens. Bewaar het bestand niet langer dan nodig en deel het alleen met wie het nodig heeft.</p>

		<?php if ( $fout ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $fout ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=' . GROVIA_EXPORT_PAGINA ) ); ?>">
			<?php wp_nonce_field( GROVIA_EXPORT_NONCE ); ?>
			<input type="hidden" name="verzonden" value="1">

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="grovia-export-academie">Academie</label></th>
					<td>
						<select name="academie" id="grovia-export-academie">
							<option value="">Alle academies</option>
							<?php foreach ( GROVIA_EXPORT_ACADEMIES as $code ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $filters['academie'], $code ); ?>><?php echo esc_html( grovia_export_academie_naam( $code ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Zonder product: alle producten van deze academie. Met product: alleen de deelnemers van die academie.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="grovia-export-producten">Product</label></th>
					<td>
						<input type="search" id="grovia-export-zoek" placeholder="Zoek een product…" class="regular-text" style="margin-bottom:6px">
						<label style="margin-left:12px"><input type="checkbox" id="grovia-export-concepten"> Ook concepten en privé</label><br>
						<select name="producten[]" id="grovia-export-producten" multiple size="14" style="min-width:520px;max-width:100%">
							<?php foreach ( $volgorde as $code ) : ?>
								<?php if ( empty( $groepen[ $code ] ) ) { continue; } ?>
								<optgroup label="<?php echo esc_attr( '' !== $code ? grovia_export_academie_naam( $code ) : 'Overige producten' ); ?>" data-academie="<?php echo esc_attr( $code ); ?>">
									<?php
									usort( $groepen[ $code ], fn( $a, $b ) => ( $b['abonnement'] <=> $a['abonnement'] ) ?: strnatcasecmp( $a['naam'], $b['naam'] ) );
									foreach ( $groepen[ $code ] as $p ) :
										$verborgen = 'publish' !== $p['status'];
										?>
										<option value="p:<?php echo (int) $p['id']; ?>" data-concept="<?php echo $verborgen ? '1' : '0'; ?>" <?php selected( in_array( $p['id'], $filters['producten'], true ) ); ?>>
											<?php echo esc_html( $p['naam'] . ( $p['abonnement'] ? ' (abonnement)' : '' ) . ( $verborgen ? ' [' . $p['status'] . ']' : '' ) . ( $p['variaties'] ? ' — alle varianten' : '' ) ); ?>
										</option>
										<?php foreach ( $p['variaties'] as $v ) : ?>
											<option value="v:<?php echo (int) $v['id']; ?>" data-concept="<?php echo $verborgen ? '1' : '0'; ?>" <?php selected( in_array( $v['id'], $filters['variaties'], true ) ); ?>>
												&nbsp;&nbsp;&nbsp;↳ <?php echo esc_html( $v['naam'] ); ?>
											</option>
										<?php endforeach; ?>
									<?php endforeach; ?>
								</optgroup>
							<?php endforeach; ?>
						</select>
						<p class="description">Meerdere kiezen met Ctrl (Windows) of Cmd (Mac). Een product met varianten: kies het product voor alle varianten, of een losse variant (bijv. één cyclus).</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Status van de order</th>
					<td>
						<?php foreach ( $order_st as $slug => $naam ) : ?>
							<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="orderstatussen[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $filters['orderstatussen'], true ) ); ?>> <?php echo esc_html( $naam ); ?></label>
						<?php endforeach; ?>
						<p class="description">Voor cycli, evenementen en andere losse producten.</p>
					</td>
				</tr>
				<?php if ( $abonnement_st ) : ?>
				<tr>
					<th scope="row">Status van het abonnement</th>
					<td>
						<?php foreach ( $abonnement_st as $slug => $naam ) : ?>
							<label style="display:inline-block;margin-right:14px"><input type="checkbox" name="abonnementstatussen[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $filters['abonnementstatussen'], true ) ); ?>> <?php echo esc_html( $naam ); ?></label>
						<?php endforeach; ?>
						<p class="description">Voor abonnementsproducten. "Wordt opgezegd" loopt nog tot de einddatum.</p>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th scope="row">Periode</th>
					<td>
						<label>Van <input type="date" name="van" value="<?php echo esc_attr( $filters['van'] ); ?>"></label>
						<label style="margin-left:10px">tot en met <input type="date" name="tot" value="<?php echo esc_attr( $filters['tot'] ); ?>"></label>
						<p class="description">Besteldatum van de order, of startdatum van het abonnement. Leeg = alles.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="grovia-export-sortering">Sorteren op</label></th>
					<td>
						<select name="sortering" id="grovia-export-sortering">
							<?php foreach ( grovia_export_sorteringen() as $sleutel => $label ) : ?>
								<option value="<?php echo esc_attr( $sleutel ); ?>" <?php selected( $filters['sortering'], $sleutel ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<label style="margin-left:14px"><input type="checkbox" name="per_kind" value="1" <?php checked( $filters['per_kind'] ); ?>> Eén regel per kind per product (dubbele bestellingen samenvoegen, de nieuwste blijft)</label>
					</td>
				</tr>
				<tr>
					<th scope="row">Kolommen</th>
					<td>
						<p><strong>Altijd:</strong>
							<?php echo esc_html( implode( ', ', array_map( fn( $k ) => $alle_kolommen[ $k ]['label'], grovia_export_vaste_kolommen() ) ) ); ?>
						</p>
						<p><strong>Extra:</strong>
							<a href="#" id="grovia-export-alle">alles aan</a> · <a href="#" id="grovia-export-geen">alles uit</a>
						</p>
						<div style="columns:3 220px">
							<?php foreach ( $alle_kolommen as $sleutel => $kolom ) : ?>
								<?php if ( ! empty( $kolom['vast'] ) ) { continue; } ?>
								<label style="display:block"><input type="checkbox" class="grovia-export-kolom" name="kolommen[]" value="<?php echo esc_attr( $sleutel ); ?>" <?php checked( in_array( $sleutel, $filters['kolommen'], true ) ); ?>> <?php echo esc_html( $kolom['label'] ); ?></label>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" name="doe" value="voorbeeld" class="button">Voorbeeld bekijken</button>
				<button type="submit" name="doe" value="xlsx" class="button button-primary" <?php disabled( ! $xlsx_kan ); ?>>Download Excel (.xlsx)</button>
				<button type="submit" name="doe" value="csv" class="button button-primary">Download CSV</button>
				<?php if ( ! $xlsx_kan ) : ?>
					<span class="description">Excel kan niet: PHP mist ZipArchive op deze server.</span>
				<?php endif; ?>
			</p>
		</form>

		<?php if ( null !== $voorbeeld ) : ?>
			<?php
			$kolommen = grovia_export_gekozen_kolommen( $filters['kolommen'] );
			$aantal   = count( $voorbeeld['deelnemers'] );
			?>
			<h2>Voorbeeld</h2>
			<p><?php echo esc_html( sprintf( '%d %s (uit %d orders en abonnementen).%s', $aantal, 1 === $aantal ? 'deelnemer' : 'deelnemers', $voorbeeld['orders'], $aantal > GROVIA_EXPORT_VOORBEELD ? ' Hieronder de eerste ' . GROVIA_EXPORT_VOORBEELD . '.' : '' ) ); ?></p>
			<?php if ( $aantal ) : ?>
				<div style="overflow-x:auto">
				<table class="widefat striped" style="width:auto">
					<thead><tr>
						<?php foreach ( $kolommen as $k ) : ?>
							<th style="white-space:nowrap"><?php echo esc_html( $alle_kolommen[ $k ]['label'] ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
						<?php foreach ( array_slice( $voorbeeld['deelnemers'], 0, GROVIA_EXPORT_VOORBEELD ) as $d ) : ?>
							<tr>
								<?php foreach ( grovia_export_cellen( $d, $kolommen ) as $cel ) : ?>
									<td><?php echo esc_html( grovia_export_csv_cel( $cel[0], $cel[1] ) ); ?></td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		<?php endif; ?>

		<?php $log = (array) get_option( GROVIA_EXPORT_LOG, array() ); ?>
		<?php if ( $log ) : ?>
			<h2>Laatste exports</h2>
			<table class="widefat striped" style="width:auto">
				<thead><tr><th>Wanneer</th><th>Door</th><th>Wat</th><th>Formaat</th><th>Regels</th></tr></thead>
				<tbody>
					<?php foreach ( array_slice( $log, 0, 15 ) as $regel ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'd-m-Y H:i', (int) $regel['tijd'] ) ); ?></td>
							<td><?php echo esc_html( $regel['gebruiker'] ); ?></td>
							<td><?php echo esc_html( $regel['onderwerp'] ); ?></td>
							<td><?php echo esc_html( strtoupper( $regel['formaat'] ) ); ?></td>
							<td><?php echo (int) $regel['aantal']; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
	<script>
	( function () {
		var academie = document.getElementById( 'grovia-export-academie' );
		var zoek     = document.getElementById( 'grovia-export-zoek' );
		var concept  = document.getElementById( 'grovia-export-concepten' );
		var lijst    = document.getElementById( 'grovia-export-producten' );
		function filter() {
			var a = academie.value, z = zoek.value.trim().toLowerCase(), c = concept.checked;
			lijst.querySelectorAll( 'optgroup' ).forEach( function ( groep ) {
				var zichtbaar = 0, groepPast = ! a || groep.dataset.academie === a;
				groep.querySelectorAll( 'option' ).forEach( function ( o ) {
					if ( ! groepPast ) { o.selected = false; }
					var past = groepPast && ( c || o.dataset.concept !== '1' || o.selected ) && ( ! z || o.textContent.toLowerCase().indexOf( z ) !== -1 || o.selected );
					o.hidden = ! past;
					if ( past ) { zichtbaar++; }
				} );
				groep.hidden = ! zichtbaar;
			} );
		}
		[ academie, concept ].forEach( function ( e ) { e.addEventListener( 'change', filter ); } );
		zoek.addEventListener( 'input', filter );
		function zet( aan ) {
			return function ( e ) {
				e.preventDefault();
				document.querySelectorAll( '.grovia-export-kolom' ).forEach( function ( v ) { v.checked = aan; } );
			};
		}
		document.getElementById( 'grovia-export-alle' ).addEventListener( 'click', zet( true ) );
		document.getElementById( 'grovia-export-geen' ).addEventListener( 'click', zet( false ) );
		filter();
	} )();
	</script>
	<?php
}
