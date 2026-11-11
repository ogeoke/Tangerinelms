<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Ebooks\Repository\BookRepository;
use Plugin\Ebooks\Repository\CategoryRepository;
use Plugin\Ebooks\Repository\ProgressRepository;
use Plugin\Ebooks\Service\Assignments;
use Plugin\Ebooks\Service\BookService;
use Plugin\Ebooks\Service\BulkLimit;
use Plugin\Ebooks\Support\Audit;
use Plugin\Ebooks\Support\Csrf;
use Plugin\Ebooks\Support\Files;
use Plugin\Ebooks\Support\Settings;
use Plugin\Ebooks\Support\TenantScope;
use Plugin\Ebooks\Support\Text;

/**
 * The administrator's screens (Admin > Contents > Ebooks) for the books of the administrator's own company.
 * Permissions of the administrator profiles: view (open the screens), manage (add, change, publish and remove books, categories, required reading, settings).
 * Everything is limited to the tenant of the signed-in administrator by the repositories.
 */
class EbooksAdmController extends AdmController
{
    public $name = 'ebooks';

    private const SETTINGS = ['ebooks_enabled' => 'enum', 'ebooks_max_mb' => 'mb', 'ebooks_storage_mb' => 'space', 'ebooks_watermark' => 'enum'];

    public function init()
    {
        \Plugin\Ebooks\Plugin::bootstrap();
        if (!\PluginManager::is_plugin_active('Ebooks')) {
            http_response_code(404);
            exit(Text::t('Ebooks is not available on this site.'));
        }
        if (!checkPerm('view', true, 'ebooks', 'framework')) {
            http_response_code(403);
            exit(Text::t('Access denied.'));
        }
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets/ebooks.css?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/ebooks.css'), true, true);
        \Util::get_js(\Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets/ebooks.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/ebooks.js'), true, true);
    }

    public function viewPath()
    {
        return _plugins_ . '/Ebooks/Features/appCore/views';
    }

    // ---- the books -------------------------------------------------------------------------------

    public function show()
    {
        $status = (string)($_GET['status'] ?? '');
        $this->render('show', [
            'books' => (new BookRepository())->listForAdmin('', $status),
            'categories' => (new CategoryRepository())->all(),
            'filter' => $status,
            'canManage' => $this->can('manage'),
            'enabled' => Settings::enabled(),
            'used' => (new BookRepository())->usedBytes(),
            'quotaMb' => Settings::storageMb(),
            'token' => Csrf::token(),
            'signature' => Csrf::signatureField(),
            'message' => $this->message(),
        ]);
    }

    /** one book: its details and everything an administrator can do with it */
    public function view()
    {
        $id = (int)($_GET['id'] ?? 0);
        $book = null;
        foreach ((new BookRepository())->listForAdmin() as $row) {
            if ((int)$row['id'] === $id) {
                $book = $row;
                break;
            }
        }
        if ($book === null) {
            $this->back('notfound');
        }
        $full = (new BookRepository())->find($id);
        $book['description'] = $full['description'] ?? '';
        $this->render('view', [
            'book' => $book,
            'canManage' => $this->can('manage'),
            'token' => Csrf::token(),
            'signature' => Csrf::signatureField(),
            'message' => $this->message(),
        ]);
    }

    /** the book form: a new one, or ?id=N */
    public function edit()
    {
        $this->need('manage');
        $id = (int)($_GET['id'] ?? 0);
        $book = null;
        if ($id > 0) {
            $book = (new BookRepository())->find($id);
            if ($book === null) {
                $this->back('notfound');
            }
        }
        $this->render('edit', [
            'book' => $book,
            'categories' => (new CategoryRepository())->all(),
            'maxMb' => Settings::maxMb(),
            'watermarkAllowed' => Settings::watermarkAllowed(),
            'token' => Csrf::token(),
            'signature' => Csrf::signatureField(),
            'message' => $this->message(),
            'errors' => [],
            'old' => [],
        ]);
    }

    public function save()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $input = [
            'title' => $_POST['title'] ?? '', 'author' => $_POST['author'] ?? '', 'description' => $_POST['description'] ?? '', 'category_id' => $_POST['category_id'] ?? 0,
            'allow_download' => !empty($_POST['allow_download']), 'watermark' => !empty($_POST['watermark']), 'due_date' => '', 'status' => !empty($_POST['visible']) ? 'published' : 'draft',
        ];
        $file = $_FILES['book_file'] ?? null;
        $cover = $_FILES['cover'] ?? null;
        $service = new BookService();
        $repo = new BookRepository();
        if ($id > 0) {
            $before = $repo->find($id);
            $result = $service->update($id, $input, $file, $cover);
            if ($result['ok'] && !empty($_POST['remove_cover'])) {
                $service->removeCover($id);
            }
        } else {
            $before = null;
            $result = $service->create($input, $file, $cover, $this->userId());
        }
        if (!$result['ok']) {
            $this->render('edit', [
                'book' => $id > 0 ? $before : null,
                'categories' => (new CategoryRepository())->all(),
                'maxMb' => Settings::maxMb(),
                'watermarkAllowed' => Settings::watermarkAllowed(),
                'token' => Csrf::token(),
                'signature' => Csrf::signatureField(),
                'message' => [],
                'errors' => [$result['error']],
                'old' => $input,
            ]);

            return;
        }
        $bookId = (int)$result['id'];
        $book = $repo->find($bookId);
        if ($id > 0) {
            Audit::record('Ebook Updated', 'A book was changed', 'ebooks.book_updated', 'ebook', $bookId, ['Book id' => (string)$bookId, 'File replaced' => !empty($_FILES['book_file']['name']) ? 'yes' : 'no']);
            // a change of the status in the same form
            if ($before !== null && $before['status'] !== $input['status'] && in_array($input['status'], BookRepository::STATUSES, true)) {
                $this->changeStatus($bookId, $input['status']);
            }
        } else {
            Audit::record('Ebook Added', 'A book was added', 'ebooks.book_added', 'ebook', $bookId, ['Book id' => (string)$bookId, 'Format' => (string)($book['format'] ?? ''), 'Size' => Text::size((int)($book['size_bytes'] ?? 0))]);
            if ($input['status'] === 'published') {
                Audit::record('Ebook Published', 'A book was published', 'ebooks.book_published', 'ebook', $bookId, ['Book id' => (string)$bookId]);
            }
        }
        \Util::jump_to('index.php?r=adm/ebooks/show&msg=' . ($id > 0 ? 'saved' : ($input['status'] === 'published' ? 'addedpublished' : 'added')));
    }

    // ---- many books at once ----------------------------------------------------------------------

    /** the screen to add many books: the files are sent one after the other by assets/bulk.js, each to bulkone() */
    public function bulk()
    {
        $this->need('manage');
        $this->render('bulk', [
            'categories' => (new CategoryRepository())->all(),
            'maxMb' => Settings::maxMb(),
            'maxBooks' => BulkLimit::MAX,
            'watermarkAllowed' => Settings::watermarkAllowed(),
            'token' => Csrf::token(),
            'signature' => class_exists('\Util') && method_exists('\Util', 'getSignature') ? (string)\Util::getSignature() : '',
            'bulkJs' => \Tangerine365\lib\Get::rel_path('base') . '/plugins/Ebooks/assets/bulk.js?v=' . (int)filemtime(_plugins_ . '/Ebooks/assets/bulk.js'),
        ]);
    }

    /** POST (one file, answered in JSON): adds one book of a batch */
    public function bulkone()
    {
        if (!Csrf::valid()) {
            $this->json(['ok' => false, 'error' => Text::t('Invalid request. Reload the page and try again.')], 400);
        }
        if (!$this->can('manage')) {
            $this->json(['ok' => false, 'error' => Text::t('Access denied.')], 403);
        }
        $file = $_FILES['book_file'] ?? null;
        if ($file === null) {
            $this->json(['ok' => false, 'error' => Text::t('Choose the book file (PDF or EPUB).')], 422);
        }
        // the most books of one bulk upload (the screen counts too; this holds when it is bypassed)
        if (!isset($_SESSION['ebooks_bulk']) || !is_array($_SESSION['ebooks_bulk'])) {
            $_SESSION['ebooks_bulk'] = [];
        }
        $batch = (string)($_POST['batch'] ?? '');
        if (!BulkLimit::take($_SESSION['ebooks_bulk'], $batch)) {
            $this->json(['ok' => false, 'error' => Text::t('You can add up to {max} books at a time. Start a new bulk upload for the others.', ['{max}' => BulkLimit::MAX])]);
        }
        $status = (string)($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $result = (new BookService())->createFromFile($file, [
            'category_id' => (int)($_POST['category_id'] ?? 0), 'status' => $status, 'allow_download' => !empty($_POST['allow_download']), 'watermark' => !empty($_POST['watermark']),
        ], $this->userId());
        if (!$result['ok']) {
            BulkLimit::release($_SESSION['ebooks_bulk'], $batch);   // a refused file does not use up a place
            $this->json(['ok' => false, 'error' => $result['error'], 'title' => $result['title']]);
        }
        $book = (new BookRepository())->find((int)$result['id']);
        Audit::record('Ebook Added', 'A book was added (many at once)', 'ebooks.book_added', 'ebook', (int)$result['id'], ['Book id' => (string)$result['id'], 'Format' => (string)($book['format'] ?? ''), 'Size' => Text::size((int)($book['size_bytes'] ?? 0)), 'Bulk' => 'yes']);
        if ($status === 'published') {
            Audit::record('Ebook Published', 'A book was published', 'ebooks.book_published', 'ebook', (int)$result['id'], ['Book id' => (string)$result['id']]);
        }
        $this->json(['ok' => true, 'id' => (int)$result['id'], 'title' => $result['title'], 'format' => (string)($book['format'] ?? '')]);
    }

    /** POST: an action on the books ticked in the list: publish, unpublish, category (to the chosen one or none) or remove */
    public function batch()
    {
        $this->need('manage', true);
        $action = (string)($_POST['action'] ?? '');
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', $_POST['ids']) : [];
        if (!in_array($action, ['publish', 'unpublish', 'category', 'delete'], true) || !$ids) {
            $this->back('batchnone');
        }
        $result = (new BookService())->batch($action, $ids, (int)($_POST['category_id'] ?? 0));
        foreach ($result['done'] as $id) {
            if ($action === 'publish') {
                Audit::record('Ebook Published', 'A book was published', 'ebooks.book_published', 'ebook', $id, ['Book id' => (string)$id, 'Batch' => 'yes']);
            } elseif ($action === 'unpublish') {
                Audit::record('Ebook Unpublished', 'A book was taken back to draft', 'ebooks.book_unpublished', 'ebook', $id, ['Book id' => (string)$id, 'Batch' => 'yes']);
            } elseif ($action === 'delete') {
                Audit::record('Ebook Deleted', 'A book was removed', 'ebooks.book_deleted', 'ebook', $id, ['Book id' => (string)$id, 'Batch' => 'yes']);
            } else {
                Audit::record('Ebook Updated', 'The category of a book was changed', 'ebooks.book_updated', 'ebook', $id, ['Book id' => (string)$id, 'Category set' => 'yes', 'Batch' => 'yes']);
            }
        }
        \Util::jump_to('index.php?r=adm/ebooks/show&msg=batchdone&n=' . count($result['done']) . '&s=' . (int)$result['skipped']);
    }

    public function publish()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $this->changeStatus($id, 'published');
        $this->back('published');
    }

    public function unpublish()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $this->changeStatus($id, 'draft');
        $this->back('unpublished');
    }

    public function delete()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        if ((new BookService())->delete($id)) {
            Audit::record('Ebook Deleted', 'A book was removed', 'ebooks.book_deleted', 'ebook', $id, ['Book id' => (string)$id]);
            $this->back('deleted');
        }
        $this->back('notfound');
    }

    // ---- required reading ------------------------------------------------------------------------

    public function assign()
    {
        $this->need('manage');
        $id = (int)($_GET['id'] ?? 0);
        $book = (new BookRepository())->find($id);
        if ($book === null) {
            $this->back('notfound');
        }
        $selection = (new Assignments())->selection($id);
        $this->render('assign', [
            'book' => $book,
            'labels' => $this->selectionLabels($selection),
            'selectorUrl' => 'index.php?r=adm/userselector/show&instance=ebookassign&id=' . $id . '&load=1',
            'readers' => (new ProgressRepository())->readersOf($id),
            'message' => $this->message(),
        ]);
    }

    /** who is reading a book and how far they are */
    public function readers()
    {
        $id = (int)($_GET['id'] ?? 0);
        $book = (new BookRepository())->find($id);
        if ($book === null) {
            $this->back('notfound');
        }
        $this->render('readers', ['book' => $book, 'readers' => (new ProgressRepository())->readersOf($id), 'message' => $this->message()]);
    }

    // ---- the categories --------------------------------------------------------------------------

    public function categories()
    {
        $this->render('categories', [
            'categories' => (new CategoryRepository())->all(),
            'canManage' => $this->can('manage'),
            'token' => Csrf::token(),
            'signature' => Csrf::signatureField(),
            'message' => $this->message(),
        ]);
    }

    public function addcategory()
    {
        $this->need('manage', true);
        $id = (new CategoryRepository())->add((string)($_POST['name'] ?? ''));
        if ($id > 0) {
            Audit::record('Ebook Category Added', 'A category was added', 'ebooks.category_added', 'ebook_category', $id, ['Category id' => (string)$id]);
        }
        $this->backToCategories($id > 0 ? 'categoryadded' : 'categorynotadded');
    }

    public function renamecategory()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $ok = (new CategoryRepository())->rename($id, (string)($_POST['name'] ?? ''));
        if ($ok) {
            Audit::record('Ebook Category Renamed', 'A category was renamed', 'ebooks.category_renamed', 'ebook_category', $id, ['Category id' => (string)$id]);
        }
        $this->backToCategories($ok ? 'categorysaved' : 'categorynotadded');
    }

    public function deletecategory()
    {
        $this->need('manage', true);
        $id = (int)($_POST['id'] ?? 0);
        $repo = new CategoryRepository();
        if ($repo->exists($id)) {
            $repo->delete($id);
            Audit::record('Ebook Category Deleted', 'A category was removed; its books stay without a category', 'ebooks.category_deleted', 'ebook_category', $id, ['Category id' => (string)$id]);
        }
        $this->backToCategories('categorydeleted');
    }

    // ---- settings --------------------------------------------------------------------------------

    public function settings()
    {
        $this->need('manage');
        $this->render('settings', ['values' => $this->settingValues(), 'token' => Csrf::token(), 'signature' => Csrf::signatureField(), 'message' => $this->message()]);
    }

    public function savesettings()
    {
        $this->need('manage', true);
        $clean = [];
        foreach (self::SETTINGS as $name => $kind) {
            $raw = trim((string)($_POST[$name] ?? ''));
            if ($kind === 'enum') {
                $clean[$name] = $raw === 'on' ? 'on' : 'off';
            } elseif ($kind === 'mb') {
                if (!preg_match('/^\d{1,3}$/', $raw) || (int)$raw < 1 || (int)$raw > 500) {
                    \Util::jump_to('index.php?r=adm/ebooks/settings&msg=badsetting');
                }
                $clean[$name] = (string)(int)$raw;
            } else {
                if (!preg_match('/^\d{1,6}$/', $raw)) {
                    \Util::jump_to('index.php?r=adm/ebooks/settings&msg=badsetting');
                }
                $clean[$name] = (string)(int)$raw;
            }
        }
        // nothing is saved unless every value is right
        $before = $this->settingValues();
        foreach ($clean as $name => $value) {
            sql_query("UPDATE core_setting SET param_value = '" . sql_escape_string($value) . "' WHERE param_name = '" . sql_escape_string($name) . "'" . TenantScope::lmsAnd('core_setting'));
        }
        $changes = Audit::diff($before, $clean);
        Audit::record('Ebooks Settings Updated', 'The Ebooks settings were changed', 'ebooks.settings_updated', 'settings', null, ['Settings changed' => (string)count($changes)], 'success', $changes);
        \Util::jump_to('index.php?r=adm/ebooks/settings&msg=settingsaved');
    }

    // ---- files the administrator sees ------------------------------------------------------------

    /** the cover of a book, for the lists (an administrator also sees drafts) */
    public function cover()
    {
        $book = (new BookRepository())->find((int)($_GET['id'] ?? 0));
        if ($book === null || $book['cover_key'] === null || !Files::validKey($book['cover_key'])) {
            http_response_code(404);
            exit(Text::t('Not found.'));
        }
        Files::send(Files::path($book['cover_key']), BookService::coverMime($book['cover_key']), 'cover', false);
    }

    // ---- helpers ---------------------------------------------------------------------------------

    private function changeStatus(int $id, string $status): void
    {
        $repo = new BookRepository();
        $book = $repo->find($id);
        if ($book === null || $book['status'] === $status) {
            return;
        }
        $repo->setStatus($id, $status);
        Audit::record($status === 'published' ? 'Ebook Published' : 'Ebook Unpublished', $status === 'published' ? 'A book was published' : 'A book was taken back to draft', $status === 'published' ? 'ebooks.book_published' : 'ebooks.book_unpublished', 'ebook', $id, ['Book id' => (string)$id]);
    }

    /** @return array [['kind' => string, 'label' => string]] a name for each thing chosen, sorted by kind */
    private function selectionLabels(array $idsts): array
    {
        $out = [];
        $ids = array_values(array_filter(array_map('intval', $idsts)));
        if (!$ids) {
            return $out;
        }
        $in = implode(',', $ids);
        $known = [];
        $r = sql_query('SELECT idst, userid, firstname, lastname FROM core_user WHERE idst IN (' . $in . ')');
        while ($r && ($row = sql_fetch_assoc($r))) {
            $name = trim($row['firstname'] . ' ' . $row['lastname']);
            $out[] = ['kind' => Text::t('Person'), 'label' => $name !== '' ? $name : ltrim((string)$row['userid'], '/')];
            $known[(int)$row['idst']] = true;
        }
        $r = sql_query('SELECT idst, groupid FROM core_group WHERE idst IN (' . $in . ')');
        while ($r && ($row = sql_fetch_assoc($r))) {
            if (isset($known[(int)$row['idst']])) {
                continue;
            }
            $groupId = (string)$row['groupid'];
            if (strpos($groupId, '/framework/level/') === 0) {
                $out[] = ['kind' => Text::t('Level'), 'label' => substr($groupId, strlen('/framework/level/'))];
            } elseif (strpos($groupId, '/fncroles/') === 0) {
                $out[] = ['kind' => Text::t('Role'), 'label' => ltrim(substr($groupId, strlen('/fncroles/')), '/')];
            } elseif (strpos($groupId, '/oc') !== false) {
                $out[] = ['kind' => Text::t('Department'), 'label' => $groupId];
            } else {
                $out[] = ['kind' => Text::t('Group'), 'label' => ltrim($groupId, '/')];
            }
        }
        usort($out, static function (array $a, array $b): int {
            return [$a['kind'], strcasecmp($a['label'], $b['label'])] <=> [$b['kind'], 0];
        });

        return $out;
    }

    private function settingValues(): array
    {
        return ['ebooks_enabled' => Settings::enabled() ? 'on' : 'off', 'ebooks_max_mb' => (string)Settings::maxMb(), 'ebooks_storage_mb' => (string)Settings::storageMb(), 'ebooks_watermark' => Settings::watermarkAllowed() ? 'on' : 'off'];
    }

    private function can(string $permission): bool
    {
        return (bool)checkPerm($permission, true, 'ebooks', 'framework');
    }

    private function need(string $permission, bool $change = false): void
    {
        if (!$this->can($permission)) {
            http_response_code(403);
            exit(Text::t('Access denied.'));
        }
        if ($change && !Csrf::valid()) {
            http_response_code(400);
            exit(Text::t('Invalid request. Go back and try again.'));
        }
    }

    private function userId(): int
    {
        return (int)\Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    private function json(array $data, int $status = 200): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function back(string $msg): void
    {
        \Util::jump_to('index.php?r=adm/ebooks/show&msg=' . $msg);
    }

    private function backToCategories(string $msg): void
    {
        \Util::jump_to('index.php?r=adm/ebooks/categories&msg=' . $msg);
    }

    private function message(): array
    {
        $texts = [
            'added' => Text::t('The book was added. It is a draft until you publish it.'),
            'addedpublished' => Text::t('The book was added and published. Everybody in the company can now see it.'),
            'batchnone' => Text::t('Tick some books and choose an action first.'),
            'saved' => Text::t('The book was saved.'),
            'published' => Text::t('The book is published. Everybody in the company can now see it.'),
            'unpublished' => Text::t('The book is back to draft. Learners no longer see it.'),
            'deleted' => Text::t('The book was removed, with its files and its readers\' progress.'),
            'notfound' => Text::t('That book was not found.'),
            'categoryadded' => Text::t('The category was added.'),
            'categorysaved' => Text::t('The category was saved.'),
            'categorydeleted' => Text::t('The category was removed. Its books stay without a category.'),
            'categorynotadded' => Text::t('The category was not saved: it needs a name that is not used yet.'),
            'settingsaved' => Text::t('The settings were saved.'),
            'badsetting' => Text::t('The settings were not saved: check the numbers.'),
            'refused' => Text::t('The choice could not be saved. You may not choose people outside the part of the company you manage.'),
        ];
        $msg = (string)($_GET['msg'] ?? '');
        if ($msg === 'batchdone') {
            $this->notify(Text::t('Done on {n} book(s). {s} skipped (not found, or already so).', ['{n}' => (int)($_GET['n'] ?? 0), '{s}' => (int)($_GET['s'] ?? 0)]), false);

            return [];
        }
        if ($msg === 'saved' && ($_GET['r'] ?? '') === 'adm/ebooks/assign') {
            $this->notify(Text::t('Required reading was saved.'), false);

            return [];
        }

        if (!isset($texts[$msg])) {
            return [];
        }
        $this->notify($texts[$msg], in_array($msg, ['notfound', 'categorynotadded', 'badsetting', 'refused', 'batchnone'], true));

        return [];
    }

    /** a message in the LMS's own notification (the box that slides in) */
    private function notify(string $text, bool $error): void
    {
        if ($error) {
            \UIFeedback::error($text);
        } else {
            \UIFeedback::info($text);
        }
    }
}
