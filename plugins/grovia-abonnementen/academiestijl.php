<?php
/**
 * Clubkleuren per academie (GRO-141, GRO-142), uit docs/mockups-abonnementen/academie.js.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_pagina.php).
 * Logo's en hero-foto's staan in de mediabibliotheek van grovia.nl.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GROVIA_ABO_UPLOADS = 'https://grovia.nl/wp-content/uploads/';

/** Stijl van de Grovia-huisstijl: voor een onbekende academie. */
const GROVIA_ABO_HUISSTIJL = array(
	'naam'   => 'Grovia',
	'accent' => '#FF5C00',
	'hover'  => '#E65200',
	'op'     => '#FFFFFF',
	'zacht'  => '#FFF4EC',
	'tweede' => '#454B1B',
	'logo'   => '',
	'hero'   => '',
);

/**
 * Kleuren, logo en hero van een academie. Sleutels: naam, accent, hover, op (tekst op het accent), zacht (licht vlak),
 * tweede (tweede clubkleur), logo, hero. Een onbekende code krijgt de Grovia-huisstijl.
 *
 * @return array{naam:string,accent:string,hover:string,op:string,zacht:string,tweede:string,logo:string,hero:string}
 */
function grovia_abo_academie_stijl( string $code ): array {
	$u = GROVIA_ABO_UPLOADS;
	$stijlen = array(
		'SU'  => array(
			'naam'   => 'Schagen United Academie',
			'accent' => '#FEDF32',
			'hover'  => '#F0CF14',
			'op'     => '#000000',
			'zacht'  => '#FFF9D6',
			'tweede' => '#1A1A1A',
			'logo'   => $u . '2026/03/schagen_united_academie_logo_transparant.png',
			'hero'   => $u . '2026/07/WhatsApp-Image-2026-06-28-at-12.21.35-scaled-e1782934543447.jpeg',
		),
		'KA'  => array(
			'naam'   => 'Kolping Academie',
			'accent' => '#E63812',
			'hover'  => '#C92F0E',
			'op'     => '#FFFFFF',
			'zacht'  => '#FDEBE6',
			'tweede' => '#1F3C88',
			'logo'   => $u . '2026/02/logo-kolpingacademie-blauw.png',
			'hero'   => $u . '2026/01/kolpingacademie-ls-_0034_image00040-e1782934000229.jpg',
		),
		'SVW' => array(
			'naam'   => "SVW'27 Academie",
			'accent' => '#518F34',
			'hover'  => '#447A2B',
			'op'     => '#000000',
			'zacht'  => '#E9F2E4',
			'tweede' => '#1A1A1A',
			'logo'   => $u . '2026/09/ChatGPT-Image-26-sep-2026-09_52_52-600x649.png',
			'hero'   => $u . '2026/08/1287.jpg',
		),
	);
	return $stijlen[ $code ] ?? GROVIA_ABO_HUISSTIJL;
}

/**
 * CSS-variabelen voor een style-attribuut: de accentkleur van de academie in plaats van het Grovia-oranje.
 * De stijlbladen gebruiken --oranje, --oranje-hover, --op-accent, --accent-zacht en --tweede.
 */
function grovia_abo_academie_css_vars( string $code ): string {
	$s = grovia_abo_academie_stijl( $code );
	return sprintf(
		'--oranje:%s;--oranje-hover:%s;--op-accent:%s;--accent-zacht:%s;--tweede:%s',
		$s['accent'],
		$s['hover'],
		$s['op'],
		$s['zacht'],
		$s['tweede']
	);
}
