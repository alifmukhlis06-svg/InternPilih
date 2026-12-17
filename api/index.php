<?php

declare(strict_types=1);

// Single Vercel Hobby function entrypoint. Every public API route is explicitly
// allowlisted so helper/configuration PHP files can never be invoked directly.
$endpoint = strtolower(trim((string)($_GET['endpoint'] ?? '')));
$handlers = [
    'auth' => 'auth.php',
    'academic-catalogue' => 'academic-catalogue.php',
    'academic-supervisors' => 'academic-supervisors.php',
    'applications' => 'applications.php',
    'companies' => 'companies.php',
    'document-file' => 'document-file.php',
    'documents' => 'documents.php',
    'gemini' => 'gemini.php',
    'mail-status' => 'mail-status.php',
    'notifications' => 'notifications.php',
    'opportunities' => 'opportunities.php',
    'offer-risk-ai' => 'offer-risk-ai.php',
    'offers' => 'offers.php',
    'password-reset' => 'password-reset.php',
    'placement-change-document-file' => 'placement-change-document-file.php',
    'placement-change-documents' => 'placement-change-documents.php',
    'placement-changes' => 'placement-changes.php',
    'profile' => 'profile.php',
    'reports' => 'reports.php',
    'schedule' => 'schedule.php',
    'settings' => 'settings.php',
    'summary' => 'summary.php',
    'student-registration' => 'student-registration.php',
    'coordinator-registration' => 'coordinator-registration.php',
    'telegram-status' => 'telegram-status.php',
];

if (!isset($handlers[$endpoint])) {
    http_response_code(404);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['error' => 'Not found']);
    exit;
}

require __DIR__ . '/' . $handlers[$endpoint];
