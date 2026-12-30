<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
require_login();
require_crm_write_access();

$pageTitle = 'Add Contact';
$pageDescription = 'Create or update a full Contact profile with contact and media details.';

$editId = (int) ($_GET['edit'] ?? 0);
$client = $editId ? require_client_access($editId) : null;
if ($client)
    $pageTitle = 'Edit Contact';

[$companyScopeSql, $companyScopeParams] = company_scope_condition('co');

// On edit, always include the current linked company for this accessible client.
if ($client && !empty($client['company_id'])) {
    $companyScopeSql = "({$companyScopeSql}) OR co.id = ?";
    $companyScopeParams[] = (int)$client['company_id'];
}

$companies = fetch_all(
    "SELECT DISTINCT co.id, co.company_name
     FROM companies co
     WHERE {$companyScopeSql}
     ORDER BY co.company_name ASC",
    $companyScopeParams
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $existing = $id ? require_client_access($id) : null;
    if ($id && !$existing) {
        http_response_code(404);
        exit('Client not found.');
    }

    $photo = $existing['photo'] ?? null;
    $visitingCard = $existing['visiting_card'] ?? null;

    if (!empty($_FILES['photo']['name'])) {
        $uploaded = upload_card_file($_FILES['photo'], false);
        if ($uploaded) {
            if ($photo !== $uploaded) {
                delete_file_if_exists($photo);
            }
            $photo = $uploaded;
        }
    }

    if (!empty($_FILES['visiting_card']['name'])) {
        $uploadedCard = upload_card_file($_FILES['visiting_card'], true);
        if ($uploadedCard) {
            if ($visitingCard !== $uploadedCard) {
                delete_file_if_exists($visitingCard);
            }
            $visitingCard = $uploadedCard;
        }
    }

    $salutation = trim($_POST['salutation'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName = trim($_POST['last_name'] ?? '');
    $designation = trim($_POST['designation'] ?? '');
    $fullName = trim($salutation . ' ' . $firstName . ' ' . $lastName);
    $newCompanyId = !empty($_POST['company_id'])
        ? (int) $_POST['company_id']
        : null;

    $businessEmail = trim($_POST['business_email'] ?? '');
    $businessPhone = trim($_POST['business_phone'] ?? '');
    $leadSource = trim($_POST['lead_source'] ?? '');

    // Referral contacts must be selected from existing CRM contacts.
    $referralName = trim($_POST['referred_by_name'] ?? '');
    $referralCompany = trim($_POST['referred_by_company'] ?? '');
    $referralNumber = trim($_POST['referred_by_number'] ?? '');
    $referralEmail = trim($_POST['referred_by_email'] ?? '');
    $referralClientId = (int)($_POST['referred_by_client_id'] ?? 0);
    $previousReferralName = trim((string)($existing['referred_by_name'] ?? ''));
    if ($referralClientId <= 0 && $referralName !== '' && $referralName === $previousReferralName) {
        $referralClientId = (int)($existing['referred_by_client_id'] ?? 0);
    }

    if ($referralName !== '' && ($referralClientId > 0)) {
        [$refScopeSql, $refScopeParams] = assigned_scope_condition('rc.assigned_to');
        $referralContact = fetch_one(
            "SELECT rc.id,
                    COALESCE(NULLIF(rc.name, ''), CONCAT_WS(' ', rc.first_name, rc.last_name)) AS name,
                    co.company_name AS company,
                    COALESCE(NULLIF(rc.phone_number, ''), NULLIF(rc.business_phone, ''), NULLIF(rc.whatsapp_number, '')) AS phone,
                    COALESCE(NULLIF(rc.email_id, ''), NULLIF(rc.business_email, '')) AS email
             FROM clients rc
             LEFT JOIN companies co ON co.id = rc.company_id
             WHERE rc.id = ? AND {$refScopeSql}
             LIMIT 1",
            array_merge([$referralClientId], $refScopeParams)
        );
        if (!$referralContact) {
            http_response_code(403);
            exit('Selected referral contact is not available in your CRM access scope.');
        }
        $referralName = (string)$referralContact['name'];
        $referralCompany = (string)($referralContact['company'] ?? '');
        $referralNumber = (string)($referralContact['phone'] ?? '');
        $referralEmail = (string)($referralContact['email'] ?? '');
    } elseif ($referralName !== '' && $referralName !== $previousReferralName) {
        http_response_code(422);
        exit('Please select a referral contact from the existing CRM suggestions. Manual referral entry is not allowed.');
    } elseif ($referralName === '') {
        $referralCompany = $referralNumber = $referralEmail = '';
    }

    // Keep the saved status if the edit form submits an empty/unmatched value.
    $postedStatus = trim($_POST['status'] ?? '');
    $clientStatus = $postedStatus !== ''
        ? $postedStatus
        : trim((string)($existing['status'] ?? 'Active'));
    if ($clientStatus === '') {
        $clientStatus = 'Active';
    }

    /*
     * Any user who can create/edit interactions may assign the client to
     * any ACTIVE CRM user. Trainee accounts remain read-only because
     * require_crm_write_access() blocks them before this code is reached.
     */
    $postedAssignedTo = (int)($_POST['assigned_to'] ?? 0);
    $validAssignee = $postedAssignedTo > 0
        ? fetch_one(
            "SELECT id FROM users WHERE id = ? AND LOWER(status) = 'active' LIMIT 1",
            [$postedAssignedTo]
        )
        : null;

    $assignedTo = $validAssignee
        ? (int)$validAssignee['id']
        : current_user_id();

    // A user may select only a company within their accessible company scope.
    // The company scope includes companies linked to clients assigned to them.
    if ($newCompanyId) {
        $sameExistingCompany = $existing
            && (int)($existing['company_id'] ?? 0) === $newCompanyId;

        if (!$sameExistingCompany) {
            require_company_access($newCompanyId);
        }
    }

    $params = [
        $fullName,
        $salutation,
        $firstName,
        $lastName,
        $designation,
        trim($_POST['person_address'] ?? ''),
        $newCompanyId,
        trim($_POST['person_city'] ?? ''),
        trim($_POST['person_country'] ?? ''),
        trim($_POST['email_id'] ?? ''),
        $businessEmail,
        trim($_POST['phone_number'] ?? ''),
        $businessPhone,
        trim($_POST['whatsapp_number'] ?? ''),
        $photo,
        trim($_POST['linkedin_profile_url'] ?? ''),
        $visitingCard,
        trim($_POST['events_met_at'] ?? ''),
        $referralName,
        $referralCompany,
        $referralNumber,
        $referralEmail,
        ($referralClientId > 0 ? $referralClientId : null),
        $clientStatus,
        $leadSource,
        $assignedTo,
        !empty($_POST['first_connected_by']) ? (int) $_POST['first_connected_by'] : null,
        trim($_POST['notes'] ?? '')
    ];

  
if ($id) {

    // Capture existing record before updating
    $oldClient = fetch_one(
        "SELECT * FROM clients WHERE id = ?",
        [$id]
    );

    if (!$oldClient) {
        die('Client record not found.');
    }

    $oldCompanyId = !empty($oldClient['company_id'])
        ? (int)$oldClient['company_id']
        : null;

    // Preserve previous company history
    if (
        $oldCompanyId &&
        $oldCompanyId !== $newCompanyId
    ) {
        execute_query(
            "INSERT IGNORE INTO client_old_companies
             (client_id, company_id)
             VALUES (?, ?)",
            [$id, $oldCompanyId]
        );
    }

    $params[] = $id;

    $updated = execute_query(
        'UPDATE clients SET
            name=?,
            salutation=?,
            first_name=?,
            last_name=?,
            designation=?,
            person_address=?,
            company_id=?,
            person_city=?,
            person_country=?,
            email_id=?,
            business_email=?,
            phone_number=?,
            business_phone=?,
            whatsapp_number=?,
            photo=?,
            linkedin_profile_url=?,
            visiting_card=?,
            events_met_at=?,
            referred_by_name=?,
            referred_by_company=?,
            referred_by_number=?,
            referred_by_email=?,
            referred_by_client_id=?,
            status=?,
            lead_source=?,
            assigned_to=?,
            first_connected_by=?,
            notes=?
         WHERE id=?',
        $params
    );

    if ($updated) {
        $trackedFields = [
            'name',
            'designation',
            'company_id',
            'status',
            'assigned_to'
        ];

        $changedFields = [];

        foreach ($trackedFields as $field) {
            $newValue = $field === 'company_id'
                ? ($newCompanyId ?? '')
                : ($field === 'name'
                    ? $fullName
                    : ($field === 'designation'
                        ? $designation
                        : ($field === 'status'
                            ? $clientStatus
                            : $assignedTo)));
            if ((string)($oldClient[$field] ?? '') !== (string)$newValue) {
                $changedFields[] = $field;
            }
        }

        $auditOld = [];
        $auditNew = [];
        $clientAuditFields = [
            'name', 'salutation', 'first_name', 'last_name', 'designation',
            'person_address', 'company_id', 'person_city', 'person_country',
            'email_id', 'business_email', 'phone_number', 'business_phone',
            'whatsapp_number', 'photo', 'linkedin_profile_url', 'visiting_card',
            'events_met_at', 'referred_by_name', 'referred_by_company',
            'referred_by_number', 'referred_by_email', 'referred_by_client_id',
            'status', 'lead_source', 'assigned_to', 'first_connected_by', 'notes'
        ];
        foreach ($clientAuditFields as $index => $field) {
            $before = $oldClient[$field] ?? '';
            $after = $params[$index] ?? '';
            if ((string)$before !== (string)$after) {
                $auditOld[$field] = $before;
                $auditNew[$field] = $after;
            }
        }

        audit_log(
            'UPDATE',
            'Clients',
            'Client updated',
            'client',
            (string)$id,
            'Client details updated',
            [],
            $auditOld,
            $auditNew
        );
    }

    } else {
        // Create a new contact using the same normalized fields as the edit path.
        $inserted = execute_query(
            'INSERT INTO clients (
                name, salutation, first_name, last_name, designation,
                person_address, company_id, person_city, person_country,
                email_id, business_email, phone_number, business_phone,
                whatsapp_number, photo, linkedin_profile_url, visiting_card,
                events_met_at, referred_by_name, referred_by_company,
                referred_by_number, referred_by_email, referred_by_client_id,
                status, lead_source, assigned_to, first_connected_by, notes
            ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            $params
        );
        if (!$inserted) {
            throw new RuntimeException('Unable to create contact record.');
        }
        global $pdo;
        $newClientId = (int)$pdo->lastInsertId();
        audit_log(
            'CREATE', 'Clients', 'Client created', 'client',
            (string)$newClientId, 'New contact created'
        );
    }

    // Client lifecycle automation:
    // When a contact is marked Onboarded, promote the linked company to
    // Existing. Do not downgrade/change a company's status when contacts
    // are moved away; company status remains under manual control afterward.
    $clientSaveSucceeded = $id > 0
        ? (!empty($updated))
        : (!empty($inserted));

    $isNewOnboarding = !$existing
        || trim((string)($existing['status'] ?? '')) !== 'Onboarded';

    if ($clientSaveSucceeded && $isNewOnboarding && $clientStatus === 'Onboarded' && $newCompanyId) {
        $companyBeforeOnboarding = fetch_one(
            'SELECT id, status, company_name FROM companies WHERE id = ? LIMIT 1',
            [$newCompanyId]
        );

        if ($companyBeforeOnboarding && ($companyBeforeOnboarding['status'] ?? '') !== 'Existing') {
            execute_query(
                "UPDATE companies SET status = 'Existing' WHERE id = ?",
                [$newCompanyId]
            );

            audit_log(
                'UPDATE',
                'Companies',
                'Company automatically marked Existing',
                'company',
                (string)$newCompanyId,
                'Company promoted to Existing because client ' . ($fullName ?: ('#' . ($id ?: ($newClientId ?? 0)))) . ' was marked Onboarded'
            );
        }

        // All contacts of an Existing company are treated as onboarded clients.
        // This keeps the Existing Clients page status consistent with the lifecycle.
        execute_query(
            "UPDATE clients SET status = 'Onboarded' WHERE company_id = ? AND status = 'Active'",
            [$newCompanyId]
        );
    }

    redirect_path('modules/clients.php');
}

$users = fetch_all('SELECT id, name FROM users ORDER BY name ASC');

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<main class="main-content">
    <?php include __DIR__ . '/../includes/topbar.php'; ?>

    <style>
        .main-content {
            background: #f4f7fb;
            min-height: 100vh
        }

        .page-wrap {
            max-width: 1500px
        }

        .panel {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 10px 28px rgba(15, 23, 42, .07)
        }

        .panel-head {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #fff;
            border-radius: 18px 18px 0 0
        }

        .panel-head .sub {
            color: rgba(255, 255, 255, .72);
            font-size: .88rem
        }

        .form-card {
            background: #fff;
            border-radius: 18px;
            padding: 1.25rem
        }

        .form-label {
            font-size: .76rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #64748b;
            font-weight: 700;
            margin-bottom: .35rem
        }

        .preview-thumb {
            width: 110px;
            height: 110px;
            object-fit: cover;
            border-radius: 14px;
            border: 1px solid #e5e7eb
        }

        .file-box {
            border: 1px dashed #d1d5db;
            border-radius: 14px;
            padding: 1rem;
            background: #f8fafc
        }

        .actions {
            display: flex;
            gap: .75rem;
            flex-wrap: wrap
        }

        /* International telephone input */
        .iti {
            width: 100%;
        }

        .iti input {
            width: 100%;
        }
    </style>

    <div class="container-fluid page-wrap px-4 py-4">
        <div class="panel">
            <div class="panel-head p-4 p-lg-5 d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <div class="sub mb-1">Contact Profile</div>
                    <h2 class="fw-bold mb-1"><?php echo $client ? 'Edit Contact' : 'Add New Contact'; ?></h2>
                    <div class="sub">Create or update a full contact profile with contact and media details.</div>
                </div>
                <a class="btn btn-light" href="<?php echo BASE_URL; ?>modules/clients.php">Back to Contacts</a>
            </div>

            <div class="form-card">
                <form method="post" enctype="multipart/form-data" class="row g-4">
                    <input type="hidden" name="id" value="<?php echo esc($client['id'] ?? ''); ?>">

                    <div class="col-md-4">
                        <label class="form-label">Salutation</label>
                        <select name="salutation" class="form-select">
                            <?php foreach (['Mr', 'Mrs', 'Ms', 'Dr', 'Prof'] as $s): ?>
                                <option value="<?php echo $s; ?>" <?php echo (($client['salutation'] ?? '') === $s) ? 'selected' : ''; ?>><?php echo $s; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">First Name</label>
                        <input type="text" name="first_name" class="form-control"
                            value="<?php echo esc($client['first_name'] ?? ''); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Last Name</label>
                        <input type="text" name="last_name" class="form-control"
                            value="<?php echo esc($client['last_name'] ?? ''); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Designation</label>
                        <input type="text" name="designation" class="form-control"
                            value="<?php echo esc($client['designation'] ?? ''); ?>">
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Person Address</label>
                        <input type="text" name="person_address" class="form-control"
                            value="<?php echo esc($client['person_address'] ?? ''); ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Company Name</label>
                        <select name="company_id" class="form-select">
                            <option value="">No Company / Not Associated</option>
                            <?php foreach ($companies as $company): ?>
                                <option value="<?php echo (int) $company['id']; ?>" <?php echo ((int) ($client['company_id'] ?? 0) === (int) $company['id']) ? 'selected' : ''; ?>>
                                    <?php echo esc($company['company_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Person City</label>
                        <input type="text" name="person_city" class="form-control"
                            value="<?php echo esc($client['person_city'] ?? ''); ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Person Country</label>
                        <input type="text" name="person_country" class="form-control"
                            value="<?php echo esc($client['person_country'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Personal Email ID</label>
                        <input type="email" name="email_id" class="form-control"
                            value="<?php echo esc($client['email_id'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Business Email ID</label>
                        <input type="email" name="business_email" class="form-control"
                            value="<?php echo esc($client['business_email'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Office Telephone</label>
                        <input type="tel" id="business_phone" name="business_phone" class="form-control crm-phone" data-country-source="person_country"
                            value="<?php echo esc($client['business_phone'] ?? ''); ?>"
                            placeholder="Enter office landline number" autocomplete="tel">
                        <small class="text-muted">Country code follows Person Country. You can change it if required.</small>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Business Mobile Number</label>
                        <input type="tel" name="phone_number" class="form-control crm-phone" data-country-source="person_country"
                            value="<?php echo esc($client['phone_number'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Personal Mobile Number</label>
                        <input type="tel" name="whatsapp_number" class="form-control crm-phone" data-country-source="person_country"
                            value="<?php echo esc($client['whatsapp_number'] ?? ''); ?>">
                    </div>

                    <div class="col-md-6">
                        <div class="file-box h-100">
                            <label class="form-label">Photo of Person</label>
                            <input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            <?php if (!empty($client['photo'])): ?>
                                <div class="mt-3"><img class="preview-thumb"
                                        src="<?php echo BASE_URL . esc($client['photo']); ?>" alt="Photo"></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="file-box h-100">
                            <label class="form-label">Visiting Card (pdf, jpg)</label>
                            <input type="file" name="visiting_card" class="form-control"
                                accept=".pdf,.jpg,.jpeg,.png,.webp">
                            <?php if (!empty($client['visiting_card'])): ?>
                                <div class="mt-3 small text-muted">
                                    <a href="<?php echo BASE_URL . esc($client['visiting_card']); ?>"
                                       target="_blank" rel="noopener noreferrer">
                                        <?php echo (strtolower(pathinfo($client['visiting_card'], PATHINFO_EXTENSION)) === 'pdf')
                                            ? 'Open uploaded PDF in new tab'
                                            : 'View uploaded card in new tab'; ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">LinkedIn Profile URL</label>
                        <input type="url" name="linkedin_profile_url" class="form-control"
                            value="<?php echo esc($client['linkedin_profile_url'] ?? ''); ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Event(s) Met At</label>
                        <input type="text" name="events_met_at" class="form-control"
                            value="<?php echo esc($client['events_met_at'] ?? ''); ?>">
                    </div>

                    <div class="col-md-3 position-relative">
                        <label class="form-label">Referred By - Name</label>
                        <input type="text" id="referred_by_name" name="referred_by_name" class="form-control"
                            value="<?php echo esc($client['referred_by_name'] ?? ''); ?>" autocomplete="off"
                            placeholder="Type to search existing contacts">
                        <input type="hidden" id="referred_by_client_id" name="referred_by_client_id" value="<?= (int)($client['referred_by_client_id'] ?? 0) ?>">
                        <div id="referralSuggestions" class="list-group position-absolute shadow-sm" style="z-index:1050;max-height:220px;overflow:auto;display:none;min-width:280px;left:0;right:0;"></div>
                        <small class="text-muted">Select a contact from the existing CRM records. New manual referrals are not allowed.</small>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Referred By - Company</label>
                        <input type="text" id="referred_by_company" name="referred_by_company" class="form-control" readonly
                            value="<?php echo esc($client['referred_by_company'] ?? ''); ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Referred By - Number</label>
                        <input type="text" id="referred_by_number" name="referred_by_number" class="form-control" readonly
                            value="<?php echo esc($client['referred_by_number'] ?? ''); ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Referred By - Email</label>
                        <input type="text" id="referred_by_email" name="referred_by_email" class="form-control" readonly
                            value="<?php echo esc($client['referred_by_email'] ?? ''); ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Lead Source</label>
                        <select name="lead_source" class="form-select">
                            <option value="">Select Lead Source</option>
                            <?php foreach (['Reference', 'Website', 'Exhibition', 'Cold Call', 'LinkedIn', 'Email', 'Other'] as $source): ?>
                                <option value="<?= esc($source) ?>" <?= (($client['lead_source'] ?? '') === $source) ? 'selected' : '' ?>>
                                    <?= esc($source) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <?php $statusOptions = ['In Discussion', 'Not Responding', 'Not Interested', 'Not Relevant', 'Future Followed Up']; ?>
                        <select name="status" class="form-select">
                            <option value="" disabled <?= !in_array(($client['status'] ?? ''), $statusOptions, true) ? 'selected' : '' ?>>Select Status</option>
                            <?php foreach ($statusOptions as $statusOption): ?>
                                <option value="<?= esc($statusOption) ?>" <?= (($client['status'] ?? '') === $statusOption) ? 'selected' : '' ?>>
                                    <?= esc($statusOption) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Assigned User</label>
                        <select name="assigned_to" class="form-select">
                            <option value="0">Select User</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo (int) $u['id']; ?>" <?php echo ((int) ($client['assigned_to'] ?? 0) === (int) $u['id']) ? 'selected' : ''; ?>><?php echo esc($u['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">First Connected By</label>
                        <select name="first_connected_by" class="form-select">
                            <option value="">Select User</option>
                            <?php foreach ($users as $u): ?>
                                <option value="<?php echo (int) $u['id']; ?>"
                                    <?php echo ((int) ($client['first_connected_by'] ?? 0) === (int) $u['id']) ? 'selected' : ''; ?>>
                                    <?php echo esc($u['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">User who first connected or introduced this client.</small>
                    </div>

                                <div class="col-md-4">
                    <label class="form-label">Notes</label>
                    <textarea
                        name="notes"
                        class="form-control"
                        rows="3"
                        placeholder="Enter notes..."
                    ><?= esc($client['notes'] ?? '') ?></textarea>
                </div>

                    <div class="col-12">
                        <div class="actions pt-2">
                            <button class="btn btn-primary px-4"
                                type="submit"><?php echo $client ? 'Update Contact' : 'Save Contact'; ?></button>
                            <a class="btn btn-outline-secondary"
                                href="<?php echo BASE_URL; ?>modules/clients.php">Cancel</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const nameInput = document.getElementById('referred_by_name');
    const idInput = document.getElementById('referred_by_client_id');
    const companyInput = document.getElementById('referred_by_company');
    const phoneInput = document.getElementById('referred_by_number');
    const emailInput = document.getElementById('referred_by_email');
    const suggestions = document.getElementById('referralSuggestions');
    if (!nameInput || !idInput || !suggestions) return;

    let timer = null;
    let requestNo = 0;
    const originalReferralName = nameInput.value.trim();

    nameInput.addEventListener('input', function () {
        const q = this.value.trim();
        idInput.value = '';
        companyInput.value = '';
        phoneInput.value = '';
        emailInput.value = '';
        clearTimeout(timer);
        if (q.length < 2) {
            suggestions.style.display = 'none';
            suggestions.innerHTML = '';
            return;
        }
        timer = setTimeout(async function () {
            const current = ++requestNo;
            try {
                const response = await fetch('<?= BASE_URL ?>modules/client_reference_search.php?q=' + encodeURIComponent(q), {headers: {'Accept':'application/json'}});
                if (!response.ok) throw new Error('Search failed');
                const items = await response.json();
                if (current !== requestNo) return;
                suggestions.innerHTML = '';
                items.forEach(function (item) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'list-group-item list-group-item-action';
                    button.textContent = item.name + (item.company ? ' — ' + item.company : '');
                    button.addEventListener('click', function () {
                        nameInput.value = item.name || '';
                        idInput.value = item.id || '';
                        companyInput.value = item.company || '';
                        phoneInput.value = item.phone || '';
                        emailInput.value = item.email || '';
                        suggestions.style.display = 'none';
                        suggestions.innerHTML = '';
                    });
                    suggestions.appendChild(button);
                });
                if (!items.length) {
                    const empty = document.createElement('div');
                    empty.className = 'list-group-item text-muted';
                    empty.textContent = 'No matching existing contact found. Manual entry is not available.';
                    suggestions.appendChild(empty);
                }
                suggestions.style.display = 'block';
            } catch (e) {
                suggestions.style.display = 'none';
            }
        }, 220);
    });

    const form = nameInput.closest('form');
    if (form) {
        form.addEventListener('submit', function (event) {
            const currentName = nameInput.value.trim();
            const isUnchangedExistingValue = currentName !== '' && currentName === originalReferralName;
            if (currentName !== '' && !idInput.value && !isUnchangedExistingValue) {
                event.preventDefault();
                nameInput.focus();
                alert('Please select a referral contact from the existing CRM suggestions. Manual referral entry is not allowed.');
            }
        });
    }

    document.addEventListener('click', function (event) {
        if (!suggestions.contains(event.target) && event.target !== nameInput) suggestions.style.display = 'none';
    });
});
</script>

<!-- International telephone fields are initialized globally in includes/footer.php. -->

<?php include __DIR__ . '/../includes/footer.php'; ?>