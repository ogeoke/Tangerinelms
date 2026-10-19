<?php

namespace Plugin\CourseCreator\Scorm\Service;

use Plugin\CourseCreator\Scorm\Convert\DocxConverter;
use Plugin\CourseCreator\Scorm\Convert\MediaTranscoder;
use Plugin\CourseCreator\Scorm\Convert\PdfPages;
use Plugin\CourseCreator\Scorm\Convert\PptxConverter;
use Plugin\CourseCreator\Scorm\Convert\TextConverter;
use Plugin\CourseCreator\Scorm\Exec\CommandRunner;
use Plugin\CourseCreator\Scorm\Input\FileKind;
use Plugin\CourseCreator\Scorm\Input\Names;
use Plugin\CourseCreator\Scorm\Package\PackageBuilder;
use Plugin\CourseCreator\Scorm\Package\ScoPage;

/**
 * Turns the files an author uploaded into one SCORM package: each file becomes one lesson (SCO) that reports completion to the
 * LMS. Video and audio are completed by watching them, slides and PDF pages by going through every page, documents by
 * scrolling to the end, a PDF that has to be embedded by the learner saying so after a short time, a picture after a moment.
 *
 * Nothing here talks to the LMS database. The caller gives the staged files, a work folder and the path of the zip to write.
 */
final class ConverterService
{
    public const MAX_FILES = 20;

    private const LABELS = [
        FileKind::VIDEO => 'Video', FileKind::AUDIO => 'Audio', FileKind::PDF => 'PDF', FileKind::DOCX => 'Word document',
        FileKind::PPTX => 'PowerPoint presentation', FileKind::IMAGE => 'Picture', FileKind::TEXT => 'Text',
    ];

    private $transcoder;
    private $pdfPages;
    private $builder;

    public function __construct(?MediaTranscoder $transcoder = null, ?PdfPages $pdfPages = null, ?PackageBuilder $builder = null, ?CommandRunner $runner = null, string $ffmpeg = 'ffmpeg', string $pdftoppm = 'pdftoppm')
    {
        $runner = $runner ?: new CommandRunner();
        $this->transcoder = $transcoder ?: new MediaTranscoder($runner, $ffmpeg);
        $this->pdfPages = $pdfPages ?: new PdfPages($runner, $pdftoppm);
        $this->builder = $builder ?: new PackageBuilder();
    }

    /** What the server can do beyond the basics, for the screen to show. */
    public function capabilities(): array
    {
        return ['transcode' => $this->transcoder->available(), 'pdfPages' => $this->pdfPages->available()];
    }

    /**
     * @param array  $files   each: original (the name the author's file had), path (where it is now)
     * @param array  $titles  optional titles for the lessons, in the order of the files
     * @param array  $options version, mediaPercent, pdfMode (auto, pages, embed), pdfConfirmSeconds, maxPdfPages
     * @param string $workDir an existing, empty folder for the files made on the way; the caller removes it afterwards
     *
     * @return array items (title, type, detail for each lesson), notes, bytes, entries (number of files in the zip), version
     *
     * @throws \InvalidArgumentException when a file is not accepted (the message names the file)
     * @throws \RuntimeException         when a file could not be converted or the package could not be written
     */
    public function convert(array $files, array $titles, string $packageTitle, array $options, string $workDir, string $zipPath): array
    {
        if (!$files) {
            throw new \InvalidArgumentException('Choose at least one file.');
        }
        if (count($files) > self::MAX_FILES) {
            throw new \InvalidArgumentException('Choose at most ' . self::MAX_FILES . ' files at a time.');
        }
        $notes = [];
        $items = [];
        $summary = [];
        $names = [];
        foreach (array_values($files) as $i => $file) {
            $info = FileKind::detect($file['original'], $file['path']);
            $stage = $workDir . DIRECTORY_SEPARATOR . 'item' . ($i + 1);
            if (!is_dir($stage) && !mkdir($stage, 0700, true)) {
                throw new \RuntimeException('A work folder could not be made.');
            }
            $title = Names::clean((string)($titles[$i] ?? ''), '') ?: Names::title($file['original']);
            $fileName = Names::unique(Names::file($file['original'], $info['extension'], $i), $names);
            $names[] = $fileName;
            $itemNotes = [];
            $item = $this->item($info, $file, $fileName, $stage, $options, $itemNotes);
            $item['title'] = $title;
            $items[] = ['title' => $title, 'page' => ScoPage::render($item, $this->pageOptions($item, $options)), 'files' => $item['files']];
            $summary[] = ['title' => $title, 'type' => self::LABELS[$info['kind']], 'detail' => implode(' ', $itemNotes)];
            foreach ($itemNotes as $note) {
                $notes[] = $title . ': ' . $note;
            }
        }
        $version = ($options['version'] ?? '1.2') === '2004' ? '2004' : '1.2';
        $title = Names::clean($packageTitle, '') ?: ($summary[0]['title'] ?? 'Course content');
        $built = $this->builder->build($items, $title, $version, $zipPath);

        return ['items' => $summary, 'notes' => $notes, 'bytes' => $built['bytes'], 'entries' => count($built['entries']), 'version' => $version, 'title' => $title];
    }

    /** @return array the item as ScoPage wants it, plus files (path inside the lesson folder => local file) */
    private function item(array $info, array $file, string $fileName, string $stage, array $options, array &$notes): array
    {
        $stem = (string)pathinfo($fileName, PATHINFO_FILENAME);
        switch ($info['kind']) {
            case FileKind::VIDEO:
            case FileKind::AUDIO:
                $path = $file['path'];
                if ($info['convert']) {
                    $path = $this->transcoder->convert($path, $stage, $info['kind'], $stem);
                    $fileName = basename($path);
                    $notes[] = 'Converted to ' . strtoupper(pathinfo($fileName, PATHINFO_EXTENSION)) . ' so that browsers can play it.';
                }

                return ['mode' => ScoPage::MODE_MEDIA, 'video' => $info['kind'] === FileKind::VIDEO, 'media' => $fileName, 'files' => ['media/' . $fileName => $path], 'threshold' => (int)($options['mediaPercent'] ?? 90)];
            case FileKind::PDF:
                return $this->pdf($file, $fileName, $stage, $options, $notes);
            case FileKind::DOCX:
                $made = (new DocxConverter())->convert($file['path'], $this->mediaDir($stage));

                return ['mode' => ScoPage::MODE_SCROLL, 'html' => $made['html'], 'files' => $this->mediaFiles($stage, $made['images']), 'threshold' => 100] + $this->keepNotes($made['notes'], $notes);
            case FileKind::PPTX:
                $made = (new PptxConverter())->convert($file['path'], $this->mediaDir($stage));
                $this->keepNotes($made['notes'], $notes);

                return ['mode' => ScoPage::MODE_PAGES, 'pages' => $made['slides'], 'files' => $this->mediaFiles($stage, $made['images']), 'threshold' => 100];
            case FileKind::IMAGE:
                return ['mode' => ScoPage::MODE_GLANCE, 'media' => $fileName, 'files' => ['media/' . $fileName => $file['path']], 'threshold' => 100, 'minSeconds' => 2];
            case FileKind::TEXT:
                $made = (new TextConverter())->convert($file['path']);

                return ['mode' => ScoPage::MODE_SCROLL, 'html' => $made['html'], 'files' => [], 'threshold' => 100];
        }

        throw new \RuntimeException('That file type is not supported.');
    }

    private function pdf(array $file, string $fileName, string $stage, array $options, array &$notes): array
    {
        $mode = $options['pdfMode'] ?? 'auto';
        $wantPages = $mode === 'pages' || $mode === 'auto';
        if ($wantPages && !$this->pdfPages->available()) {
            if ($mode === 'pages') {
                $notes[] = 'The program that makes page pictures (pdftoppm) is not installed on the server, so the PDF is embedded instead.';
            }
            $wantPages = false;
        }
        if (!$wantPages) {
            $notes[] = 'Embedded as a PDF: the learner confirms when they have read it. Some phones and apps cannot show an embedded PDF; the lesson then offers to open it in a new window.';

            return ['mode' => ScoPage::MODE_CONFIRM, 'media' => $fileName, 'files' => ['media/' . $fileName => $file['path']], 'threshold' => 100, 'minSeconds' => (int)($options['pdfConfirmSeconds'] ?? 20)];
        }
        $max = max(1, (int)($options['maxPdfPages'] ?? 200));
        $dir = $stage . DIRECTORY_SEPARATOR . 'pages';
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new \RuntimeException('A work folder could not be made.');
        }
        $images = $this->pdfPages->render($file['path'], $dir, $max);
        $files = [];
        $pages = [];
        foreach ($images as $n => $image) {
            $relative = 'pages/' . sprintf('page-%03d.jpg', $n + 1);
            $files[$relative] = $image;
            $pages[] = ['image' => $relative];
        }
        $notes[] = count($images) . ' page' . (count($images) === 1 ? '' : 's') . ' shown as pictures; the learner completes the lesson by going through every page.';
        if (count($images) >= $max) {
            $notes[] = 'Only the first ' . $max . ' pages were used.';
        }

        return ['mode' => ScoPage::MODE_PAGES, 'pages' => $pages, 'files' => $files, 'threshold' => 100];
    }

    private function mediaDir(string $stage): string
    {
        $dir = $stage . DIRECTORY_SEPARATOR . 'media';
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            throw new \RuntimeException('A work folder could not be made.');
        }

        return $dir;
    }

    /** @return array path inside the lesson folder => local file, for the pictures a converter wrote */
    private function mediaFiles(string $stage, array $images): array
    {
        $files = [];
        foreach ($images as $name) {
            $files['media/' . $name] = $stage . DIRECTORY_SEPARATOR . 'media' . DIRECTORY_SEPARATOR . $name;
        }

        return $files;
    }

    /** adds the converter's notes to the list and gives back an empty array so it can be added to an item */
    private function keepNotes(array $converterNotes, array &$notes): array
    {
        foreach ($converterNotes as $note) {
            $notes[] = $note;
        }

        return [];
    }

    private function pageOptions(array $item, array $options): array
    {
        return ['version' => $options['version'] ?? '1.2', 'threshold' => $item['threshold'] ?? 100, 'minSeconds' => $item['minSeconds'] ?? 0];
    }
}
