<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Optional dictionary of given names and surnames, used to suggest the names compatible with
 * the triplets of a codice fiscale, sorted by estimated probability.
 *
 * The data (~24 MB) lives in the separate package pierdolabs/codice-fiscale-names:
 *   composer require pierdolabs/codice-fiscale-names
 * It contains data/WLD.tsv (world), data/<ISO3>.tsv (countries) and data/IT-<abbr>.tsv (Italian provinces).
 * Each scope has two sources: "wd" (people on Wikidata) and "off" (official statistics).
 * Only the files needed (world, country and province of birth) are loaded, on first use.
 * Format and sources are described in bin/build-names.php and bin/name-sources.php.
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see CodiceFiscale::suggestNames() Suggests names and surnames for a codice fiscale.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class Names
{
    /**
     * Weight of official statistics relative to Wikidata.
     *
     * @var float
     */
    private const OFFICIAL_WEIGHT = 2.0;

    /**
     * Weight of official statistics for births before the year they start from (see OFFICIAL_SINCE).
     *
     * @var float
     */
    private const OFFICIAL_WEIGHT_BEFORE = 0.5;

    /**
     * Year the official data on newborns' names starts from, where it does not cover the whole
     * 20th century (ISTAT 1999, ONS 1996, Statistik Austria 1984). The sources on the resident
     * population (Spain, Belgium, Switzerland, Sweden) cover all ages.
     *
     * @var array<string,int> ISO3 country code => first year
     */
    private const OFFICIAL_SINCE = ['ITA' => 1999, 'GBR' => 1996, 'AUT' => 1984];

    /**
     * Weight of the world counts when the country has its own data.
     *
     * @var float
     */
    private const WORLD_WEIGHT = 0.1;

    /**
     * Data directory set with setDataDir(); null = automatic lookup.
     *
     * @var string|null
     */
    private static $dir;

    /**
     * Loaded data files.
     *
     * @var array<string, array<string,string>> scope (WLD, ISO3 or IT-<abbr>) => (key => raw line)
     */
    private static $files = [];

    /**
     * Composer name of the data package.
     *
     * @var string
     */
    public const DATA_PACKAGE = 'pierdolabs/codice-fiscale-names';

    /**
     * Uses an alternative data directory (same format as the data package).
     *
     * @param string|null $dir path to the directory, null for automatic lookup
     *
     * @return void
     */
    public static function setDataDir(?string $dir): void
    {
        self::$dir = $dir;
        self::$files = [];
    }

    /**
     * Tells whether the data package is installed (or a valid directory was set).
     *
     * @return bool true if the dictionary can be used
     */
    public static function isAvailable(): bool
    {
        return self::findDir() !== null;
    }

    /**
     * Lists the countries that have their own data.
     *
     * @return string[] ISO 3166-1 alpha-3 codes
     *
     * @throws \RuntimeException if the data package is not installed
     */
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
     * Returns the surnames with the given triplet, most likely first.
     *
     * @param string      $triplet  3-letter surname code, e.g. RSS
     * @param string|null $country  ISO3 code of the country of birth (ITA for Italy), null = world data only
     * @param int         $limit    maximum number of results
     * @param string|null $province abbreviation of the province of birth (Italy only), e.g. MT
     *
     * @return array<int, array{name: string, score: float}> score = estimated probability, 0..1
     *
     * @throws \RuntimeException if the data package is not installed
     */
    public static function surnames(string $triplet, ?string $country = 'ITA', int $limit = 10, ?string $province = null): array
    {
        return self::suggest('S', strtoupper($triplet), null, $country, null, $limit, $province);
    }

    /**
     * Returns the given names with the given triplet, most likely first.
     *
     * @param string      $triplet   3-letter given name code, e.g. MRA
     * @param string|null $gender    M, F or null for both
     * @param string|null $country   ISO3 code of the country of birth, null = world data only
     * @param int|null    $birthYear official statistics weigh less if the birth predates their coverage
     * @param int         $limit     maximum number of results
     * @param string|null $province  abbreviation of the province of birth (Italy only), e.g. MT
     *
     * @return array<int, array{name: string, score: float}> score = estimated probability, 0..1
     *
     * @throws \RuntimeException if the data package is not installed
     */
    public static function givenNames(string $triplet, ?string $gender = null, ?string $country = 'ITA', ?int $birthYear = null, int $limit = 10, ?string $province = null): array
    {
        return self::suggest('G', strtoupper($triplet), $gender, $country, $birthYear, $limit, $province);
    }

    /**
     * Scores the names of a triplet by combining the available sources.
     *
     * Each source contributes its share of the triplet's counts, multiplied by its weight;
     * the scores are then normalized so that they sum to 1.
     *
     * @param string      $kind      S for surnames, G for given names
     * @param string      $triplet   3-letter code, uppercase
     * @param string|null $gender    M, F or null for both (given names only)
     * @param string|null $country   ISO3 code of the country of birth, null = world data only
     * @param int|null    $birthYear year of birth, to weigh the official statistics
     * @param int         $limit     maximum number of results
     * @param string|null $province  abbreviation of the province of birth (Italy only)
     *
     * @return array<int, array{name: string, score: float}>
     *
     * @throws \RuntimeException if the data package is not installed
     */
    private static function suggest(string $kind, string $triplet, ?string $gender, ?string $country, ?int $birthYear, int $limit, ?string $province = null): array
    {
        $country = $country !== null ? strtoupper($country) : null;
        $local = $country !== null ? self::row($country, $kind . $triplet) : [];
        $world = self::row('WLD', $kind . $triplet);
        // province of birth: same weights as the country, so local data counts as much as national data
        $prov = $country === 'ITA' && $province !== null ? self::row('IT-' . strtoupper($province), $kind . $triplet) : [];

        // sources: [name => count] each, then weighted by their share within the triplet
        $sources = [];
        $weights = [];
        $names = [];   // key => spelling
        $sex = [];     // key => [males, females] across all sources, to filter by gender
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
            'poff' => self::OFFICIAL_WEIGHT, // municipal open data: residents of all ages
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
            // a name is valid for the requested gender if at least 10% of its bearers are of that gender
            // (discards source errors, e.g. a few women recorded as "Mario")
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

    /**
     * Returns the names of a triplet from a scope's data file, loading the file on first use.
     *
     * @param string $country scope: WLD, ISO3 country code or IT-<province abbreviation>
     * @param string $key     kind (S or G) followed by the triplet, e.g. SRSS
     *
     * @return array<int, string[]> fields of each name in the $key line (empty if missing)
     *
     * @throws \RuntimeException if the data package is not installed
     */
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

    /**
     * Returns the data directory.
     *
     * @return string path to the data directory
     *
     * @throws \RuntimeException if the data package is not installed
     */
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
     * Looks for the data directory: the one set with setDataDir(), otherwise the package installed
     * by Composer, otherwise the directory next to this library (vendor/pierdolabs/ in production,
     * libraries/ in development: in both cases it is ../codice-fiscale-names/data).
     *
     * @return string|null path to the data directory, null if not found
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
