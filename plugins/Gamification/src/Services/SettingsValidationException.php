<?php

namespace Plugin\Gamification\Services;

/** One or more setting values failed validation; errors() maps setting key => message. */
final class SettingsValidationException extends \InvalidArgumentException
{
    /** @var array<string, string> */
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Some settings are not valid.');
        $this->errors = $errors;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
