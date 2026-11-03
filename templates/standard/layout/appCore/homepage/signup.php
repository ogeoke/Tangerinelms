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

// echo getBackUi('index.php', Lang::t('_BACK', 'standard'));



echo  '
  <div class="auth-page__container">
    <a href="index.php" class="auth-page__logo">
      <img width="100" src="' . Layout::getAppLogo() . '" alt="' . Lang::t('_COMPANY_LOGO', 'standard') . '"/>
    </a>'
  . Form::openForm('register', Tangerine365\lib\Get::rel_path('base') . '/index.php?r=' . _register_)
  . $this->model->getConfirmRegister()
  . '<button class="auth-page__btn"><a style="color: var(--color-secondary-text);" href="./index.php"> ' . Lang::t('_GOTO_LOGIN', 'register') . ' </a></button>'
  . Form::closeForm()
  . '</div>';
