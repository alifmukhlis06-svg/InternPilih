<?php
// Programme presentation only. Never use display labels as database keys or access-control scope.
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


// Owner/faculty instruction, 18 December 2026: these six are display aliases, not verified database renames.
function facultyProgrammeDisplayMappings(): array {
    return ['CS243'=>'CDCS243', 'CS244'=>'CDCS244', 'CS247'=>'CDCS247',
        'CS250'=>'CDCS250', 'CS261'=>'CDCS261', 'CS262'=>'CDCS262'];
}

function computingProgrammeDisplayMappings(): array {
    return computingProgrammeCodeMappings() + facultyProgrammeDisplayMappings();
}

function displayProgrammeCode(string $code): string {
    $upper = strtoupper(trim($code));
    $map = computingProgrammeDisplayMappings();
    return $map[$upper] ?? (in_array($upper, $map, true) ? $upper : $code);
}

function displayProgrammeLabel(string $label): string {
    if (!preg_match('/^([A-Za-z0-9]+)(?=\s+[—–-]\s+|$)/u', $label, $match)) return $label;
    return displayProgrammeCode($match[1]) . substr($label, strlen($match[1]));
}

function programmeLabelWithCode(?string $code, ?string $name): string {
    $label = displayProgrammeLabel((string)$name);
    $display = displayProgrammeCode((string)$code);
    return in_array($display, computingProgrammeDisplayMappings(), true)
        ? $display . ($label !== '' && $label !== $display ? ' — ' . $label : '') : $label;
}

function programmeCodeAliases(string $code): array {
    $map = computingProgrammeDisplayMappings();
    $old = isset($map[$code]) ? $code : array_search($code, $map, true);
    return $old === false ? [] : [$old, $map[$old]];
}

// Apply only to known programme fields at the response boundary. Names, hidden search aliases,
// subject codes, arbitrary text and server-side database/permission comparisons remain untouched.
function programmeDisplayFields(mixed $data): mixed {
    if (!is_array($data)) return $data;
    foreach ($data as $key => $value) {
        if ($key === 'programme_code' && is_string($value)) $data[$key] = displayProgrammeCode($value);
        elseif (in_array($key, ['programme_codes','my_coordinator_codes'], true)) {
            $codes = is_string($value) ? json_decode($value, true) : $value;
            if (is_array($codes) && array_is_list($codes)) {
                $codes = array_map(fn($v) => is_string($v) ? displayProgrammeCode($v) : $v, $codes);
                $data[$key] = is_string($value) ? json_encode($codes) : $codes;
            }
        } elseif (in_array($key, ['programme','coordinator_programme'], true) && is_string($value)) {
            $data[$key] = displayProgrammeLabel($value);
        } elseif ($key === 'eligible_programmes' && is_array($value) && array_is_list($value)) {
            $data[$key] = array_map(fn($v) => is_string($v) ? displayProgrammeLabel($v) : $v, $value);
        } else $data[$key] = programmeDisplayFields($value);
    }
    if (isset($data['code'], $data['name']) && (isset($data['faculty']) || isset($data['unit_name']))) {
        $data['code'] = displayProgrammeCode((string)$data['code']);
    }
    if (isset($data['programme_code']) && array_key_exists('programme', $data)) {
        $data['programme_label'] = programmeLabelWithCode($data['programme_code'], $data['programme']);
    }
    return $data;
}
