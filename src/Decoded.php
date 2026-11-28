<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Dati estratti da un codice fiscale valido.
 * Nome e cognome NON sono ricostruibili: si ottengono solo i rispettivi codici di 3 lettere.
 */
final class Decoded
{
    /** @var string Codice normalizzato (maiuscolo) così come fornito */
    public $code;
    /** @var string Codice non omocodico (cifre originali, carattere di controllo ricalcolato) */
    public $baseCode;
    /** @var string Es. RSS */
    public $surnameCode;
    /** @var string Es. MRA */
    public $nameCode;
    /** @var string M o F */
    public $gender;
    /** @var \DateTimeImmutable */
    public $birthDate;
    /** @var string Codice catastale del luogo di nascita */
    public $placeCode;
    /** @var Place|null null solo se il codice è stato accettato da un validatore personalizzato ma non è nell'archivio */
    public $place;
    /** @var int 0 = nessuna omocodia, 1..7 = numero di cifre sostituite */
    public $omocodiaLevel;

    public function isForeignBorn(): bool
    {
        return $this->placeCode[0] === 'Z';
    }

    public function age(?\DateTimeInterface $at = null): int
    {
        return $this->birthDate->diff($at ?? new \DateTimeImmutable('today'))->y;
    }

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
