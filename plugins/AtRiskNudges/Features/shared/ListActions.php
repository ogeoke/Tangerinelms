<?php

namespace Plugin\AtRiskNudges;

/** The actions both screens share; each controller says who may see what (scope) and where the screen is (route). */
trait ListActions
{
    protected function screen(array $extra = []): void
    {
        $tab = (string)\Tangerine365\lib\Get::req('tab', DOTY_STRING, 'suggested');
        $tab = in_array($tab, ['suggested', 'sent', 'skipped'], true) ? $tab : 'suggested';
        $scope = $this->scope();
        \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/AtRiskNudges/assets/atrisknudges.css?v=' . (int)filemtime(_plugins_ . '/AtRiskNudges/assets/atrisknudges.css'), true, true);
        if (empty($extra['isAdmin']) && !empty($extra['isManager'])) {
            \Util::get_css(\Tangerine365\lib\Get::rel_path('base') . '/plugins/ManagerTools/assets/managertools.css?v=' . (int)filemtime(_plugins_ . '/ManagerTools/assets/managertools.css'), true, true);
        }
        $this->render('show', $extra + [
            'route' => $this->route(), 'tab' => $tab, 'rows' => Nudges::listing($tab, $scope),
            'counts' => ['suggested' => Nudges::count('suggested', $scope), 'sent' => Nudges::count('sent', $scope), 'skipped' => Nudges::count('skipped', $scope)],
            'msg' => (string)\Tangerine365\lib\Get::req('msg', DOTY_STRING, ''), 'n' => (int)\Tangerine365\lib\Get::req('n', DOTY_INT, 0),
        ]);
    }

    protected function requirePost(): void
    {
        if (!Csrf::valid()) {
            http_response_code(403);
            exit('Access denied.');
        }
    }

    protected function back(string $msg, int $n = 0): void
    {
        \Util::jump_to('index.php?r=' . $this->route() . '/show&msg=' . $msg . '&n=' . $n);
        exit;
    }

    public function show()
    {
        $this->screen();
    }

    public function send()
    {
        $this->requirePost();
        $result = Nudges::send((int)($_POST['id'] ?? 0), $this->scope(), Access::userId(), (string)($_POST['subject'] ?? ''), (string)($_POST['message'] ?? ''));
        $this->back($result, 1);
    }

    public function reword()
    {
        $this->requirePost();
        $this->back(Nudges::reword((int)($_POST['id'] ?? 0), $this->scope(), Access::userId()), 1);
    }

    public function sendall()
    {
        $this->requirePost();
        $sent = 0;
        foreach (array_slice(explode(',', (string)($_POST['ids'] ?? '')), 0, 50) as $id) {
            $result = Nudges::send((int)$id, $this->scope(), Access::userId());
            $sent += ($result === 'sent' || $result === 'bell') ? 1 : 0;
        }
        $this->back('many', $sent);
    }

    public function skip()
    {
        $this->requirePost();
        $this->back(Nudges::skip((int)($_POST['id'] ?? 0), $this->scope(), Access::userId()) ? 'skipped' : 'gone');
    }
}
