<?php
declare(strict_types=1);

/**
 * Obsługa formularza kontaktowego.
 * GET  -> zwraca podpisany token czasu (JSON)
 * POST -> waliduje i wysyła wiadomość (JSON)
 */

const MIN_FILL_SECONDS = 4;
const MAX_TOKEN_AGE = 7200;
const RATE_LIMIT_MAX = 5;
const RATE_LIMIT_WINDOW = 3600;

$configFile = __DIR__ . '/_private/config.php';
if (!is_file($configFile)) {
    respond(500, ['ok' => false, 'error' => 'Formularz nie jest skonfigurowany.']);
}
$config = require $configFile;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function sign(string $payload, string $secret): string
{
    return hash_hmac('sha256', $payload, $secret);
}

function makeToken(string $secret): string
{
    $payload = (string) time();
    return $payload . '.' . sign($payload, $secret);
}

function tokenAge(string $token, string $secret): ?int
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0])) {
        return null;
    }
    if (!hash_equals(sign($parts[0], $secret), $parts[1])) {
        return null;
    }
    return time() - (int) $parts[0];
}

function clientIp(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function rateLimited(string $dir, string $ip): bool
{
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        return false;
    }
    $file = $dir . '/' . hash('sha256', $ip) . '.json';
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $hits = json_decode((string) file_get_contents($file), true) ?: [];
    }
    $hits = array_values(array_filter($hits, fn ($t) => $t > $now - RATE_LIMIT_WINDOW));
    if (count($hits) >= RATE_LIMIT_MAX) {
        return true;
    }
    $hits[] = $now;
    file_put_contents($file, json_encode($hits), LOCK_EX);
    return false;
}

function verifyTurnstile(string $secret, string $response, string $ip): bool
{
    if ($response === '') {
        return false;
    }
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query(['secret' => $secret, 'response' => $response, 'remoteip' => $ip]),
            'timeout' => 5,
        ],
    ]);
    $result = @file_get_contents('https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $context);
    $data = $result ? json_decode($result, true) : null;
    return is_array($data) && ($data['success'] ?? false) === true;
}

function clean(string $value, int $max): string
{
    $value = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '');
    return mb_substr($value, 0, $max);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    respond(200, ['token' => makeToken($config['secret'])]);
}

if ($method !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Niedozwolona metoda.']);
}

// Żądanie musi pochodzić z tej samej domeny
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== ($config['allowed_host'] ?? parse_url($origin, PHP_URL_HOST))) {
    respond(403, ['ok' => false, 'error' => 'Niedozwolone źródło żądania.']);
}

// Honeypot: człowiek nie widzi tego pola
if (($_POST['website'] ?? '') !== '') {
    respond(200, ['ok' => true]); // udajemy sukces, aby nie uczyć bota
}

$age = tokenAge((string) ($_POST['token'] ?? ''), $config['secret']);
if ($age === null || $age > MAX_TOKEN_AGE) {
    respond(400, ['ok' => false, 'error' => 'Sesja formularza wygasła. Odśwież stronę i spróbuj ponownie.']);
}
if ($age < MIN_FILL_SECONDS) {
    respond(429, ['ok' => false, 'error' => 'Formularz został wysłany zbyt szybko. Spróbuj ponownie.']);
}

$ip = clientIp();

if (!empty($config['turnstile_secret'])
    && !verifyTurnstile($config['turnstile_secret'], (string) ($_POST['cf-turnstile-response'] ?? ''), $ip)) {
    respond(400, ['ok' => false, 'error' => 'Weryfikacja antyspamowa nie powiodła się.']);
}

if (rateLimited(__DIR__ . '/_private/ratelimit', $ip)) {
    respond(429, ['ok' => false, 'error' => 'Zbyt wiele wiadomości. Spróbuj później lub zadzwoń: 505 976 975.']);
}

$name = clean((string) ($_POST['name'] ?? ''), 100);
$email = clean((string) ($_POST['email'] ?? ''), 150);
$message = clean((string) ($_POST['message'] ?? ''), 3000);

if ($name === '' || mb_strlen($message) < 10 || ($_POST['consent'] ?? '') !== '1') {
    respond(422, ['ok' => false, 'error' => 'Uzupełnij wszystkie pola i zaznacz zgodę.']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email . $name)) {
    respond(422, ['ok' => false, 'error' => 'Podaj poprawny adres e-mail.']);
}
// Prosty filtr linków: wiadomości z wieloma adresami URL to prawie zawsze spam
if (preg_match_all('~https?://|www\.~i', $message) > 2) {
    respond(422, ['ok' => false, 'error' => 'Wiadomość zawiera zbyt wiele linków.']);
}

$body = "Imię: {$name}\nE-mail: {$email}\nIP: {$ip}\n\n{$message}\n";
$headers = [
    'From' => $config['mail_from'],
    'Reply-To' => $email,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    'X-Mailer' => 'arodent.pl',
];

$sent = mail(
    $config['mail_to'],
    '=?UTF-8?B?' . base64_encode('Wiadomość ze strony arodent.pl') . '?=',
    $body,
    $headers
);

if (!$sent) {
    respond(500, ['ok' => false, 'error' => 'Nie udało się wysłać wiadomości. Zadzwoń: 505 976 975.']);
}

respond(200, ['ok' => true]);
