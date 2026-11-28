<?php
/**
 * Rigenera i file del pacchetto dati pierdolabs/codice-fiscale-names (dizionario per CodiceFiscale::suggestNames).
 * Cartella di uscita: variabile d'ambiente CF_NAMES_DIR, altrimenti ../codice-fiscale-names/data (clone affiancato).
 *
 *   php -d memory_limit=4G bin/build-names.php
 *
 * Due famiglie di fonti, tenute in colonne separate perché hanno scale diverse:
 *
 *  - "wd": Wikidata (CC0), letta tramite l'endpoint SPARQL QLever (qlever.dev; query.wikidata.org va in
 *    timeout su queste aggregazioni). Conta le persone per nome/cognome nel mondo (file WLD) e per paese
 *    di cittadinanza (file <ISO3>), con i nomi propri separati per sesso. I nomi doppi (Maria Grazia,
 *    García Márquez) vengono dalle persone con 2 nomi/cognomi ordinati (qualificatore "numero d'ordine").
 *  - "off": statistiche ufficiali dei singoli paesi (nati per nome, popolazione per cognome), definite
 *    in bin/name-sources.php. Ogni fonte che non risponde viene saltata con un avviso.
 *
 * Formato (una riga per tripletta, nomi in ordine di frequenza):
 *   G<tripletta>\t<nome>|<wd_m>|<wd_f>|<off_m>|<off_f>;<nome>|...      nomi propri
 *   S<tripletta>\t<cognome>|<wd>|<off>;<cognome>|...                 cognomi
 */

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/name-sources.php';

use PierdoLabs\CodiceFiscale\CodiceFiscale;

const ENDPOINT = 'https://qlever.dev/api/wikidata';
const PREFIXES = 'PREFIX wdt: <http://www.wikidata.org/prop/direct/> PREFIX wd: <http://www.wikidata.org/entity/> '
    . 'PREFIX rdfs: <http://www.w3.org/2000/01/rdf-schema#> PREFIX p: <http://www.wikidata.org/prop/> '
    . 'PREFIX ps: <http://www.wikidata.org/prop/statement/> PREFIX pq: <http://www.wikidata.org/prop/qualifier/> ';
/** Italia e Regno d'Italia (quest'ultimo non ha codice ISO). */
const ITALY = 'VALUES ?c { wd:Q38 wd:Q172579 } ?p wdt:P27 ?c . ';
/** maschile, femminile, uomo trans, donna trans */
const GENDERS = ['Q6581097' => 0, 'Q6581072' => 1, 'Q2449503' => 0, 'Q1052281' => 1];
const GIVEN_PAIRS = '?p p:P735 ?s1 . ?s1 ps:P735 ?n1 ; pq:P1545 "1" . ?p p:P735 ?s2 . ?s2 ps:P735 ?n2 ; pq:P1545 "2" .';
const FAMILY_PAIRS = '?p p:P734 ?s1 . ?s1 ps:P734 ?n1 ; pq:P1545 "1" . ?p p:P734 ?s2 . ?s2 ps:P734 ?n2 ; pq:P1545 "2" .';
/** Nel file mondiale si tengono solo i nomi portati da almeno 3 persone. */
const MIN_WORLD = 3;
/** Nomi tenuti per tripletta: WLD e ITA, altri paesi. */
const MAX_MAIN = 60;
const MAX_COUNTRY = 25;

$outDir = getenv('CF_NAMES_DIR') ?: dirname(__DIR__, 2) . '/codice-fiscale-names/data';
if (!is_dir($outDir)) {
    mkdir($outDir, 0777, true);
}

$labels = [];
echo "Etichette...\n";
loadLabels($labels, 'P735');
loadLabels($labels, 'P734');

/** @var array<string, array<string, int[]>> $given  [paese][nome] => [wd_m, wd_f, off_m, off_f] */
$given = [];
/** @var array<string, array<string, int[]>> $family [paese][cognome] => [wd, off] */
$family = [];

// ---------------------------------------------------------------- Wikidata
$scopes = [
    'WLD' => ['', ''],
    'ITA' => [ITALY, ''],
    '*' => ['?p wdt:P27 ?c . ?c wdt:P298 ?iso .', '?iso'], // tutti gli altri paesi, per codice ISO3
];
foreach ($scopes as $scope => [$filter, $iso]) {
    echo "Wikidata $scope: nomi...\n";
    foreach (query("SELECT ?name ?g $iso (COUNT(DISTINCT ?p) AS ?n) WHERE { $filter ?p wdt:P735 ?name . ?p wdt:P21 ?g } GROUP BY ?name ?g $iso HAVING (COUNT(DISTINCT ?p) >= 2)") as $r) {
        addWdGiven($given, scopeOf($iso, $r[2], $scope), $labels[qid($r[0])] ?? null, $r[1], (int) end($r));
    }
    foreach (query("SELECT ?n1 ?n2 ?g $iso (COUNT(DISTINCT ?p) AS ?n) WHERE { $filter " . GIVEN_PAIRS . " ?p wdt:P21 ?g } GROUP BY ?n1 ?n2 ?g $iso") as $r) {
        addWdGiven($given, scopeOf($iso, $r[3], $scope), pairLabel($labels, $r[0], $r[1]), $r[2], (int) end($r));
    }
    echo "Wikidata $scope: cognomi...\n";
    foreach (query("SELECT ?name $iso (COUNT(DISTINCT ?p) AS ?n) WHERE { $filter ?p wdt:P734 ?name } GROUP BY ?name $iso HAVING (COUNT(DISTINCT ?p) >= 2)") as $r) {
        addCount($family, scopeOf($iso, $r[1], $scope), $labels[qid($r[0])] ?? null, 0, (int) end($r), 2);
    }
    foreach (query("SELECT ?n1 ?n2 $iso (COUNT(DISTINCT ?p) AS ?n) WHERE { $filter " . FAMILY_PAIRS . " } GROUP BY ?n1 ?n2 $iso") as $r) {
        addCount($family, scopeOf($iso, $r[2], $scope), pairLabel($labels, $r[0], $r[1]), 0, (int) end($r), 2);
    }
}

// Province italiane: persone per comune di nascita (P19) con codice catastale (P806), cioè lo stesso
// codice Belfiore del codice fiscale, ricondotto alla provincia attuale del comune (file IT-<sigla>)
echo "Wikidata province italiane...\n";
$belfiore = '?p wdt:P19 ?pl . ?pl wdt:P806 ?b .';
foreach (query("SELECT ?name ?g ?b (COUNT(DISTINCT ?p) AS ?n) WHERE { $belfiore ?p wdt:P735 ?name . ?p wdt:P21 ?g } GROUP BY ?name ?g ?b") as $r) {
    addWdGiven($given, provinceScope(literal($r[2])), $labels[qid($r[0])] ?? null, $r[1], (int) $r[3]);
}
foreach (query("SELECT ?n1 ?n2 ?g ?b (COUNT(DISTINCT ?p) AS ?n) WHERE { $belfiore " . GIVEN_PAIRS . " ?p wdt:P21 ?g } GROUP BY ?n1 ?n2 ?g ?b") as $r) {
    addWdGiven($given, provinceScope(literal($r[3])), pairLabel($labels, $r[0], $r[1]), $r[2], (int) $r[4]);
}
foreach (query("SELECT ?name ?b (COUNT(DISTINCT ?p) AS ?n) WHERE { $belfiore ?p wdt:P734 ?name } GROUP BY ?name ?b") as $r) {
    addCount($family, provinceScope(literal($r[1])), $labels[qid($r[0])] ?? null, 0, (int) $r[2], 2);
}
foreach (query("SELECT ?n1 ?n2 ?b (COUNT(DISTINCT ?p) AS ?n) WHERE { $belfiore " . FAMILY_PAIRS . " } GROUP BY ?n1 ?n2 ?b") as $r) {
    addCount($family, provinceScope(literal($r[2])), pairLabel($labels, $r[0], $r[1]), 0, (int) $r[3], 2);
}

// ---------------------------------------------------------------- statistiche ufficiali
// grafia "bella" (accenti, maiuscole) per i nomi delle fonti ufficiali, spesso in MAIUSCOLO senza accenti
$canonical = [];
foreach ([$given['WLD'] ?? [], $family['WLD'] ?? []] as $list) {
    $best = [];
    foreach ($list as $label => $c) {
        $k = key_of($label);
        if (array_sum($c) > ($best[$k] ?? -1)) {
            $best[$k] = array_sum($c);
            $canonical[$k] = $label;
        }
    }
}
foreach (nameSources() as $id => $source) {
    echo "Fonte $id...\n";
    try {
        $n = 0;
        foreach ($source() as [$scope, $kind, $name, $gender, $count]) {
            $label = $canonical[key_of($name)] ?? titleCase($name);
            // i dati di una provincia italiana (IT-XX) valgono anche per l'Italia intera
            foreach (strpos($scope, 'IT-') === 0 ? [$scope, 'ITA'] : [$scope] as $s) {
                if ($kind === 'G') {
                    addCount($given, $s, $label, 2 + ($gender === 'F' ? 1 : 0), $count, 4);
                } else {
                    addCount($family, $s, $label, 1, $count, 2);
                }
            }
            $n++;
        }
        echo "  $n righe\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "  saltata: {$e->getMessage()}\n");
    }
}

// ---------------------------------------------------------------- scrittura
foreach (glob("$outDir/*.tsv") as $old) {
    unlink($old);
}
$total = 0;
foreach (array_unique(array_merge(array_keys($given), array_keys($family))) as $scope) {
    if (!preg_match('/^([A-Z]{3}|IT-[A-Z]{2})$/', $scope)) {
        continue;
    }
    $max = $scope === 'WLD' || $scope === 'ITA' ? MAX_MAIN : MAX_COUNTRY;
    $minWd = $scope === 'WLD' ? MIN_WORLD : 1;
    $lines = groupByTriplet($given[$scope] ?? [], 'G', $minWd, $max) + groupByTriplet($family[$scope] ?? [], 'S', $minWd, $max);
    if (!$lines) {
        continue;
    }
    ksort($lines, SORT_STRING);
    $out = '';
    foreach ($lines as $k => $v) {
        $out .= "$k\t$v\n";
    }
    file_put_contents("$outDir/$scope.tsv", $out);
    $total += strlen($out);
}
printf("Scritti %d file in %s, %.1f MB\n", count(glob("$outDir/*.tsv")), $outDir, $total / 1048576);

// ---------------------------------------------------------------- helpers

function addWdGiven(array &$given, ?string $scope, ?string $label, string $genderUri, int $n): void
{
    $g = GENDERS[qid($genderUri)] ?? null;
    if ($g !== null) {
        addCount($given, $scope, $label, $g, $n, 4);
    }
}

function addCount(array &$list, ?string $scope, ?string $label, int $col, int $n, int $width): void
{
    if ($scope === null || $label === null || $n <= 0) {
        return;
    }
    if (!isset($list[$scope][$label])) {
        $list[$scope][$label] = array_fill(0, $width, 0);
    }
    $list[$scope][$label][$col] += $n;
}

/** Paese della riga: quello della query, o il codice ISO3 (ITA escluso: ha già la sua query, che include il Regno d'Italia). */
function scopeOf(string $iso, string $value, string $scope): ?string
{
    if ($iso === '') {
        return $scope;
    }
    $c = literal($value);
    return $c === 'ITA' ? null : $c;
}

/** Codice catastale -> "IT-<sigla provincia attuale>", null se non è un comune italiano noto. */
function provinceScope(string $belfiore): ?string
{
    if (!preg_match('/^[A-Y]\d{3}$/', $belfiore)) {
        return null;
    }
    $place = \PierdoLabs\CodiceFiscale\Places::byCode($belfiore);
    return $place !== null && $place->province !== null ? 'IT-' . $place->province : null;
}

function pairLabel(array $labels, string $a, string $b): ?string
{
    $a = $labels[qid($a)] ?? null;
    $b = $labels[qid($b)] ?? null;
    return $a !== null && $b !== null ? "$a $b" : null;
}

/** Chiave di confronto: solo lettere A-Z, come le usa il codice fiscale. */
function key_of(string $name): string
{
    return preg_replace('/[^A-Z]/', '', CodiceFiscale::transliterate($name));
}

function titleCase(string $name): string
{
    return mb_convert_case(mb_strtolower(trim($name), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

/**
 * Raggruppa per tripletta, unendo le grafie equivalenti (Hans-Peter, Hanspeter; Sofía, Sofia):
 * conteggi sommati, etichetta della grafia più diffusa. Tiene i $max nomi più frequenti.
 *
 * @param array<string, int[]> $items colonne: wd... poi off... (metà e metà)
 * @return array<string, string>
 */
function groupByTriplet(array $items, string $prefix, int $minWd, int $max): array
{
    $half = $prefix === 'G' ? 2 : 1;
    $merged = [];
    $top = [];
    foreach ($items as $name => $counts) {
        if (!isLatinName($name)) {
            continue;
        }
        $key = key_of($name);
        $sum = array_sum($counts);
        if (!isset($merged[$key])) {
            $merged[$key] = [$name, $counts];
            $top[$key] = $sum;
            continue;
        }
        foreach ($counts as $i => $n) {
            $merged[$key][1][$i] += $n;
        }
        if ($sum > $top[$key]) {
            $top[$key] = $sum;
            $merged[$key][0] = $name;
        }
    }
    $groups = [];
    foreach ($merged as [$name, $counts]) {
        $wd = array_sum(array_slice($counts, 0, $half));
        $off = array_sum(array_slice($counts, $half));
        if ($wd < $minWd && $off === 0) {
            continue;
        }
        $t = $prefix === 'G' ? CodiceFiscale::nameCode($name) : CodiceFiscale::surnameCode($name);
        $groups[$prefix . $t][] = [$name, $counts, $wd, $off];
    }
    $out = [];
    foreach ($groups as $k => $list) {
        // ordinamento per quota nella tripletta, la migliore fra le due fonti
        $tw = array_sum(array_column($list, 2)) ?: 1;
        $to = array_sum(array_column($list, 3)) ?: 1;
        usort($list, function ($a, $b) use ($tw, $to) {
            return max($b[2] / $tw, $b[3] / $to) <=> max($a[2] / $tw, $a[3] / $to) ?: strcmp($a[0], $b[0]);
        });
        $out[$k] = implode(';', array_map(function ($e) {
            return $e[0] . '|' . implode('|', $e[1]);
        }, array_slice($list, 0, $max)));
    }
    return $out;
}

/** Etichette in caratteri latini, preferendo italiano, poi multilingue, poi inglese. */
function loadLabels(array &$labels, string $prop): void
{
    $rank = ['it' => 3, 'mul' => 2, 'en' => 1];
    $best = [];
    foreach (query("SELECT ?name ?l (LANG(?l) AS ?lang) WHERE { { SELECT DISTINCT ?name WHERE { ?p wdt:$prop ?name } } ?name rdfs:label ?l FILTER(LANG(?l) IN (\"it\",\"mul\",\"en\")) }") as $r) {
        $q = qid($r[0]);
        $label = literal($r[1]);
        $lang = literal($r[2]);
        if (!isLatinName($label) || ($best[$q] ?? 0) >= $rank[$lang]) {
            continue;
        }
        $best[$q] = $rank[$lang];
        $labels[$q] = $label;
    }
}

/** Accetta solo nomi che la libreria sa traslitterare (lettere, spazi, apostrofi, trattini). */
function isLatinName(string $s): bool
{
    if ($s === '' || strlen($s) > 40 || strpbrk($s, '|;') !== false) {
        return false;
    }
    $t = CodiceFiscale::transliterate($s);
    return preg_match("/^[A-Z][A-Z '\\-]*$/", $t) === 1 && preg_match('/[AEIOUY]/', $t) === 1;
}

function qid(string $uri): string
{
    return preg_match('/(Q\d+)>?$/', $uri, $m) ? $m[1] : $uri;
}

/** "Maria"@it -> Maria ; "ITA" -> ITA */
function literal(string $v): string
{
    if (preg_match('/^"(.*)"(@[\w-]+|\^\^.*)?$/s', $v, $m)) {
        return stripcslashes($m[1]);
    }
    return $v;
}

/** Esegue una query SPARQL e restituisce le righe TSV (senza intestazione). */
function query(string $sparql): array
{
    $ctx = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: text/tab-separated-values\r\nUser-Agent: codice-fiscale-names-builder/1.0\r\n",
        'content' => http_build_query(['query' => PREFIXES . $sparql]),
        'timeout' => 600,
    ]]);
    $tsv = file_get_contents(ENDPOINT, false, $ctx);
    if ($tsv === false) {
        fwrite(STDERR, "Query fallita\n");
        exit(1);
    }
    $rows = [];
    foreach (array_slice(explode("\n", rtrim($tsv, "\n")), 1) as $line) {
        $rows[] = explode("\t", $line);
    }
    return $rows;
}
