<?php
/**
 * Abonnementspagina van een academie (GRO-133), naar docs/mockups-abonnementen/product.html.
 *
 * Speler en keeper zijn twee producten. De pagina toont beide; het bestelformulier rechts is het gewone formulier van
 * WooCommerce (kindkeuze, vereniging en team, plan) en de keuze speler/keeper zet er in de browser het juiste product in.
 * Bedragen per soort staan allemaal in de HTML; CSS toont de gekozen soort en periode.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

the_post();
global $product;
$product = wc_get_product( get_the_ID() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$abo     = grovia_abo_product( $product );

do_action( 'grovia_abo_academiepagina' );

$academie  = $abo['academie'];
$naam      = GROVIA_ABO_ACADEMIE_NAMEN[ $academie ] ?? $academie;
$producten = grovia_abo_academie_producten( $academie );
$producten[ $abo['soort'] ] = $producten[ $abo['soort'] ] ?? $product;
$soorten   = array();
foreach ( array( 'speler', 'keeper' ) as $s ) {
	if ( $producten[ $s ] ) {
		$soorten[ $s ] = grovia_abo_soort_gegevens( $producten[ $s ] );
	}
}
// Gekozen soort: de link (?soort=keeper) of, na een mislukte verzending, het product dat verstuurd was.
$verstuurd = absint( $_POST['add-to-cart'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
$gekozen   = $abo['soort'];
if ( isset( $soorten['keeper'] ) && ( 'keeper' === ( $_GET['soort'] ?? '' ) || $verstuurd === $soorten['keeper']['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
	$gekozen = 'keeper';
} elseif ( isset( $soorten['speler'] ) && $verstuurd === $soorten['speler']['id'] ) {
	$gekozen = 'speler';
}
// GRO-146: bij een academie met cyclusproducten bovenaan de keuze Abonnement / Per cyclus.
$cycli = grovia_abo_academie_cycli( $academie );
$vorm  = grovia_abo_vorm( sanitize_key( wp_unslash( $_GET['vorm'] ?? '' ) ), $verstuurd, array_values( array_map( fn( $c ) => $c->get_id(), $cycli ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
foreach ( $cycli as $s => $c ) {
	if ( $verstuurd === $c->get_id() ) {
		$gekozen = $s;
	}
}
if ( 'cyclus' === $vorm && ! isset( $cycli[ $gekozen ] ) ) {
	$gekozen = array_key_first( $cycli );
}
// GRO-125: per jaar kan alleen als elk product een jaarplan heeft. Na een mislukte verzending met het jaarplan: per jaar.
$jaar_kan = (bool) $soorten && ! in_array( '', array_column( $soorten, 'jaarplan' ), true );
$periode  = 'maand';
foreach ( $soorten as $g ) {
	if ( $jaar_kan && $verstuurd === $g['id'] && $g['jaarplan'] === sanitize_text_field( wp_unslash( $_POST[ 'convert_to_sub_' . $g['id'] ] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$periode = 'jaar';
	}
}
$lessen  = grovia_abo_lessen();
$vandaag = wp_date( 'Y-m-d' );
$maanden = grovia_abo_maanden_tabel( $lessen, $academie, substr( $vandaag, 0, 7 ), 6 );
$dag     = grovia_abo_trainingsdag( $lessen, $academie );
$e       = 'grovia_abo_euro';

/** Een bedrag per soort; CSS toont alleen dat van de gekozen soort. */
$per_soort = function ( callable $bedrag ) use ( $soorten ): string {
	$uit = '';
	foreach ( $soorten as $s => $g ) {
		$uit .= '<span data-alleen-soort="' . esc_attr( $s ) . '">' . esc_html( $bedrag( $g, $s ) ) . '</span>';
	}
	return $uit;
};

$faq = array(
	'Hoe zeg ik het abonnement op?'                          => 'In Mijn account. Een maandabonnement zeg je op per de 1e, met een opzegtermijn van een maand. Een jaarabonnement loopt het hele jaar; zeg je uiterlijk een maand voor het einde op, dan wordt het niet verlengd.',
	'Mijn kind begint halverwege de maand. Wat betaal ik dan?' => 'Een startbedrag voor de trainingen die in die maand nog over zijn. Daarna betaal je elke 1e van de maand voor de trainingen van die maand.',
	'Mijn kind kan een keer niet. Betaal ik dan wel?'          => 'Ja. Kan je kind een keer zelf niet komen, dan is dat voor eigen rekening: daar is in de prijs per training al rekening mee gehouden. Daardoor betaal je met een abonnement minder per training.',
	'Wat als een training niet doorgaat?'                    => 'Gaat een training niet door, door de club of het weer, dan krijg je die terug op de eerstvolgende maand met trainingen. Bij een jaarabonnement zit dat al in de lagere prijs.',
	'Kan ik het abonnement pauzeren?'                        => 'Op aanvraag, bijvoorbeeld bij een langdurige blessure of bijzondere omstandigheden. De academie spreekt de duur met je af. Tijdens een pauze betaal je niets.',
	'Hoe werkt het jaarabonnement?'                          => 'Je betaalt in één keer voor 40 trainingen, tegen een lagere prijs per training. Het loopt twaalf maanden vanaf de start en wordt daarna automatisch met een jaar verlengd. Valt er een training uit, dan wordt dat niet verrekend.',
	'Kan ik overstappen van maand naar jaar?'                => 'Ja, dat kan altijd. Het jaar loopt dan twaalf maanden vanaf de overstap.',
	'Wat is een testdag?'                                    => 'Twee keer per seizoen is de training een testdag: de trainers meten dan de voortgang. Een testdag kost hetzelfde als een gewone training.',
	'Ik heb meer dan één kind. Hoe werkt dat?'               => 'Elk kind krijgt een eigen abonnement. In Mijn account zie je ze allemaal bij elkaar.',
	'Kan ik de trainingen in mijn agenda zetten?'            => 'Ja. In Mijn account, onder Agenda, zet je met één knop alle trainingen in je eigen agenda.',
);

get_header();
$stijl    = grovia_abo_academie_stijl( $academie );
$stap_2   = $verstuurd > 0 && 'abonnement' === $vorm; // na een mislukte verzending staat het formulier meteen open
$totaal   = function ( string $periode ) use ( $soorten, $e, $vandaag ): void {
	foreach ( $soorten as $s => $g ) {
		foreach ( $g['starts'] as $i => $o ) {
			printf(
				'<div class="lijn totaal" data-alleen-soort="%s" data-alleen-start="%s"%s><span>Nu te betalen<span class="klein">%s</span></span><b>%s</b></div>',
				esc_attr( $s ),
				esc_attr( $o['keuze'] ),
				$i > 0 ? ' hidden' : '',
				esc_html( str_replace( '€ ', "€\u{00A0}", 'jaar' === $periode ? grovia_abo_uitleg_jaar( $g['jaar_prijs_cent'] ) : grovia_abo_uitleg_nu( $o, $g['prijs_cent'], $vandaag ) ) ), // GRO-147; bedrag niet afbreken
				esc_html( $e( 'jaar' === $periode ? $g['jaar_cent'] : $o['cent'] ) )
			);
		}
	}
};
?>
<div class="grovia-abo-pagina<?php echo $stap_2 ? ' stap-2' : ''; ?>" data-soort="<?php echo esc_attr( $gekozen ); ?>" data-periode="<?php echo esc_attr( $periode ); ?>" data-vorm="<?php echo esc_attr( $vorm ); ?>"
	data-soorten="<?php echo esc_attr( wp_json_encode( array_map( fn( $g ) => array( 'id' => $g['id'], 'plan' => $g['plan'], 'jaarplan' => $g['jaarplan'] ), $soorten ) ) ); ?>">
	<div class="grovia-abo" style="<?php echo esc_attr( grovia_abo_academie_css_vars( $academie ) . ( $stijl['hero'] ? ';--hero:url(' . esc_url_raw( $stijl['hero'] ) . ')' : '' ) ); ?>">
		<section class="hero">
			<div class="in">
				<?php if ( $stijl['logo'] ) : ?>
					<img class="clublogo" src="<?php echo esc_url( $stijl['logo'] ); ?>" alt="<?php echo esc_attr( $naam ); ?>">
				<?php endif; ?>
				<div class="kruimel"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a> / <span><?php echo esc_html( $naam ); ?></span></div>
				<h1><?php echo esc_html( ( $cycli ? 'Trainen bij ' : 'Abonnement ' ) . $naam ); ?></h1>
				<p><?php echo esc_html( $cycli ? 'Elke week trainen bij de academie van je eigen club. Kies een abonnement en betaal alleen de trainingen die er zijn, of schrijf je in per cyclus.' : 'Elke week trainen bij de academie van je eigen club. Je betaalt alleen de trainingen die er zijn.' ); ?></p>
			</div>
		</section>

		<div class="in">
			<?php wc_print_notices(); ?>

			<div class="product">
				<aside class="kaart">
					<h2><?php echo esc_html( $naam ); ?></h2>

					<?php if ( $cycli ) : ?>
						<div class="schakel vorm-schakel" role="group" aria-label="Abonnement of per cyclus">
							<button type="button" class="<?php echo 'abonnement' === $vorm ? 'aan' : ''; ?>" data-kies-vorm="abonnement">Abonnement</button><button type="button" class="<?php echo 'cyclus' === $vorm ? 'aan' : ''; ?>" data-kies-vorm="cyclus">Per cyclus</button>
						</div>

						<div class="cyclus" data-alleen-vorm="cyclus">
							<p class="klein">Je betaalt één keer voor een hele cyclus. Met een abonnement betaal je per training en loopt het vanzelf door.</p>
							<?php if ( count( $cycli ) > 1 ) : ?>
								<div class="stapkop"><h3>Speler of keeper?</h3></div>
								<div class="pillen twee" role="group" aria-label="Speler of keeper">
									<?php foreach ( array( 'speler' => array( 'Speler', 'In de groep' ), 'keeper' => array( 'Keeper', 'Met keeperstrainer' ) ) as $s => $t ) : ?>
										<button type="button" class="pil" data-kies-soort="<?php echo esc_attr( $s ); ?>">
											<span><b><?php echo esc_html( $t[0] ); ?></b><small><?php echo esc_html( $t[1] ); ?></small></span>
										</button>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
							<div class="stapkop"><h3>Welke cyclus?</h3></div>
							<?php
							// Het gewone variatieformulier van het cyclusproduct: cyclus, maten en (op de checkout) het kind blijven werken
							// zoals op de productpagina van de cyclus.
							$pagina_product = $product;
							foreach ( $cycli as $s => $c ) {
								echo '<div class="bestellen cyclus-bestellen" data-alleen-soort="' . esc_attr( $s ) . '">';
								$product = $c; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
								woocommerce_template_single_add_to_cart();
								echo '</div>';
							}
							$product = $pagina_product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
							?>
						</div>
					<?php endif; ?>

					<div data-alleen-vorm="abonnement">
					<div class="vanaf">
						<span data-alleen-periode="maand"><?php echo $per_soort( fn( $g ) => $e( $g['prijs_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <small>per training</small></span>
						<span data-alleen-periode="jaar"><?php echo $per_soort( fn( $g ) => $e( $g['jaar_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?> <small>per jaar (<?php echo $per_soort( fn( $g ) => grovia_abo_prijs_tekst( $g['jaar_prijs_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>)</small></span>
					</div>

					<?php if ( count( $soorten ) > 1 ) : ?>
						<div class="stapkop"><h3>Speler of keeper?</h3></div>
						<div class="pillen twee" role="group" aria-label="Speler of keeper">
							<?php foreach ( array( 'speler' => array( 'Speler', 'In de groep' ), 'keeper' => array( 'Keeper', 'Met keeperstrainer' ) ) as $s => $t ) : ?>
								<button type="button" class="pil" data-kies-soort="<?php echo esc_attr( $s ); ?>">
									<span><b><?php echo esc_html( $t[0] ); ?></b><small><?php echo esc_html( $t[1] ); ?></small></span>
									<span class="prijs"><span data-alleen-periode="maand"><?php echo esc_html( $e( $soorten[ $s ]['prijs_cent'] ) ); ?></span><span data-alleen-periode="jaar"><?php echo esc_html( $e( $soorten[ $s ]['jaar_prijs_cent'] ) ); ?></span></span>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<div class="stapkop"><h3>Hoe wil je betalen?</h3></div>
					<div class="schakel" role="group" aria-label="Hoe wil je betalen">
						<button type="button" class="<?php echo 'maand' === $periode ? 'aan' : ''; ?>" data-kies-periode="maand">Per maand</button><button type="button" class="<?php echo 'jaar' === $periode ? 'aan' : ''; ?>" data-kies-periode="jaar">Per jaar</button>
					</div>

					<div class="stap-1">
						<div class="samenvatting kort">
							<div data-alleen-periode="maand"><?php $totaal( 'maand' ); ?></div>
							<div data-alleen-periode="jaar"><?php $totaal( 'jaar' ); ?></div>
						</div>
						<button type="button" class="knop verder" data-naar-stap-2>Bestellen</button>
						<p class="klein midden">Hierna kies je je kind en de startdatum.</p>
					</div>

					<div class="stap2">
						<?php $startopties = reset( $soorten )['starts']; ?>
						<?php if ( count( $startopties ) > 1 ) : ?>
							<div class="stapkop"><h3>Wanneer start je kind?</h3></div>
							<div class="pillen" role="group" aria-label="Wanneer start je kind">
								<?php foreach ( $startopties as $i => $o ) : ?>
									<button type="button" class="pil<?php echo 0 === $i ? ' aan' : ''; ?>" data-kies-start="<?php echo esc_attr( $o['keuze'] ); ?>">
										<span>
											<b><?php echo esc_html( 'nu' === $o['keuze'] ? 'Zo snel mogelijk' : 'Per 1 ' . grovia_abo_maand_naam( $o['maand'] ) ); ?></b>
											<small><?php echo esc_html( $o['eerste'] ? 'Eerste training ' . grovia_abo_datum_lang( $o['eerste'] ) : 'Nog geen trainingen gepland' ); ?></small>
										</span>
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<div data-alleen-periode="maand">
							<div class="samenvatting">
								<?php foreach ( $soorten as $s => $g ) : ?>
									<?php foreach ( $g['starts'] as $i => $o ) : ?>
										<div data-alleen-soort="<?php echo esc_attr( $s ); ?>" data-alleen-start="<?php echo esc_attr( $o['keuze'] ); ?>"<?php echo $i > 0 ? ' hidden' : ''; ?>>
											<div class="lijn"><span><?php echo esc_html( 'Startbedrag ' . grovia_abo_maand_naam( $o['maand'] ) ); ?><span class="klein"><?php echo esc_html( sprintf( '%d %s × %s', $o['aantal'], 1 === $o['aantal'] ? 'training' : 'trainingen', $e( $g['prijs_cent'] ) ) ); ?></span></span><b><?php echo esc_html( $e( $o['cent'] ) ); ?></b></div>
											<div class="lijn"><span><?php echo esc_html( 'Eerste incasso 1 ' . grovia_abo_maand_naam( $o['eerste_incasso'] ) ); ?><span class="klein"><?php echo esc_html( 'daarna elke 1e: trainingen van die maand × ' . $e( $g['prijs_cent'] ) ); ?></span></span><b><?php echo esc_html( $e( 4 * $g['prijs_cent'] ) . ' of ' . $e( 5 * $g['prijs_cent'] ) ); ?></b></div>
											<div class="lijn totaal"><span>Nu te betalen</span><b><?php echo esc_html( $e( $o['cent'] ) ); ?></b></div>
										</div>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</div>
						</div>

						<div data-alleen-periode="jaar">
							<div class="samenvatting">
								<?php foreach ( $soorten as $s => $g ) : ?>
									<?php foreach ( $g['starts'] as $i => $o ) : ?>
										<div data-alleen-soort="<?php echo esc_attr( $s ); ?>" data-alleen-start="<?php echo esc_attr( $o['keuze'] ); ?>"<?php echo $i > 0 ? ' hidden' : ''; ?>>
											<div class="lijn"><span><?php echo esc_html( 'Jaarabonnement vanaf ' . grovia_abo_datum_lang( $o['jaar_start'] ) ); ?><span class="klein"><?php echo esc_html( sprintf( 'twaalf maanden, %d trainingen × %s', GROVIA_ABO_JAAR_TRAININGEN, $e( $g['jaar_prijs_cent'] ) ) ); ?></span></span><b><?php echo esc_html( $e( $g['jaar_cent'] ) ); ?></b></div>
											<div class="lijn"><span><?php echo esc_html( 'Verlenging ' . grovia_abo_datum_lang( $o['jaar_einde'] ) ); ?><span class="klein">automatisch, tegen de jaarprijs van dat moment; opzeggen kan tot een maand ervoor</span></span><b><?php echo esc_html( $e( $g['jaar_cent'] ) ); ?></b></div>
											<div class="lijn totaal"><span>Nu te betalen</span><b><?php echo esc_html( $e( $g['jaar_cent'] ) ); ?></b></div>
										</div>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</div>
							<?php if ( ! $jaar_kan ) : ?>
								<div class="melding"><div><b>Het jaarabonnement kun je binnenkort afsluiten.</b> Kies voor nu per maand: overstappen naar een jaarabonnement kan altijd.</div></div>
							<?php endif; ?>
						</div>

						<?php if ( ! is_user_logged_in() ) : ?>
							<p class="klein inloggen">Heb je al een account? <a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">Log eerst in</a>, dan staan je kinderen al klaar.</p>
						<?php endif; ?>

						<div class="bestellen"<?php echo $jaar_kan ? '' : ' data-alleen-periode="maand"'; ?>>
							<?php
							// Het formulier hoort meteen bij de gekozen soort (ook zonder JavaScript); daarna het product van de pagina terug.
							$pagina_product = $product;
							$product        = $producten[ $gekozen ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
							woocommerce_template_single_add_to_cart();
							$product = $pagina_product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
							?>
						</div>
						<p class="klein midden" data-alleen-periode="maand">Je betaalt het eerste bedrag met iDEAL. Daarna incasseren we automatisch.</p>
						<?php if ( $jaar_kan ) : ?>
							<p class="klein midden" data-alleen-periode="jaar">Je betaalt het jaar in één keer met iDEAL. Na een jaar incasseren we de verlenging automatisch.</p>
						<?php endif; ?>
					</div>
					</div><!-- data-alleen-vorm=abonnement -->
				</aside>

				<div class="links">
					<p class="quote">Bij de <?php echo esc_html( $naam ); ?> geloven we in beter worden, elke week weer.</p>

					<h2 class="kop">Zo werkt het abonnement</h2>
					<div class="stappen">
						<div class="stap"><div class="nr">1</div><b>Kies je kind</b><p>Speler of keeper, en of je per maand of per jaar betaalt.</p></div>
						<div class="stap"><div class="nr">2</div><b>Eerste betaling via iDEAL</b><p>Daarmee geef je ook toestemming voor de automatische incasso.</p></div>
						<div class="stap"><div class="nr">3</div><b>Elke 1e van de maand</b><p>Schrijven we de trainingen van die maand af. Geen training, niet betalen.</p></div>
					</div>

					<details class="uitklap">
						<summary>
							<span><b>Wat betaal je per maand?</b>
							<small><?php echo esc_html( ( $dag ? 'De academie traint op ' . $dag . '. ' : '' ) . 'Het bedrag hangt af van het aantal trainingen.' ); ?></small></span>
						</summary>
						<div class="schakel ag-schakel" role="group" aria-label="Weergave">
							<button type="button" class="aan" data-weergave="tabel">Tabel</button><button type="button" data-weergave="agenda">Agenda</button>
						</div>
						<table class="maanden" data-blok="tabel">
							<thead><tr><th>Maand</th><th>Trainingen</th><th><?php echo $per_soort( fn( $g, $s ) => ucfirst( $s ) . ', ' . grovia_abo_prijs_tekst( $g['prijs_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></th></tr></thead>
							<tbody>
							<?php foreach ( $maanden as $m ) : ?>
								<tr>
									<td><?php echo esc_html( $m['naam'] ); ?><?php echo $m['zomerstop'] ? '<span class="klein">Zomerstop: geen trainingen, geen incasso</span>' : ''; ?></td>
									<td><?php echo esc_html( $m['aantal'] ); ?>×</td>
									<td><b><?php echo $per_soort( fn( $g ) => $e( $m['aantal'] * $g['prijs_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></b></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<div data-blok="agenda" hidden>
							<div class="ag-rooster">
							<?php foreach ( $maanden as $m ) : ?>
								<?php $kal = grovia_abo_kalender( $m['maand'], $lessen[ $academie ] ?? array(), $vandaag ); ?>
								<div class="ag-maand<?php echo $m['zomerstop'] ? ' ag-zomer' : ''; ?>">
									<div class="ag-titel"><b><?php echo esc_html( $kal['naam'] ); ?></b><span><?php echo esc_html( $m['aantal'] ); ?>× = <b><?php echo $per_soort( fn( $g ) => $e( $m['aantal'] * $g['prijs_cent'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></b></span></div>
									<div class="ag-raster">
										<?php foreach ( array( 'ma', 'di', 'wo', 'do', 'vr', 'za', 'zo' ) as $k ) : ?>
											<span class="ag-kop"><?php echo esc_html( $k ); ?></span>
										<?php endforeach; ?>
										<?php foreach ( array_merge( ...$kal['weken'] ) as $v ) : ?>
											<?php
											if ( null === $v ) {
												echo '<span></span>';
												continue;
											}
											$kl = array( 'ag-dag' );
											if ( $v['training'] ) {
												$kl[] = 'ag-training';
												if ( $v['geweest'] ) {
													$kl[] = 'ag-geweest';
												}
											}
											if ( $v['vandaag'] ) {
												$kl[] = 'ag-vandaag';
											}
											printf( '<span class="%s"%s>%d</span>', esc_attr( implode( ' ', $kl ) ), $v['training'] ? ' title="Training"' : '', (int) $v['dag'] );
											?>
										<?php endforeach; ?>
									</div>
									<?php if ( $m['zomerstop'] ) : ?>
										<div class="ag-noot">Zomerstop: geen trainingen, geen incasso</div>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
							</div>
							<div class="ag-legenda"><span><i class="ag-dag ag-training"></i>Training</span><span><i class="ag-dag ag-vandaag"></i>Vandaag</span></div>
						</div>
					</details>

					<h2 class="kop">Veelgestelde vragen</h2>
					<div class="faq">
						<?php foreach ( $faq as $vraag => $antwoord ) : ?>
							<details><summary><?php echo esc_html( $vraag ); ?></summary><p><?php echo esc_html( $antwoord ); ?></p></details>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
( function () {
	var pagina = document.querySelector( '.grovia-abo-pagina' );
	var soorten = JSON.parse( pagina.dataset.soorten );
	var formulier = pagina.querySelector( '.bestellen:not(.cyclus-bestellen) form.cart' );

	// Subscriptions zet de knoptekst in de browser op zijn eigen tekst ("Add to cart"); geef hem die van de server.
	var knop = formulier && formulier.querySelector( '.single_add_to_cart_button' );
	var omhulsel = formulier && formulier.querySelector( '.wcsatt-options-wrapper' );
	if ( knop && omhulsel ) { omhulsel.setAttribute( 'data-sign_up_text', knop.textContent ); }

	function knoppen( attr, waarde ) {
		pagina.querySelectorAll( '[' + attr + ']' ).forEach( function ( k ) { k.classList.toggle( 'aan', k.getAttribute( attr ) === waarde ); } );
	}

	// De plannen in het formulier (keuzelijst of keuzerondjes): onthoud per optie of het het maand- of jaarplan is.
	// "0" is eenmalig kopen en blijft staan. De keuze maken de knoppen van de pagina; de eigen keuze van Subscriptions
	// is dan verborgen (zonder JavaScript blijft die zichtbaar).
	function planOpties() {
		var uit = [];
		if ( ! formulier ) { return uit; }
		formulier.querySelectorAll( '[name^="convert_to_sub_"]' ).forEach( function ( v ) {
			( 'SELECT' === v.tagName ? Array.prototype.slice.call( v.options ) : [ v ] ).forEach( function ( o ) { uit.push( o ); } );
		} );
		return uit;
	}
	var begin = soorten[ pagina.dataset.soort ];
	planOpties().forEach( function ( o ) {
		if ( begin && o.value && o.value !== '0' ) { o.dataset.periode = begin.jaarplan && o.value === begin.jaarplan ? 'jaar' : 'maand'; }
	} );
	pagina.classList.add( 'met-js' );

	// Het formulier bestelt het product van de gekozen soort: add-to-cart en het plan (convert_to_sub_<id>).
	function zetProduct( soort ) {
		var nieuw = soorten[ soort ];
		if ( ! formulier || ! nieuw ) { return; }
		formulier.querySelectorAll( '[name="add-to-cart"]' ).forEach( function ( v ) { v.value = nieuw.id; } );
		formulier.querySelectorAll( '[name^="convert_to_sub_"]' ).forEach( function ( v ) { v.name = 'convert_to_sub_' + nieuw.id; } );
		planOpties().forEach( function ( o ) {
			if ( 'jaar' === o.dataset.periode && nieuw.jaarplan ) { o.value = nieuw.jaarplan; }
			if ( 'maand' === o.dataset.periode && nieuw.plan ) { o.value = nieuw.plan; }
		} );
		zetPlan( pagina.dataset.periode );
	}

	// GRO-125: per maand of per jaar kiest het plan in het formulier.
	function zetPlan( periode ) {
		planOpties().forEach( function ( o ) {
			if ( o.dataset.periode !== periode ) { return; }
			if ( 'OPTION' === o.tagName ) { o.parentNode.value = o.value; } else { o.checked = true; }
			( 'OPTION' === o.tagName ? o.parentNode : o ).dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
	}

	function kiesSoort( soort ) {
		pagina.dataset.soort = soort;
		knoppen( 'data-kies-soort', soort );
		zetProduct( soort );
	}

	pagina.querySelectorAll( '[data-kies-soort]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () { kiesSoort( k.dataset.kiesSoort ); } );
	} );
	pagina.querySelectorAll( '[data-kies-periode]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () {
			pagina.dataset.periode = k.dataset.kiesPeriode;
			knoppen( 'data-kies-periode', k.dataset.kiesPeriode );
			zetPlan( k.dataset.kiesPeriode );
		} );
	} );
	// GRO-146: Abonnement of Per cyclus. De keuze komt in de adresbalk, zodat terug en delen dezelfde vorm tonen.
	pagina.querySelectorAll( '[data-kies-vorm]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () {
			pagina.dataset.vorm = k.dataset.kiesVorm;
			knoppen( 'data-kies-vorm', k.dataset.kiesVorm );
			if ( window.history && history.replaceState ) {
				var url = new URL( window.location.href );
				if ( 'cyclus' === k.dataset.kiesVorm ) { url.searchParams.set( 'vorm', 'cyclus' ); } else { url.searchParams.delete( 'vorm' ); }
				history.replaceState( null, '', url );
			}
		} );
	} );
	pagina.querySelectorAll( '[data-weergave]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () {
			knoppen( 'data-weergave', k.dataset.weergave );
			pagina.querySelectorAll( '[data-blok]' ).forEach( function ( b ) { b.hidden = b.dataset.blok !== k.dataset.weergave; } );
		} );
	} );

	// GRO-134: de gekozen start gaat mee in het formulier (zonder JavaScript: "nu").
	var startveld = null;
	if ( formulier ) {
		startveld = document.createElement( 'input' );
		startveld.type = 'hidden';
		startveld.name = 'grovia_abo_start';
		startveld.value = 'nu';
		formulier.appendChild( startveld );
	}
	function kiesStart( keuze ) {
		if ( startveld ) { startveld.value = keuze; }
		knoppen( 'data-kies-start', keuze );
		pagina.querySelectorAll( '[data-alleen-start]' ).forEach( function ( b ) { b.hidden = b.dataset.alleenStart !== keuze; } );
	}
	pagina.querySelectorAll( '[data-kies-start]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () { kiesStart( k.dataset.kiesStart ); } );
	} );

	// GRO-141: eerst de keuzes, met Bestellen gaan kind, start en bedragen open (zonder JavaScript staat alles open).
	pagina.querySelectorAll( '[data-naar-stap-2]' ).forEach( function ( k ) {
		k.addEventListener( 'click', function () {
			pagina.classList.add( 'stap-2' );
			var stap = pagina.querySelector( '.stap2' );
			var veld = stap && stap.querySelector( 'select, input:not([type=hidden])' );
			if ( stap ) { stap.scrollIntoView( { behavior: 'smooth', block: 'start' } ); }
			if ( veld ) { veld.focus( { preventScroll: true } ); }
		} );
	} );

	kiesSoort( pagina.dataset.soort );
} )();
</script>
<?php
get_footer();
