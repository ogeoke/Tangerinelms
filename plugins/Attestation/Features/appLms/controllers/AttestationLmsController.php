<?php

/*
 * Attestation pages.
 *   Teacher Area (permission attestation/mod in the current course): manage, edit, save, delete, preview,
 *   learners, record, export, exempt, revoke
 *   Learner: show, submit
 */

defined('IN_TANGERINE365') or exit('Direct access is forbidden');

require_once _plugins_ . '/Attestation/Features/lib/lib.attestation.php';

use Plugin\Attestation\Attestation;

class AttestationLmsController extends LmsController
{
    public function viewPath()
    {
        return _plugins_ . '/Attestation/Features/appLms/views';
    }

    // ------------------------------------------------------------ Teacher Area

    public function manage()
    {
        $idCourse = $this->staffCourse();
        $attestations = Attestation::forCourse($idCourse);
        foreach ($attestations as &$a) {
            $a['states'] = array_count_values(array_column(Attestation::learners($a), 'state'));
            $a['can_delete'] = !Attestation::hasSubmissions((int) $a['id']);
        }
        unset($a);
        $this->page('manage', ['attestations' => $attestations,
            'sent' => (int) \Tangerine365\lib\Get::req('sent', DOTY_INT, 0), 'failed' => (int) \Tangerine365\lib\Get::req('failed', DOTY_INT, 0)]);
    }

    public function edit()
    {
        $idCourse = $this->staffCourse();
        $id = (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $current = $id > 0 ? $this->attestation($idCourse, $id) : null;
        $this->form($current, $current ? $current + ['ask_completed' => (int) Attestation::asksCompleted($current)] : [
            'type' => 'understanding', 'placement' => 'end', 'id_org' => null, 'title' => '', 'statement' => '', 'response_type' => 'checkbox',
            'accept_label' => 'Submit attestation', 'decline_label' => 'Decline', 'require_full_name' => 0, 'enabled' => 0,
            'mandatory' => 1, 'block_progress' => 0, 'block_completion' => 1, 'block_certificate' => 1, 'allow_resubmission' => 0,
            'notify_decline' => 1, 'valid_from' => null, 'valid_months' => 0, 'renew_on' => null, 'ask_completed' => 1,
        ]);
    }

    public function save()
    {
        $idCourse = $this->staffCourse();
        $this->guardPost();
        $id = $this->posted('id');
        $current = $id > 0 ? $this->attestation($idCourse, $id) : null;

        $data = ['statement' => Attestation::cleanStatement(stripslashes((string) ($_POST['statement'] ?? '')))];
        foreach (['title', 'type', 'placement', 'response_type', 'accept_label', 'decline_label'] as $field) {
            $data[$field] = Attestation::plain($_POST[$field] ?? '');
        }
        foreach (['require_full_name', 'enabled', 'ask_completed', 'email_completed', 'mandatory', 'block_progress', 'block_completion', 'block_certificate', 'allow_resubmission', 'notify_decline'] as $field) {
            $data[$field] = empty($_POST[$field]) ? 0 : 1;
        }
        foreach (['valid_from', 'renew_on'] as $field) {
            $data[$field] = Attestation::plain($_POST[$field] ?? '') ?: null;
        }
        $data['valid_months'] = $this->posted('valid_months');
        $data['id_org'] = $this->posted('id_org') ?: null;

        $errors = Attestation::validate($data, Attestation::objects($idCourse));
        if ($current && (int) ($_POST['version'] ?? 0) !== (int) $current['version']) {
            $errors[] = 'Someone else published a new version while you were editing. Open the attestation again to change it.';
        }
        $saved = $errors ? 0 : Attestation::save($idCourse, $current, $data, !empty($_POST['reattest']), $this->userId());
        if (!$errors && !$saved) {
            $errors[] = 'The attestation could not be saved. Please try again.';
        }
        if ($errors) {
            $this->form($current, $data + ['id' => $id], $errors);

            return;
        }
        if ($data['email_completed'] && $data['ask_completed'] && $data['enabled']) {
            $a = Attestation::find($saved, $idCourse);
            if (!Attestation::applies($a)) {
                $this->back('manage', 'emaillater');
            }
            [$sent, $failed] = Attestation::emailCompleted($a);
            $this->back('manage', "emailed&sent=$sent&failed=$failed");
        }
        $this->back('manage', 'saved');
    }

    public function delete()
    {
        $idCourse = $this->staffCourse();
        $this->guardPost();
        $deleted = Attestation::delete($this->attestation($idCourse, $this->posted('id')));
        $this->back('manage', $deleted ? 'deleted' : 'in_use');
    }

    public function preview()
    {
        $idCourse = $this->staffCourse();
        $a = $this->attestation($idCourse, (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $this->page('answer', [
            'a' => $a + ['state' => 'pending', 'submission' => null, 'satisfied' => false],
            'person' => Attestation::person($this->userId()), 'course' => Attestation::course($idCourse),
            'error' => '', 'typed' => '', 'blocking' => false, 'idCourse' => $idCourse, 'idItem' => 0, 'preview' => true, 'courseUrl' => '',
        ]);
    }

    public function learners()
    {
        $idCourse = $this->staffCourse();
        $a = $this->attestation($idCourse, (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $this->learnersPage($a);
    }

    public function record()
    {
        $idCourse = $this->staffCourse();
        $a = $this->attestation($idCourse, (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        $idUser = (int) \Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
        $history = Attestation::history((int) $a['id'], $idUser);
        $this->page('record', ['a' => $a, 'history' => $history, 'back' => 'index.php?r=lms/attestation/learners&id=' . (int) $a['id']]);
    }

    /** Downloads the learners (format xlsx, pdf or html) or, with id_user, that learner's record as a PDF. */
    public function export()
    {
        $idCourse = $this->staffCourse();
        $a = $this->attestation($idCourse, (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0));
        require_once _base_ . '/lib/lib.download.php';

        $idUser = (int) \Tangerine365\lib\Get::req('id_user', DOTY_INT, 0);
        if ($idUser > 0) {
            $history = Attestation::history((int) $a['id'], $idUser);
            if (!$history) {
                Util::jump_to('index.php?r=lms/attestation/record&id=' . (int) $a['id'] . '&id_user=' . $idUser);
            }
            sendStrAsFile(Attestation::recordPdf($history), $this->fileName($a['title'] . ' ' . $history[0]['username'], 'pdf'));
        }

        $table = Attestation::learnersTable($a, Attestation::learners($a));
        switch (\Tangerine365\lib\Get::req('format', DOTY_ALPHANUM, '')) {
            case 'xlsx':
                require_once _lms_ . '/lib/lib.xlsx.php';
                sendStrAsFile(report_html_to_xlsx($table, $a['title']), $this->fileName($a['title'], 'xlsx'));
                break;
            case 'pdf':
                require_once _lms_ . '/admin/modules/report/report_pdf.php';
                // nobr: TCPDF would cut a row in two at the end of a page
                $pdf = ReportPdf::fromHtml(str_replace('<tr>', '<tr nobr="true">', $table), $a['title'], false);
                if ($pdf === false) {
                    $this->learnersPage($a, 'This course has too many learners for a PDF. Download the Excel file instead.');

                    return;
                }
                sendStrAsFile($pdf, $this->fileName($a['title'], 'pdf'));
                break;
            case 'html':
                sendStrAsFile('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . htmlspecialchars($a['title'], ENT_QUOTES, 'UTF-8') . '</title><style>'
                    . 'body{font:14px/1.5 system-ui,sans-serif;margin:2rem}table{border-collapse:collapse;width:100%}caption{text-align:left;font-weight:600;margin-bottom:1rem}'
                    . 'th,td{border:1px solid #cbd5e1;padding:.5rem;text-align:left}th{background:#f1f5f9}</style></head><body>' . $table . '</body></html>', $this->fileName($a['title'], 'html'));
        }
        Util::jump_to('index.php?r=lms/attestation/learners&id=' . (int) $a['id']);
    }

    public function exempt()
    {
        $this->exemption(function (array $a, int $idUser) {
            return Attestation::exempt($a, $idUser, Attestation::plain($_POST['reason'] ?? ''), $this->userId());
        });
    }

    public function revoke()
    {
        $this->exemption(function (array $a, int $idUser) {
            Attestation::revokeExemption($a, $idUser, $this->userId());

            return '';
        });
    }

    // ----------------------------------------------------------------- learner

    /** What the learner has to answer next; when there is nothing, the list of their attestations in the course. */
    public function show()
    {
        $idCourse = $this->learnerCourse();
        $mine = Attestation::forLearner($idCourse, $this->userId());
        $idAgain = (int) \Tangerine365\lib\Get::req('id', DOTY_INT, 0);
        $next = Attestation::nextDue($mine);
        foreach ($mine as $a) {
            if ((int) $a['id'] === $idAgain && Attestation::canAnswer($a)) {
                $next = $a;
            }
        }
        $this->learnerPage($idCourse, $mine, $next);
    }

    public function submit()
    {
        $idCourse = $this->learnerCourse();
        $this->guardPost();
        $id = $this->posted('id');
        $decision = isset($_POST['accept']) ? 'accepted' : (isset($_POST['decline']) ? 'declined' : '');
        $typed = Attestation::plain($_POST['typed_name'] ?? '');
        $error = Attestation::submit($idCourse, $id, $this->userId(), $decision, (string) ($_POST['hash'] ?? ''), !empty($_POST['confirm']), $typed);

        $mine = Attestation::forLearner($idCourse, $this->userId());
        if ($error !== '') {
            $again = array_values(array_filter($mine, static fn ($a) => (int) $a['id'] === $id && Attestation::canAnswer($a)));
            $this->learnerPage($idCourse, $mine, $again[0] ?? null, $error, $typed);

            return;
        }
        // redirect after the post, so a reload cannot submit twice
        $next = Attestation::nextDue($mine);
        $answered = array_values(array_filter($mine, static fn ($a) => (int) $a['id'] === $id))[0] ?? null;
        // back to the learning object they were opening; if something else is needed first, they are asked on the way
        if ($decision === 'accepted' && ($this->idItem() > 0 || ($next === null && $answered && $answered['placement'] === 'start'))) {
            Util::jump_to($this->courseUrl($idCourse));
        }
        Util::jump_to('index.php?r=lms/attestation/show&id_course=' . $idCourse . '&res=' . $decision . ($decision === 'declined' ? '&id=' . $id : '') . ($this->idItem() ? '&id_item=' . $this->idItem() : ''));
    }

    // ----------------------------------------------------------------- helpers

    private function userId(): int
    {
        return (int) \Tangerine365\lib\Tangerine365User::getCurrentUser()->getIdSt();
    }

    private function posted(string $field): int
    {
        return max(0, (int) ($_POST[$field] ?? 0));
    }

    private function idItem(): int
    {
        return max(0, (int) ($_REQUEST['id_item'] ?? 0));
    }

    /** The course the teacher is in. Read from the session only: checkPerm() alone would accept a course_id in the request. */
    private function staffCourse(): int
    {
        $idCourse = (int) $this->session->get('idCourse');
        if ($idCourse <= 0 || !\Tangerine365\lib\Tangerine365User::getCurrentUser()->matchUserRole("/lms/course/private/$idCourse/attestation/mod")) {
            accessDenied();
            exit;
        }

        return $idCourse;
    }

    /** Learners reach their page before the course opens, so it takes the course from the request; enrolment is checked. */
    private function learnerCourse(): int
    {
        $idCourse = (int) \Tangerine365\lib\Get::req('id_course', DOTY_INT, 0) ?: (int) $this->session->get('idCourse');
        $enrolment = $idCourse > 0 ? Attestation::enrolment($idCourse, $this->userId()) : null;
        if (!$enrolment || (int) $enrolment['waiting'] === 1) {
            accessDenied();
            exit;
        }

        return $idCourse;
    }

    private function attestation(int $idCourse, int $id): array
    {
        $a = Attestation::find($id, $idCourse);
        if ($a === null) {
            $this->back('manage', 'missing');
        }

        return $a;
    }

    private function guardPost(): void
    {
        $signature = (string) $this->session->get('mdsign');
        $sent = $_POST['authentic_request'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $signature === '' || !is_string($sent) || !hash_equals($signature, $sent)) {
            http_response_code(403);
            accessDenied();
            exit;
        }
    }

    private function back(string $task, string $result): void
    {
        Util::jump_to('index.php?r=lms/attestation/' . $task . '&res=' . $result);
    }

    private function fileName(string $name, string $extension): string
    {
        return (trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-') ?: 'attestation') . '-' . date('Y-m-d') . '.' . $extension;
    }

    private function courseUrl(int $idCourse): string
    {
        return $this->idItem() > 0
            ? 'index.php?modname=organization&op=custom_playitem&id_item=' . $this->idItem()
            : 'index.php?modname=course&op=aula&idCourse=' . $idCourse;
    }

    private function exemption(callable $change): void
    {
        $idCourse = $this->staffCourse();
        $this->guardPost();
        $a = $this->attestation($idCourse, $this->posted('id'));
        if (!Attestation::canExempt()) {
            accessDenied();
            exit;
        }
        $error = $change($a, $this->posted('id_user'));
        if ($error !== '') {
            $this->learnersPage($a, $error);

            return;
        }
        Util::jump_to('index.php?r=lms/attestation/learners&id=' . (int) $a['id'] . '&res=saved');
    }

    private function learnersPage(array $a, string $error = ''): void
    {
        $this->page('learners', ['a' => $a, 'learners' => Attestation::learners($a), 'canExempt' => Attestation::canExempt(), 'error' => $error]);
    }

    private function form(?array $current, array $data, array $errors = []): void
    {
        $this->page('edit', [
            'objects' => Attestation::objects((int) $this->session->get('idCourse')),
            'a' => $data, 'errors' => $errors, 'id' => $current ? (int) $current['id'] : 0, 'version' => $current ? (int) $current['version'] : 0,
            'answered' => $current && Attestation::hasSubmissions((int) $current['id'], (int) $current['version']),
        ]);
    }

    private function learnerPage(int $idCourse, array $mine, ?array $next, string $error = '', string $typed = ''): void
    {
        if ($next !== null) {
            $this->page('answer', [
                'a' => $next, 'person' => Attestation::person($this->userId()), 'course' => Attestation::course($idCourse), 'error' => $error,
                'typed' => $typed, 'blocking' => Attestation::blocks($next), 'idCourse' => $idCourse, 'idItem' => $this->idItem(), 'preview' => false,
                'courseUrl' => $this->courseUrl($idCourse),
            ]);

            return;
        }
        $this->page('mine', ['mine' => $mine, 'course' => Attestation::course($idCourse), 'error' => $error, 'idCourse' => $idCourse, 'courseUrl' => $this->courseUrl($idCourse)]);
    }

    private function page(string $view, array $data): void
    {
        $file = _plugins_ . '/Attestation/assets/attestation.css';
        $data['h'] = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $data['signature'] = Util::getSignature();
        $data['res'] = (string) \Tangerine365\lib\Get::req('res', DOTY_ALPHANUM, '');
        echo '<link rel="stylesheet" href="' . \Tangerine365\lib\Get::rel_path('plugins') . '/Attestation/assets/attestation.css?v=' . filemtime($file) . '">';
        $this->render($view, $data);
    }
}
