<?php

namespace Plugin\CourseCreator\Maintenance;

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanable;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Support\Settings;

/**
 * The scheduled cleanup of the Course Creator (see the Knowledge AI Assistant's Maintenance\Cleanup): a draft is the author's working copy, with the text they gave the AI and
 * the pictures made for it, not an archive.
 *  - a draft that was thrown away is deleted at once;
 *  - a draft that was never used is deleted after a week without a change (coursecreator_unused_draft_days, 7 by default; 0 = keep);
 *  - a draft of test questions, FAQ answers or a description that has been used is deleted after a week: the test or FAQ it made does not need it;
 *  - the lessons of a SCORM item of a course are kept only while that item is in the course (the Edit lessons button brings them back); when the item is deleted they go too;
 *  - anything else that has not been touched for coursecreator_draft_days (180 by default; 0 = keep for ever) goes as well.
 * A draft that is being turned into a course is never touched. The course itself and the pictures published with it are not affected.
 */
class Cleanup extends SqlRepository implements Cleanable
{
    /** @var ImageStore */
    private $images;

    public function __construct(?ImageStore $images = null)
    {
        $this->images = $images ?: new ImageStore();
    }

    /** @return array what was deleted: drafts, picture folders */
    public function run(): array
    {
        $drafts = 0;
        $busy = $this->q(DraftRepository::STATUS_CREATING);

        // thrown away: gone at once
        $drafts += $this->purge($this->rows('SELECT id FROM coursecreator_drafts WHERE status = ' . $this->q(DraftRepository::STATUS_DISCARDED)));

        // never used: a week without a change
        $unused = Settings::int('unused_draft_days', 7, 0, 3650);
        if ($unused > 0) {
            $drafts += $this->purge($this->rows('SELECT id FROM coursecreator_drafts WHERE status = ' . $this->q(DraftRepository::STATUS_DRAFT) . ' AND COALESCE(updated_at, created_at) < ' . $this->q(date('Y-m-d H:i:s', time() - $unused * 86400))));
        }

        // used: test, FAQ and description drafts a week after; lessons of a SCORM item only while the item exists
        $week = $this->q(date('Y-m-d H:i:s', time() - 7 * 86400));
        $drafts += $this->purge($this->rows('SELECT id FROM coursecreator_drafts WHERE status = ' . $this->q(DraftRepository::STATUS_USED) . ' AND kind <> ' . $this->q(DraftRepository::KIND_COURSE) . ' AND COALESCE(updated_at, created_at) < ' . $week));
        $gone = [];
        foreach ($this->rows('SELECT id, course_id, content_json FROM coursecreator_drafts WHERE status = ' . $this->q(DraftRepository::STATUS_USED) . ' AND kind = ' . $this->q(DraftRepository::KIND_COURSE)) as $row) {
            if (!$this->itemExists($row)) {
                $gone[] = ['id' => $row['id']];
            }
        }
        $drafts += $this->purge($gone);

        $days = Settings::int('draft_days', 180, 0, 3650);
        if ($days > 0) {
            $cut = $this->q(date('Y-m-d H:i:s', time() - $days * 86400));
            // the lessons of a SCORM item that is still in the course are not on this list: the item is what keeps them
            $rows = $this->rows('SELECT id, course_id, kind, status, content_json FROM coursecreator_drafts WHERE status <> ' . $busy . ' AND COALESCE(updated_at, created_at) < ' . $cut);
            $old = [];
            foreach ($rows as $row) {
                if ($row['status'] === DraftRepository::STATUS_USED && $row['kind'] === DraftRepository::KIND_COURSE && $this->itemExists($row)) {
                    continue;
                }
                $old[] = ['id' => $row['id']];
            }
            $drafts += $this->purge($old);
        }

        return ['drafts' => $drafts, 'picture_folders' => $this->orphanFolders()];
    }

    /** deletes the drafts of these rows with their pictures (never one that is being turned into a course); says how many went */
    private function purge(array $rows): int
    {
        $removed = 0;
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            sql_query('DELETE FROM coursecreator_drafts WHERE id = ' . $id . ' AND status <> ' . $this->q(DraftRepository::STATUS_CREATING));
            if ((int)sql_affected_rows() > 0) {
                $this->images->deleteDraft($id);
                ++$removed;
            }
        }

        return $removed;
    }

    /**
     * Whether the SCORM item that a used course draft made is still in its course: by the link the draft keeps to the item, or, for a draft made before that link was
     * kept, by the title the item has. A course made as lesson pages (not an item added to a course that existed) has no item, so its draft is not kept for one.
     */
    private function itemExists(array $row): bool
    {
        $content = \Plugin\KnowledgeAssistant\Core\Support\JsonColumn::decode($row['content_json'] ?? '');
        if (empty($content['into_course']) || (int)$row['course_id'] <= 0) {
            return false;
        }
        $item = (int)($content['scorm_item']['item'] ?? 0);
        if ($item > 0) {
            return $this->row('SELECT idOrg FROM %lms_organization WHERE idOrg = ' . $item . ' AND idCourse = ' . (int)$row['course_id'] . " AND objectType = 'scormorg'") !== null;
        }
        $title = \Plugin\CourseCreator\Scorm\Input\Names::clean((string)($content['title'] ?? ''), 'SCORM package');

        return $this->row('SELECT idOrg FROM %lms_organization WHERE idCourse = ' . (int)$row['course_id'] . " AND objectType = 'scormorg' AND title = " . $this->q($title)) !== null;
    }

    /** picture folders of drafts that no longer exist (a draft deleted by hand, or a failed save), once they are a week old */
    private function orphanFolders(): int
    {
        $removed = 0;
        foreach ($this->images->folders() as $id => $modified) {
            if ($modified > time() - 7 * 86400) {
                continue;
            }
            $row = $this->row('SELECT id FROM coursecreator_drafts WHERE id = ' . (int)$id);
            if ($row === null) {
                $this->images->deleteDraft((int)$id);
                $removed++;
            }
        }

        return $removed;
    }
}
