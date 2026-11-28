<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Dizionario opzionale di nomi e cognomi per proporre i nomi compatibili con le triplette di un
 * codice fiscale, ordinati per probabilità stimata.
 *
 * I dati (~24 MB) sono nel pacchetto separato pierdolabs/codice-fiscale-names:
 *   composer require pierdolabs/codice-fiscale-names
 * Contiene data/WLD.tsv (mondo), data/<ISO3>.tsv (paesi) e data/IT-<sigla>.tsv (province italiane).
 * Per ogni ambito ci sono due fonti: "wd" (persone su Wikidata) e "off" (statistiche ufficiali).
 * Si caricano solo i file che servono (mondo, paese e provincia di nascita), alla prima richiesta.
 * Formato e fonti in bin/build-names.php e bin/name-sources.php.
 */
final class Names
{
    /** Peso delle statistiche ufficiali rispetto a Wikidata, e prima/dopo l'anno da cui partono. */
    private const OFFICIAL_WEIGHT = 2.0;
    private const OFFICIAL_WEIGHT_BEFORE = 0.5;
    /**
     * Anno da cui partono i dati ufficiali sui nomi dei nati, dove non coprono tutto il '900
     * (ISTAT 1999, ONS 1996, Statistik Austria 1984). Le fonti sulla popolazione residente
     * (Spagna, Belgio, Svizzera, Svezia) coprono tutte le età.
     */
    private const OFFICIAL_SINCE = ['ITA' => 1999, 'GBR' => 1996, 'AUT' => 1984];
    /** Peso dei conteggi mondiali quando il paese ha dati propri. */
    private const WORLD_WEIGHT = 0.1;

    /** @var string|null */
    private static $dir;
    /** @var array<string, array<string,string>> paese => (chiave => riga grezza) */
    private static $files = [];

    /** Nome Composer del pacchetto con i dati. */
    public const DATA_PACKAGE = 'pierdolabs/codice-fiscale-names';

    /** Usa una cartella dati alternativa (stesso formato del pacchetto dati). null = ricerca automatica. */
    public static function setDataDir(?string $dir): void
    {
        self::$dir = $dir;
        self::$files = [];
    }

    /** true se il pacchetto dati è installato (o è stata indicata una cartella valida). */
    public static function isAvailable(): bool
    {
        return self::findDir() !== null;
    }

    /** Paesi (ISO3) con dati propri. */
    public static function countries(): array
    {
        $out = [];
        foreach (glob(self::dir() . '/*.tsv') as $f) {
            $c = basename($f, '.tsv');
            if ($c !== 'WLD' && strpos($c, 'IT-') !== 0) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /**
     * Cognomi con la tripletta data, più probabili prima.
     *
     * @param string|null $country  ISO3 del paese di nascita (ITA per l'Italia), null = solo dati mondiali
     * @param string|null $province sigla della provincia di nascita (solo Italia), es. MT
     * @return array<int, array{name: string, score: float}>
     */
    public static function surnames(string $triplet, ?string $country = 'ITA', int $limit = 10, ?string $province = null): array
    {
        return self::suggest('S', strtoupper($triplet), null, $country, null, $limit, $province);
    }

    /**
     * Nomi propri con la tripletta data, più probabili prima.
     *
     * @param string|null $gender    M, F o null per entrambi
     * @param string|null $country   ISO3 del paese di nascita, null = solo dati mondiali
     * @param int|null    $birthYear pesa meno le statistiche ufficiali se la nascita è anteriore alla loro copertura
     * @param string|null $province  sigla della provincia di nascita (solo Italia), es. MT
     * @return array<int, array{name: string, score: float}>
     */
    public static function givenNames(string $triplet, ?string $gender = null, ?string $country = 'ITA', ?int $birthYear = null, int $limit = 10, ?string $province = null): array
    {
        return self::suggest('G', strtoupper($triplet), $gender, $country, $birthYear, $limit, $province);
    }

    private static function suggest(string $kind, string $triplet, ?string $gender, ?string $country, ?int $birthYear, int $limit, ?string $province = null): array
    {
        $country = $country !== null ? strtoupper($country) : null;
        $local = $country !== null ? self::row($country, $kind . $triplet) : [];
        $world = self::row('WLD', $kind . $triplet);
        // provincia di nascita: stessi pesi del paese, così il dato locale conta quanto quello nazionale
        $prov = $country === 'ITA' && $province !== null ? self::row('IT-' . strtoupper($province), $kind . $triplet) : [];

        // fonti: [nome => conteggio] ciascuna, poi pesate per quota nella tripletta
        $sources = [];
        $weights = [];
        $names = [];   // chiave => grafia
        $sex = [];     // chiave => [maschi, femmine] su tutte le fonti, per filtrare per sesso
        $add = function (array $rows, string $src, array $cols) use (&$sources, &$names, &$sex, $kind) {
            foreach ($rows as $f) {
                $key = preg_replace('/[^A-Z]/', '', CodiceFiscale::transliterate($f[0]));
                $names[$key] = $names[$key] ?? $f[0];
                if ($kind === 'G') {
                    $m = (int) ($f[$cols[0]] ?? 0);
                    $w = (int) ($f[$cols[1]] ?? 0);
                    $sex[$key][0] = ($sex[$key][0] ?? 0) + $m;
                    $sex[$key][1] = ($sex[$key][1] ?? 0) + $w;
                    $sources[$src][$key] = [$m, $w];
                } else {
                    $sources[$src][$key] = [(int) ($f[$cols[0]] ?? 0), 0];
                }
            }
        };
        $g = $kind === 'G';
        $add($local, 'wd', $g ? [1, 2] : [1]);
        $add($local, 'off', $g ? [3, 4] : [2]);
        $add($prov, 'pwd', $g ? [1, 2] : [1]);
        $add($prov, 'poff', $g ? [3, 4] : [2]);
        $add($world, 'world', $g ? [1, 2] : [1]);
        $since = self::OFFICIAL_SINCE[$country] ?? null;
        $weights = [
            'wd' => 1.0,
            'off' => $since !== null && $birthYear !== null && $birthYear < $since ? self::OFFICIAL_WEIGHT_BEFORE : self::OFFICIAL_WEIGHT,
            'pwd' => 1.0,
            'poff' => self::OFFICIAL_WEIGHT, // open data comunali: residenti di tutte le età
            'world' => $local ? self::WORLD_WEIGHT : 1.0,
        ];

        $scores = [];
        foreach ($sources as $src => $list) {
            $counts = [];
            foreach ($list as $key => [$m, $w]) {
                $counts[$key] = $gender === 'M' ? $m : ($gender === 'F' ? $w : $m + $w);
            }
            $total = array_sum($counts);
            if ($total <= 0) {
                continue;
            }
            foreach ($counts as $key => $n) {
                $scores[$key] = ($scores[$key] ?? 0) + $weights[$src] * $n / $total;
            }
        }
        if ($gender !== null && $g) {
            // nome valido per il sesso richiesto se almeno il 10% di chi lo porta è di quel sesso
            // (scarta gli errori delle fonti, es. poche donne registrate come "Mario")
            $i = $gender === 'M' ? 0 : 1;
            foreach (array_keys($scores) as $key) {
                $all = $sex[$key][0] + $sex[$key][1];
                if ($sex[$key][$i] === 0 || $sex[$key][$i] < 0.1 * $all) {
                    unset($scores[$key]);
                }
            }
        }

        $sum = array_sum($scores) ?: 1;
        $out = [];
        foreach ($scores as $key => $s) {
            if ($s > 0) {
                $out[] = ['name' => $names[$key], 'score' => $s / $sum];
            }
        }
        usort($out, function ($a, $b) {
            return $b['score'] <=> $a['score'] ?: strcmp($a['name'], $b['name']);
        });
        $out = array_slice($out, 0, $limit);
        foreach ($out as &$o) {
            $o['score'] = round($o['score'], 4);
        }
        return $out;
    }

    /** @return array<int, string[]> campi di ogni nome della riga $key nel file del paese */
    private static function row(string $country, string $key): array
    {
        if (!isset(self::$files[$country])) {
            self::$files[$country] = [];
            $file = self::dir() . "/$country.tsv";
            if (preg_match('/^([A-Z]{3}|IT-[A-Z]{2})$/', $country) && is_file($file)) {
                foreach (explode("\n", rtrim(file_get_contents($file), "\n")) as $line) {
                    $tab = strpos($line, "\t");
                    self::$files[$country][substr($line, 0, $tab)] = substr($line, $tab + 1);
                }
            }
        }
        if (!isset(self::$files[$country][$key])) {
            return [];
        }
        return array_map(function ($e) {
            return explode('|', $e);
        }, explode(';', self::$files[$country][$key]));
    }

    /** @throws \RuntimeException se il pacchetto dati non è installato */
    private static function dir(): string
    {
        $dir = self::findDir();
        if ($dir === null) {
            throw new \RuntimeException(
                'Dizionario dei nomi non installato: eseguire "composer require ' . self::DATA_PACKAGE
                . '" oppure indicare la cartella con Names::setDataDir()'
            );
        }
        return $dir;
    }

    /**
     * Cartella dei dati: quella indicata con setDataDir(), altrimenti il pacchetto installato da Composer,
     * altrimenti la cartella accanto a questa libreria (vendor/pierdolabs/ in produzione,
     * libraries/ in sviluppo: in entrambi i casi è ../codice-fiscale-names/data).
     */
    private static function findDir(): ?string
    {
        $candidates = self::$dir !== null ? [self::$dir] : [];
        if (self::$dir === null && class_exists('Composer\InstalledVersions') && \Composer\InstalledVersions::isInstalled(self::DATA_PACKAGE)) {
            $candidates[] = \Composer\InstalledVersions::getInstallPath(self::DATA_PACKAGE) . '/data';
        }
        if (self::$dir === null) {
            $candidates[] = dirname(__DIR__, 2) . '/codice-fiscale-names/data';
        }
        foreach ($candidates as $c) {
            if (is_file("$c/WLD.tsv")) {
                return $c;
            }
        }
        return null;
    }
}
