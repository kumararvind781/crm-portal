<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
if (!can_view_all_records()) {
    http_response_code(403);
    $_SESSION['error'] = 'Existing and Former Client records are accessible only to Manager and Super Admin.';
    redirect_path('index.php');
    exit;
}


$pageTitle = 'Existing Companies';
$pageDescription = 'Companies converted to Existing or Former Client status.';
$search = trim($_GET['search'] ?? '');
[$scopeSql, $scopeParams] = company_scope_condition('co');
$where = [$scopeSql, "co.status IN ('Existing','Former Client')"];
$params = $scopeParams;
if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(co.company_name LIKE ? OR co.city LIKE ? OR co.industry LIKE ?)';
    array_push($params, $like, $like, $like);
}
$companies = fetch_all("
    SELECT co.*,
        (SELECT COUNT(*) FROM clients cl WHERE cl.company_id=co.id) AS total_contacts
    FROM companies co
    WHERE " . implode(' AND ', $where) . "
    ORDER BY co.company_name ASC
", $params);

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<main class="main-content">
<?php include __DIR__ . '/../includes/topbar.php'; ?>
<section class="panel">
    <div class="panel-header">
        <div><h2>Existing Companies</h2><p>Existing and Former Client companies with their current contacts.</p></div>
        <?php if (($_SESSION['user']['role'] ?? '') !== 'Trainee'): ?>
        <a href="<?= BASE_URL ?>modules/company_create.php" class="btn btn-primary"><i class="fa fa-plus"></i> Add Company</a>
        <?php endif; ?>
    </div>
    <form method="get" style="margin:20px 0;">
        <div class="search-box">
            <input type="text" name="search" value="<?= esc($search) ?>" placeholder="Search company, city, industry">
            <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> Search</button>
            <?php if ($search !== ''): ?><a class="btn btn-outline" href="<?= BASE_URL ?>modules/existing_companies.php">Reset</a><?php endif; ?>
        </div>
    </form>
    <div class="table-responsive">
    <table class="crm-table">
        <thead><tr><th>#</th><th>Company</th><th>City</th><th>Industry</th><th>Contacts</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php if (!$companies): ?><tr><td colspan="7" class="text-center">No existing companies found.</td></tr><?php else: $i=1; foreach ($companies as $co): ?>
        <tr>
            <td><?= $i++ ?></td>
            <td><strong><?= esc($co['company_name']) ?></strong><?php if (!empty($co['website'])): ?><br><small><?= esc($co['website']) ?></small><?php endif; ?></td>
            <td><?= esc($co['city'] ?? '-') ?></td>
            <td><?= esc($co['industry'] ?? '-') ?></td>
            <td><span class="badge success"><?= (int)$co['total_contacts'] ?></span></td>
            <td><span class="badge bg-success"><?= esc($co['status']) ?></span></td>
            <td>
                <a class="btn btn-sm btn-outline" href="<?= BASE_URL ?>modules/company_view.php?id=<?= (int)$co['id'] ?>">View</a>
                <?php if (($_SESSION['user']['role'] ?? '') !== 'Trainee'): ?>
                <a class="btn btn-sm btn-outline" href="<?= BASE_URL ?>modules/company_edit.php?id=<?= (int)$co['id'] ?>">Edit</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
    </div>
</section>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
