<?php

namespace PierdoLabs\CodiceFiscale\Tests;

use PHPUnit\Framework\TestCase;
use PierdoLabs\CodiceFiscale\CodiceFiscale;
use PierdoLabs\CodiceFiscale\Places;

/**
 * Esportazione all'inverso: persona -> codice fiscale -> dati estratti, confrontati con l'originale.
 *
 * Dal codice si ricavano sesso, data e luogo di nascita, oltre alle triplette di nome e cognome.
 * Nome e cognome in chiaro NON si possono ricavare: per loro si verifica che le triplette siano
 * corrette e che il nome originale risulti compatibile (matchesName).
 */
final class RoundTripTest extends TestCase
{
    private const TODAY = '2026-11-27';
    /** Nati negli ultimi 100 anni: il secolo dell'anno a 2 cifre è sempre deducibile. */
    private const MIN_BIRTH = '1926-11-28';
    private const PEOPLE = 3000;

    private const NAMES = [
        'Maria Grazia', 'Gian Luca', 'Anna Maria', 'Pier Paolo', 'Giovanni Battista', 'Maria Teresa', 'Gian Marco',
        'Maria Chiara', 'Luca Maria', 'Jean-Pierre', 'Ana María', 'José Luis', 'Hans Peter', 'Mohamed Ali',
        'Mario', 'Giuseppe', 'Francesca', 'Luca', 'Chiara', 'Ugo', 'Eva', 'Ai', 'Noè', 'Nicolò', 'Zoë', 'Björn',
        'Xiao Ming', 'Yu', 'Wolfgang', 'Kristýna',
    ];
    private const SURNAMES = [
        'Esposito Russo', 'De Luca', "Dell'Acqua", 'Lo Giudice', 'Di Maio', "D'Angelo", 'Della Valle', 'Rossi Bianchi',
        'Fo', 'Re', 'Oe', 'Ai', 'Rossi', 'Ferrari', 'Müller', 'Ødegaard', 'Ñúñez', 'Łukasiewicz', "O'Brien",
        'Van der Berg', 'García Márquez', 'Nguyen', 'Popescu', 'Schäfer', 'Çelik', 'Ivanova', 'Xu', 'Li', 'Zhang Wei', 'Al-Sayed',
    ];

    /** @var array<int, array{0:string,1:array}> [codice catastale, periodo] */
    private static $periods = [];

    public static function setUpBeforeClass(): void
    {
        $data = json_decode(file_get_contents(dirname(__DIR__) . '/data/places.json'), true);
        foreach ($data as $code => $rows) {
            foreach ($rows as $r) {
                if ($r[3] >= self::MIN_BIRTH && $r[2] <= self::TODAY) {
                    self::$periods[] = [(string) $code, $r];
                }
            }
        }
    }

    public function testExportEveryFieldFromGeneratedCodes(): void
    {
        mt_srand(20261127);
        $today = new \DateTimeImmutable(self::TODAY);
        $foreign = $suppressed = 0;

        for ($i = 0; $i < self::PEOPLE; $i++) {
            $p = $this->randomPerson();
            $cf = CodiceFiscale::generate($p['surname'], $p['name'], $p['birthDate'], $p['gender'], $p['placeCode']);
            $msg = json_encode($p + ['cf' => $cf], JSON_UNESCAPED_UNICODE);

            $d = CodiceFiscale::decode($cf, $today);
            $this->assertSame($p['gender'], $d->gender, $msg);
            $this->assertSame($p['birthDate'], $d->birthDate->format('Y-m-d'), $msg);
            $this->assertSame($p['placeCode'], $d->placeCode, $msg);
            $this->assertSame($p['placeName'], $d->place->name, $msg);
            $this->assertSame($p['province'], $d->place->province, $msg);
            $this->assertSame($p['province'] === null, $d->isForeignBorn(), $msg);
            $this->assertSame(CodiceFiscale::surnameCode($p['surname']), $d->surnameCode, $msg);
            $this->assertSame(CodiceFiscale::nameCode($p['name']), $d->nameCode, $msg);
            $this->assertTrue(CodiceFiscale::matchesName($cf, $p['surname'], $p['name']), $msg);
            $this->assertSame(0, $d->omocodiaLevel, $msg);

            // stessa esportazione dalla variante omocodica (livello casuale 1..7)
            $omo = CodiceFiscale::omocodes($cf)[mt_rand(0, 6)];
            $o = CodiceFiscale::decode($omo, $today);
            $this->assertSame(
                array_diff_key($d->toArray(), ['code' => 1, 'omocodiaLevel' => 1]),
                array_diff_key($o->toArray(), ['code' => 1, 'omocodiaLevel' => 1]),
                "omocodico $omo di $cf"
            );
            $this->assertTrue(CodiceFiscale::matchesName($omo, $p['surname'], $p['name']), $msg);

            // esportazione JSON e ritorno: dati identici
            $json = json_decode(json_encode($d->toArray()), true);
            $this->assertSame($cf, $json['code']);
            $this->assertSame($p['birthDate'], $json['birthDate']);
            $this->assertSame($p['placeCode'], $json['place']['code']);

            $foreign += $p['province'] === null ? 1 : 0;
            $suppressed += $p['active'] ? 0 : 1;
        }

        // il campione deve coprire davvero esteri e luoghi non più esistenti
        $this->assertGreaterThan(20, $foreign);
        $this->assertGreaterThan(300, $suppressed);
    }

    public function testRegenerateFromExportedDataGivesSameCode(): void
    {
        // dati esportati + nome/cognome originali (che il codice non contiene) => stesso codice
        mt_srand(42);
        $today = new \DateTimeImmutable(self::TODAY);
        for ($i = 0; $i < 500; $i++) {
            $p = $this->randomPerson();
            $cf = CodiceFiscale::generate($p['surname'], $p['name'], $p['birthDate'], $p['gender'], $p['placeCode']);
            $d = CodiceFiscale::decode($cf, $today);
            $this->assertSame($cf, CodiceFiscale::generate($p['surname'], $p['name'], $d->birthDate, $d->gender, $d->placeCode));

            // anche indicando il luogo per denominazione + provincia, se non ambiguo
            $found = Places::search($d->place->name, $d->place->province ?? 'EE', $d->birthDate);
            if (count($found) === 1) {
                $this->assertSame($cf, CodiceFiscale::generate($p['surname'], $p['name'], $d->birthDate, $d->gender, $d->place->name, $d->place->province ?? 'EE'));
            }
        }
    }

    public function testNamesAreNotRecoverableOnlyVerifiable(): void
    {
        $cf = CodiceFiscale::generate('Esposito Russo', 'Maria Grazia', '1978-03-15', 'F', 'Napoli');
        $d = CodiceFiscale::decode($cf);
        $this->assertSame(['SPS', 'MGR'], [$d->surnameCode, $d->nameCode]);

        // più nomi diversi sono compatibili con lo stesso codice
        foreach ([['Esposito Russo', 'Maria Grazia'], ['Esposito Russo', 'Mariagrazia'], ['Esposito', 'Maria Grazia'], ['Espositorusso', 'Margarita']] as [$s, $n]) {
            $this->assertTrue(CodiceFiscale::matchesName($cf, $s, $n), "$s $n");
        }
        // e altri no
        foreach ([['Esposito Russo', 'Maria'], ['Esposito Russo', 'Grazia Maria'], ['Russo Esposito', 'Maria Grazia']] as [$s, $n]) {
            $this->assertFalse(CodiceFiscale::matchesName($cf, $s, $n), "$s $n");
        }
    }

    public function testSuggestNames(): void
    {
        if (!\PierdoLabs\CodiceFiscale\Names::isAvailable()) {
            $this->markTestSkipped('Pacchetto pierdolabs/codice-fiscale-names non installato');
        }
        $top = function (string $cf, string $key): string {
            return CodiceFiscale::suggestNames($cf, 1)[$key][0]['name'];
        };
        $this->assertSame('Rossi', $top('RSSMRA80A01H501U', 'surnames'));
        $this->assertSame('Mario', $top('RSSMRA80A01H501U', 'names'));
        // nomi doppi: per il codice "Maria Grazia" e "Mariagrazia" sono la stessa voce
        $cf = CodiceFiscale::generate('Esposito Russo', 'Maria Grazia', '1978-03-15', 'F', 'Napoli');
        $this->assertSame('Maria Grazia', $top($cf, 'names'));
        $this->assertSame('Esposito', $top($cf, 'surnames')); // il secondo cognome non è nel codice
        $this->assertSame('Gianluca', $top(CodiceFiscale::generate('De Luca', 'Gian Luca', '1985-11-02', 'M', 'Milano'), 'names'));
        // nati all'estero: pesano i dati del paese di nascita
        $this->assertSame('Smith', $top(CodiceFiscale::generate('Smith', 'John', '1990-01-01', 'M', 'Z404'), 'surnames'));
        $es = CodiceFiscale::generate('García Márquez', 'José Luis', '1975-06-06', 'M', 'Spagna');
        $this->assertSame('José Luis', $top($es, 'names'));
        $this->assertSame('García', $top($es, 'surnames'));
        // provincia di nascita: stessa tripletta MNT, cognome tipico diverso a Matera e a Ravenna
        $this->assertSame('Montemurro', $top(CodiceFiscale::generate('Montemurro', 'Rocco', '1960-05-05', 'M', 'Matera'), 'surnames'));
        $this->assertSame('Montanari', $top(CodiceFiscale::generate('Montanari', 'Luca', '1960-05-05', 'M', 'Ravenna'), 'surnames'));
        // statistiche ufficiali dei singoli paesi (INSEE, Statistik Austria, SCB, ONS)
        foreach ([
            ['Dubois', 'Jean-Baptiste', '1985-07-14', 'M', 'Francia'],
            ['Gruber', 'Lukas', '1995-01-01', 'M', 'Austria'],
            ['Andersson', 'Karin', '1960-01-01', 'F', 'Svezia'],
            ['Smith', 'Olivia', '2010-01-01', 'F', 'Regno Unito'],
        ] as $p) {
            $s = CodiceFiscale::suggestNames(CodiceFiscale::generate(...$p), 1);
            $this->assertSame([$p[0], $p[1]], [$s['surnames'][0]['name'], $s['names'][0]['name']], $p[4]);
        }
        // stato cessato (URSS): Wikidata ha i dati dei suoi cittadini, altrimenti si ripiega sui dati mondiali
        $this->assertNotEmpty(CodiceFiscale::suggestNames(CodiceFiscale::generate('Ivanov', 'Ivan', '1985-03-10', 'M', 'URSS'))['surnames']);

        // il sesso del codice filtra i nomi: MRA femminile non propone Mario
        $f = CodiceFiscale::suggestNames(CodiceFiscale::generate('Rossi', 'Maria', '1980-01-01', 'F', 'Roma'), 20)['names'];
        $this->assertSame('Maria', $f[0]['name']);
        $this->assertNotContains('Mario', array_column($f, 'name'));

        // punteggi normalizzati e ordinati; triplette sconosciute -> nessun suggerimento
        $s = CodiceFiscale::suggestNames('RSSMRA80A01H501U', 100)['surnames'];
        $this->assertEqualsWithDelta(1.0, array_sum(array_column($s, 'score')), 0.01);
        $sorted = array_column($s, 'score');
        rsort($sorted);
        $this->assertSame($sorted, array_column($s, 'score'));
        $this->assertSame([], \PierdoLabs\CodiceFiscale\Names::surnames('QQQ'));
        // ogni suggerimento ha davvero la tripletta del codice
        foreach (CodiceFiscale::suggestNames($cf, 60)['names'] as $n) {
            $this->assertSame('MGR', CodiceFiscale::nameCode($n['name']), $n['name']);
        }
    }

    /** Persona casuale nata in un luogo (comune o stato) valido alla sua data di nascita. */
    private function randomPerson(): array
    {
        do {
            [$code, $r] = self::$periods[mt_rand(0, count(self::$periods) - 1)];
            $from = strtotime(max($r[2], self::MIN_BIRTH) . ' UTC');
            $to = strtotime(min($r[3], self::TODAY) . ' UTC');
        } while ($from > $to);
        $date = gmdate('Y-m-d', mt_rand(intdiv($from, 86400), intdiv($to, 86400)) * 86400);

        // il periodo esportato è quello valido alla data scelta
        $place = Places::byCode($code, new \DateTimeImmutable($date));

        return [
            'surname' => self::SURNAMES[mt_rand(0, count(self::SURNAMES) - 1)],
            'name' => self::NAMES[mt_rand(0, count(self::NAMES) - 1)],
            'birthDate' => $date,
            'gender' => mt_rand(0, 1) ? 'M' : 'F',
            'placeCode' => $code,
            'placeName' => $place->name,
            'province' => $place->province,
            'active' => $place->isActive(),
        ];
    }
}
