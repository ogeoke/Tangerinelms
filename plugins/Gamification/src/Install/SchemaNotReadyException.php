<?php

namespace Plugin\Gamification\Install;

/**
 * The installed database schema has not been verified for this version of
 * the plugin (failed / partial install, a foreign schema, or new plugin code
 * whose schema update has not been run). Nothing may read or write
 * Gamification data until an administrator installs / updates the plugin.
 */
final class SchemaNotReadyException extends \RuntimeException
{
    public const MESSAGE = 'Gamification is not available: its database schema is not installed or is not up to date for this version. An administrator must install or update the plugin from the Plugin Manager.';

    public function __construct(string $detail = '')
    {
        parent::__construct(self::MESSAGE . ($detail !== '' ? ' (' . $detail . ')' : ''));
    }
}
