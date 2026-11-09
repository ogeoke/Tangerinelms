<?php

namespace Plugin\CourseCreator\Scorm\Convert;

use Plugin\CourseCreator\Scorm\Exec\CommandRunner;

/**
 * Turns the pages of a PDF into pictures with pdftoppm (poppler), when it is installed on the server. A package made of page
 * pictures works in every browser and in the web view of a phone, and can tell which pages were shown. Without pdftoppm the
 * PDF is embedded as it is.
 */
class PdfPages
{
    public const TIMEOUT = 600;
    public const DPI = 100;

    private $runner;
    private $program;

    public function __construct(CommandRunner $runner, string $program = 'pdftoppm')
    {
        $this->runner = $runner;
        $this->program = $program;
    }

    public function available(): bool
    {
        return $this->runner->exists($this->program, '-v');
    }

    /**
     * @return string[] paths of the page pictures in page order; at most $maxPages
     *
     * @throws \RuntimeException with a message fit to show the author
     */
    public function render(string $pdf, string $outputDir, int $maxPages): array
    {
        $prefix = rtrim($outputDir, '/\\') . DIRECTORY_SEPARATOR . 'page';
        [$code] = $this->runner->run($this->arguments($pdf, $prefix, $maxPages), self::TIMEOUT);
        $pages = glob($prefix . '-*.jpg') ?: [];
        natsort($pages);
        $pages = array_values($pages);
        if ($code !== 0 || !$pages) {
            foreach ($pages as $page) {
                @unlink($page);
            }

            throw new \RuntimeException('The pages of the PDF could not be made into pictures. It may be damaged, protected with a password, or too complex.');
        }

        return $pages;
    }

    /** @return string[] */
    public function arguments(string $pdf, string $prefix, int $maxPages): array
    {
        return [$this->program, '-jpeg', '-jpegopt', 'quality=80', '-r', (string)self::DPI, '-l', (string)max(1, $maxPages), $pdf, $prefix];
    }
}
