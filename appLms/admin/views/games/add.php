<?php
echo getContentHeader(Lang::t('_CONTEST', 'games'), [
    ['label' => Lang::t('_CONTEST', 'games'), 'url' => 'index.php?r=alms/games/show'],
    ['label' => Lang::t('_ADD', 'games')]
]);
?>
<div class="std_block">
	<?php
    echo Form::openForm('add_games', 'index.php?r=alms/games/insert', false, false, 'multipart/form-data')
    . Form::getHidden('title', 'title', 255, Tangerine365\lib\Get::req('title', DOTY_MIXED, $data['title']))
    . Form::openElementSpace()
    . Form::getTextfield(Lang::t('_TITLE', 'games'), 'title', 'title', 255, Tangerine365\lib\Get::req('title', DOTY_MIXED, $data['title']))
    . Form::getLineDateLocalField(Lang::t('_START_DATE', 'games'), 'start_date', 'start_date', Tangerine365\lib\Get::req('start_date', DOTY_MIXED, $data['start_date']))
    . Form::getLineDateLocalField(Lang::t('_DATE_END', 'games'), 'end_date', 'end_date', Tangerine365\lib\Get::req('end_date', DOTY_MIXED, $data['end_date']))
    . Form::getRadioSet(Lang::t('_TYPE', 'games'), 'type_of', 'type_of', [
        Lang::t('_LONAME_scormorg', 'storage') => 'scorm',
        ], Tangerine365\lib\Get::req('type_of', DOTY_STRING, $data['type_of']))
    . Form::getRadioSet(Lang::t('_PLAY_CHANCE', 'games'), 'play_chance', 'play_chance', [
        Lang::t('_UNLIMITED', 'games') => 'play_unlimited',
        Lang::t('_ONLY_ONCE', 'games') => 'play_once',
        ], 'play_unlimited')
    . Form::getTextarea(Lang::t('_DESCRIPTION', 'games'), 'description', 'description', Tangerine365\lib\Get::req('description', DOTY_MIXED, $data['description']))
    . Form::closeElementSpace()
    . Form::openButtonSpace()
    . Form::getButton('save', 'save', Lang::t('_SAVE', 'games'))
    . Form::getButton('undo', 'undo', Lang::t('_UNDO', 'games'), 'forma-button forma-button-v1')
    . Form::closeButtonSpace()
    . Form::closeForm();
    ?>
</div>
