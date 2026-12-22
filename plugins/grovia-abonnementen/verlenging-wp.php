<?php
/**
 * Vervroegde verlenging (GRO-149): een verlenging die vóór de geplande betaaldatum wordt verwerkt (wp-admin, "Verlengingen
 * verwerken"), betaalt de maand van die datum. De volgende betaling gaat dan een maand verder; wordt de order
 * geannuleerd, dan weer terug. Het rekendeel is grovia_abo_verlengmaand() in rooster.php.
 *
 * Meta op de verlengingsorder:
 *   _grovia_maand     de maand (Y-m) die de order betaalt
 *   _grovia_vervroegd [ 'van' => oude, 'naar' => nieuwe volgende betaling ] in GMT; 'naar' is '' als er geen meer komt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** De geplande volgende betaling in lokale tijd ('Y-m-d H:i:s'), of ''. */
function grovia_abo_volgende_lokaal( $subscription ): string {
	$tijd = (int) $subscription->get_time( 'next_payment' );
	return $tijd ? wp_date( 'Y-m-d H:i:s', $tijd ) : '';
}

/** De maand (Y-m) die een order betaalt. Orders van vóór GRO-149 hebben de meta niet: dan de maand van de order. */
function grovia_abo_order_maand( $order ): string {
	$maand = (string) $order->get_meta( '_grovia_maand' );
	if ( '' !== $maand ) {
		return $maand;
	}
	return $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m' ) : wp_date( 'Y-m' );
}

/** De volgende betaling doorschuiven. Stopt het abonnement dan al, dan komt er geen betaling meer. */
function grovia_abo_schuif_betaling_door( $order, $subscription, string $volgende_lokaal, string $maand ): void {
	$van  = gmdate( 'Y-m-d H:i:s', (int) $subscription->get_time( 'next_payment' ) );
	$naar = get_gmt_from_date( $volgende_lokaal );
	$eind = (int) $subscription->get_time( 'end' );
	if ( $eind && gmdate( 'Y-m-d H:i:s', $eind ) <= $naar ) {
		// Zoals bij opzeggen: bewaard voor als de ouder de opzegging intrekt (pauze-wp.php).
		$subscription->update_meta_data( '_grovia_volgende_voor_opzeg', $naar );
		$subscription->delete_date( 'next_payment' );
		$naar = '';
	} else {
		$subscription->update_dates( array( 'next_payment' => $naar ) );
	}
	$subscription->save();
	$order->update_meta_data( '_grovia_vervroegd', array( 'van' => $van, 'naar' => $naar ) );
	$subscription->add_order_note(
		sprintf(
			'Grovia: verlenging #%d vervroegd verwerkt en betaalt %s; %s.',
			$order->get_id(),
			$maand,
			'' === $naar ? 'het abonnement stopt daarna, er volgt geen betaling meer' : 'volgende betaling ' . substr( $volgende_lokaal, 0, 10 )
		)
	);
}

/*
 * Vervroegde order geannuleerd: die maand is niet betaald, dus de oude betaaldatum terug. Niet als de datum intussen
 * anders is (nog een verlenging, handmatig aangepast) of de oude datum voorbij is: dan alleen een notitie.
 */
add_action(
	'woocommerce_order_status_cancelled',
	function ( $order_id ) {
		$order     = wc_get_order( $order_id );
		$vervroegd = $order ? $order->get_meta( '_grovia_vervroegd' ) : null;
		if ( ! is_array( $vervroegd ) || ! $vervroegd || ! function_exists( 'wcs_get_subscriptions_for_renewal_order' ) ) {
			return;
		}
		foreach ( wcs_get_subscriptions_for_renewal_order( $order ) as $subscription ) {
			$tijd = (int) $subscription->get_time( 'next_payment' );
			$nu   = $tijd ? gmdate( 'Y-m-d H:i:s', $tijd ) : '';
			if ( $nu !== $vervroegd['naar'] || $vervroegd['van'] <= gmdate( 'Y-m-d H:i:s' ) ) {
				$subscription->add_order_note( sprintf( 'Grovia: vervroegde verlenging #%d (%s) geannuleerd. Controleer de volgende betaling: die is niet teruggezet.', $order->get_id(), grovia_abo_order_maand( $order ) ) );
				continue;
			}
			$subscription->update_dates( array( 'next_payment' => $vervroegd['van'] ) );
			$subscription->save();
			$subscription->add_order_note( sprintf( 'Grovia: vervroegde verlenging #%d geannuleerd, volgende betaling terug naar %s.', $order->get_id(), get_date_from_gmt( $vervroegd['van'], 'Y-m-d' ) ) );
		}
		$order->delete_meta_data( '_grovia_vervroegd' );
		$order->save();
	},
	20
);
