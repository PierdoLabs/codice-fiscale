<?php
/**
 * Benchmark delle operazioni principali.
 *
 *   php benchmark/benchmark.php [iterazioni]
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use PierdoLabs\CodiceFiscale\CodiceFiscale;
use PierdoLabs\CodiceFiscale\Places;

$n = (int) ($argv[1] ?? 20000);

/** Esegue $fn $n volte e stampa operazioni/secondo e microsecondi per operazione. */
function bench(string $label, int $n, callable $fn): void
{
    $fn(0); // warm-up
    $t = hrtime(true);
    for ($i = 0; $i < $n; $i++) {
        $fn($i);
    }
    $ns = hrtime(true) - $t;
    printf("%-44s %10s op/s %8.2f µs/op\n", $label, number_format($n / ($ns / 1e9), 0, ',', '.'), $ns / $n / 1e3);
}

printf("PHP %s, %s iterazioni per test\n\n", PHP_VERSION, number_format($n, 0, ',', '.'));

// Caricamento a freddo dell'archivio luoghi (avviene una sola volta per processo)
$m = memory_get_usage();
$t = hrtime(true);
Places::byCode('H501');
printf("%-44s %10.1f ms, %5.1f MB\n", 'Primo caricamento data/places.json', (hrtime(true) - $t) / 1e6, (memory_get_usage() - $m) / 1048576);
$t = hrtime(true);
Places::search('Roma');
printf("%-44s %10.1f ms, %5.1f MB\n\n", 'Primo indice per nome (Places::search)', (hrtime(true) - $t) / 1e6, (memory_get_usage() - $m) / 1048576);

// Campione realistico: 1000 codici casuali generati con codici catastali reali
mt_srand(42);
$codes = [];
$placeCodes = ['H501', 'F205', 'L219', 'F839', 'A952', 'Z112', 'Z404', 'Z135', 'Z330', 'A036'];
$names = ['Maria Grazia', 'Gian Luca', 'Anna Maria', 'Pier Paolo', 'Mario', 'Giuseppe', 'Francesca', 'Luca', 'Chiara', 'Jean-Pierre'];
$surnames = ['Rossi', 'De Luca', 'Dell\'Acqua', 'Esposito Russo', 'Bianchi', 'Lo Giudice', 'Ferrari', 'Müller', 'D\'Angelo', 'Russo'];
for ($i = 0; $i < 1000; $i++) {
    $date = sprintf('%04d-%02d-%02d', mt_rand(1930, 2020), mt_rand(1, 12), mt_rand(1, 28));
    $place = $placeCodes[mt_rand(0, 9)];
    if ($place === 'A036') {
        $date = '1925-06-01'; // comune soppresso nel 1927
    }
    $codes[] = CodiceFiscale::generate($surnames[mt_rand(0, 9)], $names[mt_rand(0, 9)], $date, mt_rand(0, 1) ? 'M' : 'F', $place);
}
$omocodes = array_map(function ($c) {
    return CodiceFiscale::omocodes($c)[6];
}, array_slice($codes, 0, 100));
$invalid = array_map(function ($c) {
    return substr($c, 0, 15) . ($c[15] === 'A' ? 'B' : 'A');
}, $codes);

bench('generate (luogo per codice)', $n, function ($i) {
    CodiceFiscale::generate('Rossi', 'Maria Grazia', '1980-01-01', 'F', 'H501');
});
bench('generate (luogo per nome)', $n, function ($i) {
    CodiceFiscale::generate('Rossi', 'Maria Grazia', '1980-01-01', 'F', 'Roma');
});
bench('generate (stato estero per nome)', $n, function ($i) {
    CodiceFiscale::generate('Müller', 'Anna', '1990-05-20', 'F', 'Germania');
});
bench('isValid (codici validi)', $n, function ($i) use ($codes) {
    CodiceFiscale::isValid($codes[$i % 1000]);
});
bench('isValid (check char errato)', $n, function ($i) use ($invalid) {
    CodiceFiscale::isValid($invalid[$i % 1000]);
});
bench('isValid (omocodia livello 7)', $n, function ($i) use ($omocodes) {
    CodiceFiscale::isValid($omocodes[$i % 100]);
});
bench('validate (con messaggi)', $n, function ($i) use ($invalid) {
    CodiceFiscale::validate($invalid[$i % 1000]);
});
bench('decode', $n, function ($i) use ($codes) {
    CodiceFiscale::decode($codes[$i % 1000]);
});
bench('decode + toArray', $n, function ($i) use ($codes) {
    CodiceFiscale::decode($codes[$i % 1000])->toArray();
});
bench('matchesName', $n, function ($i) use ($codes) {
    CodiceFiscale::matchesName($codes[$i % 1000], 'Rossi', 'Maria Grazia');
});
bench('omocodes (7 varianti)', $n, function ($i) use ($codes) {
    CodiceFiscale::omocodes($codes[$i % 1000]);
});
bench('Places::byCode', $n, function ($i) use ($placeCodes) {
    Places::byCode($placeCodes[$i % 10]);
});
bench('suggestNames (10 cognomi + 10 nomi)', (int) ($n / 10), function ($i) use ($codes) {
    CodiceFiscale::suggestNames($codes[$i % 1000]);
});
bench('Places::search', $n, function ($i) {
    Places::search('Reggio nell\'Emilia');
});

printf("\nMemoria di picco: %.1f MB\n", memory_get_peak_usage() / 1048576);
