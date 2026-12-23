<?php

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
require_login();

$pageTitle = 'Follow-ups';
$pageDescription = 'Schedule, edit, and manage follow-up reminders.';

/* ---------------- DELETE ---------------- */


/* ---------------- DELETE ---------------- */

if (isset($_GET['delete']) && is_admin()) {

    $deleteId = (int)$_GET['delete'];

    // Get follow-up details before deletion
    $oldFollowup = fetch_one(
        "SELECT id, client_id, status
         FROM follow_ups
         WHERE id = ?",
        [$deleteId]
    );

    if ($oldFollowup) {

        $deleted = execute_query(
            "DELETE FROM follow_ups WHERE id = ?",
            [$deleteId]
        );

        if ($deleted) {
            audit_log(
                'DELETE',
                'Follow-ups',
                'Follow-up deleted',
                'follow_up',
                (string)$deleteId,
                'Deleted follow-up for client ID: ' .
                $oldFollowup['client_id']
            );
        }
    }

    redirect_path('modules/followups.php');
}



/* ---------------- EDIT ---------------- */

$editId = (int) ($_GET['edit'] ?? 0);

$editItem = null;

if ($editId) {
    [$editScopeSql, $editScopeParams] = assigned_scope_condition('c.assigned_to');
    $editItem = fetch_one(
        "SELECT f.* FROM follow_ups f
         INNER JOIN clients c ON c.id=f.client_id
         WHERE f.id=? AND {$editScopeSql}",
        array_merge([$editId], $editScopeParams)
    );
    if (!$editItem) {
        http_response_code(404);
        exit('Follow-up not found or access denied.');
    }
    if (
        in_array(($editItem['status'] ?? ''), ['Scheduled', 'Pending', 'Overdue'], true)
        && !empty($editItem['followup_date'])
        && strtotime($editItem['followup_date']) < time()
    ) {
        $editItem['status'] = 'Missed';
    }
}


/* ---------------- SAVE ---------------- */


/* ---------------- SAVE ---------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_crm_write_access();

    $clientId = (int)($_POST['client_id'] ?? 0);

    $client = require_client_access($clientId);

    $companyId = !empty($client['company_id'])
        ? (int)$client['company_id']
        : null;

    $date = $_POST['followup_date'] ?? '';
    $status = trim($_POST['status'] ?? 'Scheduled');
    $platform = trim($_POST['platform'] ?? 'Call');
    $assignedTo = (int)($_POST['assigned_to'] ?? 0);
    if (!can_view_all_records() && !can_access_assigned_record($assignedTo)) $assignedTo = current_user_id();
    if ($assignedTo <= 0) $assignedTo = current_user_id();
    $notes = trim($_POST['notes'] ?? '');

    $id = (int)($_POST['id'] ?? 0);

    if ($id > 0) {

        // Fetch OLD data before update
        $oldFollowup = fetch_one(
            "SELECT f.* FROM follow_ups f INNER JOIN clients c ON c.id=f.client_id WHERE f.id = ? AND " . (can_view_all_records() ? "1=1" : assigned_scope_condition('c.assigned_to')[0]),
            array_merge([$id], can_view_all_records() ? [] : assigned_scope_condition('c.assigned_to')[1])
        );

        if (!$oldFollowup) {
            $_SESSION['error'] = 'Follow-up not found.';
            redirect_path('modules/followups.php');
            exit;
        }

        // Update existing follow-up
        $updated = execute_query(
            "UPDATE follow_ups
             SET
                client_id = ?,
                followup_date = ?,
                status = ?,
                notes = ?,
                platform = ?,
                assigned_to = ?,
                reminder_sent_at = NULL
             WHERE id = ?",
            [
                $clientId,
                $date,
                $status,
                $notes,
                $platform,
                $assignedTo,
                $id
            ]
        );

        if ($updated) {

            $changedFields = [];

            $newValues = [
                'client_id' => $clientId,
                'followup_date' => $date,
                'status' => $status,
                'notes' => $notes,
                'platform' => $platform,
                'assigned_to' => $assignedTo
            ];

            foreach ($newValues as $field => $value) {
                if (
                    (string)($oldFollowup[$field] ?? '') !==
                    (string)$value
                ) {
                    $changedFields[] = $field;
                }
            }

            audit_log(
                'UPDATE',
                'Follow-ups',
                'Follow-up updated',
                'follow_up',
                (string)$id,
                'Changed fields: ' .
                (empty($changedFields)
                    ? 'No field changes'
                    : implode(', ', $changedFields))
            );
        }

    } else {

        // Create new follow-up
        $inserted = execute_query(
            "INSERT INTO follow_ups
            (
                client_id,
                company_id,
                followup_date,
                status,
                notes,
                platform,
                assigned_to,
                created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $clientId,
                $companyId,
                $date,
                $status,
                $notes,
                $platform,
                $assignedTo,
                (int)$_SESSION['user']['id']
            ]
        );

        if ($inserted) {

            global $pdo;

            $newFollowupId = (int)$pdo->lastInsertId();

            audit_log(
                'CREATE',
                'Follow-ups',
                'Follow-up created',
                'follow_up',
                (string)$newFollowupId,
                'New follow-up created for client ID: ' . $clientId
            );
        }
    }

    redirect_path('modules/followups.php');
    exit;
}



/* ---------------- CLIENT LIST ---------------- */

[$clientScopeSql, $clientScopeParams] = assigned_scope_condition('c.assigned_to');
$clients = fetch_all("
    SELECT c.id, c.first_name, c.last_name, co.company_name
    FROM clients c
    LEFT JOIN companies co ON co.id=c.company_id
    WHERE {$clientScopeSql}
    ORDER BY c.first_name,c.last_name
", $clientScopeParams);


/* ---------------- FOLLOWUP LIST ---------------- */

[$followupScopeSql, $followupScopeParams] = assigned_scope_condition('c.assigned_to');
$followups = fetch_all("
    SELECT
        f.*,
        CONCAT(c.first_name, ' ', c.last_name) AS client_name,
        co.company_name,
        u.name AS created_name,
        au.name AS assigned_name,

        CASE
            WHEN f.status IN ('Scheduled', 'Pending', 'Overdue')
                 AND f.followup_date < NOW()
                THEN 'Missed'
            WHEN f.status IS NULL OR TRIM(f.status) = ''
                THEN CASE
                    WHEN f.followup_date < NOW() THEN 'Missed'
                    ELSE 'Scheduled'
                END
            WHEN f.status IN ('Pending', 'Overdue')
                THEN 'Scheduled'
            ELSE f.status
        END AS display_status

    FROM follow_ups f

    INNER JOIN clients c
        ON c.id = f.client_id

    LEFT JOIN companies co
        ON co.id = c.company_id

    LEFT JOIN users u
        ON u.id = f.created_by

    LEFT JOIN users au
        ON au.id = f.assigned_to

    WHERE {$followupScopeSql}

    ORDER BY
        CASE
            WHEN (f.status IN ('Scheduled', 'Pending', 'Overdue') OR f.status IS NULL OR TRIM(f.status) = '')
                 AND f.followup_date >= NOW() THEN 1
            WHEN f.status = 'Completed' THEN 2
            WHEN (f.status IN ('Scheduled', 'Pending', 'Overdue') OR f.status IS NULL OR TRIM(f.status) = '')
                 AND f.followup_date < NOW() THEN 3
            WHEN f.status = 'Missed' THEN 3
            WHEN f.status = 'Rejected' THEN 4
            WHEN f.status = 'Not Appeared' THEN 5
            WHEN f.status = 'Rescheduled' THEN 6
            WHEN f.status = 'Hold' THEN 7
            ELSE 8
        END ASC,
        f.followup_date DESC,
        f.id DESC
", $followupScopeParams);



$followupStatusClasses = [
    'Scheduled' => 'status-scheduled',
    'Completed' => 'status-completed',
    'Missed' => 'status-missed',
    'Rejected' => 'status-rejected',
    'Not Appeared' => 'status-not-appeared',
    'Rescheduled' => 'status-rescheduled',
    'Hold' => 'status-hold'
];

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';

$users = fetch_all("SELECT id, name FROM users ORDER BY name");

?>

<main class="main-content">

    <?php include __DIR__ . '/../includes/topbar.php'; ?>

    <section class="crud-layout">
        <?php if (current_user_role() !== 'Trainee'): ?>
        <article class="panel form-panel">

            <div class="panel-header">
                <h3>
                    <?= $editItem ? 'Edit Follow-up' : 'Add Follow-up' ?>
                </h3>
            </div>

            <form method="post" class="form-grid">

                <input type="hidden" name="id" value="<?= esc($editItem['id'] ?? '') ?>">

                <!-- Client -->

                <div class="full">

                    <label>Client</label>

                    <select name="client_id" required>

                        <option value="">
                            Select Client
                        </option>

                        <?php foreach ($clients as $client): ?>

                            <option value="<?= $client['id'] ?>" <?= ((int) ($editItem['client_id'] ?? 0) == (int) $client['id'])
                                  ? 'selected'
                                  : '' ?>>

                                <?= esc(
                                    $client['first_name'] . ' ' .
                                    $client['last_name'] . ' - ' .
                                    $client['company_name']
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <!-- Date -->

                <div>

                    <label>
                        Follow-up Date & Time
                    </label>

                    <input type="datetime-local" name="followup_date" value="<?= !empty($editItem['followup_date'])
                        ? date('Y-m-d\TH:i', strtotime($editItem['followup_date']))
                        : '' ?>" required>

                </div>

                <!-- Status -->

                <div>

                    <label>Status</label>

                    <select name="status">

                        <?php

                        $statusList = [
                            'Scheduled',
                            'Completed',
                            'Missed',
                            'Rejected',
                            'Not Appeared',
                            'Rescheduled',
                            'Hold'
                        ];
                        $currentStatus = $editItem['status'] ?? 'Scheduled';
                        // Keep legacy values visible while editing old records; new selections use the updated list.
                        if ($currentStatus !== '' && !in_array($currentStatus, $statusList, true)) {
                            array_unshift($statusList, $currentStatus);
                        }

                        foreach ($statusList as $status):

                            ?>

                            <option value="<?= $status ?>" <?= ($currentStatus == $status)

                                  ? 'selected'

                                  : '' ?>>

                                <?= $status ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div>
                    <label>Platform</label>
                    <select name="platform" class="form-control">
                        <option value="" selected>Select Platform</option>
                        <?php
                        $platforms = ['Call', 'Whatsapp', 'Online meeting', 'Personal meeting', 'Email'];
                        $currentPlatform = $editItem['platform'] ?? '';
                        // Preserve any legacy platform value when editing an older follow-up.
                        if ($currentPlatform !== '' && !in_array($currentPlatform, $platforms, true)) {
                            array_unshift($platforms, $currentPlatform);
                        }
                        foreach ($platforms as $p):
                            ?>
                            <option value="<?= esc($p) ?>" <?= $currentPlatform === $p ? 'selected' : '' ?>>
                                <?= esc($p) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Follow Up Person</label>
                    <select name="assigned_to" class="form-control">
                        <option value="">Select User</option>
                        <?php
                        $currentAssigned = (int) ($editItem['assigned_to'] ?? 0);
                        foreach ($users as $user):
                            ?>
                            <option value="<?= (int) $user['id'] ?>" <?= $currentAssigned === (int) $user['id'] ? 'selected' : '' ?>>
                                <?= esc($user['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Notes -->

                <div class="full">

                    <label>Notes</label>

                    <textarea name="notes" rows="5"
                        placeholder="Enter follow-up notes..."><?= esc($editItem['notes'] ?? '') ?></textarea>

                </div>

                <!-- Buttons -->

                <div class="full d-flex gap-2">

                    <button type="submit" class="btn btn-primary">

                        <?= $editItem ? 'Update Follow-up' : 'Save Follow-up' ?>

                    </button>

                    <?php if ($editItem): ?>

                        <a href="<?= BASE_URL ?>modules/followups.php" class="btn btn-secondary">

                            Cancel

                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </article>
        <?php endif; ?>

        <article class="panel">

            <div class="panel-header">
                <h3>Scheduled Follow-ups</h3>

            </div>
            <input type="text" id="followupSearch" placeholder="Search follow-ups..." onkeyup="searchFollowups()">

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>Client</th>
                            <th>Company</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Platform</th>
                            <th>Follow Up Person</th>
                            <th>Notes</th>

                            <th width="180">Action</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($followups)): ?>

                            <tr>
                                <td colspan="7" class="text-center">
                                    No follow-ups found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($followups as $row): ?>

                                <tr>

                                    <td>

                                        <strong>

                                            <?= esc($row['client_name']) ?>

                                        </strong>

                                    </td>

                                    <td>

                                        <?= esc($row['company_name'] ?? '-') ?>

                                    </td>

                                    <td>

                                        <?= date('d M, h:i A', strtotime($row['followup_date'])) ?>

                                    </td>

                                    <td>

                                        <span class="badge followup-status <?= esc($followupStatusClasses[$row['display_status']] ?? 'status-neutral') ?>">
                                            <?= esc($row['display_status']) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= esc($row['platform']) ?>
                                    </td>
                                    <td>
                                        <?= esc($row['assigned_name'] ?? '-') ?>
                                    </td>

                                    <td>

                                        <?= nl2br(esc($row['notes'])) ?>

                                    </td>

                                    <td>

                                        <?= esc($row['created_name'] ?? '-') ?>

                                    </td>

                                    <td class="action-cell">

                                        <a class="table-action"
                                            href="<?= BASE_URL ?>modules/client_view.php?id=<?= $row['client_id'] ?>">

                                            View Client

                                        </a>

                                        <?php if (current_user_role() !== 'Trainee'): ?><a class="table-action"
                                            href="<?= BASE_URL ?>modules/followups.php?edit=<?= $row['id'] ?>">

                                            Edit

                                        </a><?php endif; ?>

                                        <?php if (is_admin()): ?>

                                            <a class="table-action delete"
                                                href="<?= BASE_URL ?>modules/followups.php?delete=<?= $row['id'] ?>"
                                                onclick="return confirm('Delete this follow-up?')">

                                                Delete

                                            </a>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </article>

    </section>

</main>

<style>
.followup-status { display:inline-block; padding:6px 11px; border-radius:20px; font-weight:600; font-size:12px; line-height:1.2; }
.followup-status.status-scheduled { background:#dbeafe; color:#1d4ed8; }
.followup-status.status-completed { background:#dcfce7; color:#166534; }
.followup-status.status-missed { background:#fee2e2; color:#b91c1c; }
.followup-status.status-rejected { background:#fce7f3; color:#9d174d; }
.followup-status.status-not-appeared { background:#ffedd5; color:#9a3412; }
.followup-status.status-rescheduled { background:#ede9fe; color:#6d28d9; }
.followup-status.status-hold { background:#fef3c7; color:#92400e; }
.followup-status.status-neutral { background:#e5e7eb; color:#374151; }
</style>

<script>function searchFollowups() { let input = document.getElementById('followupSearch').value.toLowerCase(), rows = document.querySelectorAll('table tbody tr'); rows.forEach(row => row.style.display = row.innerText.toLowerCase().includes(input) ? '' : 'none'); }</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>