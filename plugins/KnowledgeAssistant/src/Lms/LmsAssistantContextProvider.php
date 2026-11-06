<?php

namespace Plugin\KnowledgeAssistant\Lms;

final class LmsAssistantContextProvider
{
    public function platformName(): string
    {
        $name = trim((string)\Tangerine365\lib\Get::sett('page_title', ''));
        if ($name === '') {
            $name = trim((string)\Tangerine365\lib\Get::sett('title_organigram_chart', ''));
        }
        return $name !== '' ? $name : 'this learning platform';
    }

    /** @return array<string, array{label:string,url:string}> */
    public function availableFeatures(): array
    {
        $features = [];
        foreach ($this->flatten(\CoreMenu::getList('lms')) as $item) {
            try {
                if (!\CoreMenu::userHasMenuAccess((int)$item->idMenu)) {
                    continue;
                }
            } catch (\Throwable $e) {
                continue;
            }
            $label = \Lang::t((string)$item->name, 'menu', false, false, (string)$item->name);
            $key = $this->featureKey($item, (string)$label);
            if ($key !== null && !isset($features[$key])) {
                $features[$key] = ['label' => (string)$label, 'url' => (string)$item->url];
            }
        }
        return $features;
    }

    private function flatten(array $items): array
    {
        $flat = [];
        foreach ($items as $item) {
            if (!empty($item->module_name) || !empty($item->mvc_path)) {
                $flat[] = $item;
            }
            if (!empty($item->submenu)) {
                $flat = array_merge($flat, $this->flatten($item->submenu));
            }
        }
        return $flat;
    }

    private function featureKey($item, string $label): ?string
    {
        $module = mb_strtolower((string)($item->module_name ?? ''));
        $haystack = mb_strtolower($label . ' ' . (string)($item->name ?? '') . ' ' . (string)($item->mvc_path ?? ''));
        if (in_array($module, ['course', 'mycourses'], true) || strpos($haystack, 'my courses') !== false) return 'courses';
        if (in_array($module, ['catalog', 'catalogue'], true) || strpos($haystack, 'catalog') !== false) return 'catalogue';
        if (strpos($module, 'certificate') !== false || strpos($haystack, 'certificate') !== false) return 'certificates';
        if (strpos($module, 'competenc') !== false || strpos($haystack, 'competenc') !== false) return 'competences';
        if (strpos($module, 'curricul') !== false || strpos($haystack, 'curricul') !== false) return 'curricula';
        if (in_array($module, ['message', 'communication'], true) || strpos($haystack, 'message') !== false) return 'messages';
        if ($module === 'knowledgerepo' || strpos($haystack, 'knowledge repository') !== false) return 'knowledge_repository';
        return null;
    }
}
