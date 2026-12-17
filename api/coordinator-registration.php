<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/academic-catalogue-data.php';

function coordinatorSignupIdentity(): array {
    $identity = $_SESSION['coordinator_registration_identity'] ?? null;
    if (!is_array($identity) || (int)($identity['expires_at'] ?? 0) <= time()
        || !preg_match('/^[^@\s]+@uitm\.edu\.my$/D', (string)($identity['email'] ?? ''))
        || empty($identity['google_subject']) || empty($identity['google_auth_user_id'])) {
        respondError('Sign in with UiTM Google to continue.', 401, 'staff_identity_required');
    }
    return $identity;
}

function coordinatorSignupOptions(): array {
    return [
        'campuses' => db()->query('SELECT name FROM academic_campuses ORDER BY name')->fetch_all(),
        'faculties' => db()->query('SELECT name FROM academic_units ORDER BY name')->fetch_all(),
        'programmes' => db()->query('SELECT p.code,p.name,p.unit_name AS faculty,o.campus_name AS campus FROM academic_programmes p JOIN academic_offerings o ON o.programme_code=p.code ORDER BY p.code')->fetch_all(),
    ];
}

function coordinatorSignupFields(array $data): array {
    $staff = trim((string)($data['staff_id'] ?? ''));
    $campus = trim((string)($data['campus'] ?? ''));
    $faculty = trim((string)($data['faculty'] ?? ''));
    $codes = $data['programme_codes'] ?? [];
    if (!preg_match('/^[0-9]{6}$/D', $staff) || !is_array($codes) || count($codes) > 100
        || array_filter($codes, fn($code) => !is_string($code) || !preg_match('/^[A-Z0-9]{2,12}$/D', $code))) {
        respondError('Enter a six-digit staff ID and valid programme selections.', 422, 'invalid_staff_details');
    }
    $codes = array_map('canonicalProgrammeCode', $codes);
    $options = coordinatorSignupOptions();
    if (!in_array($campus, array_column($options['campuses'], 'name'), true)
        || !in_array($faculty, array_column($options['faculties'], 'name'), true)) {
        respondError('Choose a listed campus and faculty.', 422, 'invalid_academic_scope');
    }
    $allowed = array_column(array_filter($options['programmes'], fn($p) => $p['campus'] === $campus && $p['faculty'] === $faculty), 'code');
    if (array_diff($codes, $allowed)) respondError('Choose programmes from this campus and faculty.', 422, 'invalid_programmes');
    return [$staff, $campus, $faculty, array_values(array_unique($codes))];
}

function coordinatorSignupConflict(array $identity, string $staff): bool {
    $stmt = db()->prepare('SELECT 1 FROM users u LEFT JOIN admins a ON a.user_id=u.id WHERE lower(btrim(u.email))=? OR u.google_auth_user_id=? OR u.google_subject=? OR a.staff_id=? LIMIT 1');
    $stmt->execute([$identity['email'], $identity['google_auth_user_id'], $identity['google_subject'], $staff]);
    return (bool)$stmt->get_result()->fetch_assoc();
}

$method = $_SERVER['REQUEST_METHOD'];
$action = (string)($_GET['action'] ?? 'status');
if (in_array($action, ['status', 'submit'], true) && getenv('INTERNPILIH_COORDINATOR_SIGNUP_ENABLED') !== '1') {
    respondError('Public coordinator registration is not enabled.', 403, 'coordinator_signup_disabled');
}
if ($method === 'GET' && $action === 'status') {
    $identity = coordinatorSignupIdentity();
    $stmt = db()->prepare('SELECT id,name,staff_id,campus,faculty,programme_codes,status,review_reason FROM coordinator_registration_requests WHERE google_auth_user_id=? AND google_subject=? AND email=?');
    $stmt->execute([$identity['google_auth_user_id'], $identity['google_subject'], $identity['email']]);
    respond(['identity' => ['name' => $identity['name'], 'email' => $identity['email']], 'request' => $stmt->get_result()->fetch_assoc(), 'options' => coordinatorSignupOptions()]);
}
if ($method === 'POST' && $action === 'submit') {
    $identity = coordinatorSignupIdentity();
    $data = body();
    [$staff, $campus, $faculty, $codes] = coordinatorSignupFields($data);
    $name = trim((string)($identity['name'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 150) respondError('Your verified Google name is missing. Update it and sign in again.', 422, 'name_required');
    try {
        db()->begin_transaction();
        // Serialize signup/approval conflict checks with each other.
        db()->exec('LOCK TABLE users,admins,coordinator_registration_requests IN SHARE ROW EXCLUSIVE MODE');
        if (coordinatorSignupConflict($identity, $staff)) {
            db()->rollback();
            respondError('This email, Google identity or staff ID is already registered.', 409, 'duplicate_account');
        }
        $stmt = db()->prepare('INSERT INTO coordinator_registration_requests(google_auth_user_id,google_subject,email,name,staff_id,campus,faculty,programme_codes) VALUES(?,?,?,?,?,?,?,?::jsonb)');
        $stmt->execute([$identity['google_auth_user_id'], $identity['google_subject'], $identity['email'], $name, $staff, $campus, $faculty, json_encode($codes)]);
        db()->commit();
        respond(['success' => true, 'status' => 'pending']);
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollback();
        if ($error instanceof PDOException && $error->getCode() === '23505') respondError('A request already exists for this identity or staff ID.', 409, 'duplicate_request');
        error_log('InternPilih coordinator registration could not be saved.');
        respondError('Registration could not be saved.', 503, 'signup_failed');
    }
}

$reviewer = requireAuth();
$permission = db()->prepare("SELECT 1 FROM coordinator_registration_reviewers r JOIN users u ON u.id=r.user_id WHERE r.user_id=? AND u.role='admin'");
$permission->execute([(int)$reviewer['id']]);
if (!$permission->get_result()->fetch_assoc()) respondError('Staff registration reviewer permission required.', 403, 'reviewer_required');
if ($method === 'GET' && $action === 'list') {
    respond(['requests' => db()->query('SELECT id,email,name,staff_id,campus,faculty,programme_codes,status,review_reason FROM coordinator_registration_requests ORDER BY submitted_at DESC')->fetch_all(), 'options' => coordinatorSignupOptions()]);
}
if ($method === 'POST' && $action === 'review') {
    $data = body();
    $decision = $data['decision'] ?? '';
    $reason = trim((string)($data['reason'] ?? ''));
    if (!in_array($decision, ['approve','reject'], true) || mb_strlen($reason) > 2000 || ($decision === 'reject' && $reason === '')) {
        respondError('Choose a decision and give a rejection reason when applicable.', 422, 'invalid_review');
    }
    try {
        db()->begin_transaction();
        db()->exec('LOCK TABLE users,admins,coordinator_registration_requests IN SHARE ROW EXCLUSIVE MODE');
        $permission->execute([(int)$reviewer['id']]);
        if (!$permission->get_result()->fetch_assoc()) {
            db()->rollback();
            respondError('Reviewer permission is no longer available.', 403, 'reviewer_required');
        }
        $stmt = db()->prepare('SELECT * FROM coordinator_registration_requests WHERE id=? FOR UPDATE');
        $stmt->execute([(int)($data['id'] ?? 0)]);
        $request = $stmt->get_result()->fetch_assoc();
        if (!$request || $request['status'] !== 'pending') {
            db()->rollback();
            respondError('This request is no longer pending.', 409, 'not_pending');
        }
        $self = db()->prepare('SELECT 1 FROM users u JOIN admins a ON a.user_id=u.id WHERE u.id=? AND (lower(btrim(u.email))=? OR u.google_auth_user_id=? OR u.google_subject=? OR a.staff_id=?)');
        $self->execute([$reviewer['id'], $request['email'], $request['google_auth_user_id'], $request['google_subject'], $request['staff_id']]);
        if ($self->get_result()->fetch_assoc()) {
            db()->rollback();
            respondError('You cannot review your own registration.', 403, 'self_review');
        }
        $userId = null;
        if ($decision === 'approve') {
            if (($data['staff_id_verified'] ?? false) !== true) {
                db()->rollback();
                respondError('Verify the staff ID against an authorized UiTM staff record before approval.', 422, 'staff_verification_required');
            }
            if (coordinatorSignupConflict($request, $request['staff_id'])) {
                db()->rollback();
                respondError('An account already uses this identity or staff ID.', 409, 'duplicate_account');
            }
            // Scope comes from the reviewed request, never from an arbitrary client role.
            [$staff, $campus, $faculty, $codes] = coordinatorSignupFields(array_merge($request, ['programme_codes' => $data['programme_codes'] ?? json_decode($request['programme_codes'], true)]));
            $stmt = db()->prepare("INSERT INTO users(name,email,password,role,google_auth_user_id,google_subject) VALUES(?,?,?,'admin',?,?) RETURNING id");
            $stmt->execute([$request['name'], $request['email'], password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $request['google_auth_user_id'], $request['google_subject']]);
            $userId = (int)$stmt->get_result()->fetch_assoc()['id'];
            $stmt = db()->prepare('INSERT INTO admins(user_id,staff_id,campus,faculty,programme) VALUES(?,?,?,?,NULL)');
            $stmt->execute([$userId, $staff, $campus, $faculty]);
            foreach ($codes as $code) {
                $stmt = db()->prepare("INSERT INTO academic_coordinator_mappings(admin_user_id,programme_code,campus_name,admin_faculty,admin_programme,source_url) VALUES(?,?,?,?,'',?)");
                $stmt->execute([$userId, $code, $campus, $faculty, 'InternPilih staff approval request ' . $request['id']]);
            }
        }
        $stmt = db()->prepare('UPDATE coordinator_registration_requests SET status=?,review_reason=?,reviewed_by=?,reviewed_at=now(),approved_user_id=? WHERE id=?');
        $stmt->execute([$decision === 'approve' ? 'approved' : 'rejected', $reason ?: null, $reviewer['id'], $userId, $request['id']]);
        db()->commit();
        respond(['success' => true]);
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollback();
        error_log('InternPilih coordinator review could not be saved.');
        respondError('Review could not be saved.', 503, 'review_failed');
    }
}
respondError('Not found.', 404, 'not_found');
