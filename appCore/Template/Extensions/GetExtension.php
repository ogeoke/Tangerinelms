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

class GetExtension extends \Twig\Extension\AbstractExtension
{
    public function getFunctions()
    {
        return [
            new TwigFunction('Get_title', [\Tangerine365\lib\Get::class, 'title'], ['is_safe' => ['html']]),
            new TwigFunction('Get_sprite', [\Tangerine365\lib\Get::class, 'sprite'], ['is_safe' => ['html']]),
            new TwigFunction('Get_absPath', [\Tangerine365\lib\Get::class, 'abs_path'], ['is_safe' => ['html']]),
            new TwigFunction('Get_spriteLink', [\Tangerine365\lib\Get::class, 'sprite_link'], ['is_safe' => ['html']]),
            new TwigFunction('Get_relPath', [\Tangerine365\lib\Get::class, 'rel_path'], ['is_safe' => ['html']]),
            new TwigFunction('Get_getSetting', [\Tangerine365\lib\Get::class, 'sett'], ['is_safe' => ['html']]),
            new TwigFunction('Get_getTemplatePath', [\Tangerine365\lib\Get::class, 'tmpl_path'], ['is_safe' => ['html']]),
            new TwigFunction('Get_pathImage', [\Tangerine365\lib\Get::class, 'path_image'], ['is_safe' => ['html']]),
            new TwigFunction('Get_mobileAppLinks', [\Tangerine365\lib\Get::class, 'getMobileAppLinks'], ['is_safe' => ['html']]),
            new TwigFunction('Get_homePage', [\Tangerine365\lib\Get::class, 'home_page_abs_path'], ['is_safe' => ['html']]),
            new TwigFunction('Get_currentSiteUrl', fn () => getCurrentSiteUrl()),
        ];
    }
}
