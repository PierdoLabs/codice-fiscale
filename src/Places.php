<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Archivio comuni italiani (anche soppressi) e stati esteri (anche cessati).
 *
 * Formato di data/places.json (language-agnostic):
 *   { "<codice>": [ [denominazione, provincia|null, valido_dal, valido_al, [alias...], iso3|null], ... ] }
 * Il file viene caricato una sola volta, alla prima richiesta.
 */
final class Places
{
    /** @var string|null */
    private static $file;
    /** @var array<string, array>|null */
    private static $data;
    /** @var array<string, string[]>|null nome normalizzato => codici */
    private static $index;

    /** Usa un file dati alternativo (stesso formato di data/places.json). */
    public static function setDataFile(?string $path): void
    {
        self::$file = $path;
        self::$data = null;
        self::$index = null;
    }

    /**
     * Tutti i periodi di validità di un codice catastale, dal più vecchio al più recente.
     *
     * @return Place[]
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
     * Luogo per codice catastale. Con $date restituisce il periodo valido a quella data;
     * se nessun periodo copre la data (o senza data) restituisce il più recente.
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

    public static function exists(string $code): bool
    {
        return isset(self::data()[strtoupper($code)]);
    }

    /**
     * Cerca per denominazione (comune o stato estero), case/accent-insensitive.
     * $province filtra i comuni; usa 'EE' per cercare solo tra gli stati esteri.
     * Con $date privilegia i luoghi validi a quella data.
     *
     * @return Place[] un elemento per codice trovato
     */
    public static function search(string $name, ?string $province = null, ?\DateTimeInterface $date = null): array
    {
        $key = self::normalizeName($name);
        $province = $province === null || trim($province) === '' ? null : strtoupper(trim($province));
        $matches = [];
        foreach (self::index()[$key] ?? [] as $code) {
            $found = null; // periodo valido alla data, altrimenti il più recente col nome cercato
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

    /** Normalizzazione usata per confrontare le denominazioni. */
    public static function normalizeName(string $name): string
    {
        $s = CodiceFiscale::transliterate($name);
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', $s));
    }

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
