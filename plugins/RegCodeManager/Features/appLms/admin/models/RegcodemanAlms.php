<?php

/*
 * Failmailslogger
 *
 * Copyright (c) 2024 (Zercom Systems)
 * https://zercomsystems.com/
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

defined('IN_FORMA') or exit('Direct access is forbidden.');

class RegcodemanAlms extends Model
{

    protected $mailer;
    protected $acl;
    protected $acl_man;

    public function __construct()
    {
        parent::__construct();
        $this->acl = \FormaLms\lib\Forma::getAcl();
        $this->acl_man = \FormaLms\lib\Forma::getAclManager();
        $this->mailer = \FormaLms\lib\Mailer\FormaMailer::getInstance();
    }

    public function getCodeList($page = 1, $limit = 20)
    {
        $output = [];


        $query = "SELECT id, email, code, used, expires_at, created_at, updated_at FROM core_registration_codes WHERE 1=1";

        $filterQuery = "";

        //Calculate pagination OFFSET and LIMIT
        $limit = max(1, (int)$limit);
        $page = max(1, (int)$page);
        $offset = ($page - 1) * $limit;
        $paginationQuery = sql_get_limit($limit, $offset, true);

        $query .= $filterQuery . ' ORDER BY created_at DESC ' . $paginationQuery;

        $res = sql_query($query);

        if ($res && sql_num_rows($res) > 0) {
            while ($row = sql_fetch_assoc($res)) {
                $output[] = $row;
            }
        }

        //pagination metadata
        $metaQuery = "SELECT COUNT(*) as total FROM core_registration_codes WHERE 1=1 ";
        $metaQuery .= $filterQuery;

        $totalRes = sql_query($metaQuery);
        $total = sql_fetch_assoc($totalRes)['total'];
        $totalPages = ceil($total / $limit);

        return [
            'records' => $output,
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $totalPages,
                'total_records' => $total,
                'limit' => $limit
            ]
        ];
    }

    public function generateCode($email, $sendEmail = false, $expiresAt = null)
    {
        $codeLength = (int) \FormaLms\lib\Get::sett('regcodeman_code_length', '10');

        if (empty($email)) {
            return false;
        }

        $email = sanitizeData($email);

        $checkQuery = "SELECT COUNT(*) as cnt FROM core_registration_codes WHERE email = '$email'";
        $result = sql_query($checkQuery);
        $row = sql_fetch_assoc($result);

        if ($row && $row['cnt'] > 0) {
            return 'code_exists';
        }

        $code = sanitizeData($this->generateUniqueCode($codeLength));

        $expiresAtFormatted = null;

        if ($expiresAt) {
            $dt = new DateTime($expiresAt);
            if (strlen($expiresAt) === 10) {
                $currentTime = (new DateTime())->format('H:i:s');
                $dt = new DateTime($expiresAt . ' ' . $currentTime);
            }
            $expiresAtFormatted = $dt->format('Y-m-d H:i:s');
        }
        $expiresAtSql = $expiresAtFormatted ? "'$expiresAtFormatted'" : 'NULL';
        $currentDate = date('Y-m-d H:i:s');

        $query = "INSERT INTO core_registration_codes (email, code, used, expires_at, created_at, updated_at)
                VALUES ('$email', '$code', 0, $expiresAtSql, '$currentDate', '$currentDate')";

        $res = sql_query($query);

        if ($res && $sendEmail) {
            $codeData = [
                $email => [
                    'code' => $code,
                    'expiresAt' => $expiresAtFormatted
                ]
            ];
            $this->sendRegistrationCodeEmail($codeData);
        }

        return $res ? true : false;
    }

    public function bulkGenerateFromCSV($csvFilePath, $sendEmail, $expiresAt)
    {
        $codeLength = (int) \FormaLms\lib\Get::sett('regcodeman_code_length', '10');
        $codeData = [];

        $handle = fopen($csvFilePath, 'r');
        while (($row = fgetcsv($handle)) !== false) {
            $email = trim($row[0] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $results[] = ['email' => $email, 'status' => 'error', 'message' => 'Invalid email address'];
                continue;
            }

            try {
                $email = sanitizeData($email);

                $checkQuery = "SELECT COUNT(*) as cnt FROM core_registration_codes WHERE email = '$email'";
                $result = sql_query($checkQuery);
                $row = sql_fetch_assoc($result);

                if ($row && $row['cnt'] > 0) {
                    $results[] = ['email' => $email, 'status' => 'error', 'message' => 'A registration code already exists for this email.'];
                    continue;
                }

                $code = sanitizeData($this->generateUniqueCode($codeLength));

                $expiresAtFormatted = null;

                if ($expiresAt) {
                    $dt = new DateTime($expiresAt);
                    if (strlen($expiresAt) === 10) {
                        $currentTime = (new DateTime())->format('H:i:s');
                        $dt = new DateTime($expiresAt . ' ' . $currentTime);
                    }
                    $expiresAtFormatted = $dt->format('Y-m-d H:i:s');
                }
                $expiresAtSql = $expiresAtFormatted ? "'$expiresAtFormatted'" : 'NULL';
                $currentDate = date('Y-m-d H:i:s');

                $query = "INSERT INTO core_registration_codes (email, code, used, expires_at, created_at, updated_at)
                VALUES ('$email', '$code', 0, $expiresAtSql, '$currentDate', '$currentDate')";

                $res = sql_query($query);



                if ($res) {
                    $codeData[$email] = [
                        'code' => $code,
                        'expiresAt' => $expiresAtFormatted
                    ];
                    $results[] = ['email' => $email, 'status' => 'success', 'code' => $code];
                }
            } catch (\PDOException $e) {
                $results[] = ['email' => $email, 'status' => 'error', 'message' => $e->getMessage()];
            }
        }
        fclose($handle);

        if ($sendEmail && !empty($codeData)) {
            $this->sendRegistrationCodeEmail($codeData);
        }
        return $results;
    }

    public function generateUniqueCode($length = 10)
    {
        $characters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        $maxIndex = strlen($characters) - 1;

        for ($i = 0; $i < $length; $i++) {
            $code .= $characters[random_int(0, $maxIndex)];
        }

        if ($this->isCodeUnique($code)) {
            return $code;
        } else {
            return $this->generateUniqueCode($length);
        }
    }


    private function isCodeUnique($code)
    {
        $res = sql_query("SELECT COUNT(*) as cnt FROM core_registration_codes WHERE code = '$code'");

        if ($res && $row = sql_fetch_assoc($res)) {
            return $row['cnt'] == 0;
        }

        return false;
    }

    public function sendRegistrationCodeEmail(array $codeData): void
    {
        $subject = "Your Registration Code";
        $sender = null;

        foreach ($codeData as $email => $data) {
            $code = htmlspecialchars($data['code'], ENT_QUOTES, 'UTF-8');
            $expiresAt = $data['expiresAt'] ?? null;
            $expirationNotice = $expiresAt
                ? "This code will expire on: <strong>" . date('F j, Y, g:i a', strtotime($expiresAt)) . "</strong><br/><br/>"
                : "";

            $siteUrl = \FormaLms\lib\Get::site_url() . 'index.php?r=adm/homepage/register&regcode=' . urlencode($code) . '&email=' . urlencode($email);

            $message = "<p>Hello,</p> <p>You have been invited to register on our LMS platform.</p>";
            $message .= "<p>Your registration code is:</p>";
            $message .= "<div style=\" background-color: #f9f9f9; border: 1px solid #ddd; border-radius: 6px; padding: 16px; font-size: 20px; font-weight: bold; color: #1a1a1a; text-align: center; letter-spacing: 2px; width: fit-content; margin: 10px 0; \">{$code}</div>";
            $message .= ($expirationNotice ? "<p style=\"margin-top: 16px;\">{$expirationNotice}</p>" : "");
            $message .= "<p>Please use this code during registration. If you did not request this, please ignore this email.</p>";
            $message .= "<p style=\"margin-top: 20px;\"> <a href=\"{$siteUrl}\" class=\"button\" style=\"text-decoration: none;\">Register Now</a></p>";
            $message .= "<p style=\"margin-top: 30px;\">Regards,<br/>LMS Team</p>";

            $this->mailer->SendMail([$email], $subject, $message, $sender);
        }
    }

    public function resendCode(array $selected_ids)
    {
        if (empty($selected_ids)) {
            return false;
        }

        $ids = array_map('intval', $selected_ids);
        $ids_list = implode(',', $ids);

        $query = "SELECT id, email, code, expires_at FROM core_registration_codes WHERE id IN ($ids_list) AND used = 0";
        $result = sql_query($query);

        if (!$result) {
            return false;
        }

        $emailData = [];

        while ($row = sql_fetch_assoc($result)) {
            $emailData[$row['email']] = [
                'code' => $row['code'],
                'expiresAt' => $row['expires_at']
            ];
        }

        if (empty($emailData)) {
            return false;
        }

        $this->sendRegistrationCodeEmail($emailData);

        return true;
    }


    public function deleteCode($ids)
    {
        if (empty($ids)) {
            return false;
        }

        $ids = is_array($ids) ? $ids : [$ids];

        $ids = array_map('intval', $ids);
        $idList = implode(',', $ids);

        $query = "DELETE FROM core_registration_codes WHERE id IN ($idList)";
        return sql_query($query) ? true : false;
    }

    public function getAllCodes()
    {
        $query = "SELECT email, code, used, expires_at, created_at FROM core_registration_codes ORDER BY created_at DESC";
        $res = sql_query($query);

        $codes = [];
        while ($row = sql_fetch_assoc($res)) {
            $codes[] = $row;
        }

        return $codes;
    }
}
