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

$title = ['index.php?r=' . $this->link_course . '/show' => Lang::t('_COURSE', 'course'),
                Lang::t('_MULTIPLE_SUBSCRIPTION', 'course'), ];

$user_selector->loadSelector('index.php?r=' . $this->link . '/multiplesubscription',
                                $title,
                                Lang::t('_CHOOSE_SUBSCRIBE', 'subscribe'),
                                true);
