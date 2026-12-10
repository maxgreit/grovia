<?php
/**
 * Mijn account (GRO-111): overzicht met de volgende incasso, kindpagina met abonnement, trainingen en betalingen,
 * en overal "€ 12,75 per training" in plaats van het basisbedrag. Alles per ouder, via de vaste kind-id.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_ACADEMIE_NAMEN = array(
	'KA'  => 'Kolping Academie',
	'SU'  => 'Schagen United Academie',
	'SVW' => "SVW'27 Academie",
);
const GROVIA_ABO_LOPEND = array( 'active', 'on-hold', 'pending', 'pending-cancel' );

/** Het abonnement van dit kind: het lopende, anders het laatste. Null als er geen is. */
function grovia_abo_kind_abonnement( int $user_id, string $kind_id ) {
	if ( ! function_exists( 'wcs_get_users_subscriptions' ) || '' === $kind_id ) {
		return null;
	}
	$gevonden = null;
	foreach ( wcs_get_users_subscriptions( $user_id ) as $abonnement ) {
		foreach ( $abonnement->get_items() as $item ) {
			if ( (string) $item->get_meta( '_grovia_kind_id' ) !== $kind_id ) {
				continue;
			}
			if ( $abonnement->has_status( GROVIA_ABO_LOPEND ) ) {
				return $abonnement;
			}
			$gevonden = $gevonden ?? $abonnement;
		}
	}
	return $gevonden;
}

/** Academie, soort en prijs van het abonnementsproduct in een abonnement, en of het een jaarabonnement is (GRO-125). */
function grovia_abo_abonnement_info( $abonnement ): ?array {
	foreach ( $abonnement->get_items() as $item ) {
		$abo = grovia_abo_product( $item->get_product() );
		if ( null !== $abo ) {
			return $abo + array( 'jaar' => grovia_abo_is_jaar( $abonnement ) );
		}
	}
	return null;
}

/** Prijs als tekst: "€ 12,75 per training, elke 1e van de maand" of "€ 460,00 per jaar (40 × € 11,50)". */
function grovia_abo_prijs_tekst_voor( array $abo, bool $jaar ): string {
	return $jaar ? grovia_abo_jaar_tekst( $abo ) : grovia_abo_prijs_per_maand_tekst( $abo['prijs_cent'] );
}

/** De gekozen startdatum (Y-m-d, GRO-134), anders de startdatum van het abonnement; '' als er geen is. */
function grovia_abo_startdatum_van( $abonnement ): string {
	foreach ( $abonnement->get_items() as $item ) {
		$start = (string) $item->get_meta( '_grovia_start' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) ) {
			return $start;
		}
	}
	return $abonnement->get_time( 'start' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'start' ) ) : '';
}

/** Alles wat Mijn account van een kind laat zien. */
function grovia_abo_kind_gegevens( int $user_id, array $kind ): array {
	$abonnement = grovia_abo_kind_abonnement( $user_id, $kind['id'] );
	$info       = $abonnement ? grovia_abo_abonnement_info( $abonnement ) : null;
	$volgende   = '';
	$verwacht   = null;
	// Mislukte incasso (GRO-110): de order die nog betaald moet worden. Zolang die openstaat, volgt er geen incasso.
	$open       = $abonnement && $info ? grovia_abo_open_order( $abonnement ) : null;
	if ( $abonnement && $info && ! $open && $abonnement->has_status( array( 'active', 'on-hold', 'pending' ) ) ) {
		$ts = $abonnement->get_time( 'next_payment' );
		if ( $ts ) {
			$volgende = wp_date( 'Y-m-d', $ts );
			if ( ! empty( $info['jaar'] ) ) {
				// Jaarabonnement (GRO-125): de verlenging is 40 × de jaarprijs.
				$verwacht = array(
					'aantal' => GROVIA_ABO_JAAR_TRAININGEN,
					'cent'   => grovia_abo_jaar_cent( $info ),
					'tekst'  => grovia_abo_jaar_tekst( $info ),
				);
			} else {
				// Trainingen in een goedgekeurde pauze tellen niet mee (GRO-112).
				$verwacht = grovia_abo_verwacht( grovia_abo_lessen_voor( $abonnement, $info['academie'] ), $info['academie'], substr( $volgende, 0, 7 ), $info['prijs_cent'] );
			}
		}
	}
	// De lopende of eerstvolgende goedgekeurde pauze, zodat de ouder hem overal ziet.
	$pauze = null;
	if ( $abonnement && $info ) {
		$vandaag = wp_date( 'Y-m-d' );
		foreach ( grovia_abo_pauzes_van( $abonnement ) as $p ) {
			if ( 'goedgekeurd' === $p['status'] && $p['tot'] >= $vandaag && ( null === $pauze || $p['van'] < $pauze['van'] ) ) {
				$pauze = $p;
			}
		}
	}
	$status = grovia_abo_status( $abonnement ? $abonnement->get_status() : '' );
	if ( $open ) {
		$status = array( 'Niet betaald', 'let' );
	} elseif ( $pauze && 'nu' === grovia_abo_pauze_fase( $pauze, wp_date( 'Y-m-d' ) ) && $abonnement->has_status( 'active' ) ) {
		$status = array( 'Gepauzeerd', 'oranje' );
	} elseif ( $abonnement && $abonnement->has_status( 'active' ) && $abonnement->get_time( 'end' ) ) {
		$status = array( 'Opgezegd', 'let' );
	}
	return array(
		'kind'       => $kind,
		'naam'       => $kind['naam'],
		'abonnement' => $abonnement,
		'info'       => $info,
		'status'     => $status,
		'pauze'      => $pauze,
		'volgende'   => $volgende,
		'verwacht'   => $verwacht,
		'open'       => $open ? grovia_abo_open_order_info( $open ) : null,
	);
}

/** Melding met knop Nu betalen bij een mislukte incasso (GRO-110). */
function grovia_abo_open_melding( array $g, bool $met_naam ): string {
	$o = $g['open'];
	return sprintf(
		'<div class="melding" style="margin-top:10px"><div><b>%s%s</b> Betaal het bedrag met iDEAL; daarna loopt het abonnement weer door. Tot die tijd wordt er niets afgeschreven.</div><a class="knop klein" href="%s">Nu betalen</a></div>',
		$met_naam ? esc_html( $g['naam'] ) . ': ' : '',
		esc_html( $met_naam ? lcfirst( grovia_abo_incasso_tekst( $o['maand'], $o['cent'], $o['storno'] ) ) : grovia_abo_incasso_tekst( $o['maand'], $o['cent'], $o['storno'] ) ),
		esc_url( $o['url'] )
	);
}

/** Korte regel onder een kind: "Speler · Kolping Academie · € 12,75 per training". */
function grovia_abo_kind_regel( array $g ): string {
	if ( ! $g['info'] ) {
		return 'Nog geen abonnement';
	}
	$prijs = empty( $g['info']['jaar'] ) ? grovia_abo_prijs_tekst( $g['info']['prijs_cent'] ) : grovia_abo_jaar_tekst( $g['info'] );
	return sprintf( '%s · %s · %s', ucfirst( $g['info']['soort'] ), GROVIA_ABO_ACADEMIE_NAMEN[ $g['info']['academie'] ] ?? $g['info']['academie'], $prijs );
}

function grovia_abo_badge( array $status ): string {
	return '<span class="badge' . ( $status[1] ? ' ' . esc_attr( $status[1] ) : '' ) . '">' . esc_html( $status[0] ) . '</span>';
}

function grovia_abo_kindpagina_url( string $kind_id ): string {
	return add_query_arg( 'kind', $kind_id, wc_get_account_endpoint_url( 'kinderen' ) );
}

/** Kaart van een kind (overzicht en Kinderen). */
function grovia_abo_kindkaart( array $g, bool $met_acties = false, bool $met_abo_blokkade = false ): void {
	$kind = $g['kind'];
	// Clubkleuren van de academie van het kind (GRO-142).
	if ( $g['info'] ) {
		echo '<div class="vlak kindkaart aca" style="' . esc_attr( grovia_abo_academie_css_vars( $g['info']['academie'] ) ) . '">';
	} else {
		echo '<div class="vlak kindkaart">';
	}
	printf(
		'<a class="kindkop" href="%s"><span class="avatar">%s</span><span><b>%s</b><span class="klein">%s %s</span></span></a>',
		esc_url( grovia_abo_kindpagina_url( $kind['id'] ) ),
		esc_html( mb_strtoupper( mb_substr( $kind['naam'], 0, 1 ) ) ),
		esc_html( $kind['naam'] ),
		esc_html( $kind['vereniging'] ),
		esc_html( $kind['team'] )
	);
	echo '<div>' . grovia_abo_badge( $g['status'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<span class="sub">' . esc_html( grovia_abo_kind_regel( $g ) ) . '</span>';
	if ( $g['pauze'] ) {
		echo '<span class="klein pauze-tekst">' . esc_html( grovia_abo_pauze_tekst( $g['pauze'] ) ) . '</span>';
	}
	if ( $g['open'] ) {
		echo '<span class="klein">' . esc_html( grovia_abo_incasso_tekst( $g['open']['maand'], $g['open']['cent'], $g['open']['storno'] ) ) . '</span>';
	}
	if ( $g['volgende'] ) {
		echo '<span class="klein">' . esc_html( empty( $g['info']['jaar'] ) ? 'Volgende incasso' : 'Verlenging' ) . ' ' . esc_html( grovia_abo_datum_lang( $g['volgende'] ) ) . ', verwacht ' . esc_html( grovia_abo_euro( $g['verwacht']['cent'] ) ) . '</span>';
	}
	echo '<div class="acties">';
	if ( $g['open'] ) {
		echo '<a class="knop klein" href="' . esc_url( $g['open']['url'] ) . '">Nu betalen</a>';
	}
	echo '<a class="knop klein licht" href="' . esc_url( grovia_abo_kindpagina_url( $kind['id'] ) ) . '">Bekijk</a>';
	if ( $met_acties ) {
		echo '<a class="knop klein licht" href="' . esc_url( add_query_arg( 'bewerk', $kind['id'], wc_get_account_endpoint_url( 'kinderen' ) ) ) . '">Wijzigen</a>';
		if ( ! $met_abo_blokkade ) {
			echo '<form method="post" onsubmit="return confirm(\'Dit kind verwijderen?\')">';
			wp_nonce_field( GROVIA_ABO_NONCE, 'grovia_kind_nonce' );
			echo '<input type="hidden" name="grovia_kind_actie" value="verwijderen"><input type="hidden" name="grovia_kind_id" value="' . esc_attr( $kind['id'] ) . '">';
			echo '<button type="submit" class="knop klein gevaar">Verwijderen</button></form>';
		}
	}
	echo '</div></div>';
}

/* ---------- Overzicht (dashboard van Mijn account) ---------- */

function grovia_abo_overzicht_tonen(): void {
	$user_id  = get_current_user_id();
	$gegevens = array_map( fn( $k ) => grovia_abo_kind_gegevens( $user_id, $k ), grovia_abo_kinderen( $user_id ) );
	$incasso  = grovia_abo_volgende_incasso( $gegevens );
	$lopend   = count( array_filter( $gegevens, fn( $g ) => $g['abonnement'] && $g['abonnement']->has_status( GROVIA_ABO_LOPEND ) ) );
	$let_op   = array_filter( $gegevens, fn( $g ) => $g['abonnement'] && $g['abonnement']->has_status( array( 'on-hold', 'pending' ) ) );

	// De begroeting staat in de titelbalk (GRO-142).
	echo '<div class="grovia-abo">';
	echo '<h2 class="titel">Overzicht</h2>';
	printf(
		'<p class="sub">%s</p>',
		esc_html( $lopend ? sprintf( '%d %s.', $lopend, 1 === $lopend ? 'lopend abonnement' : 'lopende abonnementen' ) : 'Je hebt nog geen abonnement.' )
	);

	echo '<div class="rij">';
	echo '<div class="vlak incasso"><span class="klein">Volgende incasso</span>';
	if ( $incasso ) {
		echo '<div class="groot">' . esc_html( grovia_abo_euro( $incasso['cent'] ) ) . '</div>';
		echo '<span class="sub">' . esc_html( ucfirst( grovia_abo_datum_lang( $incasso['datum'] ) ) ) . ', verwacht</span>';
		echo '<div style="margin-top:12px">';
		foreach ( $incasso['regels'] as $r ) {
			$v      = $r['verwacht'];
			$uitleg = $v['aantal'] ? sprintf( '%d %s × %s', $v['aantal'], 1 === $v['aantal'] ? 'training' : 'trainingen', grovia_abo_euro( intdiv( $v['cent'], $v['aantal'] ) ) ) : $v['tekst'];
			printf( '<div class="lijn"><span>%s · %s</span><b>%s</b></div>', esc_html( $r['naam'] ), esc_html( $uitleg ), esc_html( grovia_abo_euro( $v['cent'] ) ) );
		}
		echo '</div>';
		if ( array_filter( $incasso['regels'], fn( $r ) => empty( $r['info']['jaar'] ) ) ) {
			echo '<p class="klein" style="margin-top:8px">Het bedrag volgt het aantal trainingen in de maand. Valt een training uit, dan kan het nog lager worden.</p>';
		}
	} else {
		echo '<div class="groot">' . esc_html( grovia_abo_euro( 0 ) ) . '</div><span class="sub">Er staat geen incasso gepland.</span>';
	}
	echo '</div>';

	echo '<div class="vlak"><h2>Goed om te weten</h2>';
	foreach ( $let_op as $g ) {
		if ( $g['open'] ) {
			echo grovia_abo_open_melding( $g, true ); // phpcs:ignore WordPress.Security.EscapeOutput
			continue;
		}
		printf(
			'<div class="melding" style="margin-top:10px"><div><b>%s: %s.</b> %s</div></div>',
			esc_html( $g['naam'] ),
			esc_html( mb_strtolower( $g['status'][0] ) ),
			'pending' === $g['abonnement']->get_status() ? 'De eerste betaling is nog niet binnen.' : 'Kijk bij <a href="' . esc_url( wc_get_account_endpoint_url( 'subscriptions' ) ) . '">Abonnementen</a> of er iets te betalen is.'
		);
	}
	foreach ( $gegevens as $g ) {
		if ( ! $g['abonnement'] ) {
			printf( '<div class="melding rustig" style="margin-top:10px"><div><b>%s heeft nog geen abonnement.</b> Kies een academie in het menu Clubs.</div></div>', esc_html( $g['naam'] ) );
		}
	}
	if ( ! $let_op && ! array_filter( $gegevens, fn( $g ) => ! $g['abonnement'] ) ) {
		echo '<p class="sub" style="margin-top:10px">Geen acties nodig.</p>';
	}
	echo '</div></div>';

	echo '<h2 style="font-size:20px;margin:28px 0 10px">Je kinderen</h2>';
	if ( ! $gegevens ) {
		echo '<div class="vlak"><p class="sub">Je hebt nog geen kinderen toegevoegd. <a href="' . esc_url( add_query_arg( 'nieuw', 1, wc_get_account_endpoint_url( 'kinderen' ) ) ) . '">Kind toevoegen</a></p></div>';
	}
	echo '<div class="rij rij-3">';
	foreach ( $gegevens as $g ) {
		grovia_abo_kindkaart( $g );
	}
	echo '</div></div>';
}

/* Het standaard dashboard van WooCommerce vervangen door het overzicht. */
add_filter(
	'wc_get_template',
	function ( $template, $naam ) {
		return 'myaccount/dashboard.php' === $naam ? __DIR__ . '/templates/dashboard.php' : $template;
	},
	10,
	2
);

/* ---------- Kindpagina ---------- */

/**
 * Bedrag van een bestelling voor één kind: de regels met dit kind (een start-up-bestelling kan meerdere kinderen
 * bevatten). Zonder regels met een kind-id (oudere bestellingen) het totaal van de bestelling.
 */
function grovia_abo_order_cent_voor_kind( $order, string $kind_id ): int {
	$cent     = 0;
	$gevonden = false;
	foreach ( $order->get_items() as $item ) {
		if ( (string) $item->get_meta( '_grovia_kind_id' ) === $kind_id ) {
			$cent    += (int) round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) * 100 );
			$gevonden = true;
		}
	}
	return $gevonden ? $cent : (int) round( (float) $order->get_total() * 100 );
}

function grovia_abo_kindpagina_tonen( array $kind ): void {
	$user_id = get_current_user_id();
	$g       = grovia_abo_kind_gegevens( $user_id, $kind );
	$sub     = $g['abonnement'];
	$info    = $g['info'];

	echo '<div class="kruimel"><a href="' . esc_url( wc_get_account_endpoint_url( 'kinderen' ) ) . '">Kinderen</a> / ' . esc_html( $kind['naam'] ) . '</div>';
	echo '<h2 class="titel">' . esc_html( $kind['naam'] ) . '</h2>';
	echo '<p class="sub">' . esc_html( grovia_abo_kind_regel( $g ) ) . '</p>';
	echo '<div class="rij">';

	// Abonnement.
	echo '<div class="vlak"><div class="kopregel"><h2>Abonnement</h2>' . grovia_abo_badge( $g['status'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	if ( $sub && $info ) {
		$start  = grovia_abo_startdatum_van( $sub );
		$jaar   = ! empty( $info['jaar'] );
		$regels = array(
			'Academie' => GROVIA_ABO_ACADEMIE_NAMEN[ $info['academie'] ] ?? $info['academie'],
			'Soort'    => ucfirst( $info['soort'] ) . ( $jaar ? ', per jaar' : ', per maand' ),
			'Prijs'    => $jaar ? grovia_abo_jaar_tekst( $info ) : grovia_abo_prijs_tekst( $info['prijs_cent'] ),
			// Een start in de toekomst (GRO-134) heet "Start", anders "Sinds".
			( $start > wp_date( 'Y-m-d' ) ? 'Start' : 'Sinds' ) => $start ? grovia_abo_datum_lang( $start ) : '',
		);
		// GRO-139: na een overstap begint het jaar op de 1e van de volgende maand; tot dan loopt de betaalde maand.
		$overstap = $sub->get_meta( '_grovia_overstap' );
		if ( $jaar && is_array( $overstap ) && ! empty( $overstap['jaarstart'] ) && $overstap['jaarstart'] > wp_date( 'Y-m-d' ) ) {
			$regels['Jaar start'] = grovia_abo_datum_lang( $overstap['jaarstart'] );
		}
		if ( $g['volgende'] && $jaar ) {
			// GRO-125: het jaar loopt tot de verlengdatum; opzeggen kan tot een maand ervoor.
			$regels['Loopt tot']  = grovia_abo_datum_lang( $g['volgende'] );
			$regels['Verlenging'] = grovia_abo_euro( $g['verwacht']['cent'] ) . ' op ' . grovia_abo_datum_lang( $g['volgende'] );
		} elseif ( $g['volgende'] ) {
			$regels['Volgende incasso'] = grovia_abo_datum_lang( $g['volgende'] );
			$regels['Verwacht']         = $g['verwacht']['tekst'];
		}
		if ( $g['pauze'] ) {
			$regels['Pauze'] = substr( grovia_abo_pauze_tekst( $g['pauze'] ), 6 );
		}
		if ( $sub->get_time( 'end' ) ) {
			$regels['Stopt per'] = grovia_abo_datum_lang( wp_date( 'Y-m-d', $sub->get_time( 'end' ) ) );
		}
		foreach ( array_filter( $regels ) as $label => $waarde ) {
			printf( '<div class="lijn"><span>%s</span><b>%s</b></div>', esc_html( $label ), esc_html( $waarde ) );
		}
		if ( $g['open'] ) {
			echo grovia_abo_open_melding( $g, false ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	} else {
		echo '<p class="sub">' . esc_html( $kind['naam'] ) . ' heeft nog geen abonnement. Kies een academie in het menu Clubs.</p>';
	}
	echo '</div>';

	// Profiel.
	echo '<div class="vlak"><h2>Profiel</h2>';
	foreach ( array( 'Naam' => $kind['naam'], 'Geboortedatum' => grovia_abo_datum_nl( $kind['geboortedatum'] ), 'Club en team' => trim( $kind['vereniging'] . ' ' . $kind['team'] ) ) as $label => $waarde ) {
		printf( '<div class="lijn"><span>%s</span><b>%s</b></div>', esc_html( $label ), esc_html( $waarde ) );
	}
	echo '<div class="acties"><a class="knop klein licht" href="' . esc_url( add_query_arg( 'bewerk', $kind['id'], wc_get_account_endpoint_url( 'kinderen' ) ) ) . '">Profiel aanpassen</a></div></div>';
	echo '</div>';

	if ( ! $sub || ! $info ) {
		return;
	}

	// Overstappen naar een jaarabonnement (GRO-139), pauze aanvragen en opzeggen (GRO-112).
	grovia_abo_overstap_tonen( $sub, $info );
	grovia_abo_pauze_en_opzeggen_tonen( $sub, $info );

	// Trainingen van deze maand; trainingen in een goedgekeurde pauze heten "Pauze".
	$maand      = wp_date( 'Y-m' );
	$sinds      = grovia_abo_startdatum_van( $sub ); // trainingen vóór de (gekozen) start tellen niet mee
	$pauzes     = grovia_abo_pauzes_van( $sub );
	$trainingen = array_values( array_filter( grovia_abo_trainingen_lijst( grovia_abo_lessen(), $info['academie'], $maand, wp_date( 'Y-m-d' ) ), fn( $t ) => $t['datum'] >= $sinds ) );
	foreach ( $trainingen as &$t ) {
		if ( grovia_abo_in_pauze( $t['datum'], $pauzes ) ) {
			$t['status'] = 'Pauze';
		}
	}
	unset( $t );
	echo '<div class="vlak" style="margin-top:12px"><h2>Trainingen in ' . esc_html( grovia_abo_maand_naam( $maand ) ) . '</h2>';
	if ( $trainingen ) {
		echo '<div class="trainingen">';
		foreach ( $trainingen as $t ) {
			printf( '<div class="training%s"><b>%s</b>%s</div>', 'Pauze' === $t['status'] ? ' pauze' : '', esc_html( $t['kort'] ), esc_html( $t['status'] ) );
		}
		echo '</div>';
	} else {
		echo '<p class="sub">Geen trainingen deze maand.</p>';
	}
	echo '</div>';

	// Betalingen: start-up fee en verlengingen van dit abonnement.
	echo '<div class="vlak" style="margin-top:12px"><h2>Betalingen</h2>';
	$orders = $sub->get_related_orders( 'all', array( 'parent', 'renewal' ) );
	usort( $orders, fn( $a, $b ) => $b->get_date_created() <=> $a->get_date_created() );
	if ( ! $orders ) {
		echo '<p class="sub">Nog geen betalingen.</p>';
	}
	$overstap = $sub->get_meta( '_grovia_overstap' ); // GRO-139: orders van vóór de overstap waren maandbetalingen
	$jaar_na  = is_array( $overstap ) ? (int) $overstap['order'] : 0;
	foreach ( $orders as $order ) {
		$is_start = (int) $order->get_id() === (int) $sub->get_parent_id();
		$als_jaar = ! empty( $info['jaar'] ) && ( ! $jaar_na || (int) $order->get_id() >= $jaar_na );
		// Overstap (GRO-139): het ordertotaal, dus met de kortingsregel voor uitval.
		$cent     = $order->get_meta( '_grovia_overstap' ) ? (int) round( (float) $order->get_total() * 100 ) : grovia_abo_order_cent_voor_kind( $order, $kind['id'] );
		$omschr   = $is_start ? 'startbedrag' : grovia_abo_maand_naam( $order->get_date_created()->date_i18n( 'Y-m' ) );
		if ( $order->get_meta( '_grovia_overstap' ) ) {
			$omschr = 'overstap naar jaarabonnement'; // GRO-139
		} elseif ( $als_jaar ) {
			$omschr = $is_start ? 'jaarabonnement' : 'verlenging jaarabonnement'; // GRO-125
		} elseif ( $info['prijs_cent'] > 0 && $cent > 0 ) {
			$n       = (int) round( $cent / $info['prijs_cent'] );
			$omschr .= sprintf( ', %d %s', $n, 1 === $n ? 'training' : 'trainingen' );
		}
		$status = wc_get_order_status_name( $order->get_status() );
		printf(
			'<div class="lijn"><span>%s · %s <span class="badge">%s</span></span><b>%s</b></div>',
			esc_html( grovia_abo_datum_kort( $order->get_date_created()->date_i18n( 'Y-m-d' ) ) . ' ' . $order->get_date_created()->date_i18n( 'Y' ) ),
			esc_html( $omschr ),
			esc_html( $status ),
			esc_html( grovia_abo_euro( $cent ) )
		);
	}
	echo '</div>';
}

/* ---------- Prijs per training in plaats van het basisbedrag ---------- */

/** "€ 12,75 per training, elke 1e van de maand". */
function grovia_abo_prijs_per_maand_tekst( int $prijs_cent ): string {
	return grovia_abo_prijs_tekst( $prijs_cent ) . ', elke 1e van de maand';
}

/* Productpagina en winkelwagenregel. */
add_filter(
	'woocommerce_subscriptions_product_price_string',
	function ( $tekst, $product ) {
		$abo = grovia_abo_product( $product );
		return null === $abo ? $tekst : esc_html( grovia_abo_prijs_tekst_voor( $abo, grovia_abo_is_jaar( $product ) ) );
	},
	20,
	2
);

/* Op de productpagina toont het thema geen prijs: daarom een eigen regel met de prijs en wat je nu betaalt. */
add_action(
	'woocommerce_before_add_to_cart_button',
	function () {
		global $product;
		$abo = is_product() ? grovia_abo_product( $product ) : null;
		if ( null === $abo || did_action( 'grovia_abo_academiepagina' ) ) { // de academiepagina toont dit zelf in het paneel
			return;
		}
		$start = grovia_abo_startup_vandaag( $abo );
		printf(
			'<div class="grovia-abo-prijs"><b>%s</b><span>Nu te betalen: %s voor %s (%s).</span></div>',
			esc_html( grovia_abo_prijs_per_maand_tekst( $abo['prijs_cent'] ) ),
			esc_html( grovia_abo_euro( $start['aantal'] * $abo['prijs_cent'] ) ),
			esc_html( sprintf( '%d %s', $start['aantal'], 1 === $start['aantal'] ? 'training' : 'trainingen' ) ),
			esc_html( grovia_abo_maand_naam( $start['maand'] ) )
		);
	},
	5
);

/* "Nu te betalen" hangt af van vandaag: productpagina's van abonnementen niet in de paginacache (LiteSpeed). */
add_action(
	'template_redirect',
	function () {
		if ( function_exists( 'is_product' ) && is_product() && null !== grovia_abo_product( wc_get_product( get_queried_object_id() ) ) ) {
			do_action( 'litespeed_control_set_nocache', 'grovia-abonnementen: bedrag hangt af van de dag' );
		}
	}
);

/* Mijn account (Abonnementen) en de mails van Subscriptions, zoals de herinnering vóór een verlenging. */
add_filter(
	'woocommerce_get_formatted_subscription_total',
	function ( $tekst, $abonnement ) {
		$abo = is_object( $abonnement ) ? grovia_abo_abonnement_info( $abonnement ) : null;
		return null === $abo ? $tekst : esc_html( grovia_abo_prijs_tekst_voor( $abo, ! empty( $abo['jaar'] ) ) );
	},
	20,
	2
);

/* Terugkerend totaal in winkelwagen en checkout (abonnementen worden apart afgerekend, dus alles is abonnement). */
add_filter(
	'wcs_cart_totals_order_total_html',
	function ( $html, $cart ) {
		foreach ( $cart->get_cart() as $regel ) {
			$abo = isset( $regel['data'] ) ? grovia_abo_product( $regel['data'] ) : null;
			if ( null !== $abo ) {
				return esc_html( grovia_abo_prijs_tekst_voor( $abo, grovia_abo_is_jaar( $regel ) ) );
			}
		}
		return $html;
	},
	20,
	2
);

/* Subtotaal en totaal in de terugkerende winkelwagen lopen via wcs_cart_price_string(): markeer de details ... */
add_filter(
	'woocommerce_cart_subscription_string_details',
	function ( $details, $cart ) {
		foreach ( is_object( $cart ) ? $cart->get_cart() : array() as $regel ) {
			$abo = isset( $regel['data'] ) ? grovia_abo_product( $regel['data'] ) : null;
			if ( null !== $abo ) {
				$details['grovia_prijs_tekst'] = grovia_abo_prijs_tekst_voor( $abo, grovia_abo_is_jaar( $regel ) );
				break;
			}
		}
		return $details;
	},
	20,
	2
);

/* ... en maak er de prijs per training van. */
add_filter(
	'woocommerce_subscription_price_string',
	function ( $tekst, $details ) {
		return isset( $details['grovia_prijs_tekst'] ) ? esc_html( (string) $details['grovia_prijs_tekst'] ) : $tekst;
	},
	20,
	2
);

/* ---------- Menu ---------- */

add_filter(
	'woocommerce_account_menu_items',
	function ( $items ) {
		if ( isset( $items['dashboard'] ) ) {
			$items['dashboard'] = 'Overzicht';
		}
		if ( isset( $items['subscriptions'] ) ) {
			$items['subscriptions'] = 'Abonnementen';
		}
		unset( $items['downloads'] ); // Grovia verkoopt geen downloads.
		return $items;
	},
	20
);
