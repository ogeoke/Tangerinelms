<?php

/*
 * Tangerine365 - The E-Learning Suite
 *
 * Copyright (c) 2013-2026 (Tangerine365)
 * https://www.tangerinelms.com
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 *
 * based on FORMA - The E-Learning Suite, Copyright (c) 2013-2023 (Forma), https://www.formalms.org
 * from docebo 4.0.5 CE 2008-2012 (c) docebo
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Tangerine365\appCore\Template\Extensions;

use Twig\TwigFunction;

require_once _lib_ . '/lib.template.php';

class TemplateExtension extends \Twig\Extension\AbstractExtension
{
    public function getFunctions()
    {
        return [
            new TwigFunction('Template_getBackUi', 'getBackUi', ['is_safe' => ['html']]),
            new TwigFunction('Template_getVersion', fn () => getTemplateVersion(getDefaultTemplate())),
            // modification time of a template file, to cache-bust assets that change without a template version bump
            new TwigFunction('Template_getFileVersion', function (string $relativePath) {
                $file = _templates_ . '/' . getDefaultTemplate() . '/' . ltrim($relativePath, '/');

                return is_file($file) ? filemtime($file) : getTemplateVersion(getDefaultTemplate());
            }),
            new TwigFunction('Template_getTitleArea', function ($text, $image = '', $alt_image = '', $ignore_glob = false) {
                return getTitleArea($text, $image, $alt_image, $ignore_glob);
            }),
            new TwigFunction('Template_getContentHeader', function (string|array $title, array $breadcrumbs = [], ?string $subtitle = null, array $actions = []): string {
                return getContentHeader(
                    $title,
                    $breadcrumbs,
                    $subtitle,
                    $actions
                );
            },['is_safe' => ['html']]),
        ];
    }
}
