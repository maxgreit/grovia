<?php
/**
 * Plugin Name: Grovia Abonnementen
 * Description: Maand- en jaarabonnementen per training (GRO-107, GRO-125): het maandbedrag volgt het aantal trainingen, met een start-up fee voor de rest van de lopende maand; het jaarabonnement is 40 trainingen vooraf; overstappen van maand naar jaar kan op de kindpagina (GRO-139).
 * Version: 0.17.3
 * Author: Grovia
 * Requires Plugins: woocommerce, woocommerce-subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rooster.php';
require_once __DIR__ . '/sync.php';
require_once __DIR__ . '/verrekening.php';
require_once __DIR__ . '/pauze.php';
require_once __DIR__ . '/jaar.php';
require_once __DIR__ . '/overstap.php';
require_once __DIR__ . '/kind.php';
require_once __DIR__ . '/profielen.php';
require_once __DIR__ . '/account.php';
require_once __DIR__ . '/checkout-account.php';
require_once __DIR__ . '/overzicht.php';
require_once __DIR__ . '/mijnaccount.php';
require_once __DIR__ . '/pagina.php';
require_once __DIR__ . '/academiestijl.php';
require_once __DIR__ . '/cyclus.php';
require_once __DIR__ . '/academiepagina.php';
require_once __DIR__ . '/koppeling.php';
require_once __DIR__ . '/verrekening-wp.php';
require_once __DIR__ . '/verlenging-wp.php';
require_once __DIR__ . '/pauze-wp.php';
require_once __DIR__ . '/incasso.php';
require_once __DIR__ . '/incasso-wp.php';
require_once __DIR__ . '/beheer-opname.php';
require_once __DIR__ . '/beheer-sync-wp.php';
require_once __DIR__ . '/jaar-wp.php';
require_once __DIR__ . '/overstap-wp.php';
require_once __DIR__ . '/omlijsting.php';
require_once __DIR__ . '/omlijsting-wp.php';

/*
 * Startwaarde zolang de optie grovia_abo_lessen leeg is. GRO-132 vult die optie vanuit de beheerapp (Azure SQL).
 * Trainingsdagen KA en SVW zijn voorlopig (mock-ups), te bevestigen door Grovia.
 */
const GROVIA_ABO_TRAININGSDAGEN = array(
	'SU'  => 1, // maandag
	'KA'  => 3, // woensdag (voorlopig)
	'SVW' => 6, // zaterdag (voorlopig)
);
const GROVIA_ABO_ZOMERSTOP      = array( 7 ); // juli, zoals ZOMERMAANDEN in de beheerapp
const GROVIA_ABO_UITVAL         = array();    // academiecode => [ 'Y-m-d', … ]
const GROVIA_ABO_TARIEVEN       = array(     // centen per training (ADR-025)
	'KA'  => array( 'speler' => 1275, 'keeper' => 1475 ),
	'SU'  => array( 'speler' => 1275, 'keeper' => 1475 ),
	'SVW' => array( 'speler' => 1275, 'keeper' => 1475 ),
);

/**
 * Lesdata: de kopie uit de beheerapp (GRO-132), per academie aangevuld met de startwaarde voor dertien maanden vanaf
 * de lopende maand. Zo blijft een academie die (nog) niet in de beheerapp staat gewoon werken.
 */
function grovia_abo_lessen(): array {
	$standaard = grovia_abo_genereer_lessen( GROVIA_ABO_TRAININGSDAGEN, GROVIA_ABO_ZOMERSTOP, GROVIA_ABO_UITVAL, wp_date( 'Y-m-d' ), 13 );
	$optie     = get_option( 'grovia_abo_lessen' );
	return is_array( $optie ) ? grovia_abo_aanvullen( $optie, $standaard, false ) : $standaard;
}

/** Tarieven per training (maandabonnement): de kopie uit de beheerapp, per academie en soort aangevuld met de startwaarde. */
function grovia_abo_tarieven(): array {
	$optie = get_option( 'grovia_abo_tarieven' );
	return is_array( $optie ) ? grovia_abo_aanvullen( $optie, GROVIA_ABO_TARIEVEN, true ) : GROVIA_ABO_TARIEVEN;
}

/** Jaarprijs per training (centen): uit de beheerapp, anders de vaste waarde uit ADR-025. */
function grovia_abo_jaarprijs( string $academie, string $soort ): int {
	$optie = get_option( 'grovia_abo_jaartarieven' );
	return (int) ( is_array( $optie ) && isset( $optie[ $academie ][ $soort ] ) ? $optie[ $academie ][ $soort ] : GROVIA_ABO_JAARTARIEVEN[ $soort ] );
}

/** Academie, soort en prijs van een product, of null als het geen abonnementsproduct is. */
function grovia_abo_product( $product ): ?array {
	if ( ! $product instanceof WC_Product ) {
		return null;
	}
	$id    = $product->get_parent_id() ?: $product->get_id();
	$slugs = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'slugs' ) );
	$info  = is_wp_error( $slugs ) ? null : grovia_abo_product_info( $slugs );
	if ( null === $info ) {
		return null;
	}
	$prijs = grovia_abo_prijs_cent( grovia_abo_tarieven(), $info['academie'], $info['soort'] );
	return null === $prijs ? null : $info + array( 'prijs_cent' => $prijs );
}

/*
 * Verlenging: bedrag = trainingen in de maand × prijs. De verlenging draait op de 1e van de maand die hij betaalt,
 * dus de maand van vandaag; wordt hij eerder verwerkt, dan de maand van de geplande betaling (GRO-149). Het abonnement
 * zelf houdt zijn basisbedrag; alleen de verlengingsorder verandert.
 */
add_filter(
	'wcs_renewal_order_created',
	function ( $order, $subscription ) {
		$plan      = grovia_abo_verlengmaand( grovia_abo_volgende_lokaal( $subscription ), wp_date( 'Y-m-d H:i:s' ) );
		$maand     = $plan['maand'];
		$maandabo  = false;
		$gewijzigd = false;

		foreach ( $order->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			// Jaarabonnement (GRO-125): 40 × de jaarprijs, geen verrekening.
			if ( grovia_abo_is_jaar( $subscription ) ) {
				grovia_abo_jaar_verlenging( $order, $item, $abo );
				$gewijzigd = true;
				continue;
			}
			// Trainingen in een goedgekeurde pauze van dit abonnement tellen niet mee (GRO-112).
			$lessen = grovia_abo_lessen_voor( $subscription, $abo['academie'] );
			$aantal = grovia_abo_trainingen( $lessen, $abo['academie'], $maand );
			$bedrag = grovia_abo_bedrag( $aantal, $abo['prijs_cent'] );
			$item->set_quantity( max( 1, $aantal ) ); // aantal 0 (zomerstop) tonen we als 1 regel van € 0
			$item->set_subtotal( $bedrag );
			$item->set_total( $bedrag );
			$item->save();
			$order->add_order_note(
				sprintf(
					'Grovia: %d training(en) in %s bij %s × € %s = € %s.',
					$aantal,
					$maand,
					$abo['academie'],
					number_format( $abo['prijs_cent'] / 100, 2, ',', '' ),
					number_format( (float) $bedrag, 2, ',', '' )
				)
			);
			// Korting voor eerder betaalde trainingen die uitvielen, en deze maand vastleggen (GRO-121).
			grovia_abo_verreken_bij_verlenging( $order, $subscription, $abo, $maand, $aantal, $lessen );
			$maandabo  = true;
			$gewijzigd = true;
		}

		if ( $maandabo ) {
			$order->update_meta_data( '_grovia_maand', $maand );
			if ( null !== $plan['volgende'] ) {
				grovia_abo_schuif_betaling_door( $order, $subscription, $plan['volgende'], $maand );
			}
		}

		if ( $gewijzigd ) {
			$order->calculate_totals();
			$order->save();
		}
		return $order;
	},
	10,
	2
);

/** Wat de start-up fee van dit abonnement vandaag betaalt: [ 'maand' => 'Y-m', 'aantal' => n ]. */
function grovia_abo_startup_vandaag( array $abo ): array {
	return grovia_abo_startup( grovia_abo_lessen(), $abo['academie'], wp_date( 'Y-m-d' ) );
}

/** Idem bij een gekozen start (GRO-134): 'nu' of 'Y-m-01'. */
function grovia_abo_startup_voor( array $abo, string $keuze ): array {
	return grovia_abo_startup( grovia_abo_lessen(), $abo['academie'], grovia_abo_startdatum( $keuze, wp_date( 'Y-m-d' ) ) );
}

/** De startkeuze die bij dit product in de winkelwagen hoort (meta op het product in de regel), anders 'nu'. */
function grovia_abo_keuze_van( $product ): string {
	$keuze = is_object( $product ) ? (string) $product->get_meta( '_grovia_start_keuze' ) : '';
	return '' !== $keuze ? $keuze : 'nu';
}

/** De startkeuzes voor een abonnementsproduct vandaag. */
function grovia_abo_startopties_voor( array $abo ): array {
	return grovia_abo_startopties( grovia_abo_lessen(), $abo['academie'], wp_date( 'Y-m-d' ) );
}

/*
 * Start-up fee: de resterende trainingen van de lopende maand (vanaf vandaag) × prijs; is er deze maand niets meer,
 * dan de trainingen van de volgende maand. Met "Charge on the next billing date" is dit de eerste betaling.
 */
add_filter(
	'woocommerce_subscriptions_product_sign_up_fee',
	function ( $fee, $product ) {
		$abo = grovia_abo_product( $product );
		if ( null === $abo ) {
			return $fee;
		}
		if ( grovia_abo_is_jaar( $product ) ) {
			return 0; // jaarabonnement: het hele jaar is de eerste betaling (GRO-125)
		}
		return grovia_abo_bedrag( grovia_abo_startup_voor( $abo, grovia_abo_keuze_van( $product ) )['aantal'], $abo['prijs_cent'] );
	},
	10,
	2
);

/*
 * Eerste verlenging pas na de maand die de start-up fee al betaalt: bij een start-up fee voor de volgende maand, en
 * bij afsluiten op de 1e (dan dekt de start-up fee de hele maand). Zonder dit zou die maand twee keer betaald worden.
 * In de winkelwagen (toont "First renewal" goed en geeft de datum door aan het abonnement) ...
 */
add_filter(
	'wcs_recurring_cart_next_payment_date',
	function ( $datum, $recurring_cart, $product ) {
		$abo = grovia_abo_product( $product );
		if ( null === $abo || ! is_string( $datum ) ) {
			return $datum;
		}
		if ( grovia_abo_is_jaar( $product ) ) {
			return grovia_abo_jaar_eerste_verlenging( grovia_abo_keuze_van( $product ) ); // twaalf maanden na de start (GRO-125)
		}
		return grovia_abo_volgende_betaling( $datum, grovia_abo_startup_voor( $abo, grovia_abo_keuze_van( $product ) )['maand'] ) ?? $datum;
	},
	20,
	3
);

/* ... en als vangnet op het abonnement zelf, direct na het aanmaken bij het afrekenen. */
add_action(
	'woocommerce_checkout_subscription_created',
	function ( $subscription ) {
		foreach ( $subscription->get_items() as $item ) {
			$abo = grovia_abo_product( $item->get_product() );
			if ( null === $abo ) {
				continue;
			}
			if ( grovia_abo_is_jaar( $subscription ) ) {
				$nieuw = grovia_abo_jaar_eerste_verlenging( (string) ( $item->get_meta( '_grovia_start_keuze' ) ?: 'nu' ) );
				$subscription->update_dates( array( 'next_payment' => $nieuw ) );
				$subscription->add_order_note( sprintf( 'Grovia: jaarabonnement, eerste verlenging op %s.', substr( $nieuw, 0, 10 ) ) );
				return;
			}
			$gedekt = grovia_abo_startup_voor( $abo, (string) ( $item->get_meta( '_grovia_start_keuze' ) ?: 'nu' ) )['maand'];
			$nieuw  = grovia_abo_volgende_betaling( (string) $subscription->get_date( 'next_payment' ), $gedekt );
			if ( null !== $nieuw ) {
				$subscription->update_dates( array( 'next_payment' => $nieuw ) );
				$subscription->add_order_note( sprintf( 'Grovia: start-up fee dekt %s, eerste verlenging verschoven naar %s.', $gedekt, substr( $nieuw, 0, 10 ) ) );
			}
			return;
		}
	}
);

/* ---------------------------------------------------------------------------------------------------------------
 * GRO-108: per kind een eigen abonnement. Het kind staat per regel (productpagina), niet meer op de checkout;
 * abonnementen worden apart afgerekend en elke abonnementsregel wordt een eigen abonnement.
 * ------------------------------------------------------------------------------------------------------------ */

/** Is deze regel in de winkelwagen een abonnement? */
function grovia_abo_is_regel( array $regel ): bool {
	return isset( $regel['data'] ) && null !== grovia_abo_product( $regel['data'] );
}

/** Per regel in de winkelwagen: is het een abonnement. */
function grovia_abo_winkelwagen(): array {
	if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
		return array();
	}
	return array_values( array_map( 'grovia_abo_is_regel', WC()->cart->get_cart() ) );
}

/* Op de productpagina van een abonnement: een eigen kind kiezen (ingelogd, GRO-109) of een nieuw kind invullen. */
add_action(
	'woocommerce_before_add_to_cart_button',
	function () {
		global $product;
		if ( ! is_product() || null === grovia_abo_product( $product ) ) {
			return;
		}
		grovia_abo_kindkeuze_tonen( grovia_abo_kinderen( get_current_user_id() ) );
	},
	10
);

/* Toevoegen: abonnementen apart afrekenen, en bij een abonnement de kindgegevens controleren. */
add_filter(
	'woocommerce_add_to_cart_validation',
	function ( $passed, $product_id ) {
		$is_abo = null !== grovia_abo_product( wc_get_product( $product_id ) );
		if ( ! grovia_abo_mag_erbij( $is_abo, grovia_abo_winkelwagen() ) ) {
			wc_add_notice( 'Een abonnement reken je apart af. Rond eerst de bestelling in je winkelwagen af, of haal die eruit.', 'error' );
			return false;
		}
		// Alleen bij een toevoeging vanaf het productformulier (of ?add-to-cart=). Subscriptions zet zelf ook producten in
		// de winkelwagen (een openstaande verlenging betalen, opnieuw afsluiten); die hebben hun kind al.
		if ( $is_abo && isset( $_REQUEST['add-to-cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$invoer = grovia_abo_kind_uit_formulier();
			$fout   = $invoer['fout'];
			if ( null === $fout ) {
				$in_wagen = array_values( array_filter( array_column( WC()->cart ? WC()->cart->get_cart() : array(), 'grovia_abo_kind' ) ) );
				if ( grovia_abo_kind_dubbel( $in_wagen, $invoer['kind'] ) ) {
					$fout = 'Er staat al een abonnement voor dit kind in je winkelwagen.';
				} elseif ( ! empty( $invoer['kind']['id'] ) && grovia_abo_kind_heeft_abonnement( get_current_user_id(), $invoer['kind']['id'], (int) $product_id ) ) {
					$fout = 'Dit kind heeft al een abonnement op deze training. Kijk bij Mijn account.';
				}
			}
			// GRO-134: de startkeuze moet een van de aangeboden keuzes zijn.
			$keuze = sanitize_text_field( wp_unslash( $_REQUEST['grovia_abo_start'] ?? 'nu' ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( null === $fout && ! grovia_abo_startkeuze_geldig( $keuze, grovia_abo_startopties_voor( grovia_abo_product( wc_get_product( $product_id ) ) ) ) ) {
				$fout = 'Kies wanneer je kind start.';
			}
			if ( null !== $fout ) {
				wc_add_notice( $fout, 'error' );
				return false;
			}
		}
		return $passed;
	},
	30,
	2
);

/* Het kind bewaren bij de regel; twee kinderen geven zo twee regels. */
add_filter(
	'woocommerce_add_cart_item_data',
	function ( $data, $product_id ) {
		if ( null === grovia_abo_product( wc_get_product( $product_id ) ) || ! isset( $_REQUEST['add-to-cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return $data;
		}
		$kind = grovia_abo_kind_uit_formulier();
		if ( null === $kind['fout'] ) {
			$data['grovia_abo_kind'] = $kind['kind'];
		}
		$data['grovia_abo_start'] = sanitize_text_field( wp_unslash( $_REQUEST['grovia_abo_start'] ?? 'nu' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		return $data;
	},
	30,
	2
);

/* Het kind tonen in winkelwagen en checkout. */
add_filter(
	'woocommerce_get_item_data',
	function ( $item_data, $regel ) {
		if ( ! empty( $regel['grovia_abo_kind'] ) ) {
			$item_data[] = array( 'name' => 'Kind', 'value' => $regel['grovia_abo_kind']['naam'] );
			$item_data[] = array( 'name' => 'Geboortedatum', 'value' => $regel['grovia_abo_kind']['geboortedatum'] );
		}
		if ( ! empty( $regel['grovia_abo_start'] ) ) {
			$item_data[] = array( 'name' => 'Start', 'value' => grovia_abo_start_tekst( (string) $regel['grovia_abo_start'] ) );
		}
		return $item_data;
	},
	30,
	2
);

/** "zo snel mogelijk" of "per 1 januari 2027". */
function grovia_abo_start_tekst( string $keuze ): string {
	return preg_match( '/^\d{4}-\d{2}-01$/', $keuze ) ? 'per 1 ' . grovia_abo_maand_naam( substr( $keuze, 0, 7 ) ) : 'zo snel mogelijk';
}

/* GRO-134: de startkeuze op het product in de regel, zodat startbedrag en eerste incasso per regel kloppen. */
foreach ( array( 'woocommerce_add_cart_item', 'woocommerce_get_cart_item_from_session' ) as $grovia_haak ) {
	add_filter(
		$grovia_haak,
		function ( $regel ) {
			if ( ! empty( $regel['grovia_abo_start'] ) && isset( $regel['data'] ) && is_object( $regel['data'] ) ) {
				$regel['data']->update_meta_data( '_grovia_start_keuze', (string) $regel['grovia_abo_start'] );
			}
			return $regel;
		},
		20
	);
}
unset( $grovia_haak );

/*
 * Eén per regel: een tweede kind is een tweede regel. Niet bij het betalen van een mislukte verlenging (GRO-110):
 * Subscriptions zet dan de verlengingsorder in de winkelwagen, met als aantal het aantal trainingen, en een
 * "slechts 1"-fout leegt die winkelwagen.
 */
add_filter(
	'woocommerce_is_sold_individually',
	function ( $individueel, $product ) {
		if ( null === grovia_abo_product( $product ) ) {
			return $individueel;
		}
		return ! ( function_exists( 'wcs_cart_contains_renewal' ) && function_exists( 'WC' ) && WC()->cart && wcs_cart_contains_renewal() );
	},
	10,
	2
);

/* Splitsen: elke abonnementsregel een eigen terugkerende winkelwagen, dus een eigen abonnement en incasso. */
add_filter(
	'woocommerce_subscriptions_recurring_cart_key',
	function ( $sleutel, $regel ) {
		return is_array( $regel ) && grovia_abo_is_regel( $regel ) && ! empty( $regel['key'] )
			? grovia_abo_eigen_sleutel( (string) $sleutel, (string) $regel['key'] )
			: $sleutel;
	},
	10,
	2
);

/* Het kind op de orderregel en op de regel van het abonnement (Subscriptions gebruikt dezelfde hook). */
add_action(
	'woocommerce_checkout_create_order_line_item',
	function ( $item, $regelsleutel, $regel ) {
		if ( ! empty( $regel['grovia_abo_kind'] ) ) {
			$item->add_meta_data( 'Naam kind', $regel['grovia_abo_kind']['naam'], true );
			// GRO-134: de gekozen start, en de datum waarop die neerkomt.
			$keuze = (string) ( $regel['grovia_abo_start'] ?? 'nu' );
			$item->add_meta_data( '_grovia_start_keuze', $keuze, true );
			$item->add_meta_data( '_grovia_start', grovia_abo_startdatum( $keuze, wp_date( 'Y-m-d' ) ), true );
			$item->add_meta_data( 'Geboortedatum kind', $regel['grovia_abo_kind']['geboortedatum'], true );
			// GRO-109: het kind in het profiel van de (eventueel net aangemaakte) ouder, met een vaste id op de regel.
			$id = grovia_abo_kind_in_profiel( get_current_user_id(), $regel );
			if ( '' !== $id ) {
				$item->add_meta_data( '_grovia_kind_id', $id, true );
			}
		}
	},
	30,
	3
);

/* Interne velden niet tonen in het beheerscherm van orders en abonnementen. */
add_filter(
	'woocommerce_hidden_order_itemmeta',
	fn( $verborgen ) => array_merge( (array) $verborgen, array( '_grovia_kind_id', '_grovia_start_keuze', '_grovia_start' ) )
);

/* Bij precies één kind ook op de bestelling, zodat de bestaande keten (Sheet, Ixly) werkt zoals nu. */
add_action(
	'woocommerce_checkout_create_order',
	function ( $order ) {
		$kinderen = array();
		foreach ( WC()->cart->get_cart() as $regel ) {
			if ( ! empty( $regel['grovia_abo_kind'] ) ) {
				$kinderen[] = $regel['grovia_abo_kind'];
			}
		}
		$kind = grovia_abo_kind_voor_bestelling( $kinderen );
		if ( null !== $kind ) {
			$order->update_meta_data( 'Naam kind', $kind['naam'] );
			$order->update_meta_data( 'Geboortedatum kind', $kind['geboortedatum'] );
		}
	},
	20
);

/* De kindvelden op de checkout (functions.php) zijn niet nodig als de winkelwagen abonnementen bevat. */
add_filter(
	'grovia_checkout_vraagt_kind',
	function ( $vraagt ) {
		return in_array( true, grovia_abo_winkelwagen(), true ) ? false : $vraagt;
	}
);

/* Vangnet: een gemengde winkelwagen (bijv. van voor deze plugin) kan niet afgerekend worden. */
add_action(
	'woocommerce_check_cart_items',
	function () {
		if ( grovia_abo_gemengd( grovia_abo_winkelwagen() ) ) {
			wc_add_notice( 'Een abonnement reken je apart af. Haal het abonnement of de andere producten uit je winkelwagen.', 'error' );
		}
	}
);
