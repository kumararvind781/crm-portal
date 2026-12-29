<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
require_login();

$pageTitle = 'References';
$pageDescription = 'Contacts who referred clients to Unire.';

$q = trim($_GET['q'] ?? '');
[$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');

$sql = "
    SELECT
        c.id AS referred_client_id,
        COALESCE(NULLIF(c.name,''), CONCAT_WS(' ', c.first_name, c.last_name)) AS referred_client_name,
        c.created_at AS referred_date,
        c.referred_by_name,
        c.referred_by_company,
        c.referred_by_client_id,
        c.company_id AS referred_company_id,
        co.company_name AS referred_client_company,
        COALESCE(NULLIF(rc.name,''), NULLIF(TRIM(CONCAT_WS(' ', rc.first_name, rc.last_name)), ''), c.referred_by_name) AS referrer_name,
        rc.company_id AS referrer_company_id,
        COALESCE(rco.company_name, c.referred_by_company, '') AS referrer_company
    FROM clients c
    LEFT JOIN companies co ON co.id = c.company_id
    LEFT JOIN clients rc ON rc.id = c.referred_by_client_id
    LEFT JOIN companies rco ON rco.id = rc.company_id
    WHERE c.referred_by_name IS NOT NULL AND TRIM(c.referred_by_name) <> ''
      AND {$scopeSql}
";
if (!can_view_all_records()) {
    $sql .= " AND (co.status IS NULL OR co.status NOT IN ('Existing','Former Client'))
              AND (rco.status IS NULL OR rco.status NOT IN ('Existing','Former Client'))";
}
$params = $scopeParams;
if ($q !== '') {
    $sql .= " AND (
        c.referred_by_name LIKE ? OR c.referred_by_company LIKE ?
        OR c.name LIKE ? OR c.first_name LIKE ? OR c.last_name LIKE ?
        OR co.company_name LIKE ?
    )";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
$sql .= " ORDER BY c.id DESC LIMIT 1000";
$rows = fetch_all($sql, $params);

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<main class="main-content">
    <?php include __DIR__ . '/../includes/topbar.php'; ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2>References</h2>
                <p>Who referred which client and from which company.</p>
            </div>
            <form method="get" class="d-flex gap-2">
                <input type="search" name="q" class="form-control" value="<?= esc($q) ?>"
                       placeholder="Search referrer, company or client">
                <button class="btn btn-primary" type="submit"><i class="fa fa-search"></i> Search</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Referred By</th>
                        <th>Referrer Company</th>
                        <th>Referred Client</th>
                        <th>Client Company</th>
                        <th>Date Added</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="5" class="text-center text-muted">No references found.</td></tr>
                <?php else: foreach ($rows as $row): ?>
                    <tr>
                        <td>
                            <?php if (!empty($row['referred_by_client_id'])): ?>
                                <a href="<?= BASE_URL ?>modules/client_view.php?id=<?= (int)$row['referred_by_client_id'] ?>"
                                   class="text-success fw-semibold">
                                    <?= esc($row['referrer_name'] ?: 'View contact') ?>
                                </a>
                            <?php else: ?>
                                <?= esc($row['referrer_name'] ?: '-') ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($row['referrer_company_id'])): ?>
                                <a href="<?= BASE_URL ?>modules/company_view.php?id=<?= (int)$row['referrer_company_id'] ?>"
                                   class="text-success fw-semibold">
                                    <?= esc($row['referrer_company'] ?: 'View company') ?>
                                </a>
                            <?php else: ?>
                                <?= esc($row['referrer_company'] ?: '-') ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="<?= BASE_URL ?>modules/client_view.php?id=<?= (int)$row['referred_client_id'] ?>"
                               class="text-success fw-semibold">
                                <?= esc($row['referred_client_name'] ?: 'View client') ?>
                            </a>
                        </td>
                        <td>
                            <?php if (!empty($row['referred_company_id'])): ?>
                                <a href="<?= BASE_URL ?>modules/company_view.php?id=<?= (int)$row['referred_company_id'] ?>"
                                   class="text-success fw-semibold">
                                    <?= esc($row['referred_client_company'] ?: 'View company') ?>
                                </a>
                            <?php else: ?>
                                <?= esc($row['referred_client_company'] ?: '-') ?>
                            <?php endif; ?>
                        </td>
                        <td><?= !empty($row['referred_date']) ? esc(date('d M Y', strtotime($row['referred_date']))) : '-' ?></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php include __DIR__ . '/../includes/footer.php'; ?>
