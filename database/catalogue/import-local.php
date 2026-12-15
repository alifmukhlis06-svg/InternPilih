<?php
declare(strict_types=1);

// Deliberately local-only. Never imports runtime/production configuration.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$expectedDsn = 'pgsql:host=127.0.0.1;port=55445;dbname=internpilih_catalogue_20261215;sslmode=disable';
if (getenv('INTERNPILIH_DATABASE_DSN') !== $expectedDsn) throw new RuntimeException('Use the isolated catalogue fixture only.');
$pdo = new PDO($expectedDsn, 'postgres', (string)getenv('INTERNPILIH_DATABASE_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT current_database()')->fetchColumn() !== 'internpilih_catalogue_20261215') throw new RuntimeException('Wrong local database.');
function csvRows(string $path): array {
    $file = fopen($path, 'r');
    if (!$file) throw new RuntimeException('Missing CSV.');
    $headers = fgetcsv($file, 0, ',', '"', '');
    $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
    $rows = [];
    while (($values = fgetcsv($file, 0, ',', '"', '')) !== false) {
        if ($values === [null]) continue;
        if (count($values) !== count($headers)) throw new RuntimeException('Invalid CSV width.');
        $rows[] = array_combine($headers, $values);
    }
    fclose($file);
    return $rows;
}
$rows = csvRows(__DIR__.'/registration-programmes.csv');
$campuses = csvRows(__DIR__.'/campus-directory.csv');
$audit = csvRows(__DIR__.'/arau-audit.csv');
$facultyNames = [];
foreach ($audit as $row) foreach ($rows as $candidate) {
    if ($candidate['campus'] === 'Arau' && $candidate['programme_code'] === $row['programme_code']) {
        $facultyNames[$candidate['faculty']] = $row['faculty'];
    }
}
$pairs = []; $arau = []; $codes = []; $campusKeys = array_column($campuses, 'campus_key'); $review = [];
foreach ($rows as $row) {
    $key = $row['campus'].'|'.$row['programme_code'];
    $source = parse_url($row['source_url']);
    $host = strtolower($source['host'] ?? '');
    if (isset($pairs[$key]) || !in_array($row['campus'], $campusKeys, true)
        || !isset($facultyNames[$row['faculty']]) || !in_array($row['level'], ['Diploma','Degree'], true)
        || !preg_match('/^[A-Z]{1,4}[0-9]{2,3}$/D', $row['programme_code'])
        || ($source['scheme'] ?? '') !== 'https' || ($host !== 'uitm.edu.my' && !str_ends_with($host, '.uitm.edu.my'))
        || ($row['campus'] !== 'Arau' && $facultyNames[$row['faculty']] !== 'Fakulti Sains Komputer dan Matematik')) {
        throw new RuntimeException('Invalid/duplicate campus-programme pair: '.$key);
    }
    if (isset($codes[$row['programme_code']]) && $codes[$row['programme_code']] !== [$row['programme_name'],$row['faculty'],$row['level']]) throw new RuntimeException('Conflicting programme metadata.');
    $codes[$row['programme_code']] = [$row['programme_name'],$row['faculty'],$row['level']];
    $pairs[$key] = true;
    if ($row['campus'] === 'Arau') $arau[] = $row['programme_code'];
    if ($row['review_status'] !== 'Documented') $review[] = $key;
}
$audited = array_column($audit, 'programme_code'); sort($arau); sort($audited);
if (count($pairs) !== 75 || count(array_unique(array_column($rows, 'campus'))) !== 13 || $arau !== $audited || count($arau) !== 28 || count($review) !== 5) throw new RuntimeException('Audited scope mismatch.');
// A full exact-pair comparison below guards against a wrong-campus substitution.
$pdo->beginTransaction();
try {
    $pdo->exec("SET LOCAL lock_timeout='3s'; SET LOCAL statement_timeout='10s'");
    $insertCampus = $pdo->prepare('INSERT INTO academic_campuses(name,source_url,state) VALUES(?,?,?) ON CONFLICT(name) DO UPDATE SET state=EXCLUDED.state');
    $insertAlias = $pdo->prepare('INSERT INTO academic_campus_aliases(campus_name,alias,source_url) VALUES(?,?,?) ON CONFLICT DO NOTHING');
    foreach ($campuses as $row) {
        $insertCampus->execute([$row['campus_key'],$row['source'],$row['state']]);
        // Existing aliases marked for review are not asserted as verified.
        if ($row['verified_search_alias'] !== '') $insertAlias->execute([$row['campus_key'],$row['verified_search_alias'],$row['source']]);
    }
    $unit = $pdo->prepare('INSERT INTO academic_units(name,source_url,display_name) VALUES(?,?,?) ON CONFLICT(name) DO NOTHING');
    $programme = $pdo->prepare('INSERT INTO academic_programmes(code,name,unit_name,level,source_url,display_name) VALUES(?,?,?,?,?,?) ON CONFLICT(code) DO UPDATE SET display_name=EXCLUDED.display_name');
    foreach ($rows as $row) {
        $unit->execute([$facultyNames[$row['faculty']],$row['source_url'],$row['faculty']]);
        $programme->execute([$row['programme_code'],$row['programme_name'],$facultyNames[$row['faculty']],strtolower($row['level']),$row['source_url'],$row['programme_name']]);
    }
    // Only this disposable database's active offering catalogue is rebuilt.
    $pdo->exec('DELETE FROM academic_offerings');
    $offering = $pdo->prepare('INSERT INTO academic_offerings(campus_name,programme_code,source_url) VALUES(?,?,?) ON CONFLICT DO NOTHING');
    foreach ($rows as $row) $offering->execute([$row['campus'],$row['programme_code'],$row['source_url']]);
    $observed = $pdo->query("SELECT campus_name||'|'||programme_code FROM academic_offerings ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    $expected = array_keys($pairs); sort($expected);
    if ($observed !== $expected) throw new RuntimeException('Exact campus-programme set differs from CSV.');
    $pdo->commit();
    echo json_encode(['pairs'=>count($observed),'campuses'=>13,'arau'=>count($arau),'exact_pairs_match'=>true,'review_required'=>$review]);
} catch (Throwable $error) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $error; }
