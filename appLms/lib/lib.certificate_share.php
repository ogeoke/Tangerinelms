<?php

defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

/**
 * Sharing a certificate on LinkedIn (the "Add to profile" form, and a post). The code shared is the certificate number printed on the certificate
 * (Certificate::getOrCreateCertificateNumber, kept in learning_certificate_number) and the link is the public verification page (verify-certificate.php).
 */
class CertificateShare
{
    /** the certificate number of a certificate, made the first time it is asked for */
    public static function code(int $idUser, int $idCourse, int $idCertificate): string
    {
        require_once \Tangerine365\lib\Tangerine365::inc(_lms_ . '/lib/lib.certificate.php');

        return (new Certificate())->getOrCreateCertificateNumber($idCertificate, $idCourse, $idUser);
    }

    public static function verifyUrl(string $code): string
    {
        return Certificate::buildVerificationUrl($code);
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
