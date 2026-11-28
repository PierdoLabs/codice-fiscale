<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Archive of Italian municipalities (including suppressed ones) and foreign countries
 * (including former ones).
 *
 * Format of data/places.json (language-agnostic):
 *   { "<code>": [ [name, province|null, valid_from, valid_to, [alias...], iso3|null], ... ] }
 * The file is loaded only once, on first use.
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see Place Validity period of a place returned by the archive.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class Places
{
    /**
     * Alternative data file set with setDataFile(); null = bundled data/places.json.
     *
     * @var string|null
     */
    private static $file;

    /**
     * Raw archive data, loaded lazily.
     *
     * @var array<string, array>|null cadastral code => validity periods
     */
    private static $data;

    /**
     * Name index, built lazily.
     *
     * @var array<string, string[]>|null normalized name => cadastral codes
     */
    private static $index;

    /**
     * Uses an alternative data file (same format as data/places.json).
     *
     * @param string|null $path path to the JSON file, null to restore the bundled one
     *
     * @return void
     */
    public static function setDataFile(?string $path): void
    {
        self::$file = $path;
        self::$data = null;
        self::$index = null;
    }

    /**
     * Returns all the validity periods of a cadastral code, oldest first.
     *
     * @param string $code cadastral (Belfiore) code, case-insensitive
     *
     * @return Place[] empty if the code is unknown
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    public static function all(string $code): array
    {
        $code = strtoupper($code);
        $rows = self::data()[$code] ?? [];
        $out = [];
        foreach ($rows as $r) {
            $out[] = new Place($code, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5]);
        }
        return $out;
    }

    /**
     * Finds a place by cadastral code.
     *
     * With $date returns the period valid at that date; if no period covers the date
     * (or without a date) returns the most recent one.
     *
     * @param string                  $code cadastral (Belfiore) code, case-insensitive
     * @param \DateTimeInterface|null $date reference date
     *
     * @return Place|null null if the code is unknown
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    public static function byCode(string $code, ?\DateTimeInterface $date = null): ?Place
    {
        $places = self::all($code);
        if (!$places) {
            return null;
        }
        if ($date !== null) {
            foreach ($places as $p) {
                if ($p->isValidAt($date)) {
                    return $p;
                }
            }
        }
        return end($places);
    }

    /**
     * Tells whether a cadastral code is in the archive, regardless of its validity period.
     *
     * @param string $code cadastral (Belfiore) code, case-insensitive
     *
     * @return bool true if the code is known
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    public static function exists(string $code): bool
    {
        return isset(self::data()[strtoupper($code)]);
    }

    /**
     * Searches by name (municipality or foreign country), case- and accent-insensitive.
     *
     * $province filters the municipalities; use 'EE' to search only among foreign countries.
     * With $date the places valid at that date are preferred.
     *
     * @param string                  $name     name to search for (official name or alias)
     * @param string|null             $province province abbreviation, 'EE' for foreign countries only
     * @param \DateTimeInterface|null $date     reference date
     *
     * @return Place[] one element per matching code
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    public static function search(string $name, ?string $province = null, ?\DateTimeInterface $date = null): array
    {
        $key = self::normalizeName($name);
        $province = $province === null || trim($province) === '' ? null : strtoupper(trim($province));
        $matches = [];
        foreach (self::index()[$key] ?? [] as $code) {
            $found = null; // period valid at the date, otherwise the most recent one with the searched name
            foreach (self::all($code) as $p) {
                if ($province !== null && ($province === 'EE' ? !$p->isForeign() : $p->province !== $province)) {
                    continue;
                }
                if (self::normalizeName($p->name) !== $key && !in_array($key, array_map([self::class, 'normalizeName'], $p->aliases), true)) {
                    continue;
                }
                if ($found === null || $date === null || !$found->isValidAt($date)) {
                    $found = $p;
                }
            }
            if ($found !== null) {
                $matches[] = $found;
            }
        }
        if ($date !== null) {
            $valid = array_values(array_filter($matches, function (Place $p) use ($date) {
                return $p->isValidAt($date);
            }));
            if ($valid) {
                return $valid;
            }
        }
        return $matches;
    }

    /**
     * Normalization used to compare place names: transliterated uppercase ASCII,
     * runs of non-alphanumeric characters collapsed into a single space.
     *
     * @param string $name place name
     *
     * @return string normalized name
     */
    public static function normalizeName(string $name): string
    {
        $s = CodiceFiscale::transliterate($name);
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', $s));
    }

    /**
     * Returns the archive data, loading the JSON file on first use.
     *
     * @return array<string, array> cadastral code => validity periods
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    private static function data(): array
    {
        if (self::$data === null) {
            $file = self::$file ?? dirname(__DIR__) . '/data/places.json';
            $json = @file_get_contents($file);
            if ($json === false) {
                throw new \RuntimeException("Impossibile leggere il file dati luoghi: $file");
            }
            $data = json_decode($json, true);
            if (!is_array($data)) {
                throw new \RuntimeException("File dati luoghi non valido: $file");
            }
            self::$data = $data;
        }
        return self::$data;
    }

    /**
     * Returns the name index (official names and aliases), building it on first use.
     *
     * @return array<string, string[]> normalized name => cadastral codes
     *
     * @throws \RuntimeException if the data file cannot be read or is invalid
     */
    private static function index(): array
    {
        if (self::$index === null) {
            self::$index = [];
            foreach (self::data() as $code => $rows) {
                foreach ($rows as $r) {
                    foreach (array_merge([$r[0]], $r[4]) as $n) {
                        $k = self::normalizeName($n);
                        if (!in_array($code, self::$index[$k] ?? [], true)) {
                            self::$index[$k][] = $code;
                        }
                    }
                }
            }
        }
        return self::$index;
    }
}
