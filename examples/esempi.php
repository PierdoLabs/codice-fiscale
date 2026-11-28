<?php
/**
 * Esempi di estrazione dei dati da codici fiscali, con attenzione ai nomi e cognomi doppi.
 *
 *   php examples/esempi.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use PierdoLabs\CodiceFiscale\CodiceFiscale;

function titolo(string $t): void
{
    echo "\n", $t, "\n", str_repeat('=', strlen($t)), "\n";
}

// -------------------------------------------------------------------------
titolo('1. Come vengono codificati i nomi e i cognomi doppi');
// Spazi, apostrofi e trattini sono ignorati: "Maria Grazia" equivale a "MARIAGRAZIA".
// Il nome con 4 o più consonanti usa la 1ª, la 3ª e la 4ª consonante.

$nomi = ['Maria Grazia', 'Mariagrazia', 'Maria', 'Anna Maria', 'Annamaria', 'Anna', 'Gian Luca', 'Gianluca',
    'Pier Paolo', 'Giovanni Battista', 'Maria Teresa', 'Jean-Pierre', 'Maria Chiara', 'Luca Maria'];
foreach ($nomi as $n) {
    printf("  nome     %-20s -> %s\n", $n, CodiceFiscale::nameCode($n));
}
$cognomi = ['De Luca', 'Dell\'Acqua', 'Esposito Russo', 'Lo Giudice', 'Di Maio', 'D\'Angelo', 'Della Valle', 'Fo', 'Rossi Bianchi'];
foreach ($cognomi as $c) {
    printf("  cognome  %-20s -> %s\n", $c, CodiceFiscale::surnameCode($c));
}

// -------------------------------------------------------------------------
titolo('2. Generazione e decodifica completa');

$persone = [
    ['Esposito Russo', 'Maria Grazia', '1978-03-15', 'F', 'Napoli', null],
    ['De Luca', 'Gian Luca', '1985-11-02', 'M', 'Milano', null],
    ['Dell\'Acqua', 'Anna Maria', '1962-07-30', 'F', 'Bolzano', 'BZ'],
    ['Lo Giudice', 'Pier Paolo', '1990-01-01', 'M', 'Palermo', null],
    ['Schmidt', 'Hans Peter', '1975-05-20', 'M', 'Germania', null],
    ['Popescu', 'Ana Maria', '1988-09-12', 'F', 'Romania', null],
    ['Ivanova', 'Olga', '1984-04-04', 'F', 'URSS', null],
    ['Bianchi', 'Giovanni Battista', '1925-06-01', 'M', 'Acqualunga', 'BS'],
];
foreach ($persone as [$cognome, $nome, $data, $sesso, $luogo, $prov]) {
    $cf = CodiceFiscale::generate($cognome, $nome, $data, $sesso, $luogo, $prov);
    $d = CodiceFiscale::decode($cf);
    printf(
        "  %-32s %s | %s %s | %s | nato/a il %s a %s%s%s\n",
        "$nome $cognome",
        $cf,
        $d->surnameCode,
        $d->nameCode,
        $d->gender,
        $d->birthDate->format('d/m/Y'),
        $d->place->name,
        $d->isForeignBorn() ? ' (estero' . ($d->place->iso3 ? ', ' . $d->place->iso3 : '') . ')' : ' (' . $d->place->province . ')',
        $d->place->isActive() ? '' : ' [luogo non più esistente]'
    );
}

// -------------------------------------------------------------------------
titolo('3. Riconoscere il nome giusto tra più candidati');
// Il codice NON contiene nome e cognome: si può solo verificare quali candidati sono compatibili.

$cf = CodiceFiscale::generate('Esposito Russo', 'Maria Grazia', '1978-03-15', 'F', 'Napoli');
echo "  Codice: $cf\n";
$candidati = [
    ['Esposito Russo', 'Maria Grazia'],
    ['Esposito', 'Maria Grazia'],      // manca il secondo cognome, ma le prime 3 consonanti sono già in "Esposito"
    ['Esposito Russo', 'Maria'],       // manca il secondo nome
    ['Esposito Russo', 'Mariagrazia'], // scritto unito: stesso codice
    ['Esposito Russo', 'Grazia Maria'],// ordine invertito
    ['Espositorusso', 'Margarita'],    // persona diversa, stesso codice per caso (M-R-G-R-T -> MGR)
];
foreach ($candidati as [$c, $n]) {
    printf("  %-16s %-14s -> %s (%s %s)\n", $c, $n, CodiceFiscale::matchesName($cf, $c, $n) ? 'compatibile' : 'NON compatibile',
        CodiceFiscale::surnameCode($c), CodiceFiscale::nameCode($n));
}

// -------------------------------------------------------------------------
titolo('4. Codici omocodici');
// Persone diverse con dati che darebbero lo stesso codice: l'Agenzia sostituisce cifre con lettere.

$base = CodiceFiscale::generate('De Luca', 'Gian Luca', '1985-11-02', 'M', 'Milano');
foreach (CodiceFiscale::omocodes($base) as $i => $o) {
    $d = CodiceFiscale::decode($o);
    printf("  livello %d: %s -> nato il %s a %s, codice di base %s\n", $d->omocodiaLevel, $o,
        $d->birthDate->format('d/m/Y'), $d->place->name, substr($d->baseCode, 0, 15));
}

// -------------------------------------------------------------------------
titolo('5. Codici non validi');

foreach (['RSSMRA80A01H501X', 'RSSMRA8NA01H501U', 'RSSMRA80B30H501X', 'RSSMRA80A01Z999Y', 'AXAMRA80A01H501H', 'ABC'] as $cf) {
    printf("  %-17s %s\n", $cf, implode('; ', CodiceFiscale::validate($cf)));
}

// -------------------------------------------------------------------------
titolo('6. Output JSON (es. per un\'API)');

echo json_encode(CodiceFiscale::decode(CodiceFiscale::generate('Popescu', 'Ana Maria', '1988-09-12', 'F', 'Romania'))->toArray(),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), "\n";

// -------------------------------------------------------------------------
titolo('7. Nomi e cognomi più probabili, pesati sul paese di nascita');
// Non è un'estrazione: il codice non contiene nome e cognome. È una classifica dei nomi compatibili,
// calcolata su Wikidata e sulle statistiche ufficiali del paese di nascita (vedi README, "Fonti dei nomi").

foreach ([
    // Italia: ISTAT + open data comunali (anche i 60 comuni Maggioli per i cognomi)
    ['Esposito Russo', 'Maria Grazia', '1978-03-15', 'F', 'Napoli'],
    ['De Luca', 'Gian Luca', '1985-11-02', 'M', 'Milano'],
    ['Montemurro', 'Rocco', '1960-05-05', 'M', 'Matera'],
    ['Ferrari', 'Sofia', '2015-04-04', 'F', 'Bologna'],
    // Paesi con statistiche ufficiali
    ['Dubois', 'Jean-Baptiste', '1985-07-14', 'M', 'Francia'],           // INSEE
    ['García Márquez', 'José Luis', '1975-06-06', 'M', 'Spagna'],      // INE
    ['Peeters', 'Marc', '1965-02-02', 'M', 'Belgio'],                    // Statbel
    ['Meier', 'Hans Peter', '1970-01-01', 'M', 'Svizzera'],             // UST
    ['Gruber', 'Lukas', '1995-01-01', 'M', 'Austria'],                   // Statistik Austria
    ['Andersson', 'Karin', '1960-01-01', 'F', 'Svezia'],                 // SCB
    ['Hansen', 'Ingrid', '1950-01-01', 'F', 'Norvegia'],                 // SSB
    ['Smith', 'Olivia', '2010-01-01', 'F', 'Regno Unito'],               // ONS
    ['Johnson', 'Ashley', '1990-01-01', 'F', "Stati Uniti d'America"],   // UCI (dati SSA)
    // Paesi coperti solo da Wikidata
    ['Schmidt', 'Hans Peter', '1975-05-20', 'M', 'Germania'],
    ['Popescu', 'Ana Maria', '1988-09-12', 'F', 'Romania'],
    // Stato cessato
    ['Ivanov', 'Ivan', '1985-03-10', 'M', 'URSS'],
] as $p) {
    $cf = CodiceFiscale::generate(...$p);
    $s = CodiceFiscale::suggestNames($cf, 5);
    $fmt = function (array $list) {
        return implode(', ', array_map(function ($x) {
            return sprintf('%s %d%%', $x['name'], round($x['score'] * 100));
        }, $list));
    };
    printf("  %s (reale: %s %s, %s)\n    cognomi: %s\n    nomi:    %s\n", $cf, $p[1], $p[0], $p[4], $fmt($s['surnames']), $fmt($s['names']));
}
