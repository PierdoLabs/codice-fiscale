<?php

namespace PierdoLabs\CodiceFiscale;

final class InvalidCodiceFiscaleException extends \InvalidArgumentException
{
    /** @var array<string,string> */
    private $errors;

    /** @param array<string,string> $errors codice errore => messaggio */
    public function __construct(array $errors)
    {
        $this->errors = $errors;
        parent::__construct(implode('; ', $errors));
    }

    /** @return array<string,string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
