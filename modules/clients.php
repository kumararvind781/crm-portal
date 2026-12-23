<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
require_login();

$pageTitle = 'Contacts';
$pageDescription = 'View contacts and open full contact details when needed.';
$showClientPhoto = can_view_field('client_photo');
$showClientName = can_view_field('client_name');
$showClientStatus = can_view_field('client_status');
$showClientAssigned = can_view_field('client_assigned');
$showClientCompany = can_view_field('client_company');
$showClientEmail = can_view_field('client_personal_email');
$showClientMobile = can_view_field('client_mobile');


if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Export every client stored in the database, including clients linked to
    // Existing/Former Client companies. Row visibility still follows the logged-in role.
    [$clientScopeSql, $clientScopeParams] = assigned_scope_condition('c.assigned_to');
    $rows = fetch_all("
        SELECT c.*, co.company_name, u.name AS assigned_name
        FROM clients c
        LEFT JOIN companies co ON co.id = c.company_id
        LEFT JOIN users u ON u.id = c.assigned_to
        WHERE {$clientScopeSql}
        ORDER BY c.id DESC
    ", $clientScopeParams);

    // Build the export header from the actual clients table schema so all
    // current and future client columns are included, even when there are no rows.
    $schema = fetch_all("SHOW COLUMNS FROM clients");
    $exportColumns = [];
    foreach ($schema as $column) {
        if (!empty($column['Field'])) {
            $exportColumns[] = $column['Field'];
        }
    }
    $exportColumns[] = 'company_name';
    $exportColumns[] = 'assigned_name';

    // UTF-8 BOM helps Microsoft Excel open names and international text correctly.
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename=clients-full-database-' . date('Y-m-d_H-i-s') . '.csv');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    $headers = array_map(static function ($column) {
        return ucwords(str_replace('_', ' ', $column));
    }, $exportColumns);
    fputcsv($out, $headers);

    foreach ($rows as $row) {
        $line = [];
        foreach ($exportColumns as $column) {
            $value = $row[$column] ?? '';
            // Keep CSV cells safe from spreadsheet formula execution.
            if (is_string($value) && preg_match('/^[=+@\\-\\t\\r]/', $value)) {
                $value = "'" . $value;
            }
            $line[] = $value;
        }
        fputcsv($out, $line);
    }

    fclose($out);
    exit;
}

if(isset($_GET['delete']) && is_admin()){

    $clientFiles = fetch_one(
        "SELECT photo, visiting_card FROM clients WHERE id=?",
        [(int)$_GET['delete']]
    );

    delete_file_if_exists($clientFiles['photo'] ?? null);
    delete_file_if_exists($clientFiles['visiting_card'] ?? null);

    execute_query(
        "DELETE FROM clients WHERE id=?",
        [(int)$_GET['delete']]
    );

    redirect_path('modules/clients.php');
}

[$clientScopeSql, $clientScopeParams] = assigned_scope_condition('c.assigned_to');
$clients = fetch_all("
    SELECT c.*, co.company_name, u.name AS assigned_name
    FROM clients c
    LEFT JOIN companies co ON co.id = c.company_id
    LEFT JOIN users u ON u.id = c.assigned_to
    WHERE {$clientScopeSql}
      AND (c.company_id IS NULL OR NOT EXISTS (SELECT 1 FROM companies ec WHERE ec.id=c.company_id AND ec.status IN ('Existing','Former Client')))
    ORDER BY c.id DESC
", $clientScopeParams);

include __DIR__.'/../includes/header.php';
include __DIR__.'/../includes/sidebar.php';
?>

<main class="main-content">

<?php include __DIR__.'/../includes/topbar.php'; ?>

<section class="panel full-list-panel">

<div class="panel-header">

<h3>Contacts – Prospective / In Process Clients</h3>

<div class="header-actions">

<a class="btn-link"
href="<?=BASE_URL?>modules/clients.php?export=csv">
Export CSV
</a>

<?php if (current_user_role() !== 'Trainee'): ?>
<a class="btn btn-primary"
href="<?=BASE_URL?>modules/client_create.php">
Add Contact
</a>
<?php endif; ?>

</div>

</div>

<div class="table-wrap">

<table>

<thead>

<tr>
<?php if ($showClientPhoto): ?><th>Photo</th><?php endif; ?>
<?php if ($showClientName): ?><th>First Name</th><th>Last Name</th><?php endif; ?>
<?php if ($showClientCompany): ?><th>Company</th><?php endif; ?>
<?php if ($showClientEmail): ?><th>Email</th><?php endif; ?>
<?php if ($showClientMobile): ?><th>Mobile</th><?php endif; ?>
<?php if ($showClientStatus): ?><th>Status</th><?php endif; ?>
<?php if ($showClientAssigned): ?><th>Assigned</th><?php endif; ?>
<th>Action</th>
</tr>

</thead>

<tbody>

<?php foreach($clients as $row): ?>

<?php

$fullName=trim($row['name'] ?? '');

$firstName=trim($row['first_name'] ?? '');

$lastName=trim($row['last_name'] ?? '');

if($firstName=='' && $fullName!=''){

$parts=preg_split('/\s+/',$fullName);

$firstName=$parts[0] ?? '';

$lastName=implode(' ',array_slice($parts,1));

}

$id=(int)$row['id'];

?>

<tr>

<?php if ($showClientPhoto): ?>
<td>
<?php if(!empty($row['photo'])): ?>
<img class="table-thumb" src="<?=BASE_URL.esc($row['photo'])?>">
<?php else: ?>N/A<?php endif; ?>
</td>
<?php endif; ?>

<?php if ($showClientName): ?><td><?=esc($firstName)?></td><td><?=esc($lastName)?></td><?php endif; ?>

<?php if ($showClientCompany): ?><td><?=esc($row['company_name'] ?? '-')?></td><?php endif; ?>
<?php if ($showClientEmail): ?><td><?=esc($row['email_id'] ?? '-')?></td><?php endif; ?>
<?php if ($showClientMobile): ?><td><?=esc($row['phone_number'] ?? '-')?></td><?php endif; ?>

<?php if ($showClientStatus): ?>
<td><span class="badge bg-secondary"><?= esc($row['status'] ?? '-') ?></span></td>
<?php endif; ?>

<?php if ($showClientAssigned): ?><td><?=esc($row['assigned_name'] ?? '-')?></td><?php endif; ?>

<td>

<a class="table-action"
href="<?=BASE_URL?>modules/client_view.php?id=<?=$id?>">
More
</a>

<?php if (($_SESSION['user']['role'] ?? '') !== 'Trainee'): ?>
<a class="table-action" href="<?=BASE_URL?>modules/client_create.php?edit=<?=$id?>">Edit</a>
<?php endif; ?>

<?php if(is_admin()): ?>

<a
class="table-action delete"
href="<?=BASE_URL?>modules/clients.php?delete=<?=$id?>"
onclick="return confirm('Delete this client?')">
Delete
</a>

<?php endif; ?>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>

</section>

</main>

<?php include __DIR__.'/../includes/footer.php'; ?>