<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Luogo di nascita: comune italiano (province valorizzata) o stato estero (province null).
 * Una stessa sigla catastale può avere più periodi di validità (rinomine, cambi di provincia).
 */
final class Place
{
    /** @var string Codice catastale (Belfiore), es. H501 o Z112 */
    public $code;
    /** @var string Denominazione ufficiale in maiuscolo */
    public $name;
    /** @var string|null Sigla provincia, null per gli stati esteri */
    public $province;
    /** @var string Inizio validità Y-m-d */
    public $validFrom;
    /** @var string Fine validità Y-m-d (9999-12-31 se ancora attivo) */
    public $validTo;
    /** @var string[] Denominazioni alternative (es. bilingue, nome ISTAT) */
    public $aliases;
    /** @var string|null Codice ISO 3166-1 alpha-3, solo stati esteri */
    public $iso3;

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

    public function isForeign(): bool
    {
        return $this->code[0] === 'Z';
    }

    public function isActive(): bool
    {
        return $this->validTo === '9999-12-31';
    }

    public function isValidAt(\DateTimeInterface $date): bool
    {
        $d = $date->format('Y-m-d');
        return $d >= $this->validFrom && $d <= $this->validTo;
    }

    public function toArray(): array
    {
        return get_object_vars($this) + ['foreign' => $this->isForeign()];
    }
}
