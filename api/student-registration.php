<?php
// Verified Google student registration and retained coordinator review endpoints.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/storage-client.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/academic-catalogue-data.php';
require_once __DIR__ . '/supabase-password.php';
require_once __DIR__ . '/student-registration-fields.php';

function registrationIdentity(): array {
    $identity = $_SESSION['registration_identity'] ?? null;
    if (!is_array($identity) || (int)($identity['expires_at'] ?? 0) <= time()
        || !preg_match('/^[0-9]{10}@student\.uitm\.edu\.my$/', (string)($identity['email'] ?? ''))
        || empty($identity['google_auth_user_id']) || empty($identity['google_subject'])) {
        unset($_SESSION['registration_identity']);
        respondError('Sign in with your UiTM Google account to continue.', 401, 'registration_session_required');
    }
    return $identity;
}

function registrationRequestFor(array $identity, bool $lock = false): ?array {
    $sql = 'SELECT * FROM student_registration_requests WHERE google_auth_user_id = ? AND google_subject = ? AND lower(email) = ? LIMIT 1'
        . ($lock ? ' FOR UPDATE' : '');
    $stmt = db()->prepare($sql);
    $stmt->execute([$identity['google_auth_user_id'], $identity['google_subject'], $identity['email']]);
    return $stmt->get_result()->fetch_assoc();
}

const REGISTRATION_FSKM = 'Fakulti Sains Komputer dan Matematik';

function registrationOptions(): array {
    $catalogue = academicCatalogueData();
    $available = [];
    foreach ($catalogue['programmes'] as &$programme) {
        if ($programme['faculty'] !== REGISTRATION_FSKM) {
            $programme['campuses'] = array_values(array_intersect($programme['campuses'], ['Arau']));
        }
        foreach ($programme['campuses'] as $campus) $available[$campus] = true;
    }
    unset($programme);
    $catalogue['programmes'] = array_values(array_filter($catalogue['programmes'], fn($p) => !empty($p['campuses'])));
    $catalogue['campuses'] = array_values(array_filter($catalogue['campuses'], fn($c) => isset($available[$c['name']])));
    return $catalogue;
}

function canonicalAcademicSelection(string $level, string $campus, string $faculty, string $programme, string $code): array {
    $code = canonicalProgrammeCode($code);
    $stmt = db()->prepare("SELECT c.name AS campus,p.name AS programme,p.unit_name AS faculty,p.level
        FROM academic_offerings o
        JOIN academic_campuses c ON c.name=o.campus_name
        JOIN academic_programmes p ON p.code=o.programme_code
        WHERE (c.name='Arau' OR p.unit_name=?) AND lower(c.name)=lower(?) AND p.code=? LIMIT 1");
    $stmt->execute([REGISTRATION_FSKM, $campus, strtoupper($code)]);
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row || $row['faculty'] !== $faculty || $row['programme'] !== $programme || $row['level'] !== $level) {
        respondError('Choose a programme offered at your selected campus and study level. If it is missing, use Report a missing programme.', 422, 'invalid_academic_selection');
    }
    return [$row['campus'], $row['faculty'], $row['programme'], strtoupper($code)];
}

function coordinatorForProgramme(string $campus, string $faculty, string $programme, string $programmeCode = ''): ?int {
    $programmeCode = canonicalProgrammeCode($programmeCode);
    $stmt = db()->prepare("SELECT user_id FROM (
      SELECT a.user_id FROM admins a JOIN users u ON u.id = a.user_id
        WHERE u.role = 'admin' AND lower(btrim(a.campus)) = lower(?)
          AND lower(btrim(a.faculty)) = lower(?) AND lower(btrim(a.programme)) = lower(?)
      UNION
      SELECT a.user_id FROM academic_coordinator_mappings m
        JOIN admins a ON a.user_id=m.admin_user_id JOIN users u ON u.id=a.user_id
        WHERE u.role='admin' AND m.programme_code=? AND m.campus_name=?
          AND a.campus=m.campus_name AND a.faculty=m.admin_faculty AND COALESCE(a.programme,'')=m.admin_programme
          AND m.admin_faculty=?
    ) matched ORDER BY user_id LIMIT 2");
    $stmt->execute([$campus, $faculty, $programme, $programmeCode, $campus, $faculty]);
    $rows = $stmt->get_result()->fetch_all();
    return count($rows) === 1 ? (int)$rows[0]['user_id'] : null;
}

function registrationCoordinator(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') respondError('Coordinator access required.', 403, 'coordinator_required');
    return $user;
}

function registrationNotice(int $userId, int $reviewerId, string $email, string $name): void {
    $title = 'Student registration approved';
    $message = 'Your InternPilih student registration has been approved. Sign in with UiTM Google. You can also set a password using Forgot Password.';
    try {
        $stmt = db()->prepare("INSERT INTO notifications
            (recipient_user_id, created_by, type, title, body, link_url, recipient_group)
            VALUES (?, ?, 'system', ?, ?, 'student/dashboard.html', 'student') RETURNING id");
        $stmt->execute([$userId, $reviewerId, $title, $message]);
        $noticeId = (int)$stmt->get_result()->fetch_assoc()['id'];
        $delivery = sendNotificationEmail(['email' => $email, 'name' => $name], $title, $message, 'student/dashboard.html');
        updateNotificationEmailStatus($noticeId, $delivery);
    } catch (Throwable $error) {
        error_log('InternPilih registration approval notification failed.');
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$action = strtolower(trim((string)($_GET['action'] ?? '')));

if ($method === 'GET' && $action === 'options') {
    registrationIdentity();
    respond(['academic_catalogue' => registrationOptions()]);
}
if ($method === 'GET' && $action === 'status') {
    $identity = registrationIdentity();
    $request = registrationRequestFor($identity);
    if ($request) {
        unset($request['google_auth_user_id'], $request['google_subject'], $request['document_path'], $request['document_bucket'], $request['document_sha256']);
    }
    respond(['identity' => [
        'name' => $identity['name'], 'email' => $identity['email'],
        'matric_id' => $identity['matric_id'], 'picture' => $identity['picture'],
        'auth_user_id' => $identity['google_auth_user_id'],
    ], 'request' => $request]);
}
if ($method === 'POST' && $action === 'password-ready') {
    $identity = registrationIdentity();
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $error = studentPasswordError($password, $confirmation);
    if ($error !== null) respondError($error, 422, 'invalid_password');
    $authId = supabasePasswordUserId((string)$identity['email'], $password);
    respond(['ready' => $authId !== null && $authId !== ''
        && hash_equals((string)$identity['google_auth_user_id'], $authId)]);
}
if ($method === 'POST' && $action === 'submit') {
    $identity = registrationIdentity();
    $phoneInput = is_string($_POST['phone'] ?? null) ? trim($_POST['phone']) : '';
    if ($phoneInput === '') respondError('Phone number is required.', 422, 'invalid_phone');
    $phone = studentRegistrationMobile($phoneInput);
    if ($phone === null) respondError('Enter a valid Malaysian mobile number, for example 012-345 6789 or +60 11-1234 5678.', 422, 'invalid_phone');
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
    $passwordError = studentPasswordError($password, $confirmation);
    if ($passwordError !== null) respondError($passwordError, 422, 'invalid_password');
    $authId = supabasePasswordUserId((string)$identity['email'], $password);
    if ($authId === null || $authId === '' || !hash_equals((string)$identity['google_auth_user_id'], $authId)) {
        respondError('Password setup could not be verified. Sign in with UiTM Google and try again.', 422, 'password_setup_required');
    }
    $name = trim((string)($_POST['legal_name'] ?? ''));
    $studyLevel = strtolower(trim((string)($_POST['study_level'] ?? '')));
    $campus = trim((string)($_POST['campus'] ?? ''));
    $faculty = trim((string)($_POST['faculty'] ?? ''));
    $programme = trim((string)($_POST['programme'] ?? ''));
    $programmeCode = strtoupper(trim((string)($_POST['programme_code'] ?? '')));
    $semester = filter_var($_POST['semester'] ?? null, FILTER_VALIDATE_INT);
    $cgpaInput = trim((string)($_POST['cgpa'] ?? ''));
    $cgpa = preg_match('/^(?:[0-3](?:\.\d{1,2})?|4(?:\.0{1,2})?)$/', $cgpaInput) ? (float)$cgpaInput : null;
    if ($name === '' || mb_strlen($name) > 150
        || !in_array($studyLevel, ['diploma','degree'], true) || !$semester || $semester < 1 || $semester > 12
        || $cgpa === null) {
        respondError('Check your name, level of study, semester, and CGPA (0.00 to 4.00, up to two decimals).', 422, 'invalid_profile');
    }
    foreach ([[$campus,100],[$faculty,100],[$programme,150]] as [$value,$limit]) {
        if (mb_strlen($value) < 2 || mb_strlen($value) > $limit
            || !preg_match('/^[\p{L}\p{N}][\p{L}\p{N} .,&()\/-]*$/u',$value)) {
            respondError('Enter a valid campus, faculty, and programme.',422,'invalid_academic_selection');
        }
    }
    [$campus,$faculty,$programme,$programmeCode] = canonicalAcademicSelection($studyLevel,$campus,$faculty,$programme,$programmeCode);
    $database = db();
    try {
        $database->begin_transaction();
        $existingUser = $database->prepare('SELECT id FROM users WHERE lower(btrim(email)) = ? OR google_auth_user_id = ? OR google_subject = ? LIMIT 1 FOR UPDATE');
        $existingUser->execute([$identity['email'], $identity['google_auth_user_id'], $identity['google_subject']]);
        if ($existingUser->get_result()->fetch_assoc()) {
            $database->rollback();
            respondError('An InternPilih account is already linked to this identity. Sign in again.', 409, 'existing_account');
        }
        $existingMatric = $database->prepare('SELECT user_id FROM students WHERE matric_id=? LIMIT 1');
        $existingMatric->execute([$identity['matric_id']]);
        if ($existingMatric->get_result()->fetch_assoc()) {
            $database->rollback();
            respondError('This Student ID is already registered. Contact your coordinator.', 409, 'student_id_already_registered');
        }
        $existing = registrationRequestFor($identity, true);
        if ($existing && in_array($existing['status'], ['registered', 'approved'], true)) {
            $database->rollback();
            respondError('This registration request cannot be submitted again.', 409, 'duplicate_request');
        }
        $coordinatorId = coordinatorForProgramme($campus, $faculty, $programme, $programmeCode);
        // Coordinator scopes may cover several programme codes. Keep the
        // student's selected academic identity independently of that scope.
        $documentPath = $existing['document_path'] ?? null;
        $documentName = $existing['document_name'] ?? null;
        $documentType = $existing['document_content_type'] ?? null;
        $documentBytes = $existing['document_bytes'] ?? null;
        $documentSha = $existing['document_sha256'] ?? null;
        // The credential lives only in Supabase Auth. This random hash is unusable.
        $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $insertUser = $database->prepare("INSERT INTO users (name,email,phone,password,role,google_auth_user_id,google_subject)
            VALUES (?,?,?,?,'student',?,?) RETURNING id");
        $insertUser->execute([$name, $identity['email'], $phone, $unusablePassword,
            $identity['google_auth_user_id'], $identity['google_subject']]);
        $userId = (int)$insertUser->get_result()->fetch_assoc()['id'];
        $insertStudent = $database->prepare('INSERT INTO students (user_id,matric_id,campus,faculty,programme,programme_code,study_level,coordinator_id,cgpa) VALUES (?,?,?,?,?,?,?,?,?)');
        $insertStudent->execute([$userId, $identity['matric_id'], $campus, $faculty, $programme, $programmeCode, $studyLevel, $coordinatorId, $cgpa]);
        if ($existing) {
            $stmt = $database->prepare("UPDATE student_registration_requests SET legal_name=?, phone=?, campus=?, faculty=?, programme=?, programme_code=?,
                study_level=?, semester=?, cgpa=?, coordinator_id=?, document_path=?, document_name=?, document_content_type=?, document_bytes=?,
                document_sha256=?, status='registered', approved_user_id=?, review_reason=NULL, reviewed_at=NULL, reviewed_by=NULL,
                submitted_at=now(), updated_at=now() WHERE id=?");
            $stmt->execute([$name, $phone, $campus, $faculty, $programme, $programmeCode, $studyLevel, $semester, $cgpa, $coordinatorId,
                $documentPath, $documentName, $documentType, $documentBytes, $documentSha, $userId, $existing['id']]);
        } else {
            $stmt = $database->prepare("INSERT INTO student_registration_requests
                (google_auth_user_id, google_subject, google_profile_name, google_picture_url, email, matric_id, legal_name, phone,
                 campus, faculty, programme, programme_code, study_level, semester, cgpa, coordinator_id, document_path, document_name,
                 document_content_type, document_bytes, document_sha256, status, approved_user_id)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'registered',?)");
            $stmt->execute([$identity['google_auth_user_id'], $identity['google_subject'], $identity['name'], $identity['picture'], $identity['email'],
                $identity['matric_id'], $name, $phone, $campus, $faculty, $programme, $programmeCode, $studyLevel, $semester, $cgpa,
                $coordinatorId, $documentPath, $documentName, $documentType, $documentBytes, $documentSha, $userId]);
        }
        $database->commit();
        unset($_SESSION['registration_identity']);
        $user = ['id' => $userId, 'name' => $name, 'email' => $identity['email'], 'phone' => $phone,
            'role' => 'student', 'matric_id' => $identity['matric_id'], 'campus' => $campus,
            'faculty' => $faculty, 'programme' => $programme, 'programme_code' => $programmeCode, 'study_level' => $studyLevel, 'cgpa' => $cgpa,
            'coordinator_id' => $coordinatorId];
        establishAuthenticatedSession($user, 'google');
        $telegram = require __DIR__ . '/../config/telegram.php';
        respond(['success' => true, 'status' => 'registered', 'user' => $user,
            'telegram_invite_url' => $telegram['student_invite_url'],
            'coordinator_assignment_status' => $coordinatorId === null ? 'pending' : 'assigned',
            'message' => $coordinatorId === null ? 'Coordinator assignment pending.' : 'Coordinator assigned.',
            'redirect' => '/student/dashboard.html']);
    } catch (Throwable $error) {
        if ($database->inTransaction()) $database->rollback();
        error_log('InternPilih student registration submission failed.');
        respondError('Registration could not be submitted. Please try again.', 503, 'registration_unavailable');
    }
}
if ($method === 'GET' && $action === 'requests') {
    $coordinator = registrationCoordinator();
    $stmt = db()->prepare("SELECT r.id, r.legal_name, r.matric_id, r.email, r.campus, r.faculty, r.programme, r.programme_code,
        r.semester, r.cgpa, r.phone, r.document_name, r.coordinator_id, r.status, r.review_reason, r.submitted_at, r.reviewed_at
        FROM student_registration_requests r JOIN admins a ON a.user_id = ?
        WHERE (r.coordinator_id = a.user_id OR (r.coordinator_id IS NULL AND r.status IN ('pending_assignment','registered')))
          AND lower(btrim(a.campus)) = lower(btrim(r.campus))
          AND ((lower(btrim(a.faculty)) = lower(btrim(r.faculty))
                AND lower(btrim(a.programme)) = lower(btrim(r.programme)))
            OR EXISTS (SELECT 1 FROM academic_coordinator_mappings m
                WHERE m.admin_user_id=a.user_id AND m.programme_code=r.programme_code
                  AND m.campus_name=r.campus AND m.admin_faculty=a.faculty AND m.admin_faculty=r.faculty AND m.admin_programme=COALESCE(a.programme,'')))
        ORDER BY r.submitted_at DESC");
    $stmt->execute([(int)$coordinator['id']]);
    respond(['requests' => $stmt->get_result()->fetch_all()]);
}
if ($method === 'POST' && $action === 'claim') {
    $coordinator = registrationCoordinator();
    $id = (int)(body()['id'] ?? 0);
    if ($id < 1) respondError('Invalid request.', 422, 'invalid_request');
    $database = db();
    try {
        $database->begin_transaction();
        $stmt = $database->prepare("SELECT * FROM student_registration_requests WHERE id=? AND status IN ('pending_assignment','registered') AND coordinator_id IS NULL FOR UPDATE");
        $stmt->execute([$id]);
        $request = $stmt->get_result()->fetch_assoc();
        if (!$request || coordinatorForProgramme($request['campus'], $request['faculty'], $request['programme'], (string)($request['programme_code'] ?? '')) !== (int)$coordinator['id']) {
            $database->rollback();
            respondError('This request is outside your academic scope.', 403, 'unassigned_request');
        }
        $status = $request['status'] === 'registered' ? 'registered' : 'pending';
        if ($status === 'registered') {
            $assignStudent = $database->prepare('UPDATE students SET coordinator_id=? WHERE user_id=? AND coordinator_id IS NULL');
            $assignStudent->execute([(int)$coordinator['id'],(int)$request['approved_user_id']]);
            if ($assignStudent->affected_rows !== 1) throw new RuntimeException('Student assignment could not be saved.');
        }
        $update = $database->prepare('UPDATE student_registration_requests SET coordinator_id=?,status=?,updated_at=now() WHERE id=?');
        $update->execute([(int)$coordinator['id'],$status,$id]);
        $database->commit();
        respond(['success' => true, 'status' => $status]);
    } catch (Throwable $error) {
        if ($database->inTransaction()) $database->rollback();
        respondError('Assignment could not be saved.', 503, 'assignment_unavailable');
    }
}
if ($method === 'GET' && $action === 'students') {
    $coordinator = registrationCoordinator();
    $stmt = db()->prepare("SELECT u.id, u.name, u.email, s.matric_id, s.campus, s.faculty, s.programme, s.programme_code, s.cgpa,
        r.semester FROM students s JOIN users u ON u.id=s.user_id
        LEFT JOIN student_registration_requests r ON r.approved_user_id=u.id
        JOIN admins a ON a.user_id=?
        WHERE s.coordinator_id=a.user_id AND u.role='student'
          AND lower(btrim(s.campus))=lower(btrim(a.campus))
          AND ((lower(btrim(s.faculty))=lower(btrim(a.faculty))
            AND lower(btrim(s.programme))=lower(btrim(a.programme)))
            OR " . studentMappedToCoordinatorSql() . ")
        ORDER BY u.name");
    $stmt->execute([(int)$coordinator['id']]);
    respond(['students' => $stmt->get_result()->fetch_all()]);
}
if ($method === 'GET' && $action === 'document') {
    $id = (int)($_GET['id'] ?? 0);
    $user = currentUser();
    $identity = $user ? null : registrationIdentity();
    $stmt = db()->prepare('SELECT * FROM student_registration_requests WHERE id=? LIMIT 1');
    $stmt->execute([$id]);
    $request = $stmt->get_result()->fetch_assoc();
    $allowed = $request && (($identity && hash_equals($request['google_auth_user_id'], $identity['google_auth_user_id'])
        && hash_equals($request['google_subject'], $identity['google_subject'])
        && hash_equals(strtolower($request['email']), $identity['email']))
        || ($user && $user['role'] === 'student' && (int)$request['approved_user_id'] === (int)$user['id'])
        || ($user && $user['role'] === 'admin' && (int)$request['coordinator_id'] === (int)$user['id']
            && coordinatorForProgramme($request['campus'], $request['faculty'], $request['programme'], (string)($request['programme_code'] ?? '')) === (int)$user['id']));
    if (!$allowed || !$request['document_path']) respondError('Document not found.', 404, 'document_not_found');
    try {
        $bytes = downloadPrivateDocumentBytes($request['document_path']);
        if (strlen($bytes) !== (int)$request['document_bytes'] || hash('sha256', $bytes) !== $request['document_sha256']) {
            throw new RuntimeException('Document integrity mismatch.');
        }
        header('Content-Type: ' . $request['document_content_type']);
        header('Content-Disposition: attachment; filename="verification-document"');
        header('Content-Length: ' . strlen($bytes));
        header('Cache-Control: private, no-store');
        echo $bytes;
        exit;
    } catch (Throwable $error) {
        respondError('Document is temporarily unavailable.', 503, 'document_unavailable');
    }
}
if ($method === 'POST' && $action === 'review') {
    $coordinator = registrationCoordinator();
    $data = body();
    $id = (int)($data['id'] ?? 0);
    $decision = (string)($data['decision'] ?? '');
    $reason = trim((string)($data['reason'] ?? ''));
    if ($id < 1 || !in_array($decision, ['approve', 'reject', 'correction_required'], true)
        || ($decision !== 'approve' && ($reason === '' || mb_strlen($reason) > 1000))) {
        respondError('Choose a decision and provide a reason when required.', 422, 'invalid_review');
    }
    $database = db();
    try {
        $database->begin_transaction();
        $stmt = $database->prepare("SELECT * FROM student_registration_requests WHERE id=? AND coordinator_id=? AND status='pending' FOR UPDATE");
        $stmt->execute([$id, (int)$coordinator['id']]);
        $request = $stmt->get_result()->fetch_assoc();
        if (!$request || coordinatorForProgramme($request['campus'], $request['faculty'], $request['programme'], (string)($request['programme_code'] ?? '')) !== (int)$coordinator['id']) {
            $database->rollback();
            respondError('This request is unavailable for your review.', 403, 'unassigned_request');
        }
        $approvedUserId = null;
        if ($decision === 'approve') {
            $duplicate = $database->prepare('SELECT id FROM users WHERE lower(btrim(email))=? OR google_auth_user_id=? OR google_subject=? LIMIT 1 FOR UPDATE');
            $duplicate->execute([$request['email'], $request['google_auth_user_id'], $request['google_subject']]);
            $studentDuplicate = $database->prepare('SELECT user_id FROM students WHERE matric_id=? LIMIT 1 FOR UPDATE');
            $studentDuplicate->execute([$request['matric_id']]);
            if ($duplicate->get_result()->fetch_assoc() || $studentDuplicate->get_result()->fetch_assoc()) {
                $database->rollback();
                respondError('A student account with this identity or Student ID already exists.', 409, 'duplicate_student');
            }
            // No known password exists until the student uses verified email recovery.
            $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $insertUser = $database->prepare("INSERT INTO users (name,email,phone,password,role,google_auth_user_id,google_subject)
                VALUES (?,?,?,?,'student',?,?) RETURNING id");
            $insertUser->execute([$request['legal_name'], $request['email'], $request['phone'], $unusablePassword, $request['google_auth_user_id'], $request['google_subject']]);
            $approvedUserId = (int)$insertUser->get_result()->fetch_assoc()['id'];
            $insertStudent = $database->prepare('INSERT INTO students (user_id,matric_id,campus,faculty,programme,programme_code,study_level,coordinator_id,cgpa) VALUES (?,?,?,?,?,?,?,?,?)');
            $insertStudent->execute([$approvedUserId, $request['matric_id'], $request['campus'], $request['faculty'],
                $request['programme'], $request['programme_code'] ?? null, $request['study_level'] ?? null, (int)$coordinator['id'], $request['cgpa']]);
        }
        $status = $decision === 'approve' ? 'approved' : ($decision === 'reject' ? 'rejected' : 'correction_required');
        $update = $database->prepare('UPDATE student_registration_requests SET status=?, review_reason=?, reviewed_at=now(), reviewed_by=?, approved_user_id=?, updated_at=now() WHERE id=?');
        $update->execute([$status, $decision === 'approve' ? null : $reason, (int)$coordinator['id'], $approvedUserId, $id]);
        $database->commit();
        if ($approvedUserId) registrationNotice($approvedUserId, (int)$coordinator['id'], $request['email'], $request['legal_name']);
        respond(['success' => true, 'status' => $status]);
    } catch (Throwable $error) {
        if ($database->inTransaction()) $database->rollback();
        error_log('InternPilih student registration review failed: ' . $error->getMessage());
        respondError('Review could not be saved.', 503, 'review_unavailable');
    }
}

respondError('Not found.', 404, 'not_found');
