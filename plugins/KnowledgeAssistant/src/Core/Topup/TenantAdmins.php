<?php

namespace Plugin\KnowledgeAssistant\Core\Topup;

use Plugin\KnowledgeAssistant\Core\Support\SqlRepository;

/** The e-mail addresses of the administrators of one client (a tenant): the people who are told about its AI allowance and its top-ups. */
class TenantAdmins extends SqlRepository
{
    /** @var callable|null fn(int $tenant): string[], for tests */
    public static $override = null;

    /** the address of one user, '' when there is none */
    public function emailOf(int $idst): string
    {
        $row = $idst > 0 ? $this->row('SELECT email FROM %adm_user WHERE idst = ' . $idst) : null;
        $email = trim((string)($row['email'] ?? ''));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : '';
    }

    /** @return string[] valid addresses, without repeats */
    public function emails(int $tenant): array
    {
        if ($tenant <= 0) {
            return [];
        }
        if (self::$override !== null) {
            return array_values((self::$override)($tenant));
        }
        $groups = [];
        try {
            $acl = \FormaLms\lib\Forma::getAclManager();
            foreach ([ADMIN_GROUP_GODADMIN, ADMIN_GROUP_ADMIN] as $group) {
                $id = (int)$acl->getGroupST($group);
                if ($id > 0) {
                    $groups[] = $id;
                }
            }
        } catch (\Throwable $e) {
            return [];
        }
        if (!$groups) {
            return [];
        }
        $rows = $this->rows('SELECT DISTINCT u.email FROM %adm_user u JOIN %adm_group_members m ON m.idstMember = u.idst WHERE u.tenant_id = ' . $tenant . ' AND u.valid = 1 AND m.idst IN (' . implode(',', $groups) . ")");
        $out = [];
        foreach ($rows as $row) {
            $email = trim((string)($row['email'] ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $out[strtolower($email)] = $email;
            }
        }

        return array_values($out);
    }
}
