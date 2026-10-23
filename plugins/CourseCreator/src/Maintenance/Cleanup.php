<?php

namespace Plugin\CourseCreator\Maintenance;

use Plugin\KnowledgeAssistant\Core\Maintenance\Cleanable;
use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;
use Plugin\CourseCreator\Draft\DraftRepository;
use Plugin\CourseCreator\Image\ImageStore;
use Plugin\CourseCreator\Support\Settings;

/**
 * The scheduled cleanup of the Course Creator (see the Knowledge AI Assistant's Maintenance\Cleanup): a draft is the author's working copy, with the text they gave the AI and
 * the pictures made for it. Once a course is made from it, or it is thrown away, or it has not been touched for coursecreator_draft_days (180 by default;
 * 0 = keep for ever) it is deleted with its pictures. A draft that is being turned into a course is never touched. The course itself and the pictures
 * published with it are not affected.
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
        $days = Settings::int('draft_days', 180, 0, 3650);
        if ($days > 0) {
            $cut = $this->q(date('Y-m-d H:i:s', time() - $days * 86400));
            $rows = $this->rows('SELECT id FROM coursecreator_drafts WHERE status <> ' . $this->q(DraftRepository::STATUS_CREATING) . ' AND COALESCE(updated_at, created_at) < ' . $cut);
            foreach ($rows as $row) {
                $id = (int)$row['id'];
                $this->images->deleteDraft($id);
                sql_query('DELETE FROM coursecreator_drafts WHERE id = ' . $id . ' AND status <> ' . $this->q(DraftRepository::STATUS_CREATING));
                $drafts += (int)sql_affected_rows();
            }
        }

        return ['drafts' => $drafts, 'picture_folders' => $this->orphanFolders()];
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
