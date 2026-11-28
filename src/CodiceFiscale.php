<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Generation, validation and decoding of the codice fiscale of natural persons
 * (DM 23/12/1976). Full specification in docs/ALGORITHM.md.
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see Decoded Data returned by decode().
 * @see Places Archive used to resolve the place of birth.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class CodiceFiscale
{
    /**
     * Month letters, January to December.
     *
     * @var string
     */
    public const MONTHS = 'ABCDEHLMPRST';

    /**
     * Letters that replace the digits 0-9 in omocodic codes.
     *
     * @var string
     */
    public const OMOCODIA_LETTERS = 'LMNPQRSTUV';

    /**
     * Indexes (0-based) of the replaceable digits, in replacement order (from the right).
     *
     * @var int[]
     */
    public const OMOCODIA_POSITIONS = [14, 13, 12, 10, 9, 7, 6];

    /**
     * Values of the characters in odd positions (1st, 3rd, ...) for A..Z; digits 0-9 count as A..J.
     *
     * @var int[]
     */
    public const ODD_VALUES = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];

    /**
     * Error: empty code.
     *
     * @var string
     */
    public const ERR_EMPTY = 'EMPTY';

    /**
     * Error: the code is not 16 characters long.
     *
     * @var string
     */
    public const ERR_LENGTH = 'LENGTH';

    /**
     * Error: invalid characters for their position.
     *
     * @var string
     */
    public const ERR_FORMAT = 'FORMAT';

    /**
     * Error: invalid omocodia replacement (letters not replaced from the right).
     *
     * @var string
     */
    public const ERR_OMOCODIA = 'OMOCODIA';

    /**
     * Error: wrong check character.
     *
     * @var string
     */
    public const ERR_CHECK_CHAR = 'CHECK_CHAR';

    /**
     * Error: invalid surname code.
     *
     * @var string
     */
    public const ERR_SURNAME = 'SURNAME';

    /**
     * Error: invalid given name code.
     *
     * @var string
     */
    public const ERR_NAME = 'NAME';

    /**
     * Error: invalid or future date of birth.
     *
     * @var string
     */
    public const ERR_DATE = 'DATE';

    /**
     * Error: unknown place of birth code.
     *
     * @var string
     */
    public const ERR_PLACE = 'PLACE';

    /**
     * Default error messages; they can be overridden to translate them (see setMessages()).
     *
     * @var array<string,string> error code (ERR_*) => message
     */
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

    /**
     * Overall format of a 16-character code (omocodic letters allowed in the digit positions).
     *
     * @var string
     */
    private const PATTERN = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/';
    /**
     * Valid triplet: consonants, then vowels, then padding X.
     *
     * @var string
     */
    private const TRIPLET = '/^[B-DF-HJ-NP-TV-Z]*[AEIOU]*X*$/';

    /**
     * Accented and special letters => uppercase ASCII equivalent.
     *
     * @var array<string,string>
     */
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

    /**
     * Custom place validator set with setPlaceValidator(): receives the cadastral code
     * and the date of birth, returns whether the code is valid.
     *
     * @var (callable(string, \DateTimeImmutable): bool)|null
     */
    private static $placeValidator;

    /**
     * Current error messages.
     *
     * @var array<string,string> error code (ERR_*) => message
     */
    private static $messages = self::MESSAGES;

    // ------------------------------------------------------------------ generation

    /**
     * Generates the codice fiscale.
     *
     * @param string                    $surname   surname (accents and non-letters are handled)
     * @param string                    $name      given name(s)
     * @param \DateTimeInterface|string $birthDate date, or Y-m-d string
     * @param string                    $gender    M or F
     * @param string                    $place     cadastral code (H501, Z112) or name of the municipality/foreign country
     * @param string|null               $province  province abbreviation to disambiguate homonymous municipalities ('EE' = foreign countries only)
     *
     * @return string the 16-character code
     *
     * @throws \InvalidArgumentException invalid data, unknown or ambiguous place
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

    /**
     * Returns the 3-letter surname code.
     *
     * @param string $surname surname
     *
     * @return string consonants, then vowels, then padding X
     */
    public static function surnameCode(string $surname): string
    {
        $s = self::letters($surname);
        return substr(self::consonants($s) . self::vowels($s) . 'XXX', 0, 3);
    }

    /**
     * Returns the 3-letter given name code (1st, 3rd and 4th consonant if there are at least 4 consonants).
     *
     * @param string $name given name(s)
     *
     * @return string the 3-letter code
     */
    public static function nameCode(string $name): string
    {
        $s = self::letters($name);
        $c = self::consonants($s);
        if (strlen($c) >= 4) {
            return $c[0] . $c[2] . $c[3];
        }
        return substr($c . self::vowels($s) . 'XXX', 0, 3);
    }

    /**
     * Computes the check character on the first 15 characters (omocodic ones too).
     *
     * @param string $code15 code of at least 15 characters, uppercase; characters after the 15th are ignored
     *
     * @return string the check character, A..Z
     */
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
     * Returns the 7 omocodic variants (level 1..7) of a valid code.
     *
     * @param string $code valid code, omocodic or not
     *
     * @return string[] the variants, from level 1 to level 7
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

    // ------------------------------------------------------------------ validation

    /**
     * Validates the code and returns the errors; an empty array means the code is valid.
     *
     * @param string                  $code  code to validate (case and surrounding spaces are ignored)
     * @param \DateTimeInterface|null $today reference date to infer the century (default: today)
     *
     * @return array<string,string> error code (ERR_*) => message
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

    /**
     * Tells whether the code is valid.
     *
     * @param string                  $code  code to validate (case and surrounding spaces are ignored)
     * @param \DateTimeInterface|null $today reference date to infer the century (default: today)
     *
     * @return bool true if the code is valid
     */
    public static function isValid(string $code, ?\DateTimeInterface $today = null): bool
    {
        return !self::analyze($code, $today)[0];
    }

    // ------------------------------------------------------------------ decoding

    /**
     * Decodes a valid codice fiscale.
     *
     * @param string                  $code  code to decode (case and surrounding spaces are ignored)
     * @param \DateTimeInterface|null $today reference date to infer the century (default: today)
     *
     * @return Decoded the extracted data
     *
     * @throws InvalidCodiceFiscaleException if the code is not valid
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
     * Checks whether surname and given name are compatible with the code
     * (the codice fiscale does not allow them to be reconstructed).
     *
     * @param string $code    codice fiscale
     * @param string $surname surname
     * @param string $name    given name(s)
     *
     * @return bool true if the first 6 characters match the surname and name codes
     */
    public static function matchesName(string $code, string $surname, string $name): bool
    {
        $c = self::normalize($code);
        return strlen($c) === 16
            && substr($c, 0, 3) === self::surnameCode($surname)
            && substr($c, 3, 3) === self::nameCode($name);
    }

    /**
     * Returns the surnames and given names compatible with the code, most likely first, according
     * to the dictionary of the pierdolabs/codice-fiscale-names package (to be installed separately)
     * (Wikidata + official statistics). It is a statistical estimate: the code does not contain
     * name and surname. Given names are filtered by the gender in the code and weighted on the
     * country of birth and, for people born in Italy, on the province of birth (the code of a
     * person born abroad only indicates the country).
     *
     * @param string                  $code  valid codice fiscale
     * @param int                     $limit maximum number of surnames and of given names
     * @param \DateTimeInterface|null $today reference date to infer the century (default: today)
     *
     * @return array{surnames: array<int, array{name: string, score: float}>, names: array<int, array{name: string, score: float}>}
     *
     * @throws InvalidCodiceFiscaleException if the code is not valid
     * @throws \RuntimeException             if the names data package is not installed
     *
     * @see Names Dictionary used to score the names.
     */
    public static function suggestNames(string $code, int $limit = 10, ?\DateTimeInterface $today = null): array
    {
        $d = self::decode($code, $today);
        // country of birth: Italy, or the foreign country (ISO3 code from the places archive); if unknown, world data
        $country = $d->isForeignBorn() ? ($d->place->iso3 ?? null) : 'ITA';
        // province: the municipality's current one, as in the dictionary (e.g. someone born in Bolzano in 1925, then TN, counts for BZ)
        $current = $country === 'ITA' ? Places::byCode($d->placeCode) : null;
        $province = $current !== null ? $current->province : null;
        return [
            'surnames' => Names::surnames($d->surnameCode, $country, $limit, $province),
            'names' => Names::givenNames($d->nameCode, $d->gender, $country, (int) $d->birthDate->format('Y'), $limit, $province),
        ];
    }

    // ------------------------------------------------------------------ configuration

    /**
     * Sets a custom cadastral code validator (e.g. a lookup on your own database).
     *
     * When set, it replaces the check against the bundled archive.
     *
     * @param (callable(string, \DateTimeImmutable): bool)|null $validator receives the cadastral code and the date of birth,
     *                                                            returns whether the code is valid; null to remove it
     *
     * @return void
     */
    public static function setPlaceValidator(?callable $validator): void
    {
        self::$placeValidator = $validator;
    }

    /**
     * Replaces the error messages (e.g. translations); missing keys keep the default message.
     *
     * @param array<string,string> $messages error code (ERR_*) => message
     *
     * @return void
     */
    public static function setMessages(array $messages): void
    {
        self::$messages = $messages + self::MESSAGES;
    }

    // ------------------------------------------------------------------ utilities

    /**
     * Normalizes a code: uppercase, without surrounding spaces.
     *
     * @param string $code code to normalize
     *
     * @return string normalized code
     */
    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * Returns the non-omocodic code: omocodic letters turned back into digits and check character recomputed.
     *
     * @param string $code code, omocodic or not
     *
     * @return string normalized non-omocodic code
     */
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
        // the check character must be recomputed, otherwise the base code would not be valid
        if ($changed && strlen($c) === 16 && preg_match('/^[A-Z0-9]{15}/', $c)) {
            $c[15] = self::checkChar($c);
        }
        return $c;
    }

    /**
     * Converts to uppercase, with accented letters turned into ASCII (À -> A, ß -> SS).
     *
     * @param string $text UTF-8 text
     *
     * @return string transliterated uppercase text
     */
    public static function transliterate(string $text): string
    {
        return strtoupper(strtr($text, self::TRANSLITERATION));
    }

    /**
     * Validates and decodes the code in a single pass.
     *
     * @param string                  $code  code to analyze
     * @param \DateTimeInterface|null $today reference date to infer the century (default: today)
     *
     * @return array{0: string[], 1: Decoded|null} error codes (ERR_*), and the decoded data if there are no errors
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
     * Extracts the date of birth from the code (already without omocodia).
     *
     * The 2-digit year is assigned to the most recent non-future century; if the place
     * did not exist in that century, the previous one is tried.
     *
     * @param string             $base      non-omocodic code
     * @param string             $placeCode cadastral code of the place of birth
     * @param \DateTimeInterface $today     reference date
     *
     * @return \DateTimeImmutable|null null if the date is invalid or in the future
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

    /**
     * Resolves the place of birth from a cadastral code or a name.
     *
     * @param string             $place    cadastral code or name of the municipality/foreign country
     * @param string|null        $province province abbreviation, 'EE' = foreign countries only
     * @param \DateTimeImmutable $date     date of birth
     *
     * @return Place the resolved place
     *
     * @throws \InvalidArgumentException if the place is unknown or ambiguous
     */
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
            // same name for a former and an active country (e.g. GEORGIA Z136/Z254): the active one wins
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

    /**
     * Converts a date or a Y-m-d string to a DateTimeImmutable at midnight.
     *
     * @param \DateTimeInterface|string $date date, or Y-m-d string
     *
     * @return \DateTimeImmutable the date, without time
     *
     * @throws \InvalidArgumentException if the string is not a valid Y-m-d date
     */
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

    /**
     * Keeps only the letters, transliterated to uppercase ASCII.
     *
     * @param string $s text
     *
     * @return string letters A..Z
     */
    private static function letters(string $s): string
    {
        return preg_replace('/[^A-Z]/', '', self::transliterate($s));
    }

    /**
     * Keeps only the consonants.
     *
     * @param string $s uppercase letters
     *
     * @return string consonants, in order
     */
    private static function consonants(string $s): string
    {
        return preg_replace('/[AEIOU]/', '', $s);
    }

    /**
     * Keeps only the vowels.
     *
     * @param string $s uppercase letters
     *
     * @return string vowels, in order
     */
    private static function vowels(string $s): string
    {
        return preg_replace('/[^AEIOU]/', '', $s);
    }
}
