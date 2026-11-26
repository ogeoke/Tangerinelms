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

// XXX: quest_create
function quest_create($type_quest, $idTest, $back_test)
{
    // question types are plain identifiers (choice, extended_text, ...); anything else never reaches SQL
    if (!preg_match('/^[a-z_]+$/D', (string) $type_quest)) {
        return;
    }
    Util::get_js(Tangerine365\lib\Get::rel_path('base') . '/addons/tiny_mce/forma.js?v=' . filemtime(_base_ . '/addons/tiny_mce/forma.js'), true, true);
    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_lms'] . "_quest_type 
	WHERE type_quest = '" . $type_quest . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

    $quest_obj = new $type_class(0);
    $quest_obj->create($idTest, $back_test);
    $GLOBALS['page']->add('
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            document.addEventListener("click", (e) => {
                if (e.target.matches("#addAnswer")) {
                    const tpl = document.getElementById("answerTemplate");
                    if (!tpl) return;
            
                    const tbody = document.querySelector(".test_answer tbody");
                    if (!tbody) return;

                    const template = tpl.content.cloneNode(true);

                    const rows = tbody.querySelectorAll(".line_answer");
                    const newIndex = rows.length;

                    template.querySelectorAll("label").forEach(label => {
                        label.textContent = label.textContent.replace(/\d+$/, newIndex + 1);
                    });

                    template.querySelectorAll("textarea").forEach((ta, idx) => {
                        ta.id = ta.id.replace(/\d+$/, newIndex);
                        ta.name = ta.name.replace(/\d+/, newIndex);
                    });
                    
                    tbody.appendChild(template);
                    
                    const numField = document.querySelector("[name=\'num_answer\']");
                    if (numField) numField.value = newIndex + 1;
                    
                    initTinyMCEAll();
                }

                if (e.target.matches("#removeAnswer")){
                    const tbody = document.querySelector(".test_answer tbody");
                    if (!tbody) return;

                    const rows = tbody.querySelectorAll(".line_answer");
                    if (rows.length > 2){
                        rows[rows.length - 1].querySelectorAll("textarea").forEach(el => tinymce.remove(el));
                        rows[rows.length - 1].remove();

                        const numField = document.querySelector("[name=\'num_answer\']");
                        if (numField) {
                            let count = parseInt(numField.value || 1);
                            if (count > 1) numField.value = count - 1;
                        }
                    }else {
                        LMSNotification.error("You must have at least one answer!");
                    }
                }
            });
        });
    </script>','scripts');
}

// XXX: quest_edit
function quest_edit($type_quest, $idQuest, $back_test)
{
    // question types are plain identifiers (choice, extended_text, ...); anything else never reaches SQL
    if (!preg_match('/^[a-z_]+$/D', (string) $type_quest)) {
        return;
    }
    $re_quest = sql_query('
	SELECT type_file, type_class 
	FROM ' . $GLOBALS['prefix_lms'] . "_quest_type 
	WHERE type_quest = '" . $type_quest . "'");
    if (!sql_num_rows($re_quest)) {
        return;
    }
    list($type_file, $type_class) = sql_fetch_row($re_quest);

    require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

    $quest_obj = new $type_class($idQuest);

    $quest_obj->edit($back_test);
}

// XXX: switch
$op = !empty($GLOBALS['op']) ? $GLOBALS['op'] : importVar('op');
switch ($op) {
    case 'create':
        $type_quest = importVar('type_quest');
        $idTest = importVar('idTest', true, 0);
        $back_test = urldecode(importVar('back_test'));

        quest_create($type_quest, $idTest, $back_test);
     break;
    case 'edit':
        $type_quest = importVar('type_quest');
        $idQuest = importVar('idQuest', true, 0);
        $back_test = urldecode(importVar('back_test'));

        quest_edit($type_quest, $idQuest, $back_test);
     break;
    case 'quest_download':
        $type_quest = importVar('type_quest');
        $id_quest = importVar('id_quest', true, 0);
        $id_track = importVar('id_track', true, 0);

        $re_quest = sql_query('
		SELECT type_file, type_class 
		FROM ' . $GLOBALS['prefix_lms'] . "_quest_type 
		WHERE type_quest = '" . $type_quest . "'");
        if (!sql_num_rows($re_quest)) {
            return;
        }
        list($type_file, $type_class) = sql_fetch_row($re_quest);

        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/modules/question/' . $type_file);

        $quest_obj = new $type_class($id_quest);

        $quest_obj->download($id_track);
     break;
}
