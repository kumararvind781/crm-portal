<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
if (!can_view_all_records()) {
    http_response_code(403);
    $_SESSION['error'] = 'Existing and Former Client records are accessible only to Manager and Super Admin.';
    redirect_path('index.php');
    exit;
}


$pageTitle = 'Existing Contacts';
$pageDescription = 'Contacts associated with Existing or Former Client companies.';
$showPhoto = can_view_field('client_photo');
$showName = can_view_field('client_name');
$showStatus = can_view_field('client_status');
$showAssigned = can_view_field('client_assigned');
$showCompany = can_view_field('client_company');
$showEmail = can_view_field('client_personal_email');
$showMobile = can_view_field('client_mobile');

[$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');
$clients = fetch_all("
    SELECT c.*, co.company_name, co.status AS company_status, u.name AS assigned_name
    FROM clients c
    INNER JOIN companies co ON co.id = c.company_id
    LEFT JOIN users u ON u.id = c.assigned_to
    WHERE {$scopeSql} AND co.status IN ('Existing','Former Client')
    ORDER BY co.company_name ASC, c.name ASC
", $scopeParams);

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<main class="main-content">
<?php include __DIR__ . '/../includes/topbar.php'; ?>
<section class="panel full-list-panel">
    <div class="panel-header">
        <div><h3>Existing Contacts</h3><p>All contacts currently linked to Existing or Former Client companies.</p></div>
    </div>
    <div class="table-wrap">
    <table>
        <thead><tr>
            <?php if ($showPhoto): ?><th>Photo</th><?php endif; ?>
            <?php if ($showName): ?><th>First Name</th><th>Last Name</th><?php endif; ?>
            <?php if ($showCompany): ?><th>Company</th><?php endif; ?>
            <?php if ($showEmail): ?><th>Email</th><?php endif; ?>
            <?php if ($showMobile): ?><th>Mobile</th><?php endif; ?>
            <?php if ($showStatus): ?><th>Contact Status</th><?php endif; ?>
            <th>Company Status</th>
            <?php if ($showAssigned): ?><th>Assigned</th><?php endif; ?>
            <th>Action</th>
        </tr></thead>
        <tbody>
        <?php if (!$clients): ?><tr><td colspan="10" class="text-center">No existing contacts found.</td></tr><?php else: foreach ($clients as $row):
            $fullName=trim($row['name'] ?? '');
            $firstName=trim($row['first_name'] ?? '');
            $lastName=trim($row['last_name'] ?? '');
            if ($firstName === '' && $fullName !== '') { $parts=preg_split('/\s+/', $fullName); $firstName=$parts[0] ?? ''; $lastName=implode(' ',array_slice($parts,1)); }
            $id=(int)$row['id'];
        ?>
        <tr>
            <?php if ($showPhoto): ?><td><?php if (!empty($row['photo'])): ?><img class="table-thumb" src="<?= BASE_URL . esc($row['photo']) ?>"><?php else: ?>N/A<?php endif; ?></td><?php endif; ?>
            <?php if ($showName): ?><td><?= esc($firstName) ?></td><td><?= esc($lastName) ?></td><?php endif; ?>
            <?php if ($showCompany): ?><td><?= esc($row['company_name'] ?? '-') ?></td><?php endif; ?>
            <?php if ($showEmail): ?><td><?= esc($row['email_id'] ?? '-') ?></td><?php endif; ?>
            <?php if ($showMobile): ?><td><?= esc($row['phone_number'] ?? '-') ?></td><?php endif; ?>
            <?php if ($showStatus): ?><td><span class="badge bg-secondary"><?= esc($row['status'] ?? '-') ?></span></td><?php endif; ?>
            <td><span class="badge bg-success"><?= esc($row['company_status']) ?></span></td>
            <?php if ($showAssigned): ?><td><?= esc($row['assigned_name'] ?? '-') ?></td><?php endif; ?>
            <td>
                <a class="table-action" href="<?= BASE_URL ?>modules/client_view.php?id=<?= $id ?>">More</a>
                <?php if (($_SESSION['user']['role'] ?? '') !== 'Trainee'): ?><a class="table-action" href="<?= BASE_URL ?>modules/client_create.php?edit=<?= $id ?>">Edit</a><?php endif; ?>
            </td>
        </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    </div>
</section>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
