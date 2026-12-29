<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();

header('Content-Type: application/json; charset=UTF-8');
$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

[$scopeSql, $scopeParams] = assigned_scope_condition('c.assigned_to');
$like = '%' . $q . '%';
$rows = fetch_all("
    SELECT
        c.id,
        COALESCE(NULLIF(c.name, ''), CONCAT_WS(' ', c.first_name, c.last_name)) AS name,
        co.company_name AS company,
        COALESCE(NULLIF(c.phone_number, ''), NULLIF(c.business_phone, ''), NULLIF(c.whatsapp_number, '')) AS phone,
        COALESCE(NULLIF(c.email_id, ''), NULLIF(c.business_email, '')) AS email
    FROM clients c
    LEFT JOIN companies co ON co.id = c.company_id
    WHERE {$scopeSql}
      AND (co.status IS NULL OR co.status NOT IN ('Existing','Former Client'))
      AND (
          c.name LIKE ?
          OR c.first_name LIKE ?
          OR c.last_name LIKE ?
          OR co.company_name LIKE ?
      )
    ORDER BY c.name ASC
    LIMIT 12
", array_merge($scopeParams, [$like, $like, $like, $like]));

echo json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
