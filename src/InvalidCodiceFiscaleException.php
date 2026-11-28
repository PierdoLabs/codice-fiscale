<?php

namespace PierdoLabs\CodiceFiscale;

/**
 * Thrown by CodiceFiscale::decode() (and the methods built on it) when the code is invalid.
 *
 * The exception message joins all the error messages with "; ", while getErrors()
 * returns them keyed by the CodiceFiscale::ERR_* constants.
 *
 * @package PierdoLabs\CodiceFiscale
 * @author  Pierdomenico Guarnieri <dev.pierdoguarnieri@gmail.com>
 *
 * @see CodiceFiscale::decode() Method that throws this exception.
 *
 * @copyright 2026 Pierdomenico Guarnieri
 * @license   https://opensource.org/licenses/MIT MIT License
 * @link      https://github.com/PierdoLabs/codice-fiscale
 */
final class InvalidCodiceFiscaleException extends \InvalidArgumentException
{
    /**
     * Validation errors that caused the exception.
     *
     * @var array<string,string> error code (CodiceFiscale::ERR_*) => message
     */
    private $errors;

    /**
     * Creates the exception from the validation errors.
     *
     * @param array<string,string> $errors error code (CodiceFiscale::ERR_*) => message
     */
    public function __construct(array $errors)
    {
        $this->errors = $errors;
        parent::__construct(implode('; ', $errors));
    }

    /**
     * Returns the validation errors that caused the exception.
     *
     * @return array<string,string> error code (CodiceFiscale::ERR_*) => message
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
