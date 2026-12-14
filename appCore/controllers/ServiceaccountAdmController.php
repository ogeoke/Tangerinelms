<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Tangerine365\lib\Audit\AuditLog;
use Tangerine365\lib\ServiceAccount\ServiceOperator;

/**
 * Super-admin page to flag a user as the vendor service account and manage its operators.
 */
class ServiceaccountAdmController extends AdmController
{
    private const FLASH = 'service_account_flash';

    public function init()
    {
        $this->requireGodAdmin();
        if (is1Gov()) { // 1Gov: sign-in is 1Gov SSO, there are no service accounts
            http_response_code(403);
            accessDenied();
        }
        // Operators share the service account, so they must not manage service accounts or operators themselves;
        // only the base account (and other super admins) can.
        if (ServiceOperator::isOperatorSession()) {
            AuditLog::record('Service Account Page Access Denied', [
                'summary' => 'An operator tried to open the Service Account management page',
                'event_type' => 'auth.service_account_page_denied',
                'category' => 'security',
                'result' => AuditLog::RESULT_DENIED,
                'severity' => 'warning',
                'userid' => \Tangerine365\lib\Tangerine365::getAclManager()->relativeId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId()),
            ]);
            http_response_code(403);
            accessDenied();
        }
    }

    /** Lists the accounts, showing (once) the outcome of the action that redirected here. */
    public function show()
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $flash = $session->get(self::FLASH);
        if ($flash !== null) {
            $session->remove(self::FLASH);
            $session->save();
        }
        $flash = is_array($flash) ? $flash : [];
        $this->renderList($flash['errors'] ?? [], $flash['old'] ?? [], (string)($flash['notice'] ?? ''));
    }

    /** Username suggestions for the flag form: super admins only. */
    public function suggestTask()
    {
        $query = trim((string)($_GET['query'] ?? ''));
        header('Content-Type: application/json');
        echo json_encode(['users' => mb_strlen($query) >= 3 ? ServiceOperator::suggestSuperAdmins($query) : []]);
    }

    /** Flag an account; refuses to save unless at least one valid operator comes with it. */
    public function save()
    {
        $username = trim((string)($_POST['userid'] ?? ''));
        $operators = $this->postedOperators();
        $errors = [];

        $user = $username !== '' ? ServiceOperator::findUser($username) : null;
        if (!$user) {
            $errors[] = 'Enter the username of an existing super admin account.';
        } elseif (!ServiceOperator::isSuperAdmin((int)$user['idst'])) {
            $errors[] = 'Only a super admin account can be flagged as a service account.';
        } elseif (!empty($user['is_service_account'])) {
            $errors[] = 'This account is already a service account. Add operators from the list below.';
        }
        // an account that was un-flagged earlier keeps its operators: re-flagging it needs none while it still has an active one
        $existing = $user ? ServiceOperator::activeCount((int)$user['idst']) : 0;
        if (!$operators && !$existing) {
            $errors[] = 'Add at least one operator (name and email) before saving. Without an operator nobody could sign in to the service account.';
        }
        $errors = array_merge($errors, $this->operatorErrors($operators, $user ? (int)$user['idst'] : 0));
        if ($errors) {
            $this->back($errors, ['userid' => $username, 'operators' => $operators]);
            return;
        }

        $idst = (int)$user['idst'];
        $codes = [];
        foreach ($operators as $op) {
            $codes[] = $op + ['code' => ServiceOperator::create($idst, $op['name'], $op['email'])];
        }
        ServiceOperator::setFlag($idst, true);
        $this->audit('Service Account Flagged', 'auth.service_account_flagged', $idst, $user['userid'], [
            'New operators' => implode(', ', array_column($operators, 'name')),
            'Existing active operators kept' => $existing,
        ]);
        if ($codes) {
            $this->renderCodes($user['userid'], $codes);
            return;
        }
        $this->back([], [], 'Service account flagged. Its ' . $existing . ' existing active operator' . ($existing === 1 ? '' : 's') . ' can sign in with their current codes.');
    }

    public function addoperator()
    {
        $idst = (int)($_POST['idst'] ?? 0);
        $operators = $this->postedOperators();
        $errors = $this->operatorErrors($operators, $idst);
        if (!$operators) {
            $errors[] = 'Enter the operator name and email.';
        }
        $account = ServiceOperator::accounts()[$idst] ?? null;
        if (!$account) {
            $errors[] = 'Unknown service account.';
        }
        if ($errors) {
            $this->back($errors);
            return;
        }
        $codes = [];
        foreach ($operators as $op) {
            $codes[] = $op + ['code' => ServiceOperator::create($idst, $op['name'], $op['email'])];
            $this->audit('Service Operator Added', 'auth.service_operator_added', $idst, $account['userid'], ['Operator' => $op['name'], 'Email' => $op['email']]);
        }
        $this->renderCodes($account['userid'], $codes);
    }

    public function deactivate()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        if (!$account) {
            $this->back(['Unknown operator.']);
            return;
        }
        if ($account['flagged'] && ServiceOperator::activeCount($idst) <= 1) {
            $this->back(['A service account needs at least one active operator. Add another one first, or remove the service account flag.']);
            return;
        }
        ServiceOperator::deactivate($idOperator);
        $this->audit('Service Operator Deactivated', 'auth.service_operator_deactivated', $idst, $account['userid'], ['Operator ID' => $idOperator]);
        $this->back([], [], 'Operator deactivated.');
    }

    public function activate()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        if (!$account) {
            $this->back(['Unknown operator.']);
            return;
        }
        ServiceOperator::activate($idOperator);
        $this->audit('Service Operator Activated', 'auth.service_operator_activated', $idst, $account['userid'], ['Operator ID' => $idOperator]);
        $this->back([], [], 'Operator activated.');
    }

    /** Issues a new code for an operator (e.g. a lost or leaked one); shown once, like the first code. */
    public function regenerate()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        $operator = null;
        foreach (($account['operators'] ?? []) as $o) {
            if ((int)$o['id_operator'] === $idOperator) {
                $operator = $o;
            }
        }
        $code = $operator ? ServiceOperator::regenerate($idOperator) : null;
        if ($code === null) {
            $this->back(['Unknown operator.']);
            return;
        }
        $this->audit('Service Operator Code Regenerated', 'auth.service_operator_code_regenerated', $idst, $account['userid'], [
            'Operator' => $operator['name'],
            'Email' => $operator['email'],
            'Operator ID' => $idOperator,
        ]);
        $this->renderCodes($account['userid'], [['name' => $operator['name'], 'email' => $operator['email'], 'code' => $code]], true);
    }

    public function deleteoperator()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        if (!$account) {
            $this->back(['Unknown operator.']);
            return;
        }
        $operator = null;
        foreach ($account['operators'] as $o) {
            if ((int)$o['id_operator'] === $idOperator) {
                $operator = $o;
            }
        }
        // same rule as deactivating: a flagged account must keep at least one active operator (an un-flagged one may be emptied)
        if ($account['flagged'] && ServiceOperator::isActive($idOperator) && ServiceOperator::activeCount($idst) <= 1) {
            $this->back(['A service account needs at least one active operator. Add another one first, or remove the service account flag.']);
            return;
        }
        ServiceOperator::delete($idOperator);
        $this->audit('Service Operator Deleted', 'auth.service_operator_deleted', $idst, $account['userid'], [
            'Operator' => $operator['name'] ?? '',
            'Email' => $operator['email'] ?? '',
            'Operator ID' => $idOperator,
        ]);
        $this->back([], [], 'Operator deleted.');
    }

    public function unflag()
    {
        $idst = (int)($_POST['idst'] ?? 0);
        $account = ServiceOperator::accounts()[$idst] ?? null;
        if (!$account || !$account['flagged']) {
            $this->back([$account ? 'This account is not flagged.' : 'Unknown service account.']);
            return;
        }
        ServiceOperator::setFlag($idst, false);
        $this->audit('Service Account Unflagged', 'auth.service_account_unflagged', $idst, $account['userid']);
        $this->back([], [], $account['operators']
            ? 'Service account flag removed. Its operators are kept and it stays in the list, so you can restore the flag.'
            : 'Service account flag removed.');
    }

    /** Puts the flag back on a listed (un-flagged) account that still has an active operator. */
    public function restore()
    {
        $idst = (int)($_POST['idst'] ?? 0);
        $account = ServiceOperator::accounts()[$idst] ?? null;
        if (!$account) {
            $this->back(['Unknown service account.']);
            return;
        }
        if ($account['flagged']) {
            $this->back(['This account is already flagged.']);
            return;
        }
        if (!ServiceOperator::isSuperAdmin($idst)) {
            $this->back(['Only a super admin account can be flagged as a service account.']);
            return;
        }
        $active = ServiceOperator::activeCount($idst);
        if (!$active) {
            $this->back(['Activate or add an operator first: a flagged service account needs at least one active operator.']);
            return;
        }
        ServiceOperator::setFlag($idst, true);
        $this->audit('Service Account Flagged', 'auth.service_account_flagged', $idst, $account['userid'], ['Restored' => 'yes', 'Existing active operators kept' => $active]);
        $this->back([], [], 'Service account flag restored. Its ' . $active . ' active operator' . ($active === 1 ? '' : 's') . ' can sign in with their current codes.');
    }

    /** @return array<int,array{name:string,email:string}> complete rows only */
    private function postedOperators(): array
    {
        $names = (array)($_POST['op_name'] ?? []);
        $emails = (array)($_POST['op_email'] ?? []);
        $rows = [];
        foreach ($names as $i => $name) {
            $name = trim(stripslashes((string)$name)); // the input filter adds slashes: O\'Neil
            $email = trim((string)($emails[$i] ?? ''));
            if ($name !== '' || $email !== '') {
                $rows[] = ['name' => mb_substr($name, 0, 255), 'email' => mb_substr($email, 0, 255)];
            }
        }

        return $rows;
    }

    private function operatorErrors(array $operators, int $idst = 0): array
    {
        $errors = [];
        $seen = [];
        foreach ($operators as $op) {
            $email = strtolower($op['email']);
            if ($op['name'] === '' || !filter_var($op['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Each operator needs a name and a valid email (' . ($op['name'] ?: $op['email']) . ').';
            } elseif (isset($seen[$email]) || ($idst && ServiceOperator::emailTaken($idst, $op['email']))) {
                $errors[] = 'Duplicate operator email: ' . $op['email'];
            }
            $seen[$email] = true;
        }

        return $errors;
    }

    private function audit(string $action, string $eventType, int $idst, string $userid, array $context = []): void
    {
        $actor = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId(\Tangerine365\lib\Tangerine365User::getCurrentUser()->getUserId());
        AuditLog::record($action, [
            'summary' => $action . ': ' . \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($userid),
            'event_type' => $eventType,
            'category' => 'security',
            'resource' => AuditLog::resource('user', $idst, \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($userid)),
            'context' => $context,
            'userid' => $actor,
        ]);
    }

    /**
     * Post/Redirect/Get: keep the outcome (errors, submitted values, notice; never a code) for one request and send the
     * browser back to the list, so refreshing never re-submits the action.
     */
    private function back(array $errors = [], array $old = [], string $notice = ''): void
    {
        $session = \Tangerine365\lib\Session\SessionManager::getInstance()->getSession();
        $session->set(self::FLASH, ['errors' => $errors, 'old' => $old, 'notice' => $notice]);
        $session->save();
        Util::jump_to('index.php?r=adm/serviceaccount/show');
    }

    private function renderList(array $errors = [], array $old = [], string $notice = ''): void
    {
        $this->render('show', ['accounts' => ServiceOperator::accounts(), 'errors' => $errors, 'old' => $old, 'notice' => $notice]);
    }

    /** Emails each operator their new code, then shows the codes once. */
    private function renderCodes(string $userid, array $codes, bool $regenerated = false): void
    {
        // the plaintext codes exist only in this response: keep browsers and proxies from storing it
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }
        $username = \Tangerine365\lib\Tangerine365::getAclManager()->relativeId($userid);
        foreach ($codes as $i => $c) {
            $codes[$i]['emailed'] = ServiceOperator::sendCode($username, $c, $regenerated);
        }
        $this->render('codes', ['userid' => $username, 'codes' => $codes]);
    }
}
