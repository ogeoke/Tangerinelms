<?php

namespace Plugin\TalentMarketplace\Matching;

use Plugin\TalentMarketplace\Support\Text;

/**
 * The plain-text "why this matches" built from the facts alone. It is what an employee sees when AI wording is off, not configured or over its
 * allowance, and it is the only source of facts for the AI wording: the AI may rephrase these sentences, never add to them.
 */
final class Explainer
{
    /** @return array ['matched' => [...], 'gaps' => [...], 'unknown' => [...]] lists of short sentences */
    public static function facts(array $resolved): array
    {
        $matched = [];
        $gaps = [];
        $unknown = [];
        foreach ($resolved as $row) {
            $name = $row['name'];
            switch ($row['status']) {
                case EvidenceResolver::MET_VERIFIED:
                    $matched[] = Text::t('{name}: verified in the LMS.', ['{name}' => $name]);
                    break;
                case EvidenceResolver::MET_SELF:
                    $matched[] = Text::t('{name}: you listed it (self-declared). Completing a course would verify it.', ['{name}' => $name]);
                    break;
                case EvidenceResolver::GAP:
                    $gaps[] = self::gapText($row);
                    break;
                default:
                    $unknown[] = Text::t('{name}: we have no information about this yet.', ['{name}' => $name]);
            }
        }

        return ['matched' => $matched, 'gaps' => $gaps, 'unknown' => $unknown];
    }

    private static function gapText(array $row): string
    {
        $name = $row['name'];
        switch ($row['reason']) {
            case 'expired':
                return Text::t('{name}: your earlier result has expired.', ['{name}' => $name]);
            case 'score_too_low':
                return Text::t('{name}: your verified score is below what the role asks for.', ['{name}' => $name]);
            default:
                return Text::t('{name}: you listed it at a level below what the role asks for.', ['{name}' => $name]);
        }
    }

    /** One paragraph from the facts and the match range. */
    public static function summary(array $match, array $facts, string $roleName): string
    {
        if ($match['confirmed'] === null) {
            return Text::t('This vacancy has no listed requirements yet, so a match cannot be worked out.');
        }
        $text = Text::t('Confirmed match for {role}: {confirmed}%. It could be up to {potential}% once the unknown items are confirmed.', [
            '{role}' => $roleName,
            '{confirmed}' => $match['confirmed'],
            '{potential}' => $match['potential'],
        ]);
        $parts = [];
        if ($facts['matched']) {
            $parts[] = Text::t('You already have {n} of the requirements.', ['{n}' => count($facts['matched'])]);
        }
        if ($facts['gaps']) {
            $parts[] = Text::t('{n} to develop.', ['{n}' => count($facts['gaps'])]);
        }
        if ($facts['unknown']) {
            $parts[] = Text::t('{n} we know nothing about yet.', ['{n}' => count($facts['unknown'])]);
        }

        return trim($text . ' ' . implode(' ', $parts));
    }
}
