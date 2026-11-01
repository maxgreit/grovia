<?php
/**
 * Tests voor grovia_seizoen_code() in grovia-automations.php.
 *
 * Draaien (geen PHP op de Mac, dus via Docker):
 *   docker run --rm -v "$PWD":/app -w /app php:8.3-cli php tests/php/test_seizoen_code.php
 */

// Minimale WordPress-stubs zodat het pluginbestand laadt.
function add_action( ...$args ) {}
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }

require __DIR__ . '/../../plugins/grovia-automations/grovia-automations.php';

$gevallen = [
    // [jaar, maand, verwacht, omschrijving]
    [ 2026, 1,  '2526', 'januari hoort bij het lopende seizoen' ],
    [ 2026, 4,  '2526', 'april is nog het oude seizoen' ],
    [ 2026, 5,  '2627', '1 mei is de omslag (ADR-014)' ],
    [ 2026, 6,  '2627', 'voorverkoop C1 in juni hoort bij het nieuwe seizoen' ],
    [ 2026, 7,  '2627', 'voorverkoop C1 in juli hoort bij het nieuwe seizoen' ],
    [ 2026, 10, '2627', 'C2 in oktober zit in hetzelfde seizoen als C1 uit juni' ],
    [ 2027, 4,  '2627', 'april 2027 is nog seizoen 2627' ],
    [ 2027, 6,  '2728', 'voorverkoop juni 2027 is het volgende seizoen' ],
    [ 2099, 12, '9900', 'eeuwgrens' ],
];

$fouten = 0;
foreach ( $gevallen as [ $jaar, $maand, $verwacht, $omschrijving ] ) {
    $uitkomst = grovia_seizoen_code( $jaar, $maand );
    if ( $uitkomst === $verwacht ) {
        echo "✔ $omschrijving ($jaar-$maand → $uitkomst)\n";
    } else {
        echo "✘ $omschrijving ($jaar-$maand): verwacht $verwacht, kreeg " . var_export( $uitkomst, true ) . "\n";
        $fouten++;
    }
}

echo "\n" . ( count( $gevallen ) - $fouten ) . ' passed, ' . $fouten . " failed\n";
exit( $fouten ? 1 : 0 );
