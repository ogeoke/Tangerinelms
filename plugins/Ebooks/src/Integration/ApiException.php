<?php

namespace Plugin\Ebooks\Integration;

/** A refusal of the mobile API with the HTTP status to send (the message is an English sentence, translated by the caller). */
final class ApiException extends \RuntimeException
{
    private $status;

    public function __construct(string $message, int $status)
    {
        parent::__construct($message);
        $this->status = $status;
    }

    public function status(): int
    {
        return $this->status;
    }
}
