<?php

namespace Plugin\ManagerTools\Skills;

use Plugin\TalentMarketplace\Support\Text;

/**
 * The reason of a match, in words, for a manager (third person). Plain text from the facts: no AI, nothing the rules did not produce. Missing data is
 * said to be missing, never to be a lack of skill.
 */
final class Explain
{
    /**
     * @param string $name   the person's first name
     * @param array  $rows   the output of SkillsService::assess()
     * @param string $roleName
     */
    public static function match(string $name, array $rows, string $roleName): string
    {
        if (!$rows) {
            return Text::t('{role} has no listed skills yet, so a match cannot be worked out.', ['{role}' => $roleName]);
        }
        $by = ['met' => [], 'self' => [], 'close' => [], 'gap' => [], 'unknown' => []];
        foreach ($rows as $r) {
            $by[$r['state']][] = $r['name'];
        }
        $parts = [];
        if ($by['met']) {
            $parts[] = Text::t('{name} holds {n} of the {total} skills at the level {role} needs, on record in the LMS ({list}).', [
                '{name}' => $name, '{n}' => count($by['met']), '{total}' => count($rows), '{role}' => $roleName, '{list}' => self::list($by['met']),
            ]);
        } else {
            $parts[] = Text::t('Nothing is verified yet for {role}.', ['{role}' => $roleName]);
        }
        if ($by['self']) {
            $parts[] = Text::t('{name} lists {list} at the right level; it is not confirmed by a course or an assessment yet.', ['{name}' => $name, '{list}' => self::list($by['self'])]);
        }
        if ($by['close']) {
            $parts[] = Text::t('Close to the level: {list}.', ['{list}' => self::list($by['close'])]);
        }
        if ($by['gap']) {
            $parts[] = Text::t('Below the level the role needs: {list}.', ['{list}' => self::list($by['gap'])]);
        }
        if ($by['unknown']) {
            $parts[] = Text::t('Nothing is recorded for {list}. That is missing data, not a lack of skill.', ['{list}' => self::list($by['unknown'])]);
        }

        return implode(' ', $parts);
    }

    private static function list(array $names): string
    {
        $names = array_values($names);
        if (count($names) > 4) {
            return implode(', ', array_slice($names, 0, 4)) . Text::t(' and {n} more', ['{n}' => count($names) - 4]);
        }

        return implode(', ', $names);
    }
}
