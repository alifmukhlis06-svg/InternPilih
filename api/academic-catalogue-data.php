<?php
// Explicitly verified programme-code pairs only; subject codes and unresolved programmes pass through.
function computingProgrammeCodeMappings(): array {
    return [
        'CS110' => 'CDCS110',
        'CS111' => 'CDCS111',
        'CS112' => 'CDCS112',
        'CS143' => 'CDCS143',
        'CS230' => 'CDCS230',
        'CS240' => 'CDCS240',
        'CS241' => 'CDCS241',
        'CS242' => 'CDCS242',
        'CS245' => 'CDCS245',
        'CS246' => 'CDCS246',
        'CS248' => 'CDCS248',
        'CS249' => 'CDCS249',
        'CS251' => 'CDCS251',
        'CS253' => 'CDCS253',
        'CS255' => 'CDCS255',
        'CS259' => 'CDCS259',
        'CS264' => 'CDCS264',
        'CS266' => 'CDCS266',
        'CS267' => 'CDCS267',
        'CS270' => 'CDCS270',
        'CS290' => 'CDCS290',
        'CS291' => 'CDCS291',
    ];
}

function canonicalProgrammeCode(string $code): string {
    $code = strtoupper(trim($code));
    $map = computingProgrammeCodeMappings();
    $old = isset($map[$code]) ? $code : array_search($code, $map, true);
    if ($old === false) return $code;
    // Supports the deployment-before-migration window without breaking either notation.
    static $resolved = [];
    if (!isset($resolved[$old])) {
        $stmt = db()->prepare('SELECT code FROM academic_programmes WHERE code IN (?,?) ORDER BY CASE WHEN code=? THEN 0 ELSE 1 END LIMIT 1');
        $stmt->execute([$old, $map[$old], $map[$old]]);
        $row = $stmt->get_result()->fetch_assoc();
        $resolved[$old] = $row['code'] ?? $map[$old];
    }
    return $resolved[$old];
}

function canonicalProgrammeLabel(string $label): string {
    if (!preg_match('/^([A-Za-z0-9]+)(?=\s+[—–-]\s+|$)/u', $label, $match)) return $label;
    return canonicalProgrammeCode($match[1]) . substr($label, strlen($match[1]));
}

// Server-only academic catalogue reader shared by registration and management screens.
function academicCatalogueData(): array {
    $campuses = db()->query('SELECT c.name,a.alias FROM academic_campuses c LEFT JOIN academic_campus_aliases a ON a.campus_name=c.name ORDER BY c.name,a.alias')->fetch_all();
    $campusOptions = [];
    foreach ($campuses as $campus) {
        $campusOptions[$campus['name']] ??= ['name' => $campus['name'], 'aliases' => []];
        if ($campus['alias'] !== null) $campusOptions[$campus['name']]['aliases'][] = $campus['alias'];
    }
    $unitRows = db()->query('SELECT name,display_name FROM academic_units')->fetch_all();
    $facultyAliases = [];
    foreach ($unitRows as $unit) $facultyAliases[$unit['name']] = $unit['display_name'] ? [$unit['display_name']] : [];
    $rows = db()->query('SELECT p.code,p.name,p.display_name,p.unit_name AS faculty,p.level,o.campus_name
        FROM academic_programmes p LEFT JOIN academic_offerings o ON o.programme_code=p.code
        ORDER BY p.unit_name,p.name,o.campus_name')->fetch_all();
    $programmes = [];
    foreach ($rows as $row) {
        $code = $row['code'];
        if (!isset($programmes[$code])) {
            $programmes[$code] = ['code' => $code, 'name' => $row['name'], 'display_name' => $row['display_name'],
                'faculty' => $row['faculty'], 'level' => $row['level'], 'campuses' => [], 'aliases' => []];
        }
        if ($row['campus_name'] !== null) $programmes[$code]['campuses'][] = $row['campus_name'];
    }
    $aliases = db()->query('SELECT programme_code,alias FROM academic_programme_aliases ORDER BY programme_code')->fetch_all();
    foreach ($aliases as $alias) if (isset($programmes[$alias['programme_code']])) $programmes[$alias['programme_code']]['aliases'][] = $alias['alias'];
    return ['campuses' => array_values($campusOptions), 'faculty_aliases' => $facultyAliases, 'programmes' => array_values($programmes)];
}

// Used with alias s after checking the signed-in coordinator's ID and campus.
function studentMappedToCoordinatorSql(): string {
    return 'EXISTS (SELECT 1 FROM academic_coordinator_mappings m
        JOIN admins owner ON owner.user_id=m.admin_user_id
        WHERE m.admin_user_id=s.coordinator_id AND m.programme_code=s.programme_code
          AND m.campus_name=s.campus AND owner.campus=m.campus_name
          AND owner.faculty=m.admin_faculty AND owner.faculty=s.faculty AND COALESCE(owner.programme,\'\')=m.admin_programme)';
}
