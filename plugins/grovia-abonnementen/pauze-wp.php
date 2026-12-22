<?php
/**
 * Pauze en opzeggen in WordPress (GRO-112).
 *
 * Pauze: de ouder vraagt aan op de kindpagina; de aanvraag gaat naar de beheerapp (scherm Pauzes) en Grovia krijgt een
 * mail. De besluiten komen terug met de synchronisatie (optie grovia_abo_pauzes). Het abonnement blijft actief; de
 * trainingen in een goedgekeurde pauze tellen niet mee (verlenging, verwacht bedrag) en worden, als ze al betaald
 * waren, verrekend zoals uitval (GRO-121).
 *
 * Opzeggen: de ouder zegt zelf op met een maand opzegtermijn per de 1e; dat wordt de einddatum van het abonnement.
 * Intrekken kan tot die datum. De opzegknop van Subscriptions zelf (zonder opzegtermijn) is weg.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Alle pauzes van een abonnement uit de kopie van de beheerapp. */
function grovia_abo_pauzes_van( $abonnement ): array {
	$alle = get_option( 'grovia_abo_pauzes' );
	$id   = (int) $abonnement->get_id();
	return array_values( array_filter( is_array( $alle ) ? $alle : array(), fn( $p ) => (int) ( $p['woo_abonnement_id'] ?? 0 ) === $id ) );
}

/** De lesdata, met voor de academie van dit abonnement de trainingen in een goedgekeurde pauze weggelaten. */
function grovia_abo_lessen_voor( $abonnement, string $academie ): array {
	$lessen = grovia_abo_lessen();
	if ( isset( $lessen[ $academie ] ) ) {
		$lessen[ $academie ] = grovia_abo_zonder_pauze( $lessen[ $academie ], grovia_abo_pauzes_van( $abonnement ) );
	}
	return $lessen;
}

/** Is dit abonnement van de ingelogde ouder? */
function grovia_abo_van_ouder( $abonnement ): bool {
	return $abonnement && (int) $abonnement->get_customer_id() === get_current_user_id();
}

/** Opzegdatum van het abonnement (Y-m-d) of '' als het niet is opgezegd. */
function grovia_abo_opgezegd_per( $abonnement ): string {
	$eind = $abonnement->get_time( 'end' );
	return $eind ? wp_date( 'Y-m-d', $eind ) : '';
}

/**
 * Einddatum bij opzeggen vandaag. Maand: een maand opzegtermijn per de 1e. Jaar (GRO-125): de verlengdatum als het
 * uiterlijk een maand ervoor is, anders een jaar later.
 */
function grovia_abo_opzeg_einde_voor( $abonnement, array $info, string $vandaag ): string {
	if ( empty( $info['jaar'] ) ) {
		return grovia_abo_opzeg_einde( $vandaag );
	}
	$volgende = $abonnement->get_time( 'next_payment' );
	$verleng  = $volgende ? wp_date( 'Y-m-d', $volgende ) : grovia_abo_jaar_einde( grovia_abo_startdatum_van( $abonnement ) );
	return grovia_abo_jaar_opzeg_einde( $vandaag, $verleng );
}

/** De pauzeaanvraag naar de beheerapp sturen. Geeft de pauze terug, of een foutmelding (string). */
function grovia_abo_pauze_aanmelden( array $aanvraag ) {
	if ( ! grovia_abo_koppeling_aan() ) {
		return 'De koppeling met de beheerapp is niet ingesteld.';
	}
	$antwoord = wp_remote_post(
		rtrim( GROVIA_BEHEER_URL, '/' ) . '/api/intern/wordpress/pauze',
		array(
			'timeout' => 20,
			'headers' => array( 'X-Grovia-Sleutel' => GROVIA_BEHEER_SLEUTEL, 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $aanvraag ),
		)
	);
	$code = is_wp_error( $antwoord ) ? 0 : (int) wp_remote_retrieve_response_code( $antwoord );
	if ( 201 === $code ) {
		return json_decode( wp_remote_retrieve_body( $antwoord ), true );
	}
	return 409 === $code ? 'Er loopt al een pauze of aanvraag in die periode.' : 'Je aanvraag kon niet worden verstuurd. Probeer het later opnieuw.';
}

/* Formulieren op de kindpagina: pauze aanvragen, opzeggen, opzegging intrekken. */
add_action(
	'template_redirect',
	function () {
		$actie = sanitize_key( wp_unslash( $_POST['grovia_abo_actie'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $actie, array( 'pauze', 'opzeggen', 'intrekken' ), true ) || ! is_user_logged_in() ) {
			return;
		}
		check_admin_referer( 'grovia_abo_' . $actie, 'grovia_abo_nonce' );
		$abonnement = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( absint( $_POST['grovia_abonnement'] ?? 0 ) ) : null;
		// Terug naar de kindpagina (wp_get_referer() is leeg als het formulier op dezelfde URL staat).
		$terug = wc_get_account_endpoint_url( 'kinderen' );
		foreach ( $abonnement ? $abonnement->get_items() : array() as $item ) {
			$kind_id = (string) $item->get_meta( '_grovia_kind_id' );
			if ( '' !== $kind_id ) {
				$terug = grovia_abo_kindpagina_url( $kind_id );
			}
		}
		$info       = $abonnement ? grovia_abo_abonnement_info( $abonnement ) : null;
		if ( ! grovia_abo_van_ouder( $abonnement ) || null === $info || ! $abonnement->has_status( array( 'active', 'on-hold', 'pending-cancel' ) ) ) {
			wc_add_notice( 'Dit abonnement kun je hier niet wijzigen.', 'error' );
			wp_safe_redirect( $terug );
			exit;
		}
		$vandaag = wp_date( 'Y-m-d' );

		if ( 'pauze' === $actie ) {
			$van   = sanitize_text_field( wp_unslash( $_POST['grovia_pauze_van'] ?? '' ) );
			$weken = absint( $_POST['grovia_pauze_weken'] ?? 0 );
			$reden = sanitize_key( wp_unslash( $_POST['grovia_pauze_reden'] ?? '' ) );
			$fout  = grovia_abo_pauze_fout( $van, $weken, $vandaag, grovia_abo_lessen()[ $info['academie'] ] ?? array(), grovia_abo_startdatum_van( $abonnement ) );
			if ( null === $fout && ! in_array( $reden, array( 'blessure', 'omstandigheden', 'anders' ), true ) ) {
				$fout = 'Kies een reden.';
			}
			if ( ! empty( $info['jaar'] ) ) {
				$fout = 'Een jaarabonnement kun je niet pauzeren.'; // besluit Max, 10 december (GRO-125)
			}
			if ( null === $fout && ! $abonnement->has_status( 'active' ) ) {
				$fout = 'Een pauze kun je pas aanvragen als het abonnement actief is.';
			}
			if ( null === $fout && grovia_abo_opgezegd_per( $abonnement ) ) {
				$fout = 'Dit abonnement is opgezegd; een pauze is dan niet meer nodig.';
			}
			if ( null !== $fout ) {
				wc_add_notice( $fout, 'error' );
				wp_safe_redirect( $terug );
				exit;
			}
			$ouder    = wp_get_current_user();
			$kind     = '';
			foreach ( $abonnement->get_items() as $item ) {
				$kind = (string) $item->get_meta( 'Naam kind' );
			}
			$toelichting = sanitize_textarea_field( wp_unslash( $_POST['grovia_pauze_toelichting'] ?? '' ) );
			$pauze       = grovia_abo_pauze_aanmelden(
				array(
					'woo_abonnement_id' => (int) $abonnement->get_id(),
					'academie_code'     => $info['academie'],
					'kind_naam'         => '' !== $kind ? $kind : 'onbekend',
					'ouder_email'       => $ouder->user_email,
					'reden'             => $reden,
					'toelichting'       => mb_substr( $toelichting, 0, 1000 ),
					'van'               => $van,
					'weken'             => $weken,
				)
			);
			if ( is_string( $pauze ) ) {
				wc_add_notice( $pauze, 'error' );
				wp_safe_redirect( $terug );
				exit;
			}
			// Meteen zichtbaar in de kopie; de synchronisatie houdt hem daarna bij.
			$alle   = get_option( 'grovia_abo_pauzes' );
			$alle   = is_array( $alle ) ? $alle : array();
			$alle[] = array( 'id' => (int) $pauze['id'], 'woo_abonnement_id' => (int) $abonnement->get_id(), 'van' => $pauze['van'], 'tot' => $pauze['tot'], 'status' => 'aangevraagd', 'toelichting' => null );
			update_option( 'grovia_abo_pauzes', $alle, false );
			$abonnement->add_order_note( sprintf( 'Grovia: pauze aangevraagd door de ouder, %s (%d weken), reden: %s.', grovia_abo_pauze_tekst( $pauze ), $weken, $reden ) );
			$ontvanger = defined( 'GROVIA_PAUZE_MAIL' ) ? GROVIA_PAUZE_MAIL : get_option( 'admin_email' );
			wp_mail(
				$ontvanger,
				'Pauzeaanvraag: ' . $kind,
				sprintf(
					"Er is een pauze aangevraagd.\n\nKind: %s\nAcademie: %s\nPeriode: %s (%d weken)\nReden: %s\n%s\nBeoordelen in de beheerapp: %s/#pauzes\n",
					$kind,
					GROVIA_ABO_ACADEMIE_NAMEN[ $info['academie'] ] ?? $info['academie'],
					grovia_abo_pauze_tekst( $pauze ),
					$weken,
					$reden,
					'' !== $toelichting ? "Toelichting: {$toelichting}\n" : '',
					grovia_abo_koppeling_aan() ? rtrim( GROVIA_BEHEER_URL, '/' ) : ''
				)
			);
			wc_add_notice( 'Je pauzeaanvraag is verstuurd. Grovia laat je weten of hij is goedgekeurd.', 'success' );
		} elseif ( 'opzeggen' === $actie ) {
			$einde = grovia_abo_opzeg_einde_voor( $abonnement, $info, $vandaag );
			// Ook bij In de wacht na een mislukte incasso (GRO-110).
			if ( grovia_abo_opgezegd_per( $abonnement ) || ! $abonnement->has_status( array( 'active', 'on-hold' ) ) ) {
				wc_add_notice( 'Dit abonnement is al opgezegd.', 'error' );
				wp_safe_redirect( $terug );
				exit;
			}
			try {
				$volgende = $abonnement->get_time( 'next_payment' );
				if ( $volgende && wp_date( 'Y-m-d', $volgende ) >= $einde ) {
					// De laatste maand is al betaald (startmaand): geen incasso meer. Bewaard voor intrekken.
					$abonnement->update_meta_data( '_grovia_volgende_voor_opzeg', gmdate( 'Y-m-d H:i:s', $volgende ) );
					$abonnement->delete_date( 'next_payment' );
				}
				$abonnement->update_dates( array( 'end' => get_gmt_from_date( $einde . ' 00:00:00' ) ) );
				$abonnement->save();
				$abonnement->add_order_note( sprintf( 'Grovia: opgezegd door de ouder op %s, stopt per %s.', $vandaag, $einde ) );
				wc_add_notice( sprintf( 'Het abonnement is opgezegd en stopt per %s.', grovia_abo_datum_lang( $einde ) ), 'success' );
			} catch ( Exception $e ) {
				wc_add_notice( 'Opzeggen lukte niet. Neem contact op met Grovia.', 'error' );
			}
		} else {
			try {
				$abonnement->delete_date( 'end' );
				if ( $abonnement->has_status( 'pending-cancel' ) ) {
					$abonnement->update_status( 'active' );
				}
				$bewaard = (string) $abonnement->get_meta( '_grovia_volgende_voor_opzeg' );
				if ( ! $abonnement->get_time( 'next_payment' ) && '' !== $bewaard && strtotime( $bewaard ) > time() ) {
					$abonnement->update_dates( array( 'next_payment' => $bewaard ) );
				}
				$abonnement->delete_meta_data( '_grovia_volgende_voor_opzeg' );
				$abonnement->save();
				$abonnement->add_order_note( 'Grovia: opzegging ingetrokken door de ouder.' );
				wc_add_notice( 'De opzegging is ingetrokken; het abonnement loopt gewoon door.', 'success' );
			} catch ( Exception $e ) {
				wc_add_notice( 'Intrekken lukte niet. Neem contact op met Grovia.', 'error' );
			}
		}
		wp_safe_redirect( $terug );
		exit;
	}
);

/* De opzegknop van Subscriptions stopt per de volgende betaaldatum, zonder opzegtermijn: weg. Opzeggen gaat via de kindpagina. */
add_filter(
	'wcs_view_subscription_actions',
	function ( $acties, $abonnement ) {
		if ( $abonnement && null !== grovia_abo_abonnement_info( $abonnement ) ) {
			unset( $acties['cancel'], $acties['suspend'] );
		}
		return $acties;
	},
	20,
	2
);

/** Blok op de kindpagina: pauzes, aanvragen, opzeggen. */
function grovia_abo_pauze_en_opzeggen_tonen( $abonnement, array $info ): void {
	$vandaag  = wp_date( 'Y-m-d' );
	$pauzes   = array_filter( grovia_abo_pauzes_van( $abonnement ), fn( $p ) => $p['tot'] >= $vandaag || 'aangevraagd' === $p['status'] );
	$opgezegd = grovia_abo_opgezegd_per( $abonnement );
	$open     = array_filter( $pauzes, fn( $p ) => 'aangevraagd' === $p['status'] );

	$jaar = ! empty( $info['jaar'] );
	echo '<div class="vlak" style="margin-top:12px"><h2>' . esc_html( $jaar ? 'Opzeggen' : 'Pauze en opzeggen' ) . '</h2>';
	foreach ( $pauzes as $p ) {
		$fase  = grovia_abo_pauze_fase( $p, $vandaag );
		$label = array(
			'aangevraagd' => array( 'Aangevraagd', 'let' ),
			'goedgekeurd' => 'nu' === $fase ? array( 'Gepauzeerd', 'oranje' ) : array( 'Gepland', 'goed' ),
			'afgewezen'   => array( 'Afgewezen', '' ),
		)[ $p['status'] ] ?? array( $p['status'], '' );
		printf(
			'<div class="pauze-regel %s"><span><b>%s</b><span class="klein">%s</span></span>%s</div>',
			esc_attr( $p['status'] ),
			esc_html( grovia_abo_pauze_tekst( $p ) ),
			esc_html(
				'goedgekeurd' === $p['status'] ? 'In deze weken wordt er niets afgeschreven.' . ( $p['toelichting'] ? ' ' . $p['toelichting'] : '' )
				: ( 'afgewezen' === $p['status'] ? ( $p['toelichting'] ?: 'Neem contact op met Grovia voor meer uitleg.' ) : 'Grovia beoordeelt je aanvraag.' )
			),
			grovia_abo_badge( $label ) // phpcs:ignore WordPress.Security.EscapeOutput
		);
	}

	if ( $opgezegd ) {
		printf( '<div class="melding"><div><b>Opgezegd.</b> Het abonnement stopt per %s.</div></div>', esc_html( grovia_abo_datum_lang( $opgezegd ) ) );
		echo '<form method="post" class="acties">';
		wp_nonce_field( 'grovia_abo_intrekken', 'grovia_abo_nonce' );
		printf( '<input type="hidden" name="grovia_abo_actie" value="intrekken"><input type="hidden" name="grovia_abonnement" value="%d">', (int) $abonnement->get_id() );
		echo '<button type="submit" class="knop klein">Opzegging intrekken</button></form>';
		echo '</div>';
		return;
	}
	if ( ! $abonnement->has_status( array( 'active', 'on-hold' ) ) ) {
		echo '</div>';
		return;
	}

	// Pauze aanvragen; niet bij een jaarabonnement (GRO-125) en niet bij In de wacht na een mislukte incasso (GRO-110).
	if ( ! $open && ! $jaar && $abonnement->has_status( 'active' ) ) {
		$grens      = wp_date( 'Y-m-d', strtotime( '+120 days' ) );
		$trainingen = grovia_abo_pauze_trainingen( grovia_abo_lessen()[ $info['academie'] ] ?? array(), $vandaag, grovia_abo_startdatum_van( $abonnement ) );
		$trainingen = array_filter( $trainingen, fn( $d ) => $d <= $grens );
		echo '<details class="grovia-uitklap"><summary>Pauze aanvragen</summary>';
		echo '<p class="klein">Bij een langdurige blessure of bijzondere omstandigheden kun je het abonnement pauzeren, hoogstens 13 weken. Grovia beoordeelt je aanvraag. In de pauze wordt er niets afgeschreven.</p>';
		echo '<form method="post" class="grovia-formulier">';
		wp_nonce_field( 'grovia_abo_pauze', 'grovia_abo_nonce' );
		printf( '<input type="hidden" name="grovia_abo_actie" value="pauze"><input type="hidden" name="grovia_abonnement" value="%d">', (int) $abonnement->get_id() );
		echo '<label class="veld" for="grovia_pauze_reden">Reden</label><select class="veld" id="grovia_pauze_reden" name="grovia_pauze_reden" required>';
		echo '<option value="">Kies…</option><option value="blessure">Langdurige blessure</option><option value="omstandigheden">Bijzondere omstandigheden</option><option value="anders">Anders</option></select>';
		echo '<label class="veld" for="grovia_pauze_van">Vanaf de training van</label><select class="veld" id="grovia_pauze_van" name="grovia_pauze_van" required>';
		foreach ( $trainingen as $d ) {
			printf( '<option value="%s">%s</option>', esc_attr( $d ), esc_html( grovia_abo_datum_lang( $d ) ) );
		}
		echo '</select>';
		echo '<label class="veld" for="grovia_pauze_weken">Hoeveel weken</label><select class="veld" id="grovia_pauze_weken" name="grovia_pauze_weken">';
		for ( $w = 1; $w <= GROVIA_ABO_PAUZE_MAX_WEKEN; $w++ ) {
			printf( '<option value="%1$d"%2$s>%1$d %3$s</option>', (int) $w, 4 === $w ? ' selected' : '', 1 === $w ? 'week' : 'weken' );
		}
		echo '</select>';
		echo '<label class="veld" for="grovia_pauze_toelichting">Toelichting (optioneel)</label><textarea class="veld" id="grovia_pauze_toelichting" name="grovia_pauze_toelichting" rows="3" maxlength="1000"></textarea>';
		echo '<div class="acties"><button type="submit" class="knop">Pauze aanvragen</button></div></form></details>';
	}

	// Opzeggen.
	$einde = grovia_abo_opzeg_einde_voor( $abonnement, $info, $vandaag );
	echo '<details class="grovia-uitklap"><summary>Abonnement opzeggen</summary>';
	$volgende = $abonnement->get_time( 'next_payment' ) ? wp_date( 'Y-m-d', $abonnement->get_time( 'next_payment' ) ) : '';
	if ( $jaar && $volgende && $einde === $volgende ) {
		printf(
			'<p class="klein">Een jaarabonnement loopt het hele jaar; tussentijds stoppen kan niet en er wordt niets terugbetaald. Zeg je uiterlijk %s op, dan wordt het niet verlengd en stopt het per %s.</p>',
			esc_html( grovia_abo_datum_lang( grovia_abo_jaar_opzeg_deadline( $volgende ) ) ),
			esc_html( grovia_abo_datum_lang( $einde ) )
		);
	} elseif ( $jaar ) {
		printf(
			'<p class="klein">Een jaarabonnement zeg je uiterlijk een maand voor de verlenging op. Die termijn is voorbij: op %s wordt het nog één keer met een jaar verlengd. Zeg je nu op, dan stopt het per %s.</p>',
			esc_html( $volgende ? grovia_abo_datum_lang( $volgende ) : '' ),
			esc_html( grovia_abo_datum_lang( $einde ) )
		);
	} else {
		$laatste = ( new DateTimeImmutable( $einde ) )->modify( '-1 month' )->format( 'Y-m' );
		printf(
			'<p class="klein">Er geldt een opzegtermijn van een maand, per de 1e. Zeg je nu op, dan betaal je nog voor %s en stopt het abonnement per %s.</p>',
			esc_html( grovia_abo_maand_naam( $laatste ) ),
			esc_html( grovia_abo_datum_lang( $einde ) )
		);
	}
	echo '<form method="post" onsubmit="return confirm(\'Abonnement opzeggen?\')">';
	wp_nonce_field( 'grovia_abo_opzeggen', 'grovia_abo_nonce' );
	printf( '<input type="hidden" name="grovia_abo_actie" value="opzeggen"><input type="hidden" name="grovia_abonnement" value="%d">', (int) $abonnement->get_id() );
	printf( '<div class="acties"><button type="submit" class="knop gevaar">Opzeggen per %s</button></div></form></details>', esc_html( grovia_abo_datum_lang( $einde ) ) );
	echo '</div>';
}
