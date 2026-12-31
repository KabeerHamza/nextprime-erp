CREATE TABLE IF NOT EXISTS users (
    userID INT AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    status TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role (
    roleID INT AUTO_INCREMENT PRIMARY KEY,
    roleName VARCHAR(100) NOT NULL UNIQUE,
    description TEXT NULL,
    guard_name VARCHAR(50) NOT NULL DEFAULT 'web',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permission (
    permID INT AUTO_INCREMENT PRIMARY KEY,
    permission_key VARCHAR(150) NOT NULL UNIQUE,
    link VARCHAR(150) NOT NULL,
    description TEXT NULL,
    path VARCHAR(255) NOT NULL DEFAULT '#',
    category VARCHAR(100) NOT NULL DEFAULT 'General',
    fonts VARCHAR(100) NOT NULL DEFAULT 'ti ti-circle',
    guard_name VARCHAR(50) NOT NULL DEFAULT 'web',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS roleperm (
    id INT AUTO_INCREMENT PRIMARY KEY,
    roleID INT NOT NULL,
    permID INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY role_permission_unique (roleID, permID),
    CONSTRAINT roleperm_role_fk FOREIGN KEY (roleID) REFERENCES role(roleID) ON DELETE CASCADE,
    CONSTRAINT roleperm_permission_fk FOREIGN KEY (permID) REFERENCES permission(permID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS userrole (
    id INT AUTO_INCREMENT PRIMARY KEY,
    userID INT NOT NULL,
    roleID INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY user_role_unique (userID, roleID),
    CONSTRAINT userrole_user_fk FOREIGN KEY (userID) REFERENCES users(userID) ON DELETE CASCADE,
    CONSTRAINT userrole_role_fk FOREIGN KEY (roleID) REFERENCES role(roleID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_specific_permission (
    id INT AUTO_INCREMENT PRIMARY KEY,
    userID INT NOT NULL,
    permID INT NOT NULL,
    action ENUM('grant','revoke') NOT NULL DEFAULT 'grant',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY user_permission_action_unique (userID, permID, action),
    CONSTRAINT usp_user_fk FOREIGN KEY (userID) REFERENCES users(userID) ON DELETE CASCADE,
    CONSTRAINT usp_permission_fk FOREIGN KEY (permID) REFERENCES permission(permID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS delegated_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    delegated_by INT NOT NULL,
    userID INT NOT NULL,
    permID INT NOT NULL,
    expiry_date DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY delegated_lookup (userID, permID, expiry_date),
    CONSTRAINT delegated_by_user_fk FOREIGN KEY (delegated_by) REFERENCES users(userID) ON DELETE CASCADE,
    CONSTRAINT delegated_to_user_fk FOREIGN KEY (userID) REFERENCES users(userID) ON DELETE CASCADE,
    CONSTRAINT delegated_permission_fk FOREIGN KEY (permID) REFERENCES permission(permID) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permission_audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    actor_userID INT NULL,
    target_userID INT NULL,
    roleID INT NULL,
    permID INT NULL,
    action VARCHAR(50) NOT NULL,
    details TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY audit_actor (actor_userID),
    KEY audit_target (target_userID),
    KEY audit_permission (permID)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE role
    MODIFY roleName VARCHAR(100) NOT NULL,
    ADD COLUMN IF NOT EXISTS description TEXT NULL,
    ADD COLUMN IF NOT EXISTS guard_name VARCHAR(50) NOT NULL DEFAULT 'web',
    ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE permission
    MODIFY category VARCHAR(100) NULL,
    MODIFY link VARCHAR(150) NULL,
    MODIFY path VARCHAR(255) NULL,
    MODIFY fonts VARCHAR(100) NOT NULL DEFAULT 'ti ti-circle',
    ADD COLUMN IF NOT EXISTS permission_key VARCHAR(150) NULL,
    ADD COLUMN IF NOT EXISTS description TEXT NULL,
    ADD COLUMN IF NOT EXISTS guard_name VARCHAR(50) NOT NULL DEFAULT 'web',
    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS is_active TINYINT NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;

UPDATE permission
SET permission_key = TRIM(BOTH '.' FROM LOWER(REGEXP_REPLACE(COALESCE(NULLIF(link, ''), CONCAT('permission_', permID)), '[^[:alnum:]_]+', '.')))
WHERE permission_key IS NULL OR permission_key = '';

UPDATE permission
SET permission_key = CONCAT('permission.', permID)
WHERE permission_key IS NULL OR permission_key = '';

UPDATE permission p
INNER JOIN (
    SELECT permission_key, MIN(permID) AS keep_permID
    FROM permission
    WHERE permission_key IS NOT NULL AND permission_key <> ''
    GROUP BY permission_key
    HAVING COUNT(*) > 1
) duplicates ON duplicates.permission_key = p.permission_key
SET p.permission_key = CONCAT(p.permission_key, '.', p.permID)
WHERE p.permID <> duplicates.keep_permID;

UPDATE permission
SET category = 'General'
WHERE category IS NULL OR category = '';

UPDATE permission
SET link = permission_key
WHERE link IS NULL OR link = '';

UPDATE permission
SET path = '#'
WHERE path IS NULL OR path = '';

ALTER TABLE permission
    MODIFY permission_key VARCHAR(150) NOT NULL,
    MODIFY category VARCHAR(100) NOT NULL DEFAULT 'General',
    MODIFY link VARCHAR(150) NOT NULL,
    MODIFY path VARCHAR(255) NOT NULL DEFAULT '#';

ALTER TABLE roleperm
    ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

ALTER TABLE userrole
    ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;

CREATE UNIQUE INDEX IF NOT EXISTS permission_key_unique ON permission (permission_key);

INSERT INTO permission (permission_key, link, description, path, category, fonts, guard_name, sort_order)
VALUES
    ('staff.assign_role', 'Roles', 'Manage roles and role assignments.', 'administration/roles/createrole.php', 'Administration', 'ti ti-users-group', 'web', 10),
    ('settings.add_branch', 'Permissions', 'Manage application permissions.', 'administration/permissions/createpermission.php', 'Administration', 'ti ti-lock', 'web', 20),
    ('permissions.delegate', 'Delegated Permissions', 'Grant temporary delegated access.', 'administration/delegated-permissions/delegatepermission.php', 'Administration', 'ti ti-shield-check', 'web', 30)
ON DUPLICATE KEY UPDATE
    link = VALUES(link),
    description = VALUES(description),
    path = VALUES(path),
    category = VALUES(category),
    fonts = VALUES(fonts),
    guard_name = VALUES(guard_name),
    sort_order = VALUES(sort_order);

INSERT INTO role (roleName, description, guard_name)
VALUES ('Admin', 'Full administration access.', 'web')
ON DUPLICATE KEY UPDATE description = VALUES(description), guard_name = VALUES(guard_name);

INSERT INTO roleperm (roleID, permID)
SELECT r.roleID, p.permID
FROM role r
CROSS JOIN permission p
WHERE r.roleName = 'Admin'
AND p.permission_key IN ('staff.assign_role', 'settings.add_branch', 'permissions.delegate')
ON DUPLICATE KEY UPDATE roleID = VALUES(roleID);

UPDATE permission
SET path = 'administration/roles/createrole.php'
WHERE permission_key = 'administration.create_role'
   OR path IN ('administration/createrole.php', 'roles/index.php');

UPDATE permission
SET path = 'administration/permissions/createpermission.php'
WHERE permission_key = 'administration.create_permission'
   OR path IN ('administration/createpermission.php', 'permissions/index.php');

UPDATE permission
SET path = 'administration/role-assignment/roleassignment.php'
WHERE permission_key = 'administration.role_assignment'
   OR path = 'administration/roleassignment.php';

UPDATE permission
SET path = 'administration/delegated-permissions/delegatepermission.php'
WHERE permission_key = 'administration.delegate_permission'
   OR path = 'administration/delegatepermission.php';

UPDATE permission
SET path = 'administration/audit/permissionauditlog.php'
WHERE permission_key = 'permission.audit.log'
   OR path = 'administration/permissionauditlog.php';
