<?php
declare(strict_types=1);
/*
 * KnowledgeAssistant
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

namespace Plugin\KnowledgeAssistant;

class Knowledge{


    public function __construct()
    {
    }

    public function name()
    {
        return Plugin::getName();
    }

}
