<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Data extracted from a valid codice fiscale.
 *
 * Name and surname CANNOT be reconstructed: only their 3-letter codes are available
 * (see CodiceFiscale::suggestNames() for a statistical guess).
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see CodiceFiscale::decode() Method that returns this object.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class Decoded
{
    /**
     * Normalized (uppercase) code, as provided.
     *
     * @var string
     */
    public $code;

    /**
     * Non-omocodic code (original digits restored, check character recomputed).
     *
     * @var string
     */
    public $baseCode;

    /**
     * Surname code, e.g. RSS.
     *
     * @var string
     */
    public $surnameCode;

    /**
     * Given name code, e.g. MRA.
     *
     * @var string
     */
    public $nameCode;

    /**
     * Gender: M or F.
     *
     * @var string
     */
    public $gender;

    /**
     * Date of birth.
     *
     * @var \DateTimeImmutable
     */
    public $birthDate;

    /**
     * Cadastral (Belfiore) code of the place of birth.
     *
     * @var string
     */
    public $placeCode;

    /**
     * Place of birth; null only if the code was accepted by a custom place validator
     * but is not in the bundled archive.
     *
     * @var Place|null
     */
    public $place;

    /**
     * Omocodia level: 0 = no omocodia, 1..7 = number of digits replaced by letters.
     *
     * @var int
     */
    public $omocodiaLevel;

    /**
     * Tells whether the person was born abroad (cadastral code starting with Z).
     *
     * @return bool true if born in a foreign country
     */
    public function isForeignBorn(): bool
    {
        return $this->placeCode[0] === 'Z';
    }

    /**
     * Returns the age in completed years.
     *
     * @param \DateTimeInterface|null $at reference date (default: today)
     *
     * @return int age in years at the reference date
     */
    public function age(?\DateTimeInterface $at = null): int
    {
        return $this->birthDate->diff($at ?? new \DateTimeImmutable('today'))->y;
    }

    /**
     * Exports the decoded data as an array (dates as Y-m-d strings), e.g. for JSON encoding.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'baseCode' => $this->baseCode,
            'surnameCode' => $this->surnameCode,
            'nameCode' => $this->nameCode,
            'gender' => $this->gender,
            'birthDate' => $this->birthDate->format('Y-m-d'),
            'placeCode' => $this->placeCode,
            'place' => $this->place ? $this->place->toArray() : null,
            'foreignBorn' => $this->isForeignBorn(),
            'omocodiaLevel' => $this->omocodiaLevel,
        ];
    }
}
