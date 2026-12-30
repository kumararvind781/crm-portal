<?php
require_once __DIR__ . '/db.php';

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function is_logged_in(): bool { return isset($_SESSION['user']); }
function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . 'auth/login.php');
        exit;
    }
}
function redirect_path(string $path): void {
    header('Location: ' . BASE_URL . ltrim($path, '/'));
    exit;
}
function fetch_one(string $sql, array $params = []) {
    global $pdo; $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetch();
}
function fetch_all(string $sql, array $params = []): array {
    global $pdo; $stmt = $pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
}
function execute_query(string $sql, array $params = []): bool {
    global $pdo; $stmt = $pdo->prepare($sql); return $stmt->execute($params);
}
function count_table(string $table): int {
    $allowed = ['clients', 'companies','business_cards', 'follow_ups', 'users'];
    if (!in_array($table, $allowed, true)) return 0;
    $row = fetch_one("SELECT COUNT(*) AS total FROM {$table}");
    return (int)($row['total'] ?? 0);
}
function get_dashboard_stats() {
    $stats = [];

    [$clientScope, $clientParams] = assigned_scope_condition('assigned_to');
    [$companyScope, $companyParams] = company_scope_condition('co');
    [$followupScope, $followupParams] = assigned_scope_condition('c.assigned_to');

    $row = fetch_one("SELECT COUNT(*) AS total FROM clients WHERE {$clientScope}", $clientParams);
    $stats['clients'] = (int)($row['total'] ?? 0);

    $row = fetch_one("SELECT COUNT(*) AS total FROM companies co WHERE {$companyScope}", $companyParams);
    $stats['companies'] = (int)($row['total'] ?? 0);

    $row = fetch_one("SELECT COUNT(*) AS total FROM follow_ups f INNER JOIN clients c ON c.id=f.client_id WHERE f.status='Pending' AND DATE(f.followup_date)>=CURDATE() AND {$followupScope}", $followupParams);
    $stats['pending'] = (int)($row['total'] ?? 0);

    $row = fetch_one("SELECT COUNT(*) AS total FROM follow_ups f INNER JOIN clients c ON c.id=f.client_id WHERE f.status='Completed' AND {$followupScope}", $followupParams);
    $stats['completed'] = (int)($row['total'] ?? 0);

    $row = fetch_one("SELECT COUNT(*) AS total FROM follow_ups f INNER JOIN clients c ON c.id=f.client_id WHERE f.status='Pending' AND DATE(f.followup_date)<CURDATE() AND {$followupScope}", $followupParams);
    $stats['overdue'] = (int)($row['total'] ?? 0);

    if (can_view_all_records()) {
        $row = fetch_one("SELECT COUNT(*) AS total FROM users WHERE status='Active'");
    } else {
        $scopeIds = current_user_scope_ids();
        $marks = implode(',', array_fill(0, count($scopeIds), '?'));
        $row = fetch_one("SELECT COUNT(*) AS total FROM users WHERE status='Active' AND id IN ({$marks})", $scopeIds);
    }
    $stats['users'] = (int)($row['total'] ?? 0);

    return $stats;
}
function monthly_client_growth(): array {
    [$scopeSql, $scopeParams] = assigned_scope_condition('assigned_to');
    return fetch_all("SELECT DATE_FORMAT(created_at, '%b') AS month_name, MONTH(created_at) AS month_num, COUNT(*) AS total FROM clients WHERE YEAR(created_at)=YEAR(CURDATE()) AND {$scopeSql} GROUP BY MONTH(created_at), DATE_FORMAT(created_at, '%b') ORDER BY month_num", $scopeParams);
}
function recent_clients(int $limit = 6): array {
    [$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');
    return fetch_all("
        SELECT
            c.*,
            comp.company_name AS company,
            comp.company_phone AS company_phone,
            comp.website AS company_website,
            u.name AS assigned_name
        FROM clients c
        LEFT JOIN companies comp ON comp.id = c.company_id
        LEFT JOIN users u ON u.id = c.assigned_to
        WHERE {$scopeSql}
        ORDER BY c.id DESC
        LIMIT {$limit}
    ", $scopeParams);
}
function upcoming_followups(int $limit = 5): array {
    [$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');
    return fetch_all("
        SELECT
            f.*,
            c.name AS client_name
        FROM follow_ups f
        INNER JOIN clients c
            ON c.id = f.client_id
        WHERE {$scopeSql}
          AND (
            f.status = 'Overdue'
            OR (
                f.status = 'Pending'
                AND f.followup_date >= NOW()
            ))
        ORDER BY
            CASE
                WHEN f.status = 'Overdue' THEN 1
                WHEN f.status = 'Pending' THEN 2
                ELSE 3
            END ASC,
            f.followup_date ASC,
            f.id ASC
        LIMIT {$limit}
    ", $scopeParams);
}
function status_badge_class(string $status): string {
    return match ($status) {
        'Active', 'Completed', 'Qualified' => 'success',
        'Pending' => 'warning',
        'Overdue', 'Inactive' => 'danger',
        'Hold' => 'info', 
        default => 'default',
    };
}


function page_title(): string { return $GLOBALS['pageTitle'] ?? 'Unire Portal'; }
function page_description(): string { return $GLOBALS['pageDescription'] ?? 'Track clients, uploads, reminders and team activity in one place.'; }
function active_nav(string $page): string { return basename($_SERVER['PHP_SELF']) === $page ? 'active' : ''; }
/**
 * Save an uploaded image/card using its original filename.
 * A deterministic content-hash folder prevents different clients' files with
 * the same filename from overwriting each other, while keeping the filename
 * itself unchanged (for example uploads/ab12.../arvind.jpeg).
 */
function upload_card_file(array $file, bool $allowPdf = false): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return null;

    $originalName = (string)($file['name'] ?? '');
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowed = $allowPdf ? ['jpg', 'jpeg', 'png', 'webp', 'pdf'] : ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed, true)) return null;

    // Keep the uploaded basename, but remove path/control characters.
    $baseName = pathinfo(basename(str_replace('\\', '/', $originalName)), PATHINFO_FILENAME);
    $baseName = preg_replace('/[^\pL\pN._ -]/u', '_', $baseName);
    $baseName = trim((string)$baseName, " .\t\n\r\0\x0B");
    if ($baseName === '') $baseName = 'upload';
    $safeName = $baseName . '.' . $ext;

    // Stable per-file directory: same original filename remains intact and
    // same-named uploads with different contents cannot overwrite one another.
    $contentHash = hash_file('sha256', $file['tmp_name']);
    if (!$contentHash) return null;
    $folder = substr($contentHash, 0, 16);
    $uploadRoot = __DIR__ . '/../uploads';
    $targetDir = $uploadRoot . '/' . $folder;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) return null;

    $target = $targetDir . '/' . $safeName;
    if (move_uploaded_file($file['tmp_name'], $target)) {
        return 'uploads/' . $folder . '/' . $safeName;
    }
    return null;
}
function is_admin(): bool {
    return current_user_role() === 'Super Admin';
}

function is_user_admin(): bool {
    return in_array(current_user_role(), ['Super Admin', 'Admin'], true);
}

/** Current authenticated user ID. */
function current_user_id(): int {
    return (int)($_SESSION['user']['id'] ?? 0);
}

function current_user_role(): string {
    return (string)($_SESSION['user']['role'] ?? '');
}

/** Super Admin and Manager have global record visibility. */
function can_view_all_records(): bool {
    return in_array(current_user_role(), ['Super Admin', 'Admin', 'Manager'], true);
}

/**
 * Return the user IDs whose records are visible to the current user.
 * Team Leaders see their own assignments and direct reports only.
 * Executives and Trainees see only their own assignments.
 */
function current_user_scope_ids(): array {
    static $ids = null;
    if ($ids !== null) return $ids;

    $uid = current_user_id();
    if ($uid <= 0) return $ids = [];

    $ids = [$uid];
    if (current_user_role() === 'Team Leader') {
        try {
            $rows = fetch_all(
                "SELECT id FROM users WHERE reports_to_user_id = ?",
                [$uid]
            );
            foreach ($rows as $row) {
                $id = (int)($row['id'] ?? 0);
                if ($id > 0) $ids[] = $id;
            }
        } catch (Throwable $e) {
            // Fail closed if the reporting-line migration has not been applied.
        }
    }
    return $ids = array_values(array_unique($ids));
}

/** Build a parameterized assignment condition for a table column. */
function assigned_scope_condition(string $qualifiedColumn): array {
    if (can_view_all_records()) return ['1=1', []];

    // Only accept a simple SQL identifier (optionally table-qualified).
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $qualifiedColumn)) {
        throw new InvalidArgumentException('Invalid assignment column.');
    }

    $ids = current_user_scope_ids();
    if (!$ids) return ['1=0', []];

    return [
        $qualifiedColumn . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
        $ids
    ];
}

/**
 * Existing and Former Client companies are visible only to Manager and Super Admin.
 * Other roles continue to use their normal assignment/team scope for all other statuses.
 */
function can_view_company_lifecycle_status($status): bool {
    if (can_view_all_records()) return true;
    return !in_array(strtolower(trim((string)$status)), ['existing', 'former client'], true);
}

/** A company is visible if assigned to the user/team or linked to an assigned client. */
function company_scope_condition(string $companyAlias = 'co'): array {
    if (can_view_all_records()) return ['1=1', []];

    $ids = current_user_scope_ids();
    if (!$ids) return ['1=0', []];

    $marks = implode(',', array_fill(0, count($ids), '?'));
    $sql = "(
        COALESCE({$companyAlias}.status, '') NOT IN ('Existing', 'Former Client')
        AND (
            {$companyAlias}.assigned_to IN ({$marks})
            OR EXISTS (
                SELECT 1 FROM clients scoped_client
                WHERE scoped_client.assigned_to IN ({$marks})
                  AND (
                        scoped_client.company_id = {$companyAlias}.id
                        OR scoped_client.id IN (
                            SELECT coc.client_id FROM client_old_companies coc
                            WHERE coc.company_id = {$companyAlias}.id
                        )
                  )
            )
        )
    )";
    return [$sql, array_merge($ids, $ids)];
}

/** Check a record assignment against the current user's scope. */
function can_access_assigned_record($assignedTo): bool {
    if (can_view_all_records()) return true;
    $assignedTo = (int)$assignedTo;
    return $assignedTo > 0 && in_array($assignedTo, current_user_scope_ids(), true);
}

/** Require access to a Client currently assigned to this user/team. */
function require_client_access(int $clientId): ?array {
    if ($clientId <= 0) {
        redirect_path('modules/clients.php');
    }

    if (can_view_all_records()) {
        $client = fetch_one('SELECT * FROM clients WHERE id = ?', [$clientId]);
    } else {
        [$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');
        $client = fetch_one(
            "SELECT c.*
             FROM clients c
             LEFT JOIN companies co ON co.id = c.company_id
             WHERE c.id = ?
               AND {$scopeSql}
               AND COALESCE(co.status, '') NOT IN ('Existing', 'Former Client')",
            array_merge([$clientId], $scopeParams)
        );
    }

    if (!$client) {
        http_response_code(404);
        $_SESSION['error'] = 'Client not found or you do not have access to this record.';
        redirect_path('modules/clients.php');
    }
    return $client;
}

/** Require access to a Company assigned to this user/team or linked to an assigned client. */
function require_company_access(int $companyId): ?array {
    if ($companyId <= 0) redirect_path('modules/company_list.php');

    [$scopeSql, $scopeParams] = company_scope_condition('co');
    $company = fetch_one(
        "SELECT co.* FROM companies co WHERE co.id = ? AND {$scopeSql}",
        array_merge([$companyId], $scopeParams)
    );
    if (!$company) {
        http_response_code(404);
        $_SESSION['error'] = 'Company not found or you do not have access to this record.';
        redirect_path('modules/company_list.php');
    }
    return $company;
}

if (is_admin()) {
    // Show Delete button
}
function require_admin(): void {
    if (!is_admin()) { http_response_code(403); exit('Super Admin access required.'); }
}

function require_user_admin(): void {
    if (!is_user_admin()) { http_response_code(403); exit('Admin access required.'); }
}

/** Trainee accounts have read-only CRM access. */
function require_crm_write_access(): void {
    if (current_user_role() === 'Trainee') {
        http_response_code(403);
        exit('Access denied: Trainee accounts have read-only CRM access.');
    }
}

function delete_file_if_exists(?string $path): void {
    if (!$path) return;
    $full = __DIR__ . '/../' . ltrim($path, '/');
    if (is_file($full)) @unlink($full);
}


/**
 * Field-level visibility for trainee accounts.
 * Existing roles keep their current full-access behaviour.
 */
function current_user_field_permissions(): array {
    static $permissions = null;
    if ($permissions !== null) return $permissions;

    $permissions = [];
    $user = $_SESSION['user'] ?? [];
    if (($user['role'] ?? '') !== 'Trainee' || is_admin()) return $permissions;

    $userId = (int)($user['id'] ?? 0);
    if ($userId <= 0) return $permissions;

    try {
        $row = fetch_one('SELECT field_permissions FROM users WHERE id = ?', [$userId]);
        $decoded = json_decode((string)($row['field_permissions'] ?? ''), true);
        $permissions = is_array($decoded) ? $decoded : [];
    } catch (Throwable $e) {
        // Fail closed until the database migration has been applied.
        $permissions = [];
    }
    return $permissions;
}

function can_view_field(string $field): bool {
    $user = $_SESSION['user'] ?? [];
    if (($user['role'] ?? '') !== 'Trainee' || is_admin()) return true;
    return in_array($field, current_user_field_permissions(), true);
}
