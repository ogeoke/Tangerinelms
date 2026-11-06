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

namespace Tangerine365\appCore\Template;

use Tangerine365\appCore\Template\Extensions\FormExtension;
use Tangerine365\appCore\Template\Extensions\GetExtension;
use Tangerine365\appCore\Template\Extensions\LangExtension;
use Tangerine365\appCore\Template\Extensions\LayoutExtension;
use Tangerine365\appCore\Template\Extensions\TemplateExtension;
use Tangerine365\appCore\Template\Extensions\UiFeedbackExtension;
use Tangerine365\appCore\Template\Extensions\UtilExtension;
use Tangerine365\appCore\Template\Extensions\TenantUtilExtension;
use Tangerine365\appCore\Template\Extensions\YuiExtension;
use Tangerine365\appCore\Template\Services\ClientService;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Extension\ExtensionInterface;
use Twig\Extensions\ArrayExtension;
use Twig\Extensions\DateExtension;
use Twig\Extensions\IntlExtension;
use Twig\Extensions\TextExtension;

class TwigManager
{
    private static $instance = null;
    private $twig = null;

    /**
     * Singleton class, the constructor is private.
     */
    private function __construct($templateName = null)
    {
        $loader = new \Twig\Loader\FilesystemLoader();
        $debug = \Tangerine365\lib\Get::cfg("twig_debug", false);

        if (\EnvUtil::getEnv("APP_ENV") == "dev") {
            $this->twig = new \Twig\Environment($loader, [
                "debug" => true,
            ]);
        } else {
            $this->twig = new \Twig\Environment($loader, [
                "cache" => $debug ? false : _files_ . "/cache/twig",
                "debug" => $debug,
            ]);
        }
        $this->addDefaultPaths($templateName);
        $this->twig->addExtension(new FormExtension());
        $this->twig->addExtension(new GetExtension());
        //$this->twig->addExtension(new IntlExtension());
        $this->twig->addExtension(new LangExtension());
        $this->twig->addExtension(new LayoutExtension());
        $this->twig->addExtension(new UiFeedbackExtension());
        $this->twig->addExtension(new TemplateExtension());
        $this->twig->addExtension(new UtilExtension());
        $this->twig->addExtension(new TenantUtilExtension());
        $this->twig->addExtension(new YuiExtension());
        $this->twig->addExtension(new TextExtension());
        $this->twig->addExtension(new ArrayExtension());
        $this->twig->addExtension(new DateExtension());

        $this->twig->addGlobal(
            "config",
            ClientService::getInstance()->getConfig()
        );

        $config = ClientService::getInstance()->getConfig();
        // $site_url = \Tangerine365\lib\Get::site_url();
        $site_url = rtrim(getCurrentSiteUrl(), '/') . '/';

        //    fix discrepancies in the config urls - as discovered in Wema
        $config["url"]["base"] = $site_url;
        $config["url"]["appLms"] = $site_url . "appLms";
        $config["url"]["appCore"] = $site_url . "appCore";
        $config["url"]["appScs"] = $site_url . "appScs";
        $config["url"]["template"] = $site_url . "templates/standard";

        $config = addslashes(json_encode($config));

        $filePath = _templates_ . "/standard/script/clientconfig.js";
        $content = "window.frontend = {};\n";
        $content .= "window.frontend.config = JSON.parse('" . $config . "');\n";
        
        $tempFile = $filePath . '.' . uniqid(mt_rand(), true) . getmypid() . '.tmp';

        $result = file_put_contents($tempFile, $content, LOCK_EX);

        if ($result !== false) {
            clearstatcache(true, $filePath);

            if (!@rename($tempFile, $filePath)) {
                if (\Tangerine365\lib\Helpers\SafeFile::delete($filePath)) {
                    @rename($tempFile, $filePath);
                }
            }

            if (file_exists($tempFile)) {
                \Tangerine365\lib\Helpers\SafeFile::delete($tempFile);
            }
        }

        $this->twig->addGlobal("clientConfig", $config);
        $this->twig->addGlobal(
            "googleTranslateEnabled",
            \EnvUtil::getBool("ENABLE_GOOGLE_TRANSLATE", true)
        );

        $this->twig->addGlobal("GLOBALS", $GLOBALS);
        $this->twig->addGlobal(
            "currentUser",
            \Tangerine365\lib\Tangerine365User::getCurrentUser()
        );
        if ($debug) {
            $this->twig->addExtension(new \Twig\Extension\DebugExtension());
        }
    }

    /**
     * Get the TwigManager instance.
     *
     * @param string $mvc_name
     *
     * @return TwigManager
     *
     * @throws Exception
     */
    public static function getInstance(): ?TwigManager
    {
        if (self::$instance == null) {
            $c = __CLASS__;
            self::$instance = new $c();
        }

        return self::$instance;
    }

    private function addDefaultPaths($templateName)
    {
        $templatePath = $templateName ?? getTemplate();
        $defaultPaths = [
            _adm_ . "/views",
            _lms_ . "/views",
            _lms_ . "/admin/views",
            _templates_ . "/" . $templatePath . "/layout",
        ];

        foreach ($defaultPaths as $path) {
            if (file_exists($path)) {
                $this->addPathInLoader($path);
            }
        }
    }

    public function addPathInLoader($view_path)
    {
        $this->twig->getLoader()->addPath($view_path);
    }

    public function addExtension(ExtensionInterface $extension)
    {
        $this->twig->addExtension($extension);
    }

    public function addGlobal($key, $value)
    {
        $this->twig->addGlobal($key, $value);
    }

    /**
     * @throws RuntimeError
     * @throws SyntaxError
     * @throws LoaderError
     */
    public function render(
        $view_name,
        $data_for_view,
        $view_path = null
    ): string {
        if (
            !empty($view_path) &&
            !$this->twig->getLoader()->exists($view_name)
        ) {
            $this->twig->getLoader()->addPath($view_path);
        }

        return $this->twig->render($view_name, $data_for_view);
    }

    public static function getCacheDir(): string
    {
        return _files_ . "/cache/twig/";
    }
}
