<?php
// Usage: php tests/message_ui_test.php
// Checks the new look of the messages (inbox, sent, read, write, delete dialog) in the code: every icon has a description, the delete link keeps the id
// the dialog binds to, nothing of the old red Compose button or the old table is left, the read page has the card, the write buttons put Send first.
$root = dirname(__DIR__);
$lib = file_get_contents($root . '/appCore/lib/lib.message.php');
$events = file_get_contents($root . '/appLms/views/message/_events.php');
$css = file_get_contents($root . '/templates/standard/static/style_override.css');
$failed = 0;
$check = static function (string $name, bool $ok) use (&$failed): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . "\n";
    if (!$ok) {
        ++$failed;
    }
};
$check('inbox and sent: the rows are the new list, the old Folders box and the red Compose button are gone', substr_count($lib, 'class="msg-list"') === 2 && strpos($lib, 'btn btn-danger w-p100') === false && strpos($lib, 'box-title border-0">Folders') === false);
$check('inbox and sent: the folders are tabs, and Compose is a button in the colour of the LMS (forma-button)', strpos($lib, 'class="forma-button msg-compose-btn"') !== false && strpos($lib, 'msg-tabs') !== false);
$check('every icon has a description: read/unread, sent, attachment, delete, priority, compose, tabs', substr_count($lib, 'title="Not read yet"') + substr_count($lib, "'Not read yet'") >= 1 && strpos($lib, 'This message has a file attached') !== false && strpos($lib, 'Delete this message') !== false && strpos($lib, 'Priority of this message') !== false && strpos($lib, 'Write a new message') !== false && strpos($lib, 'The messages you received') !== false && strpos($lib, 'The messages you sent') !== false);
$check('delete: the links keep the ids the confirmation dialog binds to', strpos($lib, "id=\"_del_inbox_' . \$id_mess") !== false && strpos($lib, "id=\"_del_outbox_' . \$id_mess") !== false && strpos($events, "assignDelEvents('inbox_', '_del_inbox_'") !== false);
$check('delete: the dialog is the new one (icon, title, red Delete button)', strpos($events, "'ev-dialog-confirm'") !== false && strpos($events, 'Delete this message?') !== false);
$check('read page: a card with the title, who sent it and when, the text, the file, and the buttons Reply (or Forward) and Back', strpos($lib, 'class="msg-card"') !== false && strpos($lib, 'msg-meta') !== false && strpos($lib, 'msg-attachment') !== false && strpos($lib, 'msg-card-actions') !== false && strpos($lib, 'Back to messages') !== false);
$check('read page: the reply goes to the sender, a message of your own can be forwarded', strpos($lib, "r=message/write&reply_recipients=") !== false && strpos($lib, 'id_forward=$idMessage') !== false);
$check('write page: the page has the new class, the priority label starts with a capital, Send is the first button (Enter sends)', strpos($lib, 'std_block msg-page msg-compose') !== false && strpos($lib, "ucfirst(Lang::t('_PRIORITY'))") !== false && strpos($lib, "Form::getButton('sendbtn', 'send', Lang::t('_SEND'))\n            . Form::getButton('back_recipients'") !== false);
$check('only a message of another priority than normal gets a label', strpos($lib, '(int) $priority === 3 || (int) $priority === 0') !== false);
$check('the styles exist and the braces are balanced', strpos($css, '.msg-row') !== false && strpos($css, '.msg-card') !== false && strpos($css, '.msg-compose') !== false && substr_count($css, '{') === substr_count($css, '}'));
echo $failed === 0 ? "all message page checks passed\n" : "$failed failed\n";
exit($failed === 0 ? 0 : 1);
