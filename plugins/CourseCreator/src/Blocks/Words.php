<?php

namespace Plugin\CourseCreator\Blocks;

/**
 * The words a lesson page says by itself ("Show the answer", "Download", and so on) in the language of the site, from the Language management. They are
 * written out here, one call for each, so that the text check finds them and each has its key. A page made by the Course Creator is written once, in the
 * language of the administrator who made it. Without the Knowledge AI Assistant's text helper (a test) the English is used.
 */
final class Words
{
    /** @return string[] by key of BlockRenderer::LABELS */
    public static function translated(): array
    {
        $tr = static function (string $english): string {
            return class_exists('Plugin\\KnowledgeAssistant\\Core\\Support\\Text') ? \Plugin\KnowledgeAssistant\Core\Support\Text::t($english, [], 'coursecreator') : $english;
        };

        return [
            'practice' => $tr('Practice question (not graded)'),
            'show' => $tr('Show the answer'),
            'correct' => $tr('Correct answer:'),
            'correct_many' => $tr('Correct answers:'),
            'flip' => $tr('Select a card to turn it over'),
            'download' => $tr('Download'),
            'step' => $tr('Step'),
            'video_unsupported' => $tr('Your browser cannot play this video.'),
            'file_next' => $tr('(download it from the next item of the course)'),
            'check' => $tr('Check'),
            'retry' => $tr('Try again'),
            'solution' => $tr('Show the answers'),
            'result' => $tr('You got {n} of {total} right.'),
            'all_right' => $tr('All right. Well done!'),
            'choose' => $tr('Choose…'),
            'move_up' => $tr('Move up'),
            'move_down' => $tr('Move down'),
            'right' => $tr('Right'),
            'wrong' => $tr('Not right'),
            'blank' => $tr('Blank {n}'),
        ];
    }
}
