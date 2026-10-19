<?php

namespace Plugin\CourseCreator\Scorm\Package;

/**
 * What the LMS accepts inside a package. The LMS refuses a whole package that carries a file it could run on the server, or an
 * unsafe path (see Validator::scormZipRejection in lib/lib.utils.php). The converter applies the same rules to its own output
 * before it hands the package over, so a package it makes is never refused for that reason, and a bug here cannot put such a
 * file into a package.
 */
final class PackageRules
{
    /** the same list as the LMS (lib/lib.utils.php, isDangerousPackagedFile); a test compares the two */
    public const BLOCKED_EXTENSIONS = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc',
        'asp', 'aspx', 'asa', 'asax', 'ashx', 'asmx', 'cer', 'axd', 'jsp', 'jspx', 'cgi', 'pl', 'py', 'rb',
        'sh', 'bash', 'bat', 'cmd', 'exe', 'dll', 'com', 'msi', 'scr', 'ps1', 'vbs', 'wsf', 'hta', 'jar',
    ];

    public const BLOCKED_NAMES = ['.htaccess', '.htpasswd', '.user.ini', 'web.config', 'php.ini'];

    /** only these may be in a package: pages, scripts and styles of the player, pictures, media, the PDF, the manifest */
    public const ALLOWED_EXTENSIONS = ['html', 'js', 'css', 'xml', 'png', 'jpg', 'gif', 'webp', 'mp4', 'm4v', 'webm', 'ogv', 'mp3', 'm4a', 'ogg', 'oga', 'wav', 'aac', 'pdf'];

    /** @return string|null why the entry may not be in the package, or null when it is fine */
    public static function problem(string $name): ?string
    {
        if ($name === '' || strpos($name, "\0") !== false || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name) || strpos($name, '\\') !== false
            || in_array('..', explode('/', $name), true)) {
            return 'unsafe path';
        }
        if (!preg_match('/^[a-z0-9][a-z0-9._\/-]*$/', $name)) {
            return 'unexpected characters in the name';
        }
        $base = basename($name);
        if (in_array($base, self::BLOCKED_NAMES, true)) {
            return 'configuration file';
        }
        $parts = explode('.', $base);
        array_shift($parts);
        foreach ($parts as $part) {
            if (in_array($part, self::BLOCKED_EXTENSIONS, true)) {
                return 'file the server could run';
            }
        }
        if (count($parts) !== 1 || !in_array($parts[0], self::ALLOWED_EXTENSIONS, true)) {
            return 'file type not allowed in a package';
        }

        return null;
    }
}
