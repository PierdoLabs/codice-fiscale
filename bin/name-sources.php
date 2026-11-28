<?php
/**
 * Statistiche ufficiali su nomi e cognomi, una funzione per fonte.
 *
 * Ogni fonte è un generatore di righe [paese ISO3, 'G'|'S', nome, 'M'|'F'|null, conteggio]:
 * 'G' = nome proprio (con sesso), 'S' = cognome. I conteggi di una fonte sono sommati su tutti gli
 * anni disponibili; il significato (nati, residenti) cambia da fonte a fonte, ma all'interno di un
 * paese conta solo la quota di ogni nome nella sua tripletta, quindi la scala non importa.
 *
 * Licenze e attribuzioni sono riportate nel README (sezione "Fonti dei nomi").
 * Non incluse perché senza download massivo: Danimarca (DST), Paesi Bassi (CBS, Meertens).
 * Non incluse perché bloccano i download automatici: SSA e Census USA (i nomi SSA arrivano tramite UCI).
 */

require_once __DIR__ . '/helpers.php';

/** @return array<string, callable(): iterable> */
function nameSources(): array
{
    return [
        'ISTAT, nomi dei nati 1999- (CC BY 4.0)' => 'sourceIstat',
        'Comuni italiani, open data (CC0 / CC BY 4.0)' => 'sourceItalianMunicipalities',
        'INSEE, Fichier des prénoms 1900- (Licence Ouverte 2.0)' => 'sourceInsee',
        'INE, nombres de la población (aviso legal INE)' => 'sourceIne',
        'Statbel, prénoms et noms de famille (CC BY 4.0)' => 'sourceStatbel',
        'BFS/OFS, STATPOP prenomi e cognomi (uso libero con fonte)' => 'sourceBfs',
        'SSB, fornavn nyfødte 1880- og etternavn (CC BY 4.0)' => 'sourceSsb',
        'SCB, tilltalsnamn och efternamn 2020 (CC BY 4.0)' => 'sourceScb',
        'ONS, baby names England and Wales 1996- (OGL v3)' => 'sourceOns',
        'Statistik Austria, Vornamen der Geborenen 1984- (uso libero con fonte)' => 'sourceStatistikAustria',
        'UCI Gender by Name: SSA, Canada BC, Australia (CC BY 4.0)' => 'sourceUci',
    ];
}

/**
 * ISTAT Contanomi: i 50 nomi più frequenti per sesso e anno fra i nati in Italia dal 1999. Non esiste
 * un dataset documentato: si usa lo stesso servizio della pagina https://www.istat.it/dati/calcolatori/contanomi
 */
function sourceIstat(): iterable
{
    $base = 'https://www.istat.it/wp-content/themes/EGPbs5-child/contanomi/nati/index2022.php';
    $jsonp = function (string $qs) use ($base) {
        return json_decode(preg_replace('/^[^(]*\(|\);?\s*$/', '', download("$base?$qs&callback=cb")), true);
    };
    foreach ($jsonp('type=years') as $year) {
        $data = $jsonp("type=list&limit=50&year=$year");
        foreach (array_merge($data[0] ?? [], $data[1] ?? []) as $r) { // 0 = maschi, 1 = femmine
            yield ['ITA', 'G', $r['name'], $r['gender'] === 'f' ? 'F' : 'M', (int) $r['count']];
        }
    }
}

/**
 * Open data comunali (dati.gov.it): nomi di nati/residenti e cognomi dei residenti. Copertura locale:
 * completano ISTAT con i nomi meno frequenti e danno i cognomi italiani, che ISTAT non pubblica.
 * Per i cognomi si contano solo i residenti con cittadinanza italiana, dove il dato lo distingue.
 */
function sourceItalianMunicipalities(): iterable
{
    // Vittorio Veneto (CC BY 4.0): elenco completo nomi e cognomi dei residenti
    foreach (readCsv(download('https://dati.veneto.it/SpodCkanApi/api/2/rest/dataset/1064235f-8eae-4276-9755-d69fb89d425e.csv'), ';') as $r) {
        yield ['IT-TV', 'G', $r['Nome'], $r['Sesso'] === 'F' ? 'F' : 'M', (int) $r['Conteggio']];
    }
    foreach (readCsv(download('https://dati.veneto.it/SpodCkanApi/api/2/rest/dataset/b0dafaf0-c4bc-4871-8a86-9a5fd00347aa.csv'), ';') as $r) {
        yield ['IT-TV', 'S', $r['Cognome'], null, (int) $r['Conteggio']];
    }
    // Unione Valle Savio (CC BY 4.0): nomi dei nati, un file per anno
    for ($y = 2004; $y <= (int) date('Y'); $y++) {
        try {
            $csv = download("https://servizisit.unionevallesavio.it/geonextservices/gnsvcopendata/csv/1/OD_NOMI_NATI_$y");
        } catch (RuntimeException $e) {
            continue;
        }
        foreach (readCsv($csv, ';') as $r) {
            if (($r['NOMIMASCHILI'] ?? '') !== '') {
                yield ['IT-FC', 'G', $r['NOMIMASCHILI'], 'M', (int) $r['NUMEROMASCHI']];
            }
            if (($r['NOMIFEMMINILI'] ?? '') !== '') {
                yield ['IT-FC', 'G', $r['NOMIFEMMINILI'], 'F', (int) $r['NUMEROFEMMINE']];
            }
        }
    }
    // Bergamo (CC0): nomi dei residenti per anno di nascita, solo italiani
    foreach (readCsv(download('https://dati.lombardia.it/api/views/7nxs-kdhf/rows.csv?accessType=DOWNLOAD'), ',') as $r) {
        if ($r['CITTADINANZA'] === 'Italiani') {
            yield ['IT-BG', 'G', $r['NOME'], $r['GENERE'] === 'F' ? 'F' : 'M', (int) $r['FREQUENZA']];
        }
    }
    // Matera (CC BY 4.0, 2021) e Lecce (CC BY 4.0, 2018): cognomi dei residenti
    foreach ([
        'IT-MT' => 'https://docs.google.com/spreadsheets/d/e/2PACX-1vSC6XodUDAOGmsl2aRENjOnVdfHxgxICLDUliNtdUNn7Ed14MTQP32fcVZYHjjdOSCnOGE9oVHl0L2W/pub?output=csv',
        'IT-LE' => 'https://docs.google.com/spreadsheets/d/e/2PACX-1vSgpbhWVrNXhp43lw3z8tGqFaoWbNAB0b8SPwwJ26qjiHMyG-8KvUhQUg_cPfYZYALpi1vMcyvSKxg9/pub?output=csv',
    ] as $scope => $url) {
        foreach (readCsv(download($url), ',', false) as $i => $r) {
            if ($i > 0 && is_numeric($r[1] ?? '') && stripos($r[0], 'totale') === false) {
                yield [$scope, 'S', $r[0], null, (int) $r[1]];
            }
        }
    }
    // Brescia (CC0): cognomi con almeno 50 residenti, colonna italiani
    foreach (readCsv(download('https://dati.lombardia.it/api/views/8nce-ygwc/rows.csv?accessType=DOWNLOAD'), ',') as $r) {
        yield ['IT-BS', 'S', $r['COGNOME'], null, (int) $r['ITALIANI']];
    }
    // Decine di comuni sulla piattaforma Maggioli, stesso schema "cognomi più diffusi residenti":
    // si trovano dal catalogo dati.gov.it e si usano solo quelli con licenza aperta dichiarata
    $search = json_decode(download('https://www.dati.gov.it/opendata/api/3/action/package_search?rows=1000&q=' . rawurlencode('"cognomi piu diffusi residenti"')), true);
    $used = 0;
    foreach ($search['result']['results'] ?? [] as $pkg) {
        // dati.gov.it riporta la licenza per esteso, es. "Creative Commons Attribuzione 4.0 Internazionale (CC BY 4.0)"
        $license = ($pkg['license_id'] ?? '') . ' ' . ($pkg['license_title'] ?? '');
        if (!preg_match('/\bCC[- ]?BY\b|\bCC0\b|cc-zero|IODL|ODbL|Creative Commons/i', $license) || preg_match('/\b(NC|ND)\b/', $license)) {
            continue;
        }
        foreach ($pkg['resources'] ?? [] as $res) {
            if (!preg_match('/cognomi-piu-diffusi-residenti\.csv$/', $res['url'] ?? '')) {
                continue;
            }
            try {
                $rows = readCsv(download($res['url']), ',');
            } catch (RuntimeException $e) {
                continue;
            }
            $used++;
            // titolare (es. "Comune di Pescara"); se è un ente aggregatore (es. "Regione Puglia") si usa il titolo
            $scope = municipalityScope((string) ($pkg['organization']['title'] ?? ''));
            if ($scope === 'ITA') {
                $scope = municipalityScope((string) ($pkg['title'] ?? ''));
            }
            $last = max(array_column($rows, 'Anno') ?: [0]);
            foreach ($rows as $r) {
                if (($r['Anno'] ?? '') == $last && ($r['Cittadinanza'] ?? '') === 'Italiani') {
                    yield [$scope, 'S', $r['Cognome'], null, (int) $r['Occorrenze']];
                }
            }
        }
    }
    fwrite(STDERR, "  comuni Maggioli usati: $used su " . count($search['result']['results'] ?? []) . "\n");
    if ($used === 0) {
        fwrite(STDERR, "  ATTENZIONE: nessun comune Maggioli usato, controllare il filtro licenze o lo schema degli URL\n");
    }
}

/** INSEE: nati in Francia per nome, sesso e anno dal 1900 (valori arrotondati a multipli di 5). */
function sourceInsee(): iterable
{
    $csv = unzipFile(download('https://www.insee.fr/fr/statistiques/fichier/8595130/prenoms-2025-nat_csv.zip'), '/\.csv$/');
    $sum = [];
    foreach (explode("\n", $csv) as $i => $line) {
        $f = explode(';', trim($line));
        if ($i === 0 || count($f) < 4 || !is_numeric($f[3])) {
            continue;
        }
        $sum[$f[1] . '|' . $f[0]] = ($sum[$f[1] . '|' . $f[0]] ?? 0) + (int) $f[3];
    }
    foreach ($sum as $k => $n) {
        [$name, $sex] = explode('|', $k);
        yield ['FRA', 'G', $name, $sex === '2' ? 'F' : 'M', $n];
    }
}

/**
 * INE: popolazione residente in Spagna per nome (almeno 20 persone), fogli Hombres/Mujeres.
 * I cognomi INE sono solo in .xls binario (non leggibile senza librerie): per la Spagna resta Wikidata.
 */
function sourceIne(): iterable
{
    foreach (xlsxSheets(download('https://www.ine.es/daco/daco42/nombyapel/nombres_por_edad_media.xlsx')) as $sheet => $rows) {
        $sex = stripos($sheet, 'mujer') !== false ? 'F' : (stripos($sheet, 'hombre') !== false ? 'M' : null);
        if ($sex === null) {
            continue;
        }
        foreach ($rows as $r) {
            if (is_numeric($r['A'] ?? '') && is_numeric($r['C'] ?? '')) {
                yield ['ESP', 'G', $r['B'], $sex, (int) $r['C']];
            }
        }
    }
}

/** Statbel: popolazione belga per nome (almeno 5) e i 10.000 cognomi più diffusi. Colonne A-C = Belgio. */
function sourceStatbel(): iterable
{
    $base = 'https://statbel.fgov.be/sites/default/files/files/documents/bevolking/5.10%20Namen%20en%20voornamen/';
    for ($y = (int) date('Y'); $y >= (int) date('Y') - 3; $y--) {
        try {
            $first = download($base . "5.10.2%20Voornamen%20van%20vrouwen%20en%20mannen/First%20names_Population_$y.xlsx");
            $family = download($base . "5.10.1%20Familienamen/Family_names_$y.xlsx");
        } catch (RuntimeException $e) {
            continue; // anno non ancora pubblicato: si prova il precedente
        }
        foreach (xlsxSheets($first) as $sheet => $rows) {
            $sex = stripos($sheet, 'women') !== false ? 'F' : (stripos($sheet, 'men') !== false ? 'M' : null);
            foreach ($sex ? $rows : [] as $r) {
                if (is_numeric($r['A'] ?? '') && is_numeric($r['C'] ?? '')) {
                    yield ['BEL', 'G', $r['B'], $sex, (int) $r['C']];
                }
            }
        }
        foreach (xlsxSheets($family) as $rows) {
            foreach ($rows as $r) {
                if (is_numeric($r['A'] ?? '') && is_numeric($r['C'] ?? '')) {
                    yield ['BEL', 'S', $r['B'], null, (int) $r['C']];
                }
            }
        }
        return;
    }
    throw new RuntimeException('nessun anno disponibile');
}

/** BFS STATPOP 2025: residenti in Svizzera per nome (almeno 3) e per cognome (somma dei cantoni). */
function sourceBfs(): iterable
{
    $asset = 'https://dam-api.bfs.admin.ch/hub/api/dam/assets/%d/master';
    foreach ([36752513 => 'M', 36752506 => 'F'] as $id => $sex) {
        $sum = [];
        foreach (readCsv(download(sprintf($asset, $id)), ',') as $r) {
            $sum[$r['firstname']] = ($sum[$r['firstname']] ?? 0) + (int) $r['VALUE'];
        }
        foreach ($sum as $name => $n) {
            yield ['CHE', 'G', (string) $name, $sex, $n];
        }
    }
    $sum = [];
    foreach (readCsv(download(sprintf($asset, 36752521)), ',') as $r) {
        $sum[$r['LASTNAME']] = ($sum[$r['LASTNAME']] ?? 0) + (int) $r['VALUE'];
    }
    foreach ($sum as $name => $n) {
        yield ['CHE', 'S', (string) $name, null, $n];
    }
}

/** SSB Norvegia: nati per nome dal 1880 (tab. 10467, codice 1 = femmine, 2 = maschi) e cognomi con almeno 200 persone (12891). */
function sourceSsb(): iterable
{
    $t = 'https://data.ssb.no/api/v0/en/table/';
    foreach (pxweb($t . '10467', 'Fornavn', ['ContentsCode' => ['item', ['Personer']], 'Tid' => ['all', ['*']]]) as [$code, $name, $n]) {
        yield ['NOR', 'G', $name, $code[0] === '1' ? 'F' : 'M', $n];
    }
    foreach (pxweb($t . '12891', 'Etternavn', ['Tid' => ['top', ['1']]]) as [, $name, $n]) {
        yield ['NOR', 'S', $name, null, $n];
    }
}

/** SCB Svezia: residenti 2020 per nome d'uso (almeno 10, codice con suffisso K/M) e per cognome (almeno 10). */
function sourceScb(): iterable
{
    $t = 'https://api.scb.se/OV0104/v1/doris/sv/ssd/BE/BE0001/BE0001G/';
    foreach (pxweb($t . 'BE0001TNamn10', 'Tilltalsnamn', ['Tid' => ['top', ['1']]]) as [$code, $name, $n]) {
        yield ['SWE', 'G', $name, substr($code, -1) === 'K' ? 'F' : 'M', $n];
    }
    foreach (pxweb($t . 'BE0001ENamn10', 'Efternamn', ['Tid' => ['top', ['1']]]) as [, $name, $n]) {
        yield ['SWE', 'S', $name, null, $n];
    }
}

/**
 * Interroga una tabella PxWeb (SSB, SCB): tutti i valori della variabile $var, sommati sulle altre.
 *
 * @param array<string, array{0:string,1:string[]}> $select altre variabili: codice => [filtro, valori]
 * @return array<int, array{0:string,1:string,2:int}> [codice, testo, conteggio]
 */
function pxweb(string $url, string $var, array $select): array
{
    $meta = json_decode(download($url), true);
    $texts = [];
    foreach ($meta['variables'] as $v) {
        if ($v['code'] === $var) {
            $texts = array_combine($v['values'], $v['valueTexts']);
        }
    }
    $query = [['code' => $var, 'selection' => ['filter' => 'all', 'values' => ['*']]]];
    foreach ($select as $code => [$filter, $values]) {
        $query[] = ['code' => $code, 'selection' => ['filter' => $filter, 'values' => $values]];
    }
    $data = json_decode(download($url, json_encode(['query' => $query, 'response' => ['format' => 'json']])), true);
    $sum = [];
    foreach ($data['data'] ?? [] as $row) {
        $v = $row['values'][0] ?? '';
        if (is_numeric($v)) {
            $sum[$row['key'][0]] = ($sum[$row['key'][0]] ?? 0) + (int) $v;
        }
    }
    $out = [];
    foreach ($sum as $code => $n) {
        $out[] = [(string) $code, $texts[$code] ?? (string) $code, $n];
    }
    return $out;
}

/** ONS: nati in Inghilterra e Galles per nome dal 1996 (almeno 3). Table_1 = femmine, Table_2 = maschi, un anno per coppia di colonne. */
function sourceOns(): iterable
{
    $url = 'https://www.ons.gov.uk/file?uri=/peoplepopulationandcommunity/birthsdeathsandmarriages/livebirths/datasets/'
        . 'babynamesinenglandandwalesfrom1996/1996to%d/babynames1996to%d.xlsx';
    for ($y = (int) date('Y'); $y >= (int) date('Y') - 3; $y--) {
        try {
            $sheets = xlsxSheets(download(sprintf($url, $y, $y)));
        } catch (RuntimeException $e) {
            continue;
        }
        foreach (['Table_1' => 'F', 'Table_2' => 'M'] as $sheet => $sex) {
            $countCols = [];
            foreach ($sheets[$sheet] ?? [] as $r) {
                if (!$countCols) {
                    // riga di intestazione: "Name, 2025 Rank, 2025 Count, ..."
                    foreach ($r as $col => $v) {
                        if (preg_match('/^\d{4} Count$/', trim($v))) {
                            $countCols[] = $col;
                        }
                    }
                    continue;
                }
                $n = 0;
                foreach ($countCols as $col) {
                    $n += is_numeric($r[$col] ?? '') ? (int) $r[$col] : 0;
                }
                if ($n > 0 && ($r['A'] ?? '') !== '') {
                    yield ['GBR', 'G', $r['A'], $sex, $n];
                }
            }
        }
        return;
    }
    throw new RuntimeException('nessun anno disponibile');
}

/** Statistik Austria: tutti i nomi dati ai nati dal 1984 (Tabelle_12 maschi, Tabelle_13 femmine), anche quelli dati una volta. */
function sourceStatistikAustria(): iterable
{
    $url = 'https://www.statistik.at/fileadmin/pages/426/Vornamen_1984_bis_%d_original_Schreibweise.ods';
    for ($y = (int) date('Y'); $y >= (int) date('Y') - 3; $y--) {
        try {
            $sheets = odsSheets(download(sprintf($url, $y)), ['Tabelle_12', 'Tabelle_13']);
        } catch (RuntimeException $e) {
            continue;
        }
        foreach (['Tabelle_12' => 'M', 'Tabelle_13' => 'F'] as $sheet => $sex) {
            foreach ($sheets[$sheet] ?? [] as $r) {
                $n = preg_replace('/\D/', '', $r[1] ?? ''); // "12 198" -> 12198
                if ($n !== '' && ($r[0] ?? '') !== '' && !preg_match('/\d/', $r[0])) {
                    yield ['AUT', 'G', $r[0], $sex, (int) $n];
                }
            }
        }
        return;
    }
    throw new RuntimeException('nessun anno disponibile');
}

/**
 * UCI "Gender by Name" (DOI 10.24432/C55G7X): nati per nome sommati da SSA USA 1880-2019, Inghilterra e Galles,
 * British Columbia e Australia. Dominato dai dati USA: si usa per USA, Canada e Australia (il Regno Unito ha ONS).
 */
function sourceUci(): iterable
{
    foreach (readCsv(download('https://archive.ics.uci.edu/static/public/591/data.csv'), ',') as $r) {
        foreach (['USA', 'CAN', 'AUS'] as $country) {
            yield [$country, 'G', $r['Name'], $r['Gender'] === 'F' ? 'F' : 'M', (int) $r['Count']];
        }
    }
}

/**
 * "Comune di Pescara" -> "IT-PE" (provincia attuale del comune), "ITA" se il comune non si trova
 * o ha omonimi in più province.
 */
function municipalityScope(string $title): string
{
    $name = trim(preg_replace('/^(portale open data\s+)?comune( di)?\s+/i', '', preg_replace('/\s+-\s+.*$/', '', $title)));
    $found = \PierdoLabs\CodiceFiscale\Places::search($name, null, new DateTimeImmutable('today'));
    $italian = array_values(array_filter($found, function ($p) {
        return !$p->isForeign();
    }));
    return count($italian) === 1 ? 'IT-' . $italian[0]->province : 'ITA';
}
