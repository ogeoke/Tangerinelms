<?php

namespace Plugin\CourseCreator\Scorm\Package;

/**
 * Writes the zip of a SCORM package: for each converted file a folder "sco1", "sco2" ... with its start page and its files, a
 * "shared" folder with the player script and style, and the manifest. Every name that goes into the zip is checked against the
 * same rules the LMS applies when a package is uploaded.
 */
final class PackageBuilder
{
    /** files that are already compressed: stored as they are, which is faster and does not make them bigger */
    private const STORED = ['mp4', 'm4v', 'webm', 'ogv', 'mp3', 'm4a', 'ogg', 'oga', 'aac', 'jpg', 'png', 'gif', 'webp', 'pdf'];

    private $assetsDir;

    public function __construct(?string $assetsDir = null)
    {
        $this->assetsDir = $assetsDir ?? dirname(__DIR__, 3) . '/assets';
    }

    /**
     * @param array  $items   each: title, page (html of the start page), files (path inside the item's folder => local file),
     *                        module (optional: the lessons that follow each other with the same module name are grouped under it)
     * @param string $version "1.2" or "2004"
     *
     * @return array entries (the names in the zip), bytes (size of the zip)
     *
     * @throws \RuntimeException when the zip cannot be written or an entry would not be accepted by the LMS
     */
    public function build(array $items, string $title, string $version, string $zipPath): array
    {
        if (!$items) {
            throw new \RuntimeException('There is nothing to put in the package.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('The package could not be created.');
        }
        $entries = [];
        $manifestItems = [];
        $shared = ['shared/scorm-runtime.js', 'shared/sco.css'];
        try {
            $this->addString($zip, $entries, 'shared/scorm-runtime.js', $this->asset('scorm-runtime.js'));
            $this->addString($zip, $entries, 'shared/sco.css', $this->asset('scorm-sco.css'));
            // the script of the activities of a lesson (fill in the blanks, put in order, match pairs), only when a page of the package asks for it
            foreach ($items as $item) {
                if (strpos((string)$item['page'], 'shared/cc-activities.js') !== false) {
                    $shared[] = 'shared/cc-activities.js';
                    $this->addString($zip, $entries, 'shared/cc-activities.js', $this->asset('cc-activities.js'));
                    break;
                }
            }
            foreach (array_values($items) as $i => $item) {
                $folder = 'sco' . ($i + 1);
                $files = [$folder . '/index.html'];
                $this->addString($zip, $entries, $folder . '/index.html', $item['page']);
                foreach ($item['files'] as $relative => $local) {
                    $name = $folder . '/' . $relative;
                    $this->addFile($zip, $entries, $name, $local);
                    $files[] = $name;
                }
                $manifestItems[] = ['title' => $item['title'], 'href' => $folder . '/index.html', 'files' => $files, 'module' => (string)($item['module'] ?? ''), 'requires' => !empty($item['lock']) && $i > 0 ? 'ITEM-' . $i : ''];
            }
            $this->addString($zip, $entries, 'imsmanifest.xml', Manifest::build($version, $title, $manifestItems, $shared, $zipPath . microtime(true)));
        } catch (\Throwable $e) {
            $zip->close();
            @unlink($zipPath);

            throw $e instanceof \RuntimeException ? $e : new \RuntimeException('The package could not be written.');
        }
        if (!$zip->close()) {
            @unlink($zipPath);

            throw new \RuntimeException('The package could not be written. Is there enough free disk space?');
        }

        return ['entries' => $entries, 'bytes' => (int)filesize($zipPath)];
    }

    private function asset(string $name): string
    {
        $content = @file_get_contents($this->assetsDir . '/' . $name);
        if ($content === false) {
            throw new \RuntimeException('A file of the converter is missing: ' . $name . '.');
        }

        return $content;
    }

    private function check(array &$entries, string $name): void
    {
        $problem = PackageRules::problem($name);
        if ($problem !== null) {
            throw new \RuntimeException('The package would contain a file the LMS does not accept (' . $name . ': ' . $problem . ').');
        }
        if (isset($entries[$name])) {
            throw new \RuntimeException('The package would contain the same file twice (' . $name . ').');
        }
        $entries[$name] = true;
    }

    private function addString(\ZipArchive $zip, array &$entries, string $name, string $content): void
    {
        $this->check($entries, $name);
        if (!$zip->addFromString($name, $content)) {
            throw new \RuntimeException('The package could not be written.');
        }
    }

    private function addFile(\ZipArchive $zip, array &$entries, string $name, string $local): void
    {
        $this->check($entries, $name);
        if (!is_file($local) || !$zip->addFile($local, $name)) {
            throw new \RuntimeException('The package could not be written.');
        }
        $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        $zip->setCompressionName($name, in_array($extension, self::STORED, true) ? \ZipArchive::CM_STORE : \ZipArchive::CM_DEFLATE);
    }
}
