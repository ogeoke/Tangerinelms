<?php

cout(
    getContentHeader($cert_name . ':&nbsp;' . Lang::t('_CERTIFICATE_AGGREGATE_ASSOCIATION', 'certificate'), [['label' => 'E-learning'], ['label' => 'Certificates Management'], ['label' => Lang::t('_TITLE_META_CERTIFICATE', 'certificate'), 'url' => 'index.php?r=alms/aggregatedcertificate/show'], ['label' => $cert_name . ':&nbsp;' . Lang::t('_CERTIFICATE_AGGREGATE_ASSOCIATION', 'certificate')]])
);

$op = 'aggregatedcertificate/' . (Tangerine365\lib\Get::req('type_assoc', DOTY_INT) == 0 ? 'associationUsersCourses' : 'associationUsersPath');

cout('<div class="std_block">');

    $user_selection->loadSelector('index.php?r=alms/' . $op,
        false,
        Lang::t('_USER_FOR_META_CERTIFICATE_ASSIGN', 'certificate'),
    true);

cout('</div>');

?>

