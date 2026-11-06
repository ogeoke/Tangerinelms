<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\Db;
use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\GiftAwardService;
use Plugin\Gamification\Services\RedemptionService;
use Plugin\Gamification\Services\RewardCatalogService;
use Plugin\Gamification\Services\RewardOperationService;

/**
 * Rewards and Redemptions page writes (admin, POST + manage + CSRF through
 * CatalogActionHandler): catalogue save / toggle / archive, request
 * approve / reject / cancel / ready / fulfil, enrolment retry, and the gift
 * award ready / fulfil / cancel / allocate actions. Everything is decided
 * by the services; ids resolve only inside the tenant scope.
 */
final class RewardActionHandler extends CatalogActionHandler
{
    private Db $db;
    private ?array $upload;

    public function __construct(RequestGuard $guard, Db $db, ?array $upload = null)
    {
        parent::__construct($guard);
        $this->db = $db;
        // A file input left empty still posts an entry with UPLOAD_ERR_NO_FILE.
        $this->upload = $upload !== null && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : $upload;
    }

    protected function operations(): array
    {
        return ['save', 'toggle', 'archive', 'approve', 'reject', 'cancel', 'ready', 'fulfil', 'retry_enrolment', 'gift_ready', 'gift_fulfil', 'gift_cancel', 'allocate'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        $catalog = new RewardCatalogService($this->db, \Plugin\Gamification\Services\RewardImageStorage::forTenant($this->db->scope()->tenantId()));
        $redemptions = new RedemptionService($this->db);
        $gifts = new GiftAwardService($this->db);
        $id = $op === 'save' ? $input->optionalInt('id', 1) : $input->int('id', 1);
        switch ($op) {
            case 'save':
                $fields = self::fields($input, ['name', 'description', 'reward_type', 'points_cost', 'challenge_only', 'course_id', 'stock_remaining', 'max_per_learner', 'available_from', 'available_until', 'min_level', 'instructions'])
                    + ['active' => $input->bool('active'), 'auto_approve' => $input->bool('auto_approve')];
                if ($id === null) {
                    $id = $catalog->create($fields, $this->upload, $actorId);
                    return ['message' => 'Reward created.', 'id' => $id];
                }
                if ($catalog->update($id, $fields, $this->upload, $input->bool('image_remove'), $actorId)) {
                    $gifts->allocateWaiting($id);
                }
                return ['message' => 'Reward saved.', 'id' => $id];
            case 'toggle':
                $active = $input->bool('active');
                $catalog->setActive($id, $active, $actorId);
                if ($active) {
                    $gifts->allocateWaiting($id);
                }
                return ['message' => $active ? 'Reward activated.' : 'Reward deactivated.', 'id' => $id];
            case 'archive':
                $catalog->archive($id, $actorId);
                return ['message' => 'Reward archived. Existing requests keep their details.', 'id' => $id];
            case 'approve':
                $row = $redemptions->approve($id, $actorId);
                return ['message' => $row['status'] === 'fulfilled' ? 'Approved and the learner was enrolled.' : ($row['snap_type'] === 'course' ? 'Approved. The enrolment is queued and will be retried automatically if it fails.' : 'Request approved.'), 'id' => $id];
            case 'reject':
                $redemptions->reject($id, $actorId, $input->string('reason', 500, true));
                return ['message' => 'Request rejected and the points were released.', 'id' => $id];
            case 'cancel':
                $redemptions->cancel($id, $actorId, $input->string('reason', 500, true));
                return ['message' => 'Request cancelled and the points were released.', 'id' => $id];
            case 'ready':
                $redemptions->markReady($id, $actorId);
                return ['message' => 'Marked ready for collection.', 'id' => $id];
            case 'fulfil':
                $redemptions->fulfil($id, $actorId);
                return ['message' => 'Marked fulfilled.', 'id' => $id];
            case 'retry_enrolment':
                $restarted = (new RewardOperationService($this->db))->retry($id, $actorId);
                return ['message' => $restarted ? 'Enrolment retried.' : 'There is no failed enrolment to retry for this request.', 'id' => $id];
            case 'gift_ready':
                $gifts->markReady($id, $actorId);
                return ['message' => 'Marked ready for collection.', 'id' => $id];
            case 'gift_fulfil':
                $gifts->fulfil($id, $actorId);
                return ['message' => 'Marked fulfilled.', 'id' => $id];
            case 'gift_cancel':
                $gifts->cancel($id, $actorId, $input->string('reason', 500, true));
                return ['message' => 'Gift award cancelled.', 'id' => $id];
            default:
                $n = $gifts->allocateWaiting($id);
                return ['message' => $n > 0 ? $n . ' waiting gift' . ($n === 1 ? '' : 's') . ' allocated.' : 'No waiting gifts could be allocated (no stock, or none waiting).', 'id' => $id];
        }
    }
}
