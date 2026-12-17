<?php
// Pre-internship checklist only. Optional/legacy files never satisfy these groups.
const PLACEMENT_DOCUMENT_GROUPS = [
    'acceptance' => ['bli_02', 'offer_letter'],
    'uitm_agreement' => ['uitm_agreement'],
    'aku_janji' => ['aku_janji'],
];
const PLACEMENT_DOCUMENT_LABELS = [
    'bli_02' => 'Completed BLI-02 (Borang Jawapan Organisasi)',
    'offer_letter' => 'Organisation acceptance letter',
    'uitm_agreement' => 'Signed UiTM LI agreement (Surat Perjanjian LI)',
    'aku_janji' => 'Signed Aku Janji Pelajar LI',
    'agreement' => 'Company / legacy agreement (optional)',
    'student_id' => 'Student ID card (legacy supporting file; not required)',
    'supervisor_letter' => 'Supervisor letter (legacy supporting file)',
    'other' => 'Other supporting file',
];

function placementDocumentLabel(string $type): string {
    return PLACEMENT_DOCUMENT_LABELS[$type] ?? str_replace('_', ' ', $type);
}

function placementChecklist(array $documents): array {
    $latest = [];
    foreach ($documents as $document) {
        $type = (string)$document['doc_type'];
        if (!isset($latest[$type]) || (int)($document['id'] ?? 0) > (int)($latest[$type]['id'] ?? 0)) $latest[$type] = $document;
    }
    $groups = [];
    $hasRequired = false;
    foreach (PLACEMENT_DOCUMENT_GROUPS as $key => $types) {
        $states = [];
        foreach ($types as $type) if (isset($latest[$type])) $states[] = $latest[$type]['status'];
        if ($states !== []) $hasRequired = true;
        // An approved alternative is sufficient; a rejected unused alternative does not block it.
        $groups[$key] = in_array('approved', $states, true) ? 'approved'
            : (in_array('pending', $states, true) ? 'pending' : (in_array('rejected', $states, true) ? 'rejected' : 'missing'));
    }
    $allApproved = count(array_filter($groups, fn($s) => $s === 'approved')) === count(PLACEMENT_DOCUMENT_GROUPS);
    $status = !$hasRequired ? 'not_submitted' : ($allApproved ? 'verified' : (in_array('rejected', $groups, true) ? 'rejected' : 'pending'));
    return ['groups' => $groups, 'status' => $status];
}
