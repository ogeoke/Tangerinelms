<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Welcome\WelcomeContent;

/**
 * Contents > Welcome Page: edits the learner Welcome tab (heading, greeting, body, image, sign-off, buttons) per
 * language for the current tenant. A language with nothing saved yet opens prefilled from the home web page.
 */
class WelcomepageAdmController extends AdmController
{
    private const FLASH = 'welcomepage_flash';
    private const LIMITS = ['heading' => 255, 'greeting' => 255, 'signoff' => 255, 'button1_label' => 100, 'button1_url' => 500, 'button2_label' => 100, 'button2_url' => 500];

    protected array $permissions = [];

    public function init()
    {
        parent::init();
        $this->requireLogin();
        if (is1Gov()) { // 1Gov has no Welcome page: its menu entry and landing option are hidden too
            http_response_code(404);
            accessDenied();
        }
        $this->permissions = [
            'view' => checkPerm('view', true, 'welcomepage', 'framework'),
            'mod' => checkPerm('mod', true, 'welcomepage', 'framework'),
        ];
        if (!$this->permissions['view']) {
            http_response_code(403);
            accessDenied();
        }
    }

    public function show()
    {
        $lang = $this->language();
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $flash = $session->get(self::FLASH);
        if ($flash !== null) {
            $session->remove(self::FLASH);
            $session->save();
        }
        $flash = is_array($flash) ? $flash : [];

        $saved = WelcomeContent::find($lang);
        $data = $flash['old'] ?? $saved ?? WelcomeContent::importFromWebpage($lang);

        $this->render('show', [
            'lang' => $lang,
            'languages' => \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode(),
            'data' => $data,
            'imageUrl' => WelcomeContent::imageUrl((string) ($data['image'] ?? '')),
            'isSaved' => $saved !== null,
            'canEdit' => $this->permissions['mod'],
            'errors' => $flash['errors'] ?? [],
            'notice' => (string) ($flash['notice'] ?? ''),
        ]);
    }

    public function save()
    {
        $lang = $this->language();
        if (!$this->permissions['mod']) {
            $this->back($lang, ['errors' => ["You don't have permission to edit the welcome page."]]);
        }

        $data = [];
        foreach (WelcomeContent::FIELDS as $field) {
            $data[$field] = trim((string) ($_POST[$field] ?? ''));
        }
        $errors = [];
        foreach (self::LIMITS as $field => $max) {
            if (mb_strlen($data[$field]) > $max) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)) . " is longer than $max characters.";
            }
        }
        foreach ([1, 2] as $n) {
            $label = $data["button{$n}_label"];
            $url = $data["button{$n}_url"];
            if (($label === '') !== ($url === '')) {
                $errors[] = "Button $n needs both a label and a link, or neither.";
            } elseif (!WelcomeContent::validUrl($url)) {
                $errors[] = "Button $n link must start with http://, https:// or / (a page on this site).";
            }
        }
        if ($data['heading'] === '' && strip_tags($data['body']) === '') {
            $errors[] = 'Add at least a heading or some body text.';
        }

        // the image is never taken from the form: it is the saved (or imported) one unless replaced or removed
        $current = WelcomeContent::find($lang) ?? WelcomeContent::importFromWebpage($lang);
        $data['image'] = (string) ($current['image'] ?? '');
        if (!empty($_POST['remove_image'])) {
            $data['image'] = '';
        }
        $upload = $_FILES['image_file'] ?? null;
        if (!$errors && $upload && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $stored = $upload['error'] === UPLOAD_ERR_OK ? WelcomeContent::storeImage($upload, $lang) : 'Error: the image upload failed (it may be too large).';
            if (str_starts_with($stored, 'Error:')) {
                $errors[] = substr($stored, 7);
            } else {
                $data['image'] = $stored;
            }
        }

        if ($errors) {
            $this->back($lang, ['errors' => $errors, 'old' => $data]);
        }
        if (!WelcomeContent::save($lang, $data)) {
            $this->back($lang, ['errors' => ['The welcome page could not be saved. Please try again.'], 'old' => $data]);
        }
        $this->back($lang, ['notice' => 'Welcome page saved. Learners now see this content on their Welcome tab.']);
    }

    /** The language being edited: the requested one when it exists, else the platform default. */
    private function language(): string
    {
        $requested = (string) ($_REQUEST['lang'] ?? '');
        $all = \Tangerine365\lib\Tangerine365::langManager()->getAllLangCode();

        return in_array($requested, $all, true) ? $requested : Lang::getDefault();
    }

    private function back(string $lang, array $flash): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set(self::FLASH, $flash);
        $session->save();
        Util::jump_to('index.php?r=adm/welcomepage/show&lang=' . rawurlencode($lang));
    }
}
