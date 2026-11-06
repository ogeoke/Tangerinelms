<?php

namespace Plugin\Gamification\Integration\Tangerine365;

use Plugin\Gamification\Events\NormalizedEvent;
use Plugin\Gamification\Repositories\LmsSourceRepository;

/**
 * lms.certificate_user.assigned (and core.tiga.certificate_issued) -> certificate.earned
 *
 * Source: appLms/lib/lib.certificate.php, two sites (certificate file /
 * template generation), after the INSERT / UPDATE of the assignment:
 *   lms.certificate_user.assigned   id_user, id_certificate, new_data {on_date, cert_file | cert_template}
 *   core.tiga.certificate_issued    userIdst, certificateId, courseId - fired right after,
 *                                   at the same two sites, for the same assignment
 * Course certificates are stored in learning_certificate_assign
 * (id_user, id_certificate, id_course); aggregated (course path)
 * certificates in learning_aggregated_cert_assign (idUser, idCertificate,
 * idAssociation). A re-issue rewrites on_date and fires again.
 *
 * Both Tangerine365 events resolve to the persisted assignment and so to the SAME
 * occurrence: "course:<id_course>" or "association:<idAssociation>". A
 * re-issue, a regenerated file, or the second (Tiga) event of the same
 * issue are therefore duplicates; RuleEngine rewards one execution.
 * Those two sites are the only writers of an issued assignment (Phase 4B
 * audit); AggregatedCertificate::releaseNewCertificate() only records
 * eligibility (no issue date) - the issue follows through these sites.
 * Only lms.certificate_user.assigned is registered (Event.php) - the
 * authoritative source (approved decision). core.tiga.certificate_issued is
 * an equivalent twin source (Tiga's namespace, same two sites, same
 * assignment); the adapter maps it to the same occurrence only so that the
 * equivalence is tested.
 */
final class CertificateEarnedEventAdapter implements Tangerine365EventAdapter
{
    public const FORMA_EVENT = 'lms.certificate_user.assigned';
    public const TIGA_EVENT = 'core.tiga.certificate_issued';

    public function capture(string $tangerine365Event, array $args): array
    {
        if ($tangerine365Event === self::TIGA_EVENT) {
            $userId = Payload::id($args['userIdst'] ?? null);
            $certificateId = Payload::id($args['certificateId'] ?? null);
            $courseId = Payload::id($args['courseId'] ?? null);
            return $userId > 0 && $certificateId > 0 ? [['user_id' => $userId, 'certificate_id' => $certificateId, 'course_id' => $courseId, 'issued_at' => null]] : [];
        }
        $userId = Payload::id($args['id_user'] ?? null);
        $certificateId = Payload::id($args['id_certificate'] ?? null);
        $issuedAt = Payload::dateTime(is_array($args['new_data'] ?? null) ? ($args['new_data']['on_date'] ?? null) : null);
        if ($userId === 0 || $certificateId === 0 || $issuedAt === null) {
            return [];
        }
        return [['user_id' => $userId, 'certificate_id' => $certificateId, 'course_id' => 0, 'issued_at' => $issuedAt]];
    }

    public function normalize(array $capture, LmsSourceRepository $source, \DateTimeImmutable $observedAt): array
    {
        $userId = (int)$capture['user_id'];
        $certificateId = (int)$capture['certificate_id'];
        $courseId = (int)$capture['course_id'];
        $issuedAt = $capture['issued_at'];
        if ($issuedAt !== null) {
            $course = $source->courseCertificate($userId, $certificateId, null, $issuedAt);
            $aggregated = $course === null ? $source->aggregatedCertificate($userId, $certificateId, $issuedAt) : null;
        } elseif ($courseId > 0) {
            $course = $source->courseCertificate($userId, $certificateId, $courseId);
            $aggregated = null;
        } else {
            $course = null;
            $aggregated = $source->aggregatedCertificate($userId, $certificateId);
        }
        if ($course !== null && $course['course_id'] > 0) {
            return [NormalizedEvent::create('certificate.earned', $userId, $observedAt, ['certificate_id' => $certificateId, 'course_id' => $course['course_id']], 'course:' . $course['course_id'])
                ->withCompletedAt(Payload::instant($course['issued_at']))]; // learning_certificate_assign.on_date
        }
        if ($aggregated !== null && $aggregated['association_id'] > 0) {
            return [NormalizedEvent::create('certificate.earned', $userId, $observedAt, ['certificate_id' => $certificateId], 'association:' . $aggregated['association_id'])
                ->withCompletedAt(Payload::instant($aggregated['issued_at']))]; // learning_aggregated_cert_assign.on_date
        }
        return [];
    }
}
