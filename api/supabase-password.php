<?php
// Shared, unexposed helper for verified Supabase Auth password credentials.
function supabaseAuthConfiguration(): array {
    $localFile = __DIR__ . '/../config/supabase.local.php';
    $local = is_file($localFile) ? require $localFile : [];
    $url = rtrim(trim((string)(getenv('INTERNPILIH_SUPABASE_URL') ?: ($local['project_url'] ?? ''))), '/');
    $key = trim((string)(getenv('INTERNPILIH_SUPABASE_PUBLISHABLE_KEY') ?: ($local['publishable_key'] ?? '')));
    return ['enabled' => $url !== '' && $key !== '', 'project_url' => $url, 'publishable_key' => $key];
}

function studentPasswordError(string $password, string $confirmation): ?string {
    if (mb_strlen($password) < 8 || mb_strlen($password) > 128 || !preg_match('/[a-z]/', $password)
        || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)
        || !preg_match('/[[:punct:]]/', $password)) {
        return 'Use 8 to 128 characters with a lowercase letter, uppercase letter, number, and symbol.';
    }
    return hash_equals($password, $confirmation) ? null : 'The passwords do not match.';
}

// Uses the documented password grant; never returns or records the token or password.
function supabasePasswordUserId(string $email, string $password): ?string {
    $config = supabaseAuthConfiguration();
    if (!$config['enabled'] || !function_exists('curl_init')) return null;
    $url = $config['project_url'];
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!str_starts_with($url, 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true)) return null;
    $handle = curl_init($url . '/auth/v1/token?grant_type=password');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'apikey: ' . $config['publishable_key']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if ($status !== 200 || !is_string($body)) return null;
    $result = json_decode($body, true);
    return is_array($result) && is_array($result['user'] ?? null)
        ? (string)($result['user']['id'] ?? '') : null;
}

// Verify a recovery session with Supabase before retiring a legacy app password.
function supabaseUserFromToken(string $token): ?array {
    $config = supabaseAuthConfiguration();
    if (!$config['enabled'] || !function_exists('curl_init') || $token === '' || strlen($token) > 8192) return null;
    $url = $config['project_url'];
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if (!str_starts_with($url, 'https://') && !in_array($host, ['localhost', '127.0.0.1'], true)) return null;
    $handle = curl_init($url . '/auth/v1/user');
    curl_setopt_array($handle, [
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'apikey: ' . $config['publishable_key'],
            'Authorization: Bearer ' . $token],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);
    if ($status !== 200 || !is_string($body)) return null;
    $user = json_decode($body, true);
    return is_array($user) && !empty($user['id']) && !empty($user['email'])
        ? ['id' => (string)$user['id'], 'email' => strtolower((string)$user['email'])] : null;
}
