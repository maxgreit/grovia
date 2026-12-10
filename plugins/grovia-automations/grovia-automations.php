<?php
/**
 * Plugin Name: Grovia Automations
 * Description: Custom tag logica voor Funnelkit / Ixly workflow
 * Version: 2.0
 * Author: Grovia
 */

// Funnelkit REST API key — aanmaken via Funnelkit → Settings → REST API
// Zet deze in wp-config.php als: define( 'GROVIA_FUNNELKIT_API_KEY', 'jouw-sleutel' );
if ( ! defined( 'GROVIA_FUNNELKIT_API_KEY' ) ) {
    define( 'GROVIA_FUNNELKIT_API_KEY', '' );
}

// Pure functies voor abonnement, verlenging en tagbasis (GRO-113)
require_once plugin_dir_path( __FILE__ ) . 'grovia-keten.php';

// Koppelt de functie aan Funnelkit's callback systeem
add_action( 'grovia_generate_ixly_tag', 'grovia_generate_ixly_tag' );

function grovia_generate_ixly_tag( $data ) {

    $log   = [];
    $log[] = '=== Grovia Tag Callback gestart ===';
    $log[] = 'Data ontvangen: ' . print_r( $data, true );

    $order_id = $data['order_id'] ?? null;
    if ( ! $order_id ) {
        $log[] = 'STOP: geen order_id gevonden.';
        grovia_mail_log( $log );
        return;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        $log[] = 'STOP: order niet gevonden voor ID ' . $order_id;
        grovia_mail_log( $log );
        return;
    }

    $log[] = 'Order gevonden: #' . $order_id;

    // Contact ID komt direct uit de Funnelkit callback data
    $contact_id = $data['contact_id'] ?? null;
    $log[]      = 'Contact ID uit callback: ' . print_r( $contact_id, true );

    if ( ! $contact_id ) {
        $log[] = 'STOP: geen contact_id in callback data.';
        grovia_mail_log( $log );
        return;
    }

    // Seizoencode uit aankoopdatum (1 mei = start nieuw seizoen, zie ADR-020)
    $season_code = grovia_seizoen_code(
        (int) $order->get_date_created()->date('Y'),
        (int) $order->get_date_created()->date('m')
    );
    $log[]       = 'Seizoencode: ' . $season_code;

    // Schoolcode — gebaseerd op productcategorie slug
    // Nieuwe school toevoegen: 'categorie-slug' => 'XX', én de code in
    // GROVIA_SCHOOLCODES (grovia-keten.php), anders negeert de router de tag.
    $school_map = [
        'schagen-united'   => 'SU',
        'kolping-academie' => 'KA',
        'minimove'         => 'MM',
        'svw27-academie'   => 'SVW',
    ];

    // Typecode — whitelist voor WhatsApp uitnodiging
    // Producten met deze categorieën triggeren een WhatsApp groepsuitnodiging
    $type_map = [
        'voetbaltraining' => 'VT',
        'keeperstraining' => 'KT',
    ];

    // Categorieën die de WhatsApp-uitnodiging uitsluiten.
    $uitsluit_wa_categorieen = [ 'evenement' ];

    // Categorieën die de assessment-tag (Ixly/Action Type) uitsluiten. 'proef-training'
    // staat hier sinds 2026-09-25 los van de WA-uitsluiting: proeftraining-deelnemers
    // (SVW) moeten wél de WhatsApp-groepsuitnodiging krijgen, maar geen Ixly/Action
    // Type-uitnodiging -- die volgt pas ná de proeftraining, bij een echte inschrijving.
    $uitsluit_assessment_categorieen = [ 'evenement', 'proef-training' ];

    // Fasecode — gebaseerd op variatie-attribuut pa_inschrijving
    // Nieuwe fase toevoegen: 'attribuut-waarde' => 'XX',
    $fase_map = [
        'cyclus-1'                     => 'C1',
        'cyclus-2'                     => 'C2',
        'cyclus-3'                     => 'C3',
        'cyclus-4'                     => 'C4',
        'seizoenkaart-inclusief-tenue' => 'SMT',
        'seizoenkaart-zonder-tenue'    => 'SZT',
        // MiniMove-strippenkaarten (2026-08-05). Staan hier NIET om een assessment te
        // triggeren -- MiniMove valt hieronder alsnog af op de 'MM'-check. Ze staan hier
        // zodat de debug-log de échte reden noemt ("MiniMove doet niet mee") in plaats
        // van "school of fase niet gevonden", en zodat een strippenkaart die ooit onder
        // KA/SU verkocht wordt niet stil zonder assessment-uitnodiging blijft: de
        // fase-check hierboven komt vóór de MM-check, dus een onbekende slug laat een
        // KA/SU-kind zonder uitnodiging achter, met alleen een logregel.
        'cyclus-1-strippenkaart-4-keer' => 'C1SK4',
        'cyclus-1-strippenkaart-6-keer' => 'C1SK6',
        'cyclus-1-strippenkaart-8-keer' => 'C1SK8',
        'cyclus-2-strippenkaart-4-keer' => 'C2SK4',
        'cyclus-2-strippenkaart-6-keer' => 'C2SK6',
        'cyclus-2-strippenkaart-8-keer' => 'C2SK8',
        'cyclus-3-strippenkaart-4-keer' => 'C3SK4',
        'cyclus-3-strippenkaart-6-keer' => 'C3SK6',
        'cyclus-3-strippenkaart-8-keer' => 'C3SK8',
        'cyclus-4-strippenkaart-4-keer' => 'C4SK4',
        'cyclus-4-strippenkaart-6-keer' => 'C4SK6',
        'cyclus-4-strippenkaart-8-keer' => 'C4SK8',
    ];

    // Naam kind uit de order-meta (ingevuld door ouder bij checkout). Per regel wint
    // de regel-meta 'Naam kind' (abonnementen, ook bij twee kinderen in één order).
    // Is beide leeg, dan komt de tag zonder naam-slug en blokkeert de
    // assessment-guard per seizoen (oud gedrag).
    $order_naam_kind = trim( (string) $order->get_meta( 'Naam kind' ) );
    $log[]           = 'Naam kind (order): ' . ( $order_naam_kind ?: '(leeg)' );

    // Verlenging van een abonnement (GRO-113): nooit een groepsapp-uitnodiging, en
    // de test alleen bij de eerste verlenging in een nieuw seizoen (V1).
    $is_verlenging   = function_exists( 'wcs_order_contains_renewal' ) && wcs_order_contains_renewal( $order );
    $verlenging_test = false;
    if ( $is_verlenging ) {
        $seizoen_vorige  = grovia_seizoen_vorige_order( $order );
        $verlenging_test = grovia_verlenging_start_test( $season_code, $seizoen_vorige );
        $log[]           = 'Verlenging. Seizoen vorige order: ' . ( $seizoen_vorige ?? '(niet gevonden)' ) . ' → '
            . ( $verlenging_test ? 'verlenging in nieuw seizoen: test' : 'verlenging overgeslagen' );
    }

    $site_url = get_site_url();
    $api_key  = GROVIA_FUNNELKIT_API_KEY;

    // Bijhouden welke WhatsApp-trigger tags aangemaakt moeten worden (dedupliceert per order)
    $wa_tags_aanmaken = [];

    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        if ( ! $product ) {
            $log[] = 'Item overgeslagen: geen product gevonden.';
            continue;
        }

        $log[] = '--- Product: ' . $product->get_name() . ' (slug: ' . $product->get_slug() . ')';

        // Schoolcode via productcategorie van het hoofdproduct
        $parent_id   = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        $school_code = '';
        $terms       = get_the_terms( $parent_id, 'product_cat' );
        $cat_slugs   = ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'slug' ) : [];

        if ( $terms && ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) {
                if ( isset( $school_map[ $term->slug ] ) ) {
                    $school_code = $school_map[ $term->slug ];
                    break;
                }
            }
        }
        $log[] = 'Schoolcode: ' . ( $school_code ?: 'NIET GEVONDEN' );

        // Typecode + uitsluitchecks voor WhatsApp uitnodiging en assessment-tag (los van elkaar)
        $type_code              = '';
        $is_wa_uitsluit         = false;
        $is_assessment_uitsluit = false;
        if ( $terms && ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) {
                if ( in_array( $term->slug, $uitsluit_wa_categorieen, true ) ) {
                    $is_wa_uitsluit = true;
                }
                if ( in_array( $term->slug, $uitsluit_assessment_categorieen, true ) ) {
                    $is_assessment_uitsluit = true;
                }
            }
            if ( ! $is_wa_uitsluit ) {
                foreach ( $terms as $term ) {
                    if ( isset( $type_map[ $term->slug ] ) ) {
                        $type_code = $type_map[ $term->slug ];
                        break;
                    }
                }
            }
        }
        $log[] = 'Typecode: ' . ( $type_code ?: 'NIET GEVONDEN' )
            . ( $is_wa_uitsluit ? ' (uitgesloten van WhatsApp)' : '' )
            . ( $is_assessment_uitsluit ? ' (uitgesloten van assessment)' : '' );

        // WhatsApp trigger tag verzamelen (school + type, niet uitgesloten, geen verlenging)
        if ( $school_code && $type_code && ! $is_verlenging ) {
            $wa_tag = 'WA_' . $school_code . '_' . $type_code;
            if ( ! in_array( $wa_tag, $wa_tags_aanmaken, true ) ) {
                $wa_tags_aanmaken[] = $wa_tag;
            }
        }

        // Fasecode: 'AB' bij een abonnement, anders via pa_inschrijving
        $inschrijving = (string) $item->get_meta( 'pa_inschrijving' );
        $log[]        = 'pa_inschrijving meta waarde: ' . ( '' !== $inschrijving ? $inschrijving : '(leeg)' );
        $fase_code    = grovia_fase_voor_regel( $cat_slugs, $inschrijving, $fase_map );
        $log[]        = 'Fasecode: ' . ( $fase_code ?: 'NIET GEVONDEN' )
            . ( grovia_is_abonnementsregel( $cat_slugs ) ? ' (abonnement)' : '' );

        if ( ! $school_code || ! $fase_code ) {
            $log[] = 'OVERGESLAGEN: school of fase niet gevonden voor dit product.';
            continue;
        }

        if ( $is_assessment_uitsluit ) {
            $log[] = 'OVERGESLAGEN: categorie uitgesloten van assessment-tag (evenement/proeftraining).';
            continue;
        }

        // MiniMove doet niet mee aan Ixly/Action Type-assessment (alleen KA/SU).
        // Losse check t.o.v. $uitsluit_assessment_categorieen, want die zou ook de
        // WhatsApp trigger tag (WA_MM_VT) onderdrukken -- die moet voor MM juist wel
        // blijven werken.
        if ( 'MM' === $school_code ) {
            $log[] = 'OVERGESLAGEN: MiniMove doet niet mee aan Ixly/Action Type-assessment.';
            continue;
        }

        if ( $is_verlenging && ! $verlenging_test ) {
            $log[] = 'OVERGESLAGEN: verlenging in hetzelfde seizoen (of vorige order onbekend), geen test.';
            continue;
        }

        $naam_kind = grovia_naam_kind_voor_regel( (string) $item->get_meta( 'Naam kind' ), $order_naam_kind );
        $naam_slug = $naam_kind ? grovia_naam_slug( $naam_kind ) : '';
        $log[]     = 'Naam kind: ' . ( $naam_kind ?: '(leeg)' ) . ' → slug: ' . ( $naam_slug ?: '(geen)' );

        $tag   = $school_code . $fase_code . $season_code . ( $naam_slug ? '_' . $naam_slug : '' ) . '_' . $order_id;
        $log[] = 'Tag te maken: ' . $tag;

        // Stap 1: Tag aanmaken (wordt genegeerd als die al bestaat)
        $create_response = wp_remote_post(
            $site_url . '/wp-json/funnelkit-automations/tag/add?api_key=' . $api_key,
            [
                'headers' => [ 'Content-Type' => 'application/json' ],
                'body'    => wp_json_encode( [ 'tags' => [ $tag ] ] ),
            ]
        );
        $log[] = 'Stap 1 (tag aanmaken) response: ' . wp_remote_retrieve_body( $create_response );

        // Stap 2: Tag ID ophalen (gepagineerd -- /tags geeft max. 25 per aanroep terug)
        $alle_tags = grovia_alle_tags_ophalen( $site_url, $api_key );
        $tag_id    = grovia_tag_id_zoeken( $alle_tags, $tag );
        $log[]     = 'Stap 2 (tags opgehaald, gepagineerd): ' . count( $alle_tags ) . ' tags totaal. Tag ID gevonden: ' . print_r( $tag_id, true );

        if ( ! $tag_id ) {
            $log[] = 'STOP: tag ID niet gevonden na aanmaken.';
            continue;
        }

        // Stap 3: Tag toewijzen aan contact
        $assign_response = wp_remote_post(
            $site_url . '/wp-json/funnelkit-automations/contact/tag-assign/' . $contact_id . '?api_key=' . $api_key,
            [
                'headers' => [ 'Content-Type' => 'application/json' ],
                'body'    => wp_json_encode( [ 'tags' => [ $tag_id ] ] ),
            ]
        );
        $log[] = 'Stap 3 (tag toewijzen) response: ' . wp_remote_retrieve_body( $assign_response );
    }

    // WhatsApp trigger tags aanmaken en toewijzen aan contact
    foreach ( $wa_tags_aanmaken as $wa_tag ) {
        $log[] = '--- WhatsApp trigger tag: ' . $wa_tag;

        wp_remote_post(
            $site_url . '/wp-json/funnelkit-automations/tag/add?api_key=' . $api_key,
            [
                'headers' => [ 'Content-Type' => 'application/json' ],
                'body'    => wp_json_encode( [ 'tags' => [ $wa_tag ] ] ),
            ]
        );

        $wa_alle_tags = grovia_alle_tags_ophalen( $site_url, $api_key );
        $wa_tag_id    = grovia_tag_id_zoeken( $wa_alle_tags, $wa_tag );

        if ( $wa_tag_id ) {
            wp_remote_post(
                $site_url . '/wp-json/funnelkit-automations/contact/tag-assign/' . $contact_id . '?api_key=' . $api_key,
                [
                    'headers' => [ 'Content-Type' => 'application/json' ],
                    'body'    => wp_json_encode( [ 'tags' => [ $wa_tag_id ] ] ),
                ]
            );
            $log[] = 'WhatsApp trigger tag toegewezen: ' . $wa_tag . ' (ID: ' . $wa_tag_id . ')';
        } else {
            $log[] = 'Waarschuwing: WhatsApp trigger tag ID niet gevonden: ' . $wa_tag;
        }
    }

    $log[] = '=== Callback klaar ===';
    grovia_mail_log( $log );
}

// Logt de callback-run naar de PHP error-log. (De tijdelijke debug-mail met
// klantgegevens is weg sinds versie 1.9.)
function grovia_mail_log( $log ) {
    error_log( 'Grovia Tag Callback: ' . implode( ' | ', $log ) );
}

/**
 * Seizoencode van de vorige betaalde order van hetzelfde abonnement (ouderorder of
 * vorige verlenging), of null als die niet te vinden is (bijv. een handmatig
 * aangemaakt abonnement, of WooCommerce Subscriptions staat uit).
 */
function grovia_seizoen_vorige_order( $order ) {
    if ( ! function_exists( 'wcs_get_subscriptions_for_renewal_order' ) ) {
        return null;
    }

    $gerelateerd = [];
    foreach ( wcs_get_subscriptions_for_renewal_order( $order ) as $abonnement ) {
        foreach ( $abonnement->get_related_orders( 'ids', [ 'parent', 'renewal', 'switch' ] ) as $id ) {
            $o = wc_get_order( $id );
            if ( $o && $o->get_date_created() ) {
                $gerelateerd[ (int) $id ] = [
                    'aangemaakt' => $o->get_date_created()->getTimestamp(),
                    'betaald'    => (bool) $o->get_date_paid(),
                ];
            }
        }
    }
    // Deze verlenging zelf, ook als ze (SEPA) nog niet betaald is.
    $gerelateerd[ (int) $order->get_id() ] = [
        'aangemaakt' => $order->get_date_created()->getTimestamp(),
        'betaald'    => (bool) $order->get_date_paid(),
    ];

    $vorige_id = grovia_vorige_order_id( $gerelateerd, (int) $order->get_id() );
    $vorige    = $vorige_id ? wc_get_order( $vorige_id ) : null;
    if ( ! $vorige ) {
        return null;
    }
    $datum = $vorige->get_date_created();
    return grovia_seizoen_code( (int) $datum->date( 'Y' ), (int) $datum->date( 'm' ) );
}

/**
 * Seizoencode (bijv. '2627') voor een aankoopmaand. Het seizoen begint op 1 mei,
 * Grovia's eigen omslag (ADR-014): de voorverkoop van C1 in mei-juli hoort bij het
 * seizoen dat erna start. Met de oude 1-augustusgrens kreeg een kind met een
 * C1-order uit juni de guard-tag van het vórige seizoen, waardoor zijn C2-order
 * in oktober als late instroom een betaallink kreeg (ADR-020).
 */
function grovia_seizoen_code( $jaar, $maand ) {
    $start = $maand >= 5 ? $jaar : $jaar - 1;
    return substr( (string) $start, 2 ) . substr( (string) ( $start + 1 ), 2 );
}

/**
 * Haalt ALLE tags op via de Funnelkit REST API, met paginering.
 * De /tags-endpoint geeft maximaal 25 tags per aanroep terug (zie "limit" in de
 * response); zonder paginering mist deze functie elke tag die niet in de eerste
 * pagina zit -- precies de bug die "tag ID niet gevonden na aanmaken" veroorzaakte
 * zodra het account meer dan 25 tags had.
 *
 * @return array Lijst van tag-objecten (['ID' => ..., 'name' => ...], ...)
 */
function grovia_alle_tags_ophalen( $site_url, $api_key ) {
    $alle_tags = [];
    $offset    = 0;

    do {
        $response = wp_remote_get(
            $site_url . '/wp-json/funnelkit-automations/tags?api_key=' . $api_key . '&offset=' . $offset,
            [ 'headers' => [ 'Content-Type' => 'application/json' ] ]
        );
        $body  = json_decode( wp_remote_retrieve_body( $response ), true );
        $batch = $body['data']['tags'] ?? [];

        $alle_tags = array_merge( $alle_tags, $batch );
        $offset   += count( $batch );
    } while ( count( $batch ) > 0 );

    return $alle_tags;
}

/**
 * Zoekt het ID van een tag op naam (hoofdletterongevoelig) in een lijst tags,
 * zoals teruggegeven door grovia_alle_tags_ophalen().
 *
 * @return int|null
 */
function grovia_tag_id_zoeken( $alle_tags, $tag_naam ) {
    foreach ( $alle_tags as $t ) {
        if ( strtolower( $t['name'] ) === strtolower( $tag_naam ) ) {
            return $t['ID'];
        }
    }
    return null;
}

// Laad de Assessment Router
require_once plugin_dir_path( __FILE__ ) . 'grovia-assessment-router.php';
