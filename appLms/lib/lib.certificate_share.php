<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Sharing a certificate: a verification code for each certificate a learner got, a public page where anyone can check that the certificate is real
 * (appLms/verify.php), and the links that put it on LinkedIn (the "Add to profile" form, and a post).
 *
 * The code is a random number made the first time the learner shares (kept in learning_certificate_share), so it cannot be guessed from the ids of the
 * user, the course or the certificate, and it can be switched off by deleting its row. The public page shows only who got the certificate, for which course,
 * from whom and when: nothing else about the learner.
 */
class CertificateShare
{
    public const PREFIX = 'TNG';

    private static $ready = false;

    private static function ensureTable(): void
    {
        if (self::$ready) {
            return;
        }
        sql_query('CREATE TABLE IF NOT EXISTS learning_certificate_share ('
            . ' id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,'
            . ' id_user INT NOT NULL, id_course INT NOT NULL, id_certificate INT NOT NULL,'
            . ' token CHAR(16) NOT NULL,'
            . ' created_at DATETIME DEFAULT CURRENT_TIMESTAMP,'
            . ' UNIQUE KEY uq_cert_share (id_user, id_course, id_certificate),'
            . ' UNIQUE KEY uq_cert_token (token)'
            . ') DEFAULT CHARSET=utf8mb4');
        self::$ready = true;
    }

    /** the code of a certificate, made the first time it is asked for: TNG-XXXX-XXXX-XXXX-XXXX */
    public static function code(int $idUser, int $idCourse, int $idCertificate): string
    {
        self::ensureTable();
        $where = 'id_user = ' . $idUser . ' AND id_course = ' . $idCourse . ' AND id_certificate = ' . $idCertificate;
        $row = sql_fetch_row(sql_query('SELECT token FROM learning_certificate_share WHERE ' . $where));
        $token = is_array($row) ? (string)$row[0] : '';
        if ($token === '') {
            $token = strtoupper(bin2hex(random_bytes(8)));
            sql_query('INSERT IGNORE INTO learning_certificate_share (id_user, id_course, id_certificate, token) VALUES (' . $idUser . ', ' . $idCourse . ', ' . $idCertificate . ", '" . $token . "')");
            $row = sql_fetch_row(sql_query('SELECT token FROM learning_certificate_share WHERE ' . $where));
            $token = is_array($row) ? (string)$row[0] : $token;
        }

        return self::PREFIX . '-' . implode('-', str_split($token, 4));
    }

    /** the token inside a code typed or pasted by someone, or '' when it cannot be one */
    public static function tokenOf(string $code): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strpos($clean, self::PREFIX) === 0) {
            $clean = substr($clean, strlen(self::PREFIX));
        }

        return preg_match('/^[0-9A-F]{16}$/', $clean) ? $clean : '';
    }

    public static function verifyUrl(string $code): string
    {
        return rtrim(\Tangerine365\lib\Get::site_url(), '/') . '/appLms/verify.php?c=' . rawurlencode($code);
    }

    /**
     * @return array|null the certificate behind a code: name (of the person), course, certificate, issued (Y-m-d), issuer; null when there is none
     *                    (an unknown code, or a certificate that was never made)
     */
    public static function find(string $code): ?array
    {
        $token = self::tokenOf($code);
        if ($token === '') {
            return null;
        }
        self::ensureTable();
        $res = sql_query("SELECT s.id_user, s.id_course, s.id_certificate, a.on_date, c.name AS cert_name, co.name AS course_name, u.firstname, u.lastname, u.userid"
            . ' FROM learning_certificate_share s'
            . ' JOIN learning_certificate_assign a ON a.id_user = s.id_user AND a.id_course = s.id_course AND a.id_certificate = s.id_certificate'
            . ' LEFT JOIN learning_certificate c ON c.id_certificate = s.id_certificate'
            . ' LEFT JOIN learning_course co ON co.idCourse = s.id_course'
            . ' LEFT JOIN core_user u ON u.idst = s.id_user'
            . " WHERE s.token = '" . $token . "' AND a.on_date IS NOT NULL ORDER BY a.on_date DESC LIMIT 1");
        $row = $res ? sql_fetch_assoc($res) : null;
        if (!$row) {
            return null;
        }
        $name = trim(trim((string)$row['firstname']) . ' ' . trim((string)$row['lastname']));
        if ($name === '') {
            $name = ltrim((string)$row['userid'], '/');
        }

        return ['name' => $name, 'course' => (string)$row['course_name'], 'certificate' => (string)$row['cert_name'], 'issued' => substr((string)$row['on_date'], 0, 10), 'issuer' => self::issuer(), 'code' => self::PREFIX . '-' . implode('-', str_split($token, 4))];
    }

    public static function issuer(): string
    {
        $name = trim((string)\Tangerine365\lib\Get::sett('page_title', ''));

        return $name !== '' ? $name : 'Tangerine365';
    }

    /** LinkedIn's "Add to profile" form (Licenses & certifications), filled in */
    public static function addToProfileUrl(string $certificateName, string $code, string $issued): string
    {
        $time = strtotime($issued) ?: time();

        return 'https://www.linkedin.com/profile/add?' . http_build_query([
            'startTask' => 'CERTIFICATION_NAME',
            'name' => $certificateName,
            'organizationName' => self::issuer(),
            'issueYear' => (int)date('Y', $time),
            'issueMonth' => (int)date('n', $time),
            'certUrl' => self::verifyUrl($code),
            'certId' => $code,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** LinkedIn's share window for a post that links to the verification page */
    public static function shareUrl(string $code): string
    {
        return 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode(self::verifyUrl($code));
    }
}
