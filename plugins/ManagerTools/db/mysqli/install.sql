-- Manager Tools. Every table carries tenant_id (0 = the main site / a single-company installation).

-- the people who are managers (a manager may have no team yet)
CREATE TABLE IF NOT EXISTS mgt_manager (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    manager_id INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY mgt_manager_once (tenant_id, manager_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- what was chosen for a manager with the people selector: the idst of a user, a group, an organization chart node, a company role or a level.
-- The team is worked out from these when it is needed, so a person who joins a chosen department or group is in the team at once.
CREATE TABLE IF NOT EXISTS mgt_assignment (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL DEFAULT 0,
    manager_id INT NOT NULL,
    target_idst INT NOT NULL,
    created_by INT NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY mgt_assign_once (tenant_id, manager_id, target_idst),
    KEY mgt_assign_manager (tenant_id, manager_id),
    KEY mgt_assign_target (tenant_id, target_idst)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
