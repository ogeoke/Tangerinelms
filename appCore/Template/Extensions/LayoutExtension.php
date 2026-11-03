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

class LayoutExtension extends \Twig\Extension\AbstractExtension
{
    public function getFunctions()
    {
        return [
            new TwigFunction('Layout_getPath', [\Layout::class, 'path'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getZone', [\Layout::class, 'zone'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getLangCode', [\Layout::class, 'lang_code'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getTitle', [\Layout::class, 'title'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getMeta', [\Layout::class, 'meta'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getRtl', [\Layout::class, 'rtl'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getAnalytics', [\Layout::class, 'analytics'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getResetter', [\Layout::class, 'resetter'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getAnalytics', [\Layout::class, 'analytics'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getAnalytics', [\Layout::class, 'analytics'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getCopyright', [\Layout::class, 'getCopyright'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getCatalogue', [\Layout::class, 'get_catalogue'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getHighContrast', [\Layout::class, 'highContrast'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getHighContrastCss', [\Layout::class, 'highContrastCss'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_buildLanguage', [\Layout::class, 'buildLanguages'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getCart', [\Layout::class, 'cart'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getChangeLang', [\Layout::class, 'change_lang'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getCssVariables', [\Layout::class, 'cssvariables'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getAppLogo', [\Layout::class, 'getAppLogo'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_cleanSlashes', [\Layout::class, 'cleanSlashes'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getClientScript', [\Layout::class, 'getClientScript'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getClientStyle', [\Layout::class, 'getClientStyle'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getClientName', [\Layout::class, 'getClientName'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getFooter', [\Layout::class, 'getFooter'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getLoginLayoutData', [\Layout::class, 'getLoginLayoutData'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getNewsMarque', [\Layout::class, 'getNewsMarque'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getUserNotifications', [\Layout::class, 'getUserNotifications'], ['is_safe' => ['html']]),
            new TwigFunction('Layout_getLmsNotifications', [\Layout::class, 'getLmsNotifications']),
            new TwigFunction('Layout_isPreloaderEnabled', fn () => isPreloaderEnabled()),
            new TwigFunction('Layout_getTabClass', [\Layout::class, 'getTabClass']),
        ];
    }
}
