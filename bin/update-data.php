<?php
/**
 * Rigenera data/places.json dalle fonti ufficiali ANPR.
 *
 *   php bin/update-data.php
 *
 * Fonti:
 *  - Comuni (attivi e soppressi, con periodi di validità):
 *    https://www.anagrafenazionale.interno.it/wp-content/uploads/ANPR_archivio_comuni.csv
 *  - Stati esteri (tabella 2 ANPR):
 *    https://www.anagrafenazionale.interno.it/wp-content/uploads/tabella_2_statiesteri.xlsx
 *  - Stati esteri cessati: data/stati-cessati.csv (mantenuto a mano, vedi intestazione del file)
 *
 * Richiede ext-zip solo per leggere l'xlsx (non serve a chi usa la libreria).
 */

require __DIR__ . '/helpers.php';

const COMUNI_URL = 'https://www.anagrafenazionale.interno.it/wp-content/uploads/ANPR_archivio_comuni.csv';
const STATI_URL = 'https://www.anagrafenazionale.interno.it/wp-content/uploads/tabella_2_statiesteri.xlsx';

$root = dirname(__DIR__);
$places = [];

// ---------------------------------------------------------------- comuni
$csv = download(COMUNI_URL);
$f = fopen('php://memory', 'r+');
fwrite($f, $csv);
rewind($f);
$head = fgetcsv($f, 0, ',', '"', '');
$rows = [];
while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
    if (count($r) !== count($head)) {
        continue;
    }
    $r = array_combine($head, $r);
    if (!preg_match('/^[A-Z]\d{3}$/', $r['CODCATASTALE'])) {
        continue;
    }
    $aliases = $r['ALTRADENOMINAZIONE'] !== '' ? [up($r['ALTRADENOMINAZIONE'])] : [];
    $rows[] = [$r['CODCATASTALE'], up($r['DENOMINAZIONE_IT']), $r['SIGLAPROVINCIA'], $r['DATAISTITUZIONE'], $r['DATACESSAZIONE'], $aliases, null];
}
fclose($f);
addRows($places, $rows);
echo 'Comuni: ' . count($rows) . " periodi\n";

// ---------------------------------------------------------------- stati esteri ANPR
$rows = [];
foreach (readXlsx(download(STATI_URL)) as $r) {
    $code = $r['CODAT'] ?? '';
    if (!preg_match('/^Z\d{3}$/', $code)) {
        continue;
    }
    $name = up($r['DENOMINAZIONE'] ?? '') ?: up($r['DENOMINAZIONEISTAT'] ?? '');
    $aliases = array_values(array_unique(array_filter([
        up($r['DENOMINAZIONEISTAT'] ?? ''),
        up($r['DENOMINAZIONEISTAT_EN'] ?? ''),
    ], function ($a) use ($name) {
        return $a !== '' && $a !== $name;
    })));
    $rows[] = [$code, $name, null, xlsDate($r['DATAINIZIOVALIDITA'] ?? ''), xlsDate($r['DATAFINEVALIDITA'] ?? ''), $aliases, ($r['CODISO3166_1_ALPHA3'] ?? '') ?: null];
}
addRows($places, $rows);
echo 'Stati esteri ANPR: ' . count($rows) . "\n";

// ---------------------------------------------------------------- stati esteri cessati
$rows = [];
$f = fopen("$root/data/stati-cessati.csv", 'r');
while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
    if (!isset($r[0]) || !preg_match('/^Z\d{3}$/', $r[0])) {
        continue; // intestazione o commenti
    }
    if (isset($places[$r[0]])) {
        continue; // ANPR ha la precedenza
    }
    $rows[] = [$r[0], up($r[1]), null, $r[2], $r[3], $r[4] !== '' ? explode('|', up($r[4])) : [], $r[5] !== '' ? $r[5] : null];
}
fclose($f);
addRows($places, $rows);
echo 'Stati esteri cessati: ' . count($rows) . "\n";

ksort($places);
file_put_contents("$root/data/places.json", json_encode($places, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo 'Scritto data/places.json: ' . count($places) . " codici\n";

// ---------------------------------------------------------------- helpers

/** Aggiunge periodi unendo quelli consecutivi con stessi dati. */
function addRows(array &$places, array $rows): void
{
    usort($rows, function ($a, $b) {
        return [$a[0], $a[3]] <=> [$b[0], $b[3]];
    });
    foreach ($rows as [$code, $name, $prov, $from, $to, $aliases, $iso]) {
        $list = &$places[$code];
        $last = $list ? count($list) - 1 : -1;
        if ($last >= 0 && $list[$last][0] === $name && $list[$last][1] === $prov && $list[$last][4] === $aliases && $list[$last][5] === $iso) {
            $list[$last][3] = max($list[$last][3], $to);
        } else {
            $list[] = [$name, $prov, $from, $to, $aliases, $iso];
        }
        unset($list);
    }
}

function up(string $s): string
{
    return trim(mb_strtoupper($s, 'UTF-8'));
}

/** Date ANPR xlsx: "31/12/9999 00:00:00" oppure numero seriale Excel. */
function xlsDate(string $v): string
{
    if (preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $v, $m)) {
        return "$m[3]-$m[2]-$m[1]";
    }
    if (is_numeric($v)) {
        return gmdate('Y-m-d', (int) round(((float) $v - 25569) * 86400));
    }
    return $v === '' ? '9999-12-31' : $v;
}
