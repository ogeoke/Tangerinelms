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

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Class DashboardLms.
 */
class DashboardLms extends Model
{
    /** @var bool|DbConn */
    private $db;

    /** @var DashboardsettingsAdm */
    private $dashboardSettingsModel;

    private $enabledBlocks;

    private array $layouts;

    public function __construct()
    {
        parent::__construct();
        $this->db = \Tangerine365\db\DbConn::getInstance();
        $this->dashboardSettingsModel = new DashboardsettingsAdm();
        $this->layouts = $this->dashboardSettingsModel->getLayouts();
    }

    /**
     * @return mixed
     */
    public function getEnabledBlocks($dashboardId = false)
    {
        $data = [];
        if (false !== $dashboardId && array_key_exists($dashboardId, $this->dashboardSettingsModel->getEnabledBlocks())) {
            $data = $this->dashboardSettingsModel->getEnabledBlocks()[$dashboardId];
        }

        return $data;
    }

    public function getBlocksViewData($dashboardId = false)
    {
        $data = [];
        if (false !== $dashboardId && array_key_exists($dashboardId, $this->dashboardSettingsModel->getEnabledBlocks())) {
            /** @var DashboardBlockLms $enabledBlock */
            foreach ($this->dashboardSettingsModel->getEnabledBlocks()[$dashboardId] as $enabledBlock) {
                if ($enabledBlock->isEnabled()) {
                    $viewData = $enabledBlock->getViewData();
                    $viewname = str_replace('.html.twig','',$viewData['view']);
                    $data[$viewname] = $viewData;
                }
            }
        }
        return $data;
    }

    /**
     * @param string $block
     *
     * @return bool|DashboardBlockLms
     */
    public function getRegisteredBlock($dashboardId, $block)
    {
        if (false !== $dashboardId && array_key_exists($dashboardId, $this->dashboardSettingsModel->getEnabledBlocks())) {
            foreach ($this->dashboardSettingsModel->getEnabledBlocks()[$dashboardId] as $enabledBlock) {
                if (get_class($enabledBlock) === $block) {
                    return $enabledBlock;
                }
            }
        }

        return null;
    }

    public function getDefaultLayout()
    {
        /** @var DashboardLayoutLms $layout */
        foreach ($this->layouts as $layout) {
            if ($layout->isDefault()) {
                return $layout;
            }
        }

        return false;
    }

    /**
     * @return array|mixed
     */
    public function getLayouts()
    {
        return $this->layouts;
    }
}
