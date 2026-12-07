<?php
/**
 * Kindprofielen in WordPress (GRO-109): opslag bij de ouder, kiezen op de productpagina en de pagina "Kinderen"
 * in Mijn account. Voorlopig staan de profielen in user meta `grovia_kinderen`; de tabel `kind` in de beheerapp
 * wordt later de bron (GRO-117), WordPress een kopie.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_KINDEREN_META = 'grovia_kinderen';
const GROVIA_ABO_NONCE         = 'grovia_kind';

/** De kinderen van een ouder (lege lijst zonder account). */
function grovia_abo_kinderen( int $user_id ): array {
	if ( $user_id <= 0 ) {
		return array();
	}
	$kinderen = get_user_meta( $user_id, GROVIA_ABO_KINDEREN_META, true );
	return is_array( $kinderen ) ? array_values( $kinderen ) : array();
}

function grovia_abo_kinderen_opslaan( int $user_id, array $kinderen ): void {
	update_user_meta( $user_id, GROVIA_ABO_KINDEREN_META, array_values( $kinderen ) );
}

/** Opgeschoonde waarde uit het verzoek. */
function grovia_abo_invoer( string $sleutel ): string {
	return sanitize_text_field( wp_unslash( $_REQUEST[ $sleutel ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
}

/**
 * Het kind uit het productformulier: een gekozen eigen kind (met id) of een nieuw kind (naam en geboortedatum).
 *
 * @return array{fout:?string,kind:array}
 */
function grovia_abo_kind_uit_formulier(): array {
	$id = grovia_abo_invoer( 'grovia_abo_kind_id' );
	if ( '' !== $id && 'nieuw' !== $id ) {
		$kind = null;
		if ( is_user_logged_in() && wp_verify_nonce( grovia_abo_invoer( 'grovia_abo_kind_nonce' ), GROVIA_ABO_NONCE ) ) {
			$kind = grovia_abo_kind_zoek( grovia_abo_kinderen( get_current_user_id() ), $id );
		}
		if ( null === $kind ) {
			return array( 'fout' => 'Kies een van je eigen kinderen.', 'kind' => array() );
		}
		return array(
			'fout' => null,
			'kind' => array( 'id' => $kind['id'], 'naam' => $kind['naam'], 'geboortedatum' => $kind['geboortedatum'] ),
		);
	}
	$naam          = grovia_abo_invoer( 'grovia_abo_kind_naam' );
	$geboortedatum = grovia_abo_invoer( 'grovia_abo_kind_geboortedatum' );
	return array(
		'fout' => grovia_abo_kind_fout( $naam, $geboortedatum, wp_date( 'Y-m-d' ) ),
		'kind' => array( 'naam' => $naam, 'geboortedatum' => $geboortedatum ),
	);
}

/**
 * Bij het afrekenen: het kind van deze regel in het profiel van de ouder zetten (of bijwerken met de vereniging en
 * het team van deze bestelling) en de vaste id teruggeven. Zonder account: ''.
 */
function grovia_abo_kind_in_profiel( int $user_id, array $regel ): string {
	if ( $user_id <= 0 || empty( $regel['grovia_abo_kind'] ) ) {
		return '';
	}
	$kind     = $regel['grovia_abo_kind'];
	$kinderen = grovia_abo_kinderen( $user_id );
	$club     = array(
		'vereniging' => (string) ( $regel['grovia_vereniging'] ?? '' ),
		'team'       => (string) ( $regel['grovia_team'] ?? '' ),
	);
	$bestaand = isset( $kind['id'] ) ? grovia_abo_kind_zoek( $kinderen, (string) $kind['id'] ) : null;
	if ( null !== $bestaand ) {
		$velden = array_merge( $bestaand, array_filter( $club, 'strlen' ) );
		grovia_abo_kinderen_opslaan( $user_id, grovia_abo_kind_wijzigen( $kinderen, $bestaand['id'], $velden ) );
		return $bestaand['id'];
	}
	[ $kinderen, $id ] = grovia_abo_kind_toevoegen(
		$kinderen,
		array( 'naam' => $kind['naam'], 'geboortedatum' => $kind['geboortedatum'] ) + $club,
		wp_generate_uuid4()
	);
	grovia_abo_kinderen_opslaan( $user_id, $kinderen );
	return $id;
}

/** Ids van kinderen met een abonnement dat nog loopt (actief, in de wacht, of opgezegd maar nog niet afgelopen). */
function grovia_abo_kind_ids_met_abonnement( int $user_id ): array {
	if ( ! function_exists( 'wcs_get_users_subscriptions' ) ) {
		return array();
	}
	$ids = array();
	foreach ( wcs_get_users_subscriptions( $user_id ) as $abonnement ) {
		if ( ! $abonnement->has_status( array( 'active', 'on-hold', 'pending', 'pending-cancel' ) ) ) {
			continue;
		}
		foreach ( $abonnement->get_items() as $item ) {
			$id = (string) $item->get_meta( '_grovia_kind_id' );
			if ( '' !== $id ) {
				$ids[] = $id;
			}
		}
	}
	return array_values( array_unique( $ids ) );
}

/** Heeft dit kind al een lopend abonnement op dit product? */
function grovia_abo_kind_heeft_abonnement( int $user_id, string $kind_id, int $product_id ): bool {
	if ( $user_id <= 0 || '' === $kind_id || ! function_exists( 'wcs_get_users_subscriptions' ) ) {
		return false;
	}
	foreach ( wcs_get_users_subscriptions( $user_id ) as $abonnement ) {
		if ( ! $abonnement->has_status( array( 'active', 'on-hold', 'pending', 'pending-cancel' ) ) ) {
			continue;
		}
		foreach ( $abonnement->get_items() as $item ) {
			if ( (string) $item->get_meta( '_grovia_kind_id' ) === $kind_id && (int) $item->get_product_id() === $product_id ) {
				return true;
			}
		}
	}
	return false;
}

/* ---------- Productpagina ---------- */

/** Kies een eigen kind of vul een nieuw kind in. Zonder kinderen (of niet ingelogd) alleen de velden. */
function grovia_abo_kindkeuze_tonen( array $kinderen ): void {
	echo '<div class="grovia-formulier-velden grovia-abo-kind">';
	echo '<div class="grovia-formulier-title">Voor welk kind is dit abonnement?</div>';
	if ( $kinderen ) {
		wp_nonce_field( GROVIA_ABO_NONCE, 'grovia_abo_kind_nonce' );
		echo '<p class="form-row form-row-wide"><label for="grovia_abo_kind_id">Kind <span class="required">*</span></label>';
		echo '<select name="grovia_abo_kind_id" id="grovia_abo_kind_id">';
		foreach ( $kinderen as $kind ) {
			printf(
				'<option value="%s" data-vereniging="%s" data-team="%s">%s</option>',
				esc_attr( $kind['id'] ),
				esc_attr( $kind['vereniging'] ),
				esc_attr( $kind['team'] ),
				esc_html( $kind['naam'] )
			);
		}
		echo '<option value="nieuw">+ Nieuw kind</option></select></p>';
	}
	echo '<div class="grovia-abo-nieuw-kind"' . ( $kinderen ? ' hidden' : '' ) . '>';
	echo '<p class="form-row form-row-first"><label for="grovia_abo_kind_naam">Naam kind <span class="required">*</span></label>';
	echo '<input type="text" name="grovia_abo_kind_naam" id="grovia_abo_kind_naam" placeholder="Bijv. Sam de Vries"' . ( $kinderen ? '' : ' required' ) . ' /></p>';
	echo '<p class="form-row form-row-last"><label for="grovia_abo_kind_geboortedatum">Geboortedatum kind <span class="required">*</span></label>';
	echo '<input type="date" name="grovia_abo_kind_geboortedatum" id="grovia_abo_kind_geboortedatum"' . ( $kinderen ? '' : ' required' ) . ' /></p>';
	echo '</div></div>';
	if ( $kinderen ) {
		// Nieuw kind: velden tonen en verplicht maken. Bestaand kind: vereniging en team uit het profiel invullen.
		?>
		<script>
		( function () {
			var keuze = document.getElementById( 'grovia_abo_kind_id' );
			if ( ! keuze ) { return; }
			var blok = document.querySelector( '.grovia-abo-nieuw-kind' );
			function bij() {
				var nieuw = keuze.value === 'nieuw';
				blok.hidden = ! nieuw;
				blok.querySelectorAll( 'input' ).forEach( function ( v ) { v.required = nieuw; } );
				var optie = keuze.options[ keuze.selectedIndex ];
				if ( ! nieuw ) {
					[ [ 'grovia_vereniging', 'vereniging' ], [ 'grovia_team', 'team' ] ].forEach( function ( p ) {
						var veld = document.getElementById( p[0] );
						if ( veld && optie.dataset[ p[1] ] ) { veld.value = optie.dataset[ p[1] ]; }
					} );
				}
			}
			keuze.addEventListener( 'change', bij );
			bij();
		} )();
		</script>
		<?php
	}
}

/* ---------- Mijn account: Kinderen ---------- */

add_action(
	'init',
	function () {
		add_rewrite_endpoint( 'kinderen', EP_ROOT | EP_PAGES );
		if ( get_option( 'grovia_abo_rewrite' ) !== 'kinderen-1' ) {
			flush_rewrite_rules( false );
			update_option( 'grovia_abo_rewrite', 'kinderen-1' );
		}
	}
);

add_filter( 'woocommerce_get_query_vars', fn( $vars ) => $vars + array( 'kinderen' => 'kinderen' ) );
add_filter( 'woocommerce_endpoint_kinderen_title', fn() => 'Kinderen' );

add_filter(
	'woocommerce_account_menu_items',
	function ( $items ) {
		$uit = array();
		foreach ( $items as $sleutel => $label ) {
			$uit[ $sleutel ] = $label;
			if ( 'dashboard' === $sleutel ) {
				$uit['kinderen'] = 'Kinderen';
			}
		}
		return isset( $uit['kinderen'] ) ? $uit : array( 'kinderen' => 'Kinderen' ) + $uit;
	}
);

/* Opslaan en verwijderen: alleen eigen kinderen, met nonce. */
add_action(
	'template_redirect',
	function () {
		if ( ! is_user_logged_in() || empty( $_POST['grovia_kind_actie'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$terug = wc_get_account_endpoint_url( 'kinderen' );
		if ( ! wp_verify_nonce( grovia_abo_invoer( 'grovia_kind_nonce' ), GROVIA_ABO_NONCE ) ) {
			wc_add_notice( 'Er ging iets mis. Probeer het opnieuw.', 'error' );
			wp_safe_redirect( $terug );
			exit;
		}
		$user_id  = get_current_user_id();
		$kinderen = grovia_abo_kinderen( $user_id );
		$id       = grovia_abo_invoer( 'grovia_kind_id' );
		$actie    = grovia_abo_invoer( 'grovia_kind_actie' );

		if ( 'verwijderen' === $actie ) {
			$nieuw = grovia_abo_kind_verwijderen( $kinderen, $id, grovia_abo_kind_ids_met_abonnement( $user_id ) );
			if ( null === grovia_abo_kind_zoek( $kinderen, $id ) ) {
				wc_add_notice( 'Dit kind hoort niet bij jouw account.', 'error' );
			} elseif ( null === $nieuw ) {
				wc_add_notice( 'Dit kind kan niet verwijderd worden. Een kind met een lopend abonnement blijft staan.', 'error' );
			} else {
				grovia_abo_kinderen_opslaan( $user_id, $nieuw );
				wc_add_notice( 'Het kind is verwijderd.' );
			}
			wp_safe_redirect( $terug );
			exit;
		}

		$velden = array();
		foreach ( GROVIA_ABO_PROFIELVELDEN as $veld ) {
			$velden[ $veld ] = grovia_abo_invoer( 'grovia_kind_' . $veld );
		}
		$fout = grovia_abo_kind_velden_fout( $velden, wp_date( 'Y-m-d' ) );
		if ( null !== $fout ) {
			wc_add_notice( $fout, 'error' );
			wp_safe_redirect( add_query_arg( '' === $id ? array( 'nieuw' => 1 ) : array( 'bewerk' => $id ), $terug ) );
			exit;
		}
		if ( '' === $id ) {
			[ $kinderen ] = grovia_abo_kind_toevoegen( $kinderen, $velden, wp_generate_uuid4() );
		} else {
			$kinderen = grovia_abo_kind_wijzigen( $kinderen, $id, $velden );
			if ( null === $kinderen ) {
				wc_add_notice( 'Dit kind hoort niet bij jouw account.', 'error' );
				wp_safe_redirect( $terug );
				exit;
			}
		}
		grovia_abo_kinderen_opslaan( $user_id, $kinderen );
		wc_add_notice( 'Opgeslagen.' );
		wp_safe_redirect( $terug );
		exit;
	}
);

/** Formulier voor een nieuw of bestaand kind. */
function grovia_abo_kindformulier( ?array $kind ): void {
	$k = $kind ?? array_fill_keys( GROVIA_ABO_PROFIELVELDEN, '' );
	echo '<div class="vlak">';
	echo '<h2>' . esc_html( $kind ? $kind['naam'] . ' wijzigen' : 'Kind toevoegen' ) . '</h2>';
	echo '<form method="post" class="grovia-kindform">';
	wp_nonce_field( GROVIA_ABO_NONCE, 'grovia_kind_nonce' );
	echo '<input type="hidden" name="grovia_kind_actie" value="opslaan">';
	echo '<input type="hidden" name="grovia_kind_id" value="' . esc_attr( $kind['id'] ?? '' ) . '">';
	$velden = array(
		'naam'          => array( 'Naam', 'text', 'Voornaam en achternaam' ),
		'geboortedatum' => array( 'Geboortedatum', 'date', '' ),
		'vereniging'    => array( 'Vereniging', 'text', 'Bijv. Kolping Boys' ),
		'team'          => array( 'Team', 'text', 'Bijv. JO9-2' ),
	);
	foreach ( $velden as $veld => [ $label, $type, $voorbeeld ] ) {
		printf(
			'<label class="veld" for="grovia_kind_%1$s">%2$s</label><input class="veld" type="%3$s" id="grovia_kind_%1$s" name="grovia_kind_%1$s" value="%4$s" placeholder="%5$s" required>',
			esc_attr( $veld ),
			esc_html( $label ),
			esc_attr( $type ),
			esc_attr( $k[ $veld ] ),
			esc_attr( $voorbeeld )
		);
	}
	echo '<div class="acties"><button type="submit" class="knop klein">Opslaan</button>';
	echo '<a class="knop klein licht" href="' . esc_url( wc_get_account_endpoint_url( 'kinderen' ) ) . '">Annuleren</a></div>';
	echo '</form></div>';
}

add_action(
	'woocommerce_account_kinderen_endpoint',
	function () {
		$user_id  = get_current_user_id();
		$kinderen = grovia_abo_kinderen( $user_id );
		$met_abo  = grovia_abo_kind_ids_met_abonnement( $user_id );
		$bewerk   = grovia_abo_invoer( 'bewerk' );

		echo '<div class="grovia-abo">';
		if ( isset( $_GET['nieuw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			grovia_abo_kindformulier( null );
			echo '</div>';
			return;
		}
		if ( '' !== $bewerk ) {
			$kind = grovia_abo_kind_zoek( $kinderen, $bewerk ); // eigenaarscontrole: alleen eigen kinderen
			if ( null === $kind ) {
				echo '<div class="melding"><div>Dit kind hoort niet bij jouw account.</div></div></div>';
				return;
			}
			grovia_abo_kindformulier( $kind );
			echo '</div>';
			return;
		}

		echo '<h2 class="titel">Kinderen</h2>';
		echo '<p class="sub">Elk kind heeft een eigen abonnement. Bij het afsluiten van een abonnement kies je het kind uit deze lijst.</p>';
		if ( ! $kinderen ) {
			echo '<div class="vlak" style="margin-top:16px"><p class="sub">Je hebt nog geen kinderen toegevoegd.</p></div>';
		}
		echo '<div class="rij rij-3">';
		foreach ( $kinderen as $kind ) {
			$heeft_abo = in_array( $kind['id'], $met_abo, true );
			echo '<div class="vlak kindkaart">';
			printf(
				'<div class="kindkop"><span class="avatar">%s</span><span><b>%s</b><span class="klein">%s %s</span></span></div>',
				esc_html( mb_strtoupper( mb_substr( $kind['naam'], 0, 1 ) ) ),
				esc_html( $kind['naam'] ),
				esc_html( $kind['vereniging'] ),
				esc_html( $kind['team'] )
			);
			echo '<div>' . ( $heeft_abo ? '<span class="badge goed">Abonnement</span>' : '<span class="badge">Geen abonnement</span>' ) . '</div>';
			echo '<span class="sub">Geboren ' . esc_html( grovia_abo_datum_nl( $kind['geboortedatum'] ) ) . '</span>';
			echo '<div class="acties"><a class="knop klein licht" href="' . esc_url( add_query_arg( 'bewerk', $kind['id'], wc_get_account_endpoint_url( 'kinderen' ) ) ) . '">Wijzigen</a>';
			if ( ! $heeft_abo ) {
				echo '<form method="post" onsubmit="return confirm(\'Dit kind verwijderen?\')">';
				wp_nonce_field( GROVIA_ABO_NONCE, 'grovia_kind_nonce' );
				echo '<input type="hidden" name="grovia_kind_actie" value="verwijderen"><input type="hidden" name="grovia_kind_id" value="' . esc_attr( $kind['id'] ) . '">';
				echo '<button type="submit" class="knop klein gevaar">Verwijderen</button></form>';
			}
			echo '</div></div>';
		}
		echo '</div>';
		echo '<div class="acties"><a class="knop klein" href="' . esc_url( add_query_arg( 'nieuw', 1, wc_get_account_endpoint_url( 'kinderen' ) ) ) . '">+ Kind toevoegen</a></div>';
		echo '</div>';
	}
);

/* Stijl (uit de mock-up, alleen binnen .grovia-abo en de kindkeuze) op Mijn account en productpagina's. */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ( function_exists( 'is_account_page' ) && is_account_page() ) || ( function_exists( 'is_product' ) && is_product() ) ) {
			wp_enqueue_style( 'grovia-abonnementen', plugins_url( 'assets/grovia-abonnementen.css', __FILE__ ), array(), '0.4.1' );
		}
	}
);
