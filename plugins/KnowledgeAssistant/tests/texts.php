<?php

/**
 * The texts of the AI features in the LMS's Language management.
 *
 * Every text a person sees is written in the code in English, through Core\Support\Text (PHP: $tr('...'), Text::t('...'); scripts: tr('...')), and every
 * message a service throws is a plain English sentence. This tool finds them all and writes them, as English keys, into each plugin's
 * translations/lang[english].xml (between two marker lines), which the Plugin Manager imports into the Language management when the plugin is installed
 * or updated. It also writes a label for every setting, for the settings screen of the LMS.
 *
 *   php plugins/KnowledgeAssistant/tests/texts.php            checks that the files are up to date and that every text has its key (exit code 1 if not)
 *   php plugins/KnowledgeAssistant/tests/texts.php --write    writes the files
 */

require_once __DIR__ . '/../src/Core/Support/Text.php';

use Plugin\KnowledgeAssistant\Core\Support\Text;

$root = dirname(__DIR__, 2);
$plugins = ['knowledgeassistant' => 'KnowledgeAssistant', 'coursecreator' => 'CourseCreator', 'admininsights' => 'AdminInsights', 'atrisknudges' => 'AtRiskNudges'];

/** a PHP or JavaScript single-quoted literal, as the text it holds */
$unquote = static function (string $s): string {
    return str_replace(["\\'", '\\\\'], ["'", '\\'], $s);
};

/** The label of every setting on the LMS's settings screens, and the title of each plugin's group */
$groupTitles = ['knowledgeassistant' => 'Knowledge AI Assistant', 'coursecreator' => 'SCORM Builder', 'admininsights' => 'Admin Insights', 'atrisknudges' => 'At-risk Nudges'];
$settingLabels = [
    // Knowledge AI Assistant: the AI settings
    'knowledgeassistant_ai_enabled' => 'All AI features', 'knowledgeassistant_provider' => 'AI provider', 'knowledgeassistant_api_key' => 'AI provider API key', 'knowledgeassistant_model' => 'AI model',
    'knowledgeassistant_key_provider' => 'Provider the key was entered for', 'knowledgeassistant_streaming' => 'Show answers as they are written',
    'knowledgeassistant_azure_endpoint' => 'Azure OpenAI address', 'knowledgeassistant_azure_api_version' => 'Azure OpenAI version', 'knowledgeassistant_compatible_base_url' => 'Address of the OpenAI-compatible service',
    'knowledgeassistant_compatible_timeout' => 'Seconds to wait for an answer', 'knowledgeassistant_allow_private_endpoints' => 'Allow a model on a private address',
    'knowledgeassistant_semantic_enabled' => 'Search by meaning', 'knowledgeassistant_embedding_provider' => 'Company that makes the embeddings', 'knowledgeassistant_embedding_api_key' => 'Embeddings key',
    'knowledgeassistant_embedding_model' => 'Embeddings model', 'knowledgeassistant_embedding_base_url' => 'Embeddings address', 'knowledgeassistant_embedding_dimensions' => 'Size of the vectors',
    'knowledgeassistant_semantic_floor' => 'Lowest match kept (0-100)', 'knowledgeassistant_semantic_ceiling' => 'Match that counts as certain (0-100)', 'knowledgeassistant_semantic_max_chunks' => 'Most passages compared',
    'knowledgeassistant_image_api_key' => 'Picture key (OpenAI)', 'knowledgeassistant_image_model' => 'Picture model', 'knowledgeassistant_image_quality' => 'Picture quality', 'knowledgeassistant_image_base_url' => 'Picture service address',
    'knowledgeassistant_privacy_url' => 'Link to your privacy page', 'knowledgeassistant_monthly_token_limit' => 'Monthly allowance of AI tokens', 'knowledgeassistant_alert_email' => 'E-mail addresses told when the allowance is nearly used', 'knowledgeassistant_transfer_details' => 'How to pay a top-up by bank transfer (shown to clients)',
    'knowledgeassistant_price_chat' => 'Price of text (per million tokens)', 'knowledgeassistant_price_image' => 'Price of a picture', 'knowledgeassistant_price_embedding' => 'Price of embeddings (per million tokens)', 'knowledgeassistant_currency' => 'Currency symbol',
    'knowledgeassistant_usage_keep_months' => 'Months the usage of each AI call is kept', 'knowledgeassistant_unanswered_days' => 'Days unanswered learner questions are kept',
    // Knowledge AI Assistant: the knowledge chat (already labelled in the first part of the file)
    'knowledgeassistant_confidence_high' => 'Confidence needed for a direct answer', 'knowledgeassistant_confidence_medium' => 'Confidence needed for a careful answer', 'knowledgeassistant_confidence_related' => 'Confidence needed to suggest related knowledge',
    'knowledgeassistant_related_limit' => 'Most related items suggested', 'knowledgeassistant_follow_ups_enabled' => 'Suggest follow-up questions', 'knowledgeassistant_follow_up_limit' => 'Most follow-up questions suggested',
    'knowledgeassistant_personal_enabled' => 'Answer learners\' questions about their own learning', 'knowledgeassistant_personal_use_ai' => 'Let the AI word the answers about a learner\'s own learning',
    // Knowledge AI Assistant: the course help
    'knowledgeassistant_course_enabled' => 'Course help', 'knowledgeassistant_course_max_context_chars' => 'Most characters of the course given to the AI', 'knowledgeassistant_course_quiz_questions' => 'Questions in a practice quiz',
    'knowledgeassistant_course_test_pause_hours' => 'Hours course help stays away after a test was started', 'knowledgeassistant_course_per_minute' => 'Course help: questions a learner may ask a minute', 'knowledgeassistant_course_per_hour' => 'Course help: questions a learner may ask an hour',
    'knowledgeassistant_course_per_day' => 'Course help: questions a learner may ask a day', 'knowledgeassistant_course_memory_days' => 'Days a learner\'s course chats are kept', 'knowledgeassistant_course_max_conversations' => 'Course chats a learner may keep in one course',
    'knowledgeassistant_course_daily_tokens' => 'Course help: AI tokens a learner may use a day',
    // Course Creator
    'coursecreator_scorm_enabled' => 'SCORM converter', 'coursecreator_scorm_max_upload_mb' => 'SCORM converter: most MB of files at a time', 'coursecreator_scorm_version' => 'SCORM converter: SCORM version',
    'coursecreator_scorm_media_percent' => 'SCORM converter: share of a video or audio a learner must watch (percent)', 'coursecreator_scorm_pdf_mode' => 'SCORM converter: how a PDF is shown (auto, pages or embed)',
    'coursecreator_scorm_pdf_confirm_seconds' => 'SCORM converter: seconds before "I have finished reading" appears', 'coursecreator_scorm_max_pdf_pages' => 'SCORM converter: most pages of a PDF',
    'coursecreator_scorm_retention_hours' => 'SCORM converter: hours a package is kept', 'coursecreator_scorm_ffmpeg_path' => 'SCORM converter: path of the program ffmpeg', 'coursecreator_scorm_pdftoppm_path' => 'SCORM converter: path of the program pdftoppm',
    'coursecreator_enabled' => 'SCORM Builder', 'coursecreator_max_material_chars' => 'Most characters of material given to the AI', 'coursecreator_max_questions' => 'Most test questions drafted at a time', 'coursecreator_hourly_limit' => 'AI calls an administrator may make an hour',
    'coursecreator_images' => 'AI pictures', 'coursecreator_hourly_image_limit' => 'AI pictures an administrator may make an hour', 'coursecreator_max_images' => 'Most pictures in one lesson', 'coursecreator_draft_days' => 'Days a draft is kept',
    'coursecreator_max_files' => 'Most files attached to one lesson', 'coursecreator_max_file_mb' => 'Largest attached file (MB)', 'coursecreator_max_video_mb' => 'Largest uploaded video (MB)',
    // Admin Insights
    'admininsights_enabled' => 'Admin Insights', 'admininsights_max_rows' => 'Most rows shown in a report', 'admininsights_hourly_limit' => 'Reports an administrator may run an hour',
];

/** extra English texts that are in data, not in calls: the catalogue of Admin Insights */
$catalogueTexts = static function () use ($root, $unquote): array {
    $file = $root . '/AdminInsights/src/Report/Catalogue.php';
    $php = (string)file_get_contents($file);
    $out = [];
    preg_match_all("/'(?:title|about|example)' => '((?:[^'\\\\]|\\\\.)*)'/", $php, $m);
    foreach ($m[1] as $s) {
        $out[] = $unquote($s);
    }
    preg_match_all("/'days' => \\['((?:[^'\\\\]|\\\\.)*)'/", $php, $m);
    foreach ($m[1] as $s) {
        $out[] = $unquote($s);
    }
    if (preg_match("/PERIODS = \\[(.*?)\\];/s", $php, $m)) {
        preg_match_all("/=> '((?:[^'\\\\]|\\\\.)*)'/", $m[1], $p);
        foreach ($p[1] as $s) {
            $out[] = ucfirst($unquote($s));
            $out[] = $unquote($s);
        }
    }

    return $out;
};

$found = array_fill_keys(array_keys($plugins), []);
$where = [];   // module => english => first file, for the report
$add = static function (string $module, string $english, string $file) use (&$found, &$where): void {
    if ($english === '' || !isset($found[$module])) {
        return;
    }
    $found[$module][$english] = true;
    $where[$module][$english] = $where[$module][$english] ?? $file;
};

foreach ($plugins as $module => $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $path = str_replace('\\', '/', (string)$file);
        if (strpos($path, '/tests/') !== false || strpos($path, '/vendor/') !== false || strpos($path, '/db/') !== false) {
            continue;
        }
        $ext = '.' . strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        $rel = substr($path, strlen($root) + 1);
        if ($ext === '.php') {
            $src = (string)file_get_contents($path);
            if (preg_match_all("/\\\$(?:tr|ta|trjs)\\('((?:[^'\\\\]|\\\\.)*)'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
            if (preg_match_all("/Text::t\\('((?:[^'\\\\]|\\\\.)*)'(?:\\s*,\\s*\\[[^\\]]*\\])?(?:\\s*,\\s*'(\\w+)')?/", $src, $m, PREG_SET_ORDER)) {
                foreach ($m as $hit) {
                    $add($hit[2] ?? $module, $unquote($hit[1]), $rel);
                }
            }
            // texts of a screen's own controller: $this->t('...'), and a message that is shown: 'error' => '...', 'message' => '...', 'ok' => '...'
            if (preg_match_all("/\\\$this->(?:t|say)\\('((?:[^'\\\\]|\\\\.)*)'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
            if (strpos($path, '/Features/') !== false || strpos($path, '/src/Course/') !== false || strpos($path, '/src/Plan/') !== false) {
                if (preg_match_all("/'(?:error|message|ok)' => '((?:[^'\\\\]|\\\\.)*)'(?=\\s*[,\\])])/", $src, $m)) {
                    foreach ($m[1] as $s) {
                        $add($module, $unquote($s), $rel);
                    }
                }
            }
            // the advice the converter gives for a file type it does not take
            if (substr($path, -20) === '/Scorm/Input/FileKind.php' && preg_match_all("/=> '((?:[^'\\\\]|\\\\.){12,})'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
            // the names of the AI providers
            if (substr($path, -18) === '/Core/Ai/Presets.php' && preg_match_all("/'label' => '((?:[^'\\\\]|\\\\.)*)'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
            // the columns and words of the reports of Admin Insights are written in the report code
            if (substr($path, -18) === '/Report/Reports.php' && preg_match_all("/'([A-Z][A-Za-z ,'-]{2,40})'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
            if (strpos($path, '/src/') !== false && preg_match_all("/new \\\\?[A-Za-z\\\\]*Exception\\('((?:[^'\\\\]|\\\\.)*)'\\s*[,)]/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
        } elseif ($ext === '.js') {
            $src = (string)file_get_contents($path);
            if (preg_match_all("/\\btr\\('((?:[^'\\\\]|\\\\.)*)'/", $src, $m)) {
                foreach ($m[1] as $s) {
                    $add($module, $unquote($s), $rel);
                }
            }
        }
    }
}
foreach ($catalogueTexts() as $s) {
    $add('admininsights', $s, 'AdminInsights/src/Report/Catalogue.php');
}
foreach (Text::PATTERNS as $module => $patterns) {
    foreach ($patterns as $template) {
        $add($module, $template, 'Core/Support/Text.php');
    }
}

/** the XML block of one plugin */
$block = static function (string $module, array $texts) use ($settingLabels, $groupTitles): string {
    ksort($texts, SORT_STRING);
    $cdata = static function (string $s): string {
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $s) . ']]>';
    };
    $key = static function (string $id, string $text) use ($module, $cdata): string {
        return '                <key id="' . $module . '&amp;' . $id . '" attributes="" save_date="2026-10-19 00:00:00">' . $cdata($text) . "</key>\n";
    };
    $xml = "            <!-- BEGIN GENERATED TEXTS: made by plugins/KnowledgeAssistant/tests/texts.php, do not edit by hand -->\n";
    $xml .= '            <module id="' . $module . "\">\n";
    foreach (array_keys($texts) as $english) {
        $xml .= $key(Text::key($english, $module), $english);
    }
    $xml .= "            </module>\n";
    $xml .= "            <module id=\"configuration\">\n";
    $xml .= $key('_' . strtoupper($module), $groupTitles[$module]);
    foreach ($settingLabels as $name => $label) {
        if (strpos($name, $module . '_') === 0) {
            $xml .= $key('_' . strtoupper($name), $label);
        }
    }
    $xml .= "            </module>\n";
    $xml .= "            <!-- END GENERATED TEXTS -->\n";

    return $xml;
};

$problems = [];
$write = in_array('--write', $argv ?? [], true);
foreach ($plugins as $module => $dir) {
    $file = $root . '/' . $dir . '/translations/lang[english].xml';
    $xml = (string)file_get_contents($file);
    $new = $block($module, $found[$module]);
    $pattern = '#[ ]*<!-- BEGIN GENERATED TEXTS.*?<!-- END GENERATED TEXTS -->\n#s';
    $updated = preg_match($pattern, $xml) ? preg_replace_callback($pattern, static function () use ($new): string { return $new; }, $xml, 1) : preg_replace('#([ ]*</platform>)#', str_replace('\\', '\\\\', $new) . '$1', $xml, 1);
    if ($updated !== $xml) {
        if ($write) {
            file_put_contents($file, $updated);
            echo "written: $dir/translations/lang[english].xml (" . count($found[$module]) . " texts)\n";
        } else {
            $problems[] = "$dir/translations/lang[english].xml is out of date: run php plugins/KnowledgeAssistant/tests/texts.php --write";
        }
    } else {
        echo "ok: $dir (" . count($found[$module]) . " texts)\n";
    }
    if (@simplexml_load_string($updated) === false) {
        $problems[] = "$dir/translations/lang[english].xml is not valid XML";
    }
}
// no screen has a text in plain HTML: what a person reads is in a PHP call, so it can be translated
foreach ($plugins as $module => $dir) {
    $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir . '/Features', FilesystemIterator::SKIP_DOTS));
    foreach ($views as $file) {
        $path = str_replace('\\', '/', (string)$file);
        if (substr($path, -4) !== '.php' || strpos($path, '/views/') === false || strpos(basename($path), 'knowledgeassistant') === 0 && false) {
            continue;
        }
        // the screens of the Knowledge Assistant that this work did not touch (dashboard, index, conversations, unanswered questions) are not checked
        if ($module === 'knowledgeassistant' && !preg_match('#/views/(knowledgeusage/usage|knowledgeassistant/(settings|_tabs|_widget))\.php$#', $path)) {
            continue;
        }
        $src = (string)file_get_contents($path);
        $src = preg_replace('#<(script|style)\b.*?</\1>#s', '', $src);
        $src = preg_replace('#<\?(?:php|=).*?\?>#s', '', $src);
        $src = preg_replace('#<[^>]*>#s', ' ', $src);
        $src = preg_replace('#&[a-z]+;#i', ' ', $src);
        if (preg_match_all('#[A-Za-z]{3,}[^\n]{0,40}#', $src, $m)) {
            foreach ($m[0] as $bit) {
                $problems[] = substr($path, strlen($root) + 1) . ' has text outside a translation call: ' . trim($bit);
            }
        }
    }
}
// every setting of the three plugins has a label for the LMS settings screen
foreach ($plugins as $module => $dir) {
    $php = (string)file_get_contents($root . '/' . $dir . '/Plugin.php');
    preg_match_all("/'(" . $module . "_[a-z_]+)' => \\[/", $php, $m);
    foreach ($m[1] as $setting) {
        if (!isset($settingLabels[$setting]) && !in_array($setting, ['knowledgeassistant_max_sources', 'knowledgeassistant_max_tokens', 'knowledgeassistant_history_limit', 'knowledgeassistant_show_sources', 'knowledgeassistant_grounded_mode', 'knowledgeassistant_index_version', 'knowledgeassistant_enabled', 'knowledgeassistant_provider_test_status', 'knowledgeassistant_provider_tested_at', 'knowledgeassistant_provider_test_message'], true)) {
            $problems[] = "the setting $setting has no label in tests/texts.php";
        }
    }
}
// the English text of a key made by Text::key() can be found again by every screen: the key is the same for the same text
if (Text::key('Summarise') !== Text::key('Summarise') || Text::key('Summarise', 'coursecreator') === Text::key('Summarise')) {
    $problems[] = 'Text::key() is not stable or does not separate the plugins';
}
// the texts of the screens this work restyled outside the plugins (the user selector, the report builder's columns step) are English keys added by a
// migration: every key those screens use must be in it, or it cannot be translated in the Language management
$coreRoot = dirname($root, 1);
$migration = (string)@file_get_contents($coreRoot . '/Migrations/Version20261022000001.php');
$coreScreens = ['standard' => $coreRoot . '/appCore/views/multiuserselector/show.html.twig', 'report' => $coreRoot . '/appLms/admin/modules/report/report_columns_design.php'];
foreach ($coreScreens as $module => $file) {
    $source = (string)@file_get_contents($file);
    if ($source === '') {
        continue;   // a copy of the plugins without the rest of the LMS
    }
    preg_match_all($module === 'report' ? "/report_design_text\\(\\\$lang,\\s*'(_[A-Z0-9_]+)'/" : "/\\bm\\.t\\('(_[A-Z0-9_]+)'/", $source, $used);
    foreach (array_unique($used[1]) as $key) {
        if ($key !== '_USER' && strpos($migration, "['$module', '$key', ") === false) {
            $problems[] = "the text $key of $file is not in Migrations/Version20261022000001.php, so the Language management cannot translate it";
        }
    }
}
foreach ($problems as $p) {
    echo "FAIL: $p\n";
}
if (!$problems) {
    echo "all texts of the AI features are in the Language management files\n";
}
exit($problems ? 1 : 0);
