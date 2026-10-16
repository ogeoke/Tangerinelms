<?php

namespace Plugin\CourseCreator\Image;

/**
 * What the picture maker is asked. The author's words say what the picture shows; the style and the rules around them (no text in the
 * picture, no logos, no real people) are fixed here and cannot be written over. Only the lesson's title and the author's own description go in:
 * the lesson text, the source material and anything about learners never do. Pure function.
 */
final class ImagePrompt
{
    public const MAX_SUBJECT = 300;

    public static function subject($value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $text = (string)preg_replace('/[\p{C}]+/u', ' ', str_replace('\\', '/', strip_tags((string)$value)));
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > self::MAX_SUBJECT ? rtrim(mb_substr($text, 0, self::MAX_SUBJECT)) : $text;
    }

    /** the description offered when the author has not written one: the lesson's summary, else its title */
    public static function suggest(string $lessonTitle, string $summary): string
    {
        $summary = self::subject($summary);

        return $summary !== '' ? $summary : self::subject($lessonTitle);
    }

    public static function build(string $lessonTitle, string $subject): string
    {
        $subject = self::subject($subject);
        $title = self::subject($lessonTitle);
        $subject = $subject !== '' ? $subject : $title;

        return 'Illustration for an online training lesson' . ($title !== '' ? ' called "' . $title . '"' : '') . '. The picture shows: ' . $subject . '. '
            . 'Style: clean, friendly, modern flat illustration with soft colours and a simple wide composition, suitable for a workplace course. '
            . 'Rules: no text, letters, numbers or captions in the picture; no logos, brand names or watermarks; no real or recognisable people; nothing violent or distressing.';
    }

    /** the text read by people who cannot see the picture: what the author wrote, else the description, else the lesson title */
    public static function alt($alt, string $subject, string $lessonTitle): string
    {
        $text = self::subject($alt);
        if ($text === '') {
            $text = self::subject($subject);
        }

        return $text !== '' ? mb_substr($text, 0, 200) : mb_substr(self::subject($lessonTitle), 0, 200);
    }
}
