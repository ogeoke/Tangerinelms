<?php

namespace Tangerine365\lib\CvImport;

/**
 * Error with a message that is safe to show to the user.
 */
final class CvImportException extends \RuntimeException
{
    /** @var string */
    private $reason;

    public function __construct(string $message, string $reason = 'error')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
