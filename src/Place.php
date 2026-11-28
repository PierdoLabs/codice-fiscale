<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Place of birth: Italian municipality (province set) or foreign country (province null).
 *
 * The same cadastral code can have several validity periods (renamings, province changes):
 * each Place instance describes one of them.
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see Places Archive that creates the places.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class Place
{
    /**
     * Cadastral (Belfiore) code, e.g. H501 or Z112.
     *
     * @var string
     */
    public $code;

    /**
     * Official name, uppercase.
     *
     * @var string
     */
    public $name;

    /**
     * Province abbreviation, null for foreign countries.
     *
     * @var string|null
     */
    public $province;

    /**
     * Start of validity, Y-m-d.
     *
     * @var string
     */
    public $validFrom;

    /**
     * End of validity, Y-m-d (9999-12-31 if still active).
     *
     * @var string
     */
    public $validTo;

    /**
     * Alternative names (e.g. bilingual name, ISTAT name).
     *
     * @var string[]
     */
    public $aliases;

    /**
     * ISO 3166-1 alpha-3 code, foreign countries only.
     *
     * @var string|null
     */
    public $iso3;

    /**
     * Creates a place validity period.
     *
     * @param string      $code      cadastral (Belfiore) code, e.g. H501 or Z112
     * @param string      $name      official name, uppercase
     * @param string|null $province  province abbreviation, null for foreign countries
     * @param string      $validFrom start of validity, Y-m-d
     * @param string      $validTo   end of validity, Y-m-d (9999-12-31 if still active)
     * @param string[]    $aliases   alternative names
     * @param string|null $iso3      ISO 3166-1 alpha-3 code, foreign countries only
     */
    public function __construct(string $code, string $name, ?string $province, string $validFrom, string $validTo, array $aliases = [], ?string $iso3 = null)
    {
        $this->code = $code;
        $this->name = $name;
        $this->province = $province;
        $this->validFrom = $validFrom;
        $this->validTo = $validTo;
        $this->aliases = $aliases;
        $this->iso3 = $iso3;
    }

    /**
     * Tells whether the place is a foreign country (cadastral code starting with Z).
     *
     * @return bool true for a foreign country, false for an Italian municipality
     */
    public function isForeign(): bool
    {
        return $this->code[0] === 'Z';
    }

    /**
     * Tells whether this validity period is still open (the place still exists under this name).
     *
     * @return bool true if the period has no end date
     */
    public function isActive(): bool
    {
        return $this->validTo === '9999-12-31';
    }

    /**
     * Tells whether this validity period covers the given date (bounds included).
     *
     * @param \DateTimeInterface $date date to check
     *
     * @return bool true if $date falls within validFrom..validTo
     */
    public function isValidAt(\DateTimeInterface $date): bool
    {
        $d = $date->format('Y-m-d');
        return $d >= $this->validFrom && $d <= $this->validTo;
    }

    /**
     * Exports the place as an array, with an extra "foreign" flag.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this) + ['foreign' => $this->isForeign()];
    }
}
