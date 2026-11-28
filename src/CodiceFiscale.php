<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Generazione, validazione e decodifica del codice fiscale delle persone fisiche
 * (DM 23/12/1976). Specifica completa in docs/ALGORITHM.md.
 */
final class CodiceFiscale
{
    public const MONTHS = 'ABCDEHLMPRST';
    /** Lettere che sostituiscono le cifre 0-9 nei codici omocodici. */
    public const OMOCODIA_LETTERS = 'LMNPQRSTUV';
    /** Indici (0-based) delle cifre sostituibili, nell'ordine di sostituzione (da destra). */
    public const OMOCODIA_POSITIONS = [14, 13, 12, 10, 9, 7, 6];
    /** Valori dei caratteri in posizione dispari (1ª, 3ª, ...) per A..Z; le cifre 0-9 valgono come A..J. */
    public const ODD_VALUES = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];

    public const ERR_EMPTY = 'EMPTY';
    public const ERR_LENGTH = 'LENGTH';
    public const ERR_FORMAT = 'FORMAT';
    public const ERR_OMOCODIA = 'OMOCODIA';
    public const ERR_CHECK_CHAR = 'CHECK_CHAR';
    public const ERR_SURNAME = 'SURNAME';
    public const ERR_NAME = 'NAME';
    public const ERR_DATE = 'DATE';
    public const ERR_PLACE = 'PLACE';

    /** Messaggi di errore; sovrascrivibili per tradurli (vedi setMessages). */
    public const MESSAGES = [
        self::ERR_EMPTY => 'Codice fiscale assente',
        self::ERR_LENGTH => 'Il codice fiscale deve essere di 16 caratteri',
        self::ERR_FORMAT => 'Il codice fiscale contiene caratteri non validi',
        self::ERR_OMOCODIA => 'Sostituzione per omocodia non valida',
        self::ERR_CHECK_CHAR => 'Carattere di controllo errato',
        self::ERR_SURNAME => 'Codice del cognome non valido',
        self::ERR_NAME => 'Codice del nome non valido',
        self::ERR_DATE => 'Data di nascita non valida',
        self::ERR_PLACE => 'Codice del luogo di nascita sconosciuto',
    ];

    private const PATTERN = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/';
    /** Tripletta valida: consonanti, poi vocali, poi X di riempimento. */
    private const TRIPLET = '/^[B-DF-HJ-NP-TV-Z]*[AEIOU]*X*$/';

    private const TRANSLITERATION = [
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ā' => 'A', 'Ă' => 'A', 'Ą' => 'A', 'Æ' => 'AE',
        'à' => 'A', 'á' => 'A', 'â' => 'A', 'ã' => 'A', 'ä' => 'A', 'å' => 'A', 'ā' => 'A', 'ă' => 'A', 'ą' => 'A', 'æ' => 'AE',
        'Ç' => 'C', 'Ć' => 'C', 'Č' => 'C', 'ç' => 'C', 'ć' => 'C', 'č' => 'C', 'Ď' => 'D', 'Đ' => 'D', 'ď' => 'D', 'đ' => 'D',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'Ē' => 'E', 'Ę' => 'E', 'Ě' => 'E',
        'è' => 'E', 'é' => 'E', 'ê' => 'E', 'ë' => 'E', 'ē' => 'E', 'ę' => 'E', 'ě' => 'E', 'Ğ' => 'G', 'ğ' => 'G',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ī' => 'I', 'İ' => 'I', 'ì' => 'I', 'í' => 'I', 'î' => 'I', 'ï' => 'I', 'ī' => 'I', 'ı' => 'I',
        'Ł' => 'L', 'ł' => 'L', 'Ñ' => 'N', 'Ń' => 'N', 'Ň' => 'N', 'ñ' => 'N', 'ń' => 'N', 'ň' => 'N',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O', 'Ō' => 'O', 'Ő' => 'O', 'Œ' => 'OE',
        'ò' => 'O', 'ó' => 'O', 'ô' => 'O', 'õ' => 'O', 'ö' => 'O', 'ø' => 'O', 'ō' => 'O', 'ő' => 'O', 'œ' => 'OE',
        'Ř' => 'R', 'ř' => 'R', 'Ś' => 'S', 'Š' => 'S', 'Ş' => 'S', 'ś' => 'S', 'š' => 'S', 'ş' => 'S', 'ß' => 'SS',
        'Ť' => 'T', 'Ţ' => 'T', 'ť' => 'T', 'ţ' => 'T',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ū' => 'U', 'Ů' => 'U', 'Ű' => 'U',
        'ù' => 'U', 'ú' => 'U', 'û' => 'U', 'ü' => 'U', 'ū' => 'U', 'ů' => 'U', 'ű' => 'U',
        'Ý' => 'Y', 'Ÿ' => 'Y', 'ý' => 'Y', 'ÿ' => 'Y', 'Ź' => 'Z', 'Ż' => 'Z', 'Ž' => 'Z', 'ź' => 'Z', 'ż' => 'Z', 'ž' => 'Z',
    ];

    /** @var callable|null fn(string $code, \DateTimeImmutable $birthDate): bool */
    private static $placeValidator;
    /** @var array<string,string> */
    private static $messages = self::MESSAGES;

    // ------------------------------------------------------------------ generazione

    /**
     * Genera il codice fiscale.
     *
     * @param \DateTimeInterface|string $birthDate data o stringa Y-m-d
     * @param string                    $gender    M o F
     * @param string                    $place     codice catastale (H501, Z112) oppure denominazione del comune/stato estero
     * @param string|null               $province  sigla provincia per disambiguare comuni omonimi ('EE' = solo stati esteri)
     *
     * @throws \InvalidArgumentException dati non validi, luogo sconosciuto o ambiguo
     */
    public static function generate(string $surname, string $name, $birthDate, string $gender, string $place, ?string $province = null): string
    {
        $date = self::toDate($birthDate);
        $gender = strtoupper(trim($gender));
        if ($gender !== 'M' && $gender !== 'F') {
            throw new \InvalidArgumentException('Sesso non valido: usare M o F');
        }
        if (self::letters($surname) === '' || self::letters($name) === '') {
            throw new \InvalidArgumentException('Nome e cognome devono contenere almeno una lettera');
        }

        $code = self::surnameCode($surname)
            . self::nameCode($name)
            . $date->format('y')
            . self::MONTHS[(int) $date->format('n') - 1]
            . str_pad((string) ((int) $date->format('j') + ($gender === 'F' ? 40 : 0)), 2, '0', STR_PAD_LEFT)
            . self::resolvePlace($place, $province, $date)->code;

        return $code . self::checkChar($code);
    }

    /** Codice di 3 lettere del cognome. */
    public static function surnameCode(string $surname): string
    {
        $s = self::letters($surname);
        return substr(self::consonants($s) . self::vowels($s) . 'XXX', 0, 3);
    }

    /** Codice di 3 lettere del nome (1ª, 3ª e 4ª consonante se le consonanti sono almeno 4). */
    public static function nameCode(string $name): string
    {
        $s = self::letters($name);
        $c = self::consonants($s);
        if (strlen($c) >= 4) {
            return $c[0] . $c[2] . $c[3];
        }
        return substr($c . self::vowels($s) . 'XXX', 0, 3);
    }

    /** Carattere di controllo calcolato sui primi 15 caratteri (anche omocodici). */
    public static function checkChar(string $code15): string
    {
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $c = $code15[$i];
            $v = ctype_digit($c) ? (int) $c : ord($c) - 65;
            $sum += $i % 2 === 0 ? self::ODD_VALUES[$v] : $v;
        }
        return chr(65 + $sum % 26);
    }

    /**
     * Le 7 varianti omocodiche (livello 1..7) di un codice valido.
     *
     * @return string[]
     */
    public static function omocodes(string $code): array
    {
        $base = substr(self::baseCode($code), 0, 15);
        $out = [];
        foreach (self::OMOCODIA_POSITIONS as $pos) {
            $base[$pos] = self::OMOCODIA_LETTERS[(int) $base[$pos]];
            $out[] = $base . self::checkChar($base);
        }
        return $out;
    }

    // ------------------------------------------------------------------ validazione

    /**
     * Valida il codice e restituisce gli errori [codice => messaggio]; array vuoto = valido.
     *
     * @param \DateTimeInterface|null $today data di riferimento per dedurre il secolo (default: oggi)
     * @return array<string,string>
     */
    public static function validate(string $code, ?\DateTimeInterface $today = null): array
    {
        $errors = self::analyze($code, $today)[0];
        $out = [];
        foreach ($errors as $e) {
            $out[$e] = self::$messages[$e];
        }
        return $out;
    }

    public static function isValid(string $code, ?\DateTimeInterface $today = null): bool
    {
        return !self::analyze($code, $today)[0];
    }

    // ------------------------------------------------------------------ decodifica

    /**
     * Decodifica un codice fiscale valido.
     *
     * @throws InvalidCodiceFiscaleException se il codice non è valido
     */
    public static function decode(string $code, ?\DateTimeInterface $today = null): Decoded
    {
        [$errors, $decoded] = self::analyze($code, $today);
        if ($errors) {
            $msgs = [];
            foreach ($errors as $e) {
                $msgs[$e] = self::$messages[$e];
            }
            throw new InvalidCodiceFiscaleException($msgs);
        }
        return $decoded;
    }

    /**
     * Verifica se cognome e nome sono compatibili col codice (il CF non permette di ricostruirli).
     */
    public static function matchesName(string $code, string $surname, string $name): bool
    {
        $c = self::normalize($code);
        return strlen($c) === 16
            && substr($c, 0, 3) === self::surnameCode($surname)
            && substr($c, 3, 3) === self::nameCode($name);
    }

    /**
     * Cognomi e nomi compatibili col codice, dal più probabile, secondo il dizionario del pacchetto
     * pierdolabs/codice-fiscale-names (da installare a parte)
     * (Wikidata + statistiche ufficiali). È una stima statistica: il codice non contiene nome e cognome.
     * I nomi sono filtrati per il sesso del codice e pesati sul paese di nascita e, per i nati in Italia,
     * sulla provincia di nascita (il codice di un nato all'estero indica solo lo stato).
     *
     * @return array{surnames: array<int, array{name: string, score: float}>, names: array<int, array{name: string, score: float}>}
     *
     * @throws InvalidCodiceFiscaleException se il codice non è valido
     */
    public static function suggestNames(string $code, int $limit = 10, ?\DateTimeInterface $today = null): array
    {
        $d = self::decode($code, $today);
        // paese di nascita: Italia, oppure lo stato estero (codice ISO3 dall'archivio luoghi); se sconosciuto, dati mondiali
        $country = $d->isForeignBorn() ? ($d->place->iso3 ?? null) : 'ITA';
        // provincia: quella attuale del comune, come nel dizionario (es. un nato a Bolzano nel 1925, allora TN, conta per BZ)
        $current = $country === 'ITA' ? Places::byCode($d->placeCode) : null;
        $province = $current !== null ? $current->province : null;
        return [
            'surnames' => Names::surnames($d->surnameCode, $country, $limit, $province),
            'names' => Names::givenNames($d->nameCode, $d->gender, $country, (int) $d->birthDate->format('Y'), $limit, $province),
        ];
    }

    // ------------------------------------------------------------------ configurazione

    /**
     * Validatore personalizzato del codice catastale (es. lookup sul proprio DB).
     * Se impostato sostituisce il controllo sull'archivio incluso. null per rimuoverlo.
     *
     * @param callable|null $validator fn(string $code, \DateTimeImmutable $birthDate): bool
     */
    public static function setPlaceValidator(?callable $validator): void
    {
        self::$placeValidator = $validator;
    }

    /** Sostituisce i messaggi di errore (es. traduzioni). Chiavi = costanti ERR_*. */
    public static function setMessages(array $messages): void
    {
        self::$messages = $messages + self::MESSAGES;
    }

    // ------------------------------------------------------------------ utilità

    /** Maiuscolo, senza spazi ai lati. */
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    /** Codice non omocodico: lettere omocodiche riportate a cifre e carattere di controllo ricalcolato. */
    public static function baseCode(string $code): string
    {
        $c = self::normalize($code);
        $changed = false;
        foreach (self::OMOCODIA_POSITIONS as $pos) {
            if (isset($c[$pos]) && !ctype_digit($c[$pos])) {
                $i = strpos(self::OMOCODIA_LETTERS, $c[$pos]);
                if ($i !== false) {
                    $c[$pos] = (string) $i;
                    $changed = true;
                }
            }
        }
        // il carattere di controllo va ricalcolato, altrimenti il codice base non sarebbe valido
        if ($changed && strlen($c) === 16 && preg_match('/^[A-Z0-9]{15}/', $c)) {
            $c[15] = self::checkChar($c);
        }
        return $c;
    }

    /** Maiuscolo e lettere accentate convertite in ASCII (À -> A, ß -> SS). */
    public static function transliterate(string $text): string
    {
        return strtoupper(strtr($text, self::TRANSLITERATION));
    }

    /**
     * @return array{0: string[], 1: Decoded|null}
     */
    private static function analyze(string $code, ?\DateTimeInterface $today): array
    {
        $c = self::normalize($code);
        if ($c === '') {
            return [[self::ERR_EMPTY], null];
        }
        if (strlen($c) !== 16) {
            return [[self::ERR_LENGTH], null];
        }
        if (!preg_match(self::PATTERN, $c)) {
            return [[self::ERR_FORMAT], null];
        }

        $errors = [];
        $level = 0;
        $digitSeen = false;
        foreach (self::OMOCODIA_POSITIONS as $pos) {
            if (ctype_digit($c[$pos])) {
                $digitSeen = true;
            } elseif ($digitSeen) {
                $errors[] = self::ERR_OMOCODIA;
                break;
            } else {
                $level++;
            }
        }
        if (self::checkChar($c) !== $c[15]) {
            $errors[] = self::ERR_CHECK_CHAR;
        }
        if (!preg_match(self::TRIPLET, substr($c, 0, 3))) {
            $errors[] = self::ERR_SURNAME;
        }
        if (!preg_match(self::TRIPLET, substr($c, 3, 3))) {
            $errors[] = self::ERR_NAME;
        }

        $base = self::baseCode($c);
        $placeCode = substr($base, 11, 4);
        $date = self::birthDate($base, $placeCode, $today ?? new \DateTimeImmutable('today'));
        if ($date === null) {
            $errors[] = self::ERR_DATE;
            return [$errors, null];
        }

        if (self::$placeValidator !== null) {
            $placeOk = (bool) call_user_func(self::$placeValidator, $placeCode, $date);
            $place = Places::byCode($placeCode, $date);
        } else {
            $place = Places::byCode($placeCode, $date);
            $placeOk = $place !== null;
        }
        if (!$placeOk) {
            $errors[] = self::ERR_PLACE;
        }
        if ($errors) {
            return [$errors, null];
        }

        $d = new Decoded();
        $d->code = $c;
        $d->baseCode = $base;
        $d->surnameCode = substr($c, 0, 3);
        $d->nameCode = substr($c, 3, 3);
        $d->gender = (int) substr($base, 9, 2) > 40 ? 'F' : 'M';
        $d->birthDate = $date;
        $d->placeCode = $placeCode;
        $d->place = $place;
        $d->omocodiaLevel = $level;
        return [[], $d];
    }

    /**
     * Data di nascita dal codice (già senza omocodia). L'anno a 2 cifre viene attribuito
     * al secolo più recente non futuro; se il luogo non esisteva in quel secolo si prova il precedente.
     */
    private static function birthDate(string $base, string $placeCode, \DateTimeInterface $today): ?\DateTimeImmutable
    {
        $yy = (int) substr($base, 6, 2);
        $month = strpos(self::MONTHS, $base[8]) + 1;
        $day = (int) substr($base, 9, 2);
        if ($day > 40) {
            $day -= 40;
        }
        $candidates = [];
        foreach ([2000, 1900] as $century) {
            $y = $century + $yy;
            if ($day >= 1 && checkdate($month, $day, $y)) {
                $date = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $month, $day));
                if ($date <= $today) {
                    $candidates[] = $date;
                }
            }
        }
        if (!$candidates) {
            return null;
        }
        foreach ($candidates as $date) {
            $p = Places::byCode($placeCode, $date);
            if ($p !== null && $p->isValidAt($date)) {
                return $date;
            }
        }
        return $candidates[0];
    }

    private static function resolvePlace(string $place, ?string $province, \DateTimeImmutable $date): Place
    {
        $place = trim($place);
        if (preg_match('/^[A-Z]\d{3}$/i', $place)) {
            $p = Places::byCode($place, $date);
            if ($p === null && self::$placeValidator === null) {
                throw new \InvalidArgumentException("Codice catastale sconosciuto: $place");
            }
            return $p ?? new Place(strtoupper($place), strtoupper($place), null, '0001-01-01', '9999-12-31');
        }
        $found = Places::search($place, $province, $date);
        if (!$found) {
            throw new \InvalidArgumentException("Luogo di nascita non trovato: $place" . ($province ? " ($province)" : ''));
        }
        if (count($found) > 1) {
            // stesso nome per uno stato cessato e uno attivo (es. GEORGIA Z136/Z254): vince l'attivo
            $active = array_values(array_filter($found, function (Place $p) {
                return $p->isForeign() && $p->isActive();
            }));
            if (count($active) === 1 && count(array_filter($found, function (Place $p) {
                return !$p->isForeign();
            })) === 0) {
                return $active[0];
            }
            $list = implode(', ', array_map(function (Place $p) {
                return $p->code . ' ' . $p->name . ' (' . ($p->province ?? 'EE') . ')';
            }, $found));
            throw new \InvalidArgumentException("Luogo di nascita ambiguo, specificare la provincia: $list");
        }
        return $found[0];
    }

    /** @param \DateTimeInterface|string $date */
    private static function toDate($date): \DateTimeImmutable
    {
        if ($date instanceof \DateTimeInterface) {
            return new \DateTimeImmutable($date->format('Y-m-d'));
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', trim((string) $date));
        if ($d === false || $d->format('Y-m-d') !== trim((string) $date)) {
            throw new \InvalidArgumentException('Data di nascita non valida, formato atteso Y-m-d');
        }
        return $d;
    }

    private static function letters(string $s): string
    {
        return preg_replace('/[^A-Z]/', '', self::transliterate($s));
    }

    private static function consonants(string $s): string
    {
        return preg_replace('/[AEIOU]/', '', $s);
    }

    private static function vowels(string $s): string
    {
        return preg_replace('/[^AEIOU]/', '', $s);
    }
}
