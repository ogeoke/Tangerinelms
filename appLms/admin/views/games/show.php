<?php
echo getContentHeader(Lang::t('_CONTEST', 'games'), [
    ['label' => 'E-learning'],
    ['label' => Lang::t('_CONTEST', 'games')]
]);
?>
<div class="std_block">
<?php

$_columns = [
    ['key' => 'title', 'label' => Lang::t('_TITLE', 'games'), 'sortable' => true],
    ['key' => 'description', 'label' => Lang::t('_DESCRIPTION', 'games'), 'sortable' => true],
    ['key' => 'start_date', 'label' => Lang::t('_START_DATE', 'games'), 'sortable' => true, 'className' => 'image'],
    ['key' => 'end_date', 'label' => Lang::t('_DATE_END', 'games'), 'sortable' => true, 'className' => 'image'],
    ['key' => 'type_of', 'label' => Lang::t('_TYPE', 'games'), 'sortable' => true, 'className' => 'image'],
];

if ($permissions['mod']) {
    $_columns[] = [
        'key' => 'categorize',
        'label' => '<i data-lucide="tags" title="' . Lang::t('_CATEGORIZE', 'kb') . '"></i>',
        'className' => 'img-cell'
    ];
}

if ($permissions['subscribe']) {
    $_columns[] = [
        'key' => 'user',
        'label' => '<i data-lucide="user-plus" title="' . Lang::t('_ASSIGN_USERS', 'games') . '"></i>',
        'className' => 'img-cell'
    ];
}

if ($permissions['mod']) {
    $_columns[] = [
        'key' => 'edit',
        'label' => '<i data-lucide="pencil" title="' . Lang::t('_MOD', 'games') . '"></i>',
        'className' => 'img-cell'
    ];
}

if ($permissions['del']) {
    $_columns[] = [
        'key' => 'del',
        'label' => '<i data-lucide="trash-2" title="' . Lang::t('_DEL', 'games') . '"></i>',
        'formatter' => 'doceboDelete',
        'className' => 'img-cell'
    ];
}

$_params = [
    'id' => 'edition_table',
    'ajaxUrl' => 'ajax.adm_server.php?r=alms/games/getlist',
    'rowsPerPage' => Tangerine365\lib\Get::sett('visuItem', 25),
    'startIndex' => 0,
    'results' => Tangerine365\lib\Get::sett('visuItem', 25),
    'sort' => 'title',
    'dir' => 'asc',
    'columns' => $_columns,
    'fields' => ['id', 'id_game', 'title', 'description', 'start_date', 'end_date', 'type_of', 'categorize', 'id_resource', 'user', 'edit', 'del'],
    'delDisplayField' => 'title',
];

if ($permissions['add']) {
    $_params['rel_actions'] = '<a href="index.php?r=alms/games/add"><i data-lucide="file-plus-2" class="me-1" aria-hidden="true"></i>' . Lang::t('_ADD', 'games') . '</a>';
}


$this->widget('table', $_params);

?>
</div>