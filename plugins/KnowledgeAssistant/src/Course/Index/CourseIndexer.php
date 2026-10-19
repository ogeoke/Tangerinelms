<?php

namespace Plugin\KnowledgeAssistant\Course\Index;

use Plugin\KnowledgeAssistant\Course\Content\CourseContentReader;
use Plugin\KnowledgeAssistant\Course\Text\CourseText;

/**
 * Keeps the pieces of a course up to date without any event or admin step: when a learner asks, the course's sources are
 * compared with the stored signature and the course is read again only if something changed.
 */
final class CourseIndexer
{
    private $reader;
    private $repository;

    public function __construct(?CourseContentReader $reader = null, ?CourseIndexRepository $repository = null)
    {
        $this->reader = $reader ?: new CourseContentReader();
        $this->repository = $repository ?: new CourseIndexRepository();
    }

    /**
     * @return array chunks, summary (per source: id, title, type, readable, note)
     */
    public function ensure(int $courseId, ?int $tenantId): array
    {
        $sources = $this->reader->sources($courseId);
        $signature = self::signature($sources);
        $state = $this->repository->state($courseId);
        if ($state !== null && $state['signature'] === $signature) {
            return ['chunks' => $this->repository->chunks($courseId), 'summary' => $state['summary']];
        }
        [$chunks, $summary] = self::build($sources, $this->reader);
        $this->repository->replace($courseId, $tenantId, $signature, $summary, $chunks);

        return ['chunks' => $this->repository->chunks($courseId), 'summary' => $summary];
    }

    public static function signature(array $sources): string
    {
        return sha1(json_encode(array_map(static function (array $s): array {
            return [$s['id'], $s['title'], $s['type'], $s['fingerprint']];
        }, $sources)));
    }

    /**
     * @return array [chunks, summary]; a source with no text still gets a title piece so the outline of the course is known
     */
    public static function build(array $sources, CourseContentReader $reader): array
    {
        $chunks = [];
        $summary = [];
        foreach ($sources as $source) {
            try {
                $content = $reader->extract($source);
            } catch (\Throwable $e) {
                $content = ['text' => '', 'readable' => false, 'note' => 'The content could not be read.'];
            }
            $title = $source['title'] !== '' ? $source['title'] : 'Untitled';
            $pieces = CourseText::chunk((string)$content['text']);
            if (!$pieces) {
                $pieces = [$title];
            }
            foreach ($pieces as $i => $piece) {
                $chunks[] = ['source_id' => $source['id'], 'source_title' => $title, 'source_type' => $content['readable'] ? $source['type'] : 'outline', 'title' => $title, 'content' => $piece, 'sort_order' => $i];
            }
            $summary[] = ['id' => $source['id'], 'title' => $title, 'type' => $source['type'], 'readable' => (bool)$content['readable'], 'note' => (string)$content['note']];
        }

        return [$chunks, $summary];
    }
}
