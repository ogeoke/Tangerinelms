<?php

namespace Plugin\TalentMarketplace\Service;

use Plugin\TalentMarketplace\Repository\ApplicationRepository;
use Plugin\TalentMarketplace\Repository\OpportunityRepository;
use Plugin\TalentMarketplace\Repository\ProfileRepository;
use Plugin\TalentMarketplace\Support\Audit;
use Plugin\TalentMarketplace\Support\TenantScope;
use Plugin\TalentMarketplace\Support\Text;

/**
 * Applying, withdrawing and the reviewers' decisions.
 *
 *   submitted -> in_review -> shortlisted -> selected
 *   submitted / in_review / shortlisted / selected -> declined (by a reviewer)
 *   submitted / in_review / shortlisted / selected -> withdrawn (by the employee)
 *
 * Selecting someone only changes the application. It never touches a company role, a group or a permission: assigning the role is a separate,
 * deliberate step that HR does in Company Roles. Selection takes a place atomically, so a vacancy can never have more people selected than places.
 */
class ApplicationService
{
    /** from => the statuses a REVIEWER may move to */
    public const REVIEW_FLOW = [
        'submitted' => ['in_review', 'shortlisted', 'declined'],
        'in_review' => ['shortlisted', 'declined'],
        'shortlisted' => ['selected', 'declined', 'in_review'],
        'selected' => ['declined', 'shortlisted'],
    ];

    /** the statuses an EMPLOYEE may withdraw from */
    public const WITHDRAWABLE = ['submitted', 'in_review', 'shortlisted', 'selected'];

    private $applications;
    private $opportunities;
    private $profiles;
    private $matching;
    private $notifier;

    public function __construct(
        ?ApplicationRepository $applications = null,
        ?OpportunityRepository $opportunities = null,
        ?ProfileRepository $profiles = null,
        ?MatchService $matching = null,
        ?Notifier $notifier = null
    ) {
        $this->applications = $applications ?: new ApplicationRepository();
        $this->opportunities = $opportunities ?: new OpportunityRepository();
        $this->profiles = $profiles ?: new ProfileRepository();
        $this->matching = $matching ?: new MatchService();
        $this->notifier = $notifier ?: new Notifier();
    }

    /** @return array ['ok' => bool, 'error' => string, 'id' => int] */
    public function apply(int $userId, int $opportunityId, string $motivation, bool $shareInterests): array
    {
        if (!TenantScope::owns($userId)) {
            return $this->fail(Text::t('That employee was not found.'));
        }
        if (!$this->profiles->hasConsent($userId)) {
            return $this->fail(Text::t('Allow the marketplace to use your skills and career interests before you apply.'));
        }
        $o = $this->opportunities->find($opportunityId);
        if ($o === null || $o['status'] !== 'published') {
            return $this->fail(Text::t('This vacancy is not open for applications.'));
        }
        if ($o['apply_by'] !== '' && $o['apply_by'] < date('Y-m-d')) {
            return $this->fail(Text::t('The application deadline has passed.'));
        }
        if ($o['places_taken'] >= $o['places_total']) {
            return $this->fail(Text::t('All places of this vacancy are taken.'));
        }
        $motivation = trim(mb_substr($motivation, 0, 2000));
        $result = $this->matching->evaluate($this->matching->profile($userId), $o);
        $snapshot = $this->matching->snapshot($result);

        $existing = $this->applications->findFor($opportunityId, $userId);
        if ($existing !== null) {
            if ($existing['status'] !== 'withdrawn') {
                return $this->fail(Text::t('You have already applied for this vacancy.'));
            }
            // a withdrawn application can be sent again
            if (!$this->applications->move($existing['id'], 'withdrawn', 'submitted', $userId, '')) {
                return $this->fail(Text::t('The application could not be sent. Please try again.'));
            }
            Audit::record('talent.application_submitted', 'Application sent again', 'talent.application_submitted', 'application', $existing['id']);

            return ['ok' => true, 'error' => '', 'id' => $existing['id']];
        }
        $id = $this->applications->create($opportunityId, $userId, $motivation, $shareInterests, $snapshot);
        if ($id <= 0) {
            return $this->fail(Text::t('The application could not be sent. Please try again.'));
        }
        Audit::record('talent.application_submitted', 'Application submitted', 'talent.application_submitted', 'application', $id);

        return ['ok' => true, 'error' => '', 'id' => $id];
    }

    /** The employee takes their application back. A selected person gives their place back. */
    public function withdraw(int $userId, int $applicationId): array
    {
        $a = $this->applications->find($applicationId);
        if ($a === null || $a['id_user'] !== $userId) {
            return $this->fail(Text::t('That application was not found.'));
        }
        if (!in_array($a['status'], self::WITHDRAWABLE, true)) {
            return $this->fail(Text::t('This application can no longer be withdrawn.'));
        }
        $from = $a['status'];
        if (!$this->applications->move($a['id'], $from, 'withdrawn', $userId, '')) {
            return $this->fail(Text::t('The application changed while you were working on it. Reload the page.'));
        }
        if ($from === 'selected') {
            $this->opportunities->releasePlace($a['id_opportunity']);
        }
        Audit::record('talent.application_withdrawn', 'Application withdrawn', 'talent.application_withdrawn', 'application', $a['id']);

        return ['ok' => true, 'error' => '', 'id' => $a['id']];
    }

    /**
     * A reviewer (an HR administrator with the review permission) moves an application. The caller has checked the permission.
     *
     * @return array ['ok' => bool, 'error' => string, 'id' => int]
     */
    public function review(int $reviewerId, int $applicationId, string $to, string $note = ''): array
    {
        $a = $this->applications->find($applicationId);
        if ($a === null) {
            return $this->fail(Text::t('That application was not found.'));
        }
        $from = $a['status'];
        if (!isset(self::REVIEW_FLOW[$from]) || !in_array($to, self::REVIEW_FLOW[$from], true)) {
            return $this->fail(Text::t('An application that is {from} cannot be moved to {to}.', ['{from}' => Notifier::label($from), '{to}' => Notifier::label($to)]));
        }
        $note = trim(mb_substr($note, 0, 500));
        $opportunity = $this->opportunities->find($a['id_opportunity']);
        if ($opportunity === null) {
            return $this->fail(Text::t('The vacancy of this application was not found.'));
        }

        $tookPlace = false;
        if ($to === 'selected') {
            if (!$this->opportunities->takePlace($opportunity['id'])) {
                return $this->fail(Text::t('All places of this vacancy are already taken.'));
            }
            $tookPlace = true;
        }
        if (!$this->applications->move($a['id'], $from, $to, $reviewerId, $note)) {
            if ($tookPlace) {
                $this->opportunities->releasePlace($opportunity['id']);
            }

            return $this->fail(Text::t('The application was changed by someone else. Reload the page.'));
        }
        if ($from === 'selected' && $to !== 'selected') {
            $this->opportunities->releasePlace($opportunity['id']);
        }
        Audit::record('talent.application_' . $to, 'Application moved to ' . $to, 'talent.application_status', 'application', $a['id'], ['From' => $from, 'To' => $to]);

        $person = $this->profiles->person($a['id_user']);
        if ($person !== null) {
            $this->notifier->statusChanged($person, $opportunity['title'], $to, $note);
        }

        return ['ok' => true, 'error' => '', 'id' => $a['id']];
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message, 'id' => 0];
    }
}
