<?php
/**
 * Jaarabonnement (GRO-125): rekendeel.
 *
 * Puur PHP, zonder WordPress, zodat het los te testen is (tests/php/test_abonnementen_jaar.php).
 *
 * Besluiten (Grovia 1–2 december, Max 10 december): 40 trainingen × de jaarprijs per training, in één keer vooraf,
 * twaalf maanden vanaf de start, daarna automatisch verlengen tegen de jaarprijs van dat moment. Geen verrekening bij
 * uitval en geen pauze. Opzeggen = niet verlengen, uiterlijk een maand voor de verlengdatum; daarna stopt het
 * abonnement pas na het volgende jaar.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Is dit de facturatieperiode van een jaarabonnement (Subscriptions: 'day', 'week', 'month', 'year')? */
function grovia_abo_is_jaar_periode( string $periode ): bool {
	return 'year' === $periode;
}

/** Een datum (Y-m-d) een aantal maanden verder of terug; bestaat de dag niet (31e, 29 februari), dan de laatste dag. */
function grovia_abo_maanden_verder( string $datum, int $maanden ): string {
	$d     = new DateTimeImmutable( $datum );
	$eerst = $d->modify( 'first day of this month' )->modify( sprintf( '%+d months', $maanden ) );
	$dag   = min( (int) $d->format( 'j' ), (int) $eerst->format( 't' ) );
	return $eerst->format( 'Y-m-' ) . sprintf( '%02d', $dag );
}

/** Einde van een jaar (Y-m-d): twaalf maanden na de start. Dit is ook de verlengdatum. */
function grovia_abo_jaar_einde( string $start ): string {
	return grovia_abo_maanden_verder( $start, 12 );
}

/** Laatste dag om op te zeggen zonder dat er verlengd wordt: een maand voor de verlengdatum. */
function grovia_abo_jaar_opzeg_deadline( string $verlengdatum ): string {
	return grovia_abo_maanden_verder( $verlengdatum, -1 );
}

/**
 * Einddatum bij opzeggen vandaag: de verlengdatum als de deadline nog niet voorbij is, anders een jaar later (de
 * verlenging gaat dan nog door).
 */
function grovia_abo_jaar_opzeg_einde( string $vandaag, string $verlengdatum ): string {
	return $vandaag <= grovia_abo_jaar_opzeg_deadline( $verlengdatum ) ? $verlengdatum : grovia_abo_jaar_einde( $verlengdatum );
}

/** Trainingen van een academie van de start tot het einde van het jaar (einde zelf niet meegeteld). */
function grovia_abo_jaar_trainingen( array $lessen, string $academie, string $start ): int {
	$einde = grovia_abo_jaar_einde( $start );
	return count( array_filter( (array) ( $lessen[ $academie ] ?? array() ), fn( $d ) => $d >= $start && $d < $einde ) );
}
