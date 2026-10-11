<?php

defined('IN_FORMA') or exit('Direct access is forbidden.');

use FormaLms\lib\Audit\AuditLog;
use FormaLms\lib\ServiceAccount\ServiceOperator;

/**
 * Super-admin page to flag a user as the vendor service account and manage its operators.
 */
class ServiceaccountAdmController extends AdmController
{
    public function init()
    {
        $this->requireGodAdmin();
    }

    public function show()
    {
        $this->renderList();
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
        if (!$operators) {
            $errors[] = 'Add at least one operator (name and email) before saving. Without an operator nobody could sign in to the service account.';
        }
        $errors = array_merge($errors, $this->operatorErrors($operators));
        if ($errors) {
            $this->renderList($errors, ['userid' => $username, 'operators' => $operators]);
            return;
        }

        $idst = (int)$user['idst'];
        $codes = [];
        foreach ($operators as $op) {
            $codes[] = $op + ['code' => ServiceOperator::create($idst, $op['name'], $op['email'])];
        }
        ServiceOperator::setFlag($idst, true);
        $this->audit('Service Account Flagged', 'auth.service_account_flagged', $idst, $user['userid'], ['Operators' => implode(', ', array_column($operators, 'name'))]);
        $this->renderCodes($user['userid'], $codes);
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
            $this->renderList($errors);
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
            $this->renderList(['Unknown operator.']);
            return;
        }
        if (ServiceOperator::activeCount($idst) <= 1) {
            $this->renderList(['A service account needs at least one active operator. Add another one first, or remove the service account flag.']);
            return;
        }
        ServiceOperator::deactivate($idOperator);
        $this->audit('Service Operator Deactivated', 'auth.service_operator_deactivated', $idst, $account['userid'], ['Operator ID' => $idOperator]);
        $this->renderList([], [], 'Operator deactivated.');
    }

    public function activate()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        if (!$account) {
            $this->renderList(['Unknown operator.']);
            return;
        }
        ServiceOperator::activate($idOperator);
        $this->audit('Service Operator Activated', 'auth.service_operator_activated', $idst, $account['userid'], ['Operator ID' => $idOperator]);
        $this->renderList([], [], 'Operator activated.');
    }

    public function deleteoperator()
    {
        $idOperator = (int)($_POST['id_operator'] ?? 0);
        $idst = ServiceOperator::operatorAccount($idOperator);
        $account = $idst ? (ServiceOperator::accounts()[$idst] ?? null) : null;
        if (!$account) {
            $this->renderList(['Unknown operator.']);
            return;
        }
        $operator = null;
        foreach ($account['operators'] as $o) {
            if ((int)$o['id_operator'] === $idOperator) {
                $operator = $o;
            }
        }
        // same rule as deactivating: a flagged account must keep at least one active operator
        if (ServiceOperator::isActive($idOperator) && ServiceOperator::activeCount($idst) <= 1) {
            $this->renderList(['A service account needs at least one active operator. Add another one first, or remove the service account flag.']);
            return;
        }
        ServiceOperator::delete($idOperator);
        $this->audit('Service Operator Deleted', 'auth.service_operator_deleted', $idst, $account['userid'], [
            'Operator' => $operator['name'] ?? '',
            'Email' => $operator['email'] ?? '',
            'Operator ID' => $idOperator,
        ]);
        $this->renderList([], [], 'Operator deleted.');
    }

    public function unflag()
    {
        $idst = (int)($_POST['idst'] ?? 0);
        $account = ServiceOperator::accounts()[$idst] ?? null;
        if (!$account) {
            $this->renderList(['Unknown service account.']);
            return;
        }
        ServiceOperator::setFlag($idst, false);
        $this->audit('Service Account Unflagged', 'auth.service_account_unflagged', $idst, $account['userid']);
        $this->renderList([], [], 'Service account flag removed. Its operators are kept.');
    }

    /** @return array<int,array{name:string,email:string}> complete rows only */
    private function postedOperators(): array
    {
        $names = (array)($_POST['op_name'] ?? []);
        $emails = (array)($_POST['op_email'] ?? []);
        $rows = [];
        foreach ($names as $i => $name) {
            $name = trim((string)$name);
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
        $actor = \FormaLms\lib\Forma::getAclManager()->relativeId(\FormaLms\lib\FormaUser::getCurrentUser()->getUserId());
        AuditLog::record($action, [
            'summary' => $action . ': ' . \FormaLms\lib\Forma::getAclManager()->relativeId($userid),
            'event_type' => $eventType,
            'category' => 'security',
            'resource' => AuditLog::resource('user', $idst, \FormaLms\lib\Forma::getAclManager()->relativeId($userid)),
            'context' => $context,
            'userid' => $actor,
        ]);
    }

    private function renderList(array $errors = [], array $old = [], string $notice = ''): void
    {
        $this->render('show', ['accounts' => ServiceOperator::accounts(), 'errors' => $errors, 'old' => $old, 'notice' => $notice]);
    }

    private function renderCodes(string $userid, array $codes): void
    {
        // the plaintext codes exist only in this response: keep browsers and proxies from storing it
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }
        $this->render('codes', ['userid' => \FormaLms\lib\Forma::getAclManager()->relativeId($userid), 'codes' => $codes]);
    }
}
