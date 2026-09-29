<?php

namespace Plugin\Gamification\Admin;

use Plugin\Gamification\Infrastructure\GuardedInput;
use Plugin\Gamification\Infrastructure\RequestGuard;
use Plugin\Gamification\Services\BadgeCatalogService;

/** Badges page writes: save (create / edit, optional artwork), toggle, delete. */
final class BadgeActionHandler extends CatalogActionHandler
{
    private BadgeCatalogService $badges;
    /** @var array|null the "artwork" entry of $_FILES */
    private ?array $upload;

    public function __construct(RequestGuard $guard, BadgeCatalogService $badges, ?array $upload)
    {
        parent::__construct($guard);
        $this->badges = $badges;
        // A file input left empty still posts an entry with UPLOAD_ERR_NO_FILE.
        $this->upload = $upload !== null && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : $upload;
    }

    protected function operations(): array
    {
        return ['save', 'toggle', 'delete'];
    }

    protected function perform(string $op, GuardedInput $input, int $actorId): array
    {
        switch ($op) {
            case 'save':
                $id = $input->optionalInt('id', 1);
                $fields = self::fields($input, ['name', 'description', 'icon', 'category', 'rarity', 'criteria', 'xp_reward', 'max_obtainable']) + ['active' => $input->bool('active')];
                if ($id === null) {
                    $id = $this->badges->create($fields, $this->upload, $actorId);
                    $message = 'Badge created.';
                } else {
                    $this->badges->update($id, $fields, $this->upload, $input->bool('artwork_remove'), $actorId);
                    $message = 'Badge saved.';
                }
                break;
            case 'toggle':
                $id = $input->int('id', 1);
                $active = $input->bool('active');
                $this->badges->setActive($id, $active, $actorId);
                $message = $active ? 'Badge enabled.' : 'Badge disabled.';
                break;
            default:
                $this->badges->delete($input->int('id', 1), $actorId);
                $message = 'Badge deleted.';
                $id = null;
        }
        return ['message' => $message, 'id' => $id];
    }
}
