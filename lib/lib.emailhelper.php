<?php
function getAllRootCssVariables($cssFilePath)
{
    static $cached = [];

    if (isset($cached[$cssFilePath])) {
        return $cached[$cssFilePath];
    }

    $vars = [];

    if (!file_exists($cssFilePath)) return $vars;

    $css = file_get_contents($cssFilePath);

    if (preg_match('/:root\s*{([^}]+)}/', $css, $matches)) {
        preg_match_all('/--([\w-]+)\s*:\s*([^;]+);/', $matches[1], $all, PREG_SET_ORDER);
        foreach ($all as $var) {
            $vars[trim($var[1])] = trim($var[2]);
        }
    }

    $cached[$cssFilePath] = $vars;
    return $vars;
}


function renderEmailButton($text, $url)
{
    $cssPath = _base_ . '/templates/standard/static/main.min.css';
    $cssVars = getAllRootCssVariables($cssPath);

    $colorPrimary = Tangerine365\lib\Get::sett('color_primary', \EnvUtil::getEnv('COLOR_PRIMARY'));
    $bgColor = !empty($colorPrimary)
        ? $colorPrimary
        : (!empty($cssVars['color-primary']) ? $cssVars['color-primary'] : '#007b3f');

    $textColor = $cssVars['color-primary-text'] ?? '#ffffff';
    return '
        <a href="' . htmlspecialchars($url) . '"
            style="
            display:inline-block;
            background-color:' . $bgColor . ';
            color:' . $textColor . ';
            padding: 12px 24px;
            text-decoration:none;
            font-family:Arial,sans-serif;
            font-size:16px;
            border-radius:5px;
            cursor:pointer;
            ">
        ' . htmlspecialchars($text) . '
        </a>';
}

function replaceButtonPlaceholders($htmlContent)
{
    return preg_replace_callback(
        "/\\[button\\(\\s*'([^']+)'\\s*,\\s*'([^']+)'\\s*\\)\\]/i",
        function ($matches) {
            $text = $matches[1];
            $url = $matches[2];
            return renderEmailButton($text, $url);
        },
        $htmlContent
    );
}
