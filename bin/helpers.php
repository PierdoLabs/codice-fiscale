<?php
/** Funzioni condivise dagli script di manutenzione dei dati (bin/). */

/**
 * Scarica un URL (GET, o POST con $body) e lo tiene in cache nella cartella temporanea per 7 giorni,
 * così rieseguire gli script non riscarica tutto.
 *
 * @throws RuntimeException se il download fallisce
 */
function download(string $url, ?string $body = null, string $contentType = 'application/json'): string
{
    $cache = sys_get_temp_dir() . '/codice-fiscale-cache/' . sha1($url . "\n" . $body);
    if (is_file($cache) && filemtime($cache) > time() - 7 * 86400) {
        return file_get_contents($cache);
    }
    if (function_exists('curl_init')) {
        // ext-curl se presente: il wrapper HTTP di PHP resta appeso su alcuni server (es. statistik.at)
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_USERAGENT => 'codice-fiscale-data-updater/1.0',
            CURLOPT_ENCODING => '',
        ]);
        if ($body !== null) {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ["Content-Type: $contentType"]]);
        }
        $data = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
    } else {
        $http = ['timeout' => 300, 'user_agent' => 'codice-fiscale-data-updater/1.0', 'ignore_errors' => true];
        if ($body !== null) {
            $http += ['method' => 'POST', 'header' => "Content-Type: $contentType\r\n", 'content' => $body];
        }
        $data = @file_get_contents($url, false, stream_context_create(['http' => $http]));
        $status = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) ? (int) $m[1] : 0;
    }
    if ($data === false || $data === '' || $status >= 400) {
        throw new RuntimeException("Download fallito ($status): $url");
    }
    @mkdir(dirname($cache), 0777, true);
    file_put_contents($cache, $data);
    return $data;
}

/** Righe di un CSV (stringa) come array associativi; separatore indovinato se non indicato. */
function readCsv(string $csv, ?string $sep = null, bool $header = true): array
{
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
    if (!preg_match('//u', $csv)) {
        $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
    }
    $lines = preg_split('/\r\n|\n|\r/', trim($csv));
    $sep = $sep ?? (substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : (strpos($lines[0], "\t") !== false ? "\t" : ','));
    $head = $header ? array_map('trim', str_getcsv(array_shift($lines), $sep, '"', '')) : null;
    $out = [];
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $r = array_map('trim', str_getcsv($line, $sep, '"', ''));
        $out[] = $head !== null && count($r) === count($head) ? array_combine($head, $r) : $r;
    }
    return $out;
}

/** Legge il primo foglio di un xlsx come lista di righe associative (intestazione = prima riga). */
function readXlsx(string $bytes): array
{
    $rows = array_values(xlsxSheets($bytes))[0];
    $head = array_shift($rows);
    $out = [];
    foreach ($rows as $cells) {
        $assoc = [];
        foreach ($head as $col => $name) {
            $assoc[$name] = $cells[$col] ?? '';
        }
        $out[] = $assoc;
    }
    return $out;
}

/**
 * Tutti i fogli di un xlsx: [nome foglio => righe], ogni riga è [lettera colonna => valore].
 * Basta ext-zip + SimpleXML: niente librerie esterne.
 *
 * @return array<string, array<int, array<string, string>>>
 */
function xlsxSheets(string $bytes): array
{
    $zip = openZip($bytes);
    $strings = [];
    if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        foreach (simplexml_load_string($xml)->si as $si) {
            $t = isset($si->t) ? (string) $si->t : '';
            foreach ($si->r as $run) {
                $t .= (string) $run->t;
            }
            $strings[] = $t;
        }
    }
    // nome foglio -> file, tramite workbook.xml e le sue relazioni
    $targets = [];
    $rels = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
    foreach ($rels->Relationship as $r) {
        $targets[(string) $r['Id']] = 'xl/' . ltrim(preg_replace('#^/?xl/#', '', (string) $r['Target']), '/');
    }
    $workbook = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
    $out = [];
    foreach ($workbook->sheets->sheet as $s) {
        $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $sheet = simplexml_load_string($zip->getFromName($targets[$rid]));
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $v = (string) $c->v;
                if ((string) $c['t'] === 's') {
                    $v = $strings[(int) $v];
                } elseif ((string) $c['t'] === 'inlineStr') {
                    $v = (string) $c->is->t;
                }
                $cells[preg_replace('/\d+/', '', (string) $c['r'])] = $v;
            }
            $rows[] = $cells;
        }
        $out[(string) $s['name']] = $rows;
    }
    $zip->close();
    return $out;
}

/** Contenuto del primo file di uno zip il cui nome corrisponde alla regex. */
function unzipFile(string $bytes, string $pattern): string
{
    $zip = openZip($bytes);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if (preg_match($pattern, $zip->getNameIndex($i))) {
            $data = $zip->getFromIndex($i);
            $zip->close();
            return $data;
        }
    }
    throw new RuntimeException("Nessun file $pattern nello zip");
}

function openZip(string $bytes): ZipArchive
{
    $tmp = tempnam(sys_get_temp_dir(), 'zip');
    file_put_contents($tmp, $bytes);
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        throw new RuntimeException('Archivio zip/xlsx non leggibile');
    }
    register_shutdown_function(function () use ($tmp) {
        @unlink($tmp);
    });
    return $zip;
}

/**
 * Fogli di un file ODS (LibreOffice): [nome foglio => righe], ogni riga è una lista di valori.
 * Lettura in streaming (XMLReader): i file statistici superano facilmente i 50 MB di XML.
 *
 * @param string[] $only nomi dei fogli da leggere (vuoto = tutti)
 * @return array<string, array<int, string[]>>
 */
function odsSheets(string $bytes, array $only = []): array
{
    $zip = openZip($bytes);
    $tmp = tempnam(sys_get_temp_dir(), 'ods');
    file_put_contents($tmp, $zip->getFromName('content.xml'));
    $zip->close();
    $ns = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    $reader = new XMLReader();
    $reader->open($tmp, null, LIBXML_PARSEHUGE);
    $out = [];
    $sheet = null;
    // $skip: il nodo corrente è già stato letto per intero, quindi si passa al fratello successivo
    // con next() invece di scendere nei figli con read(). Chiamare next() e poi read() salterebbe un nodo.
    $skip = false;
    while ($skip ? $reader->next() : $reader->read()) {
        $skip = false;
        if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== $ns) {
            continue;
        }
        if ($reader->localName === 'table') {
            $sheet = $reader->getAttributeNs('name', $ns);
            if ($only && !in_array($sheet, $only, true)) {
                $sheet = null;
                $skip = true; // salta l'intero foglio
            }
            continue;
        }
        if ($sheet !== null && $reader->localName === 'table-row') {
            $cells = [];
            foreach ($reader->expand()->childNodes as $td) {
                if ($td instanceof DOMElement) {
                    $repeat = min((int) ($td->getAttributeNS($ns, 'number-columns-repeated') ?: 1), 50);
                    $cells = array_merge($cells, array_fill(0, $repeat, trim($td->textContent)));
                }
            }
            $out[$sheet][] = $cells;
            $skip = true;
        }
    }
    $reader->close();
    unlink($tmp);
    return $out;
}
