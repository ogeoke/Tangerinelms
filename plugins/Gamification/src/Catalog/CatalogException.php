<?php

namespace Plugin\Gamification\Catalog;

/**
 * A catalog change (level, badge, achievement, grant) was refused. The
 * message is safe to show to an admin; $fields maps form fields to
 * messages; status() is the HTTP status a controller answers with:
 *
 *   422  invalid input          404  unknown id in this tenant
 *   409  conflicts with data    (e.g. deleting a badge learners have earned)
 */
final class CatalogException extends \RuntimeException
{
    public const INVALID = 422;
    public const NOT_FOUND = 404;
    public const CONFLICT = 409;

    /** @var array<string, string> */
    private array $fields;

    public function __construct(string $message, int $status = self::INVALID, array $fields = [])
    {
        parent::__construct($message, $status);
        $this->fields = $fields;
    }

    public static function invalid(array $fields, string $message = 'Please check the highlighted fields.'): self
    {
        return new self($message, self::INVALID, $fields);
    }

    public static function notFound(string $what): self
    {
        return new self('That ' . $what . ' no longer exists. Reload the page and try again.', self::NOT_FOUND);
    }

    public static function conflict(string $message): self
    {
        return new self($message, self::CONFLICT);
    }

    public function status(): int
    {
        return $this->getCode();
    }

    /** @return array<string, string> */
    public function fields(): array
    {
        return $this->fields;
    }

    public function toArray(): array
    {
        return ['ok' => false, 'error' => $this->getMessage()] + ($this->fields ? ['fields' => $this->fields] : []);
    }
}
