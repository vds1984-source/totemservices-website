<?php
declare(strict_types=1);

// Same-origin, anonymous careers intake. Nothing here uses a staff account.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

const CAREERS_API = 'https://crm.totemservices.org/api';
const CAREERS_MAX_FILE = 5242880;
const CAREERS_MAX_TOTAL = 7340032;

function careersReply(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['success' => $status === 200, 'message' => $message], JSON_UNESCAPED_SLASHES);
    exit;
}

function careersUnknown(): void
{
    careersReply(409, 'We could not confirm delivery. Please contact Totem to check before sending another application.');
}

function careersCheckRequest(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        careersReply(405, 'Please use the application form.');
    }
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (!in_array($host, ['totemservices.org', 'www.totemservices.org'], true)
        || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . $host
        || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
        || ($_SERVER['HTTP_X_TOTEM_CAREERS'] ?? '') !== 'apply') {
        careersReply(403, 'Please open the application form on the Totem website.');
    }
    if (!preg_match('~^multipart/form-data\s*;~i', $_SERVER['CONTENT_TYPE'] ?? '')) {
        careersReply(415, 'Please use the application form.');
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > CAREERS_MAX_TOTAL + 1048576
        || (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)) {
        careersReply(413, 'Please reduce attachment sizes and try again.');
    }
}

// Zod counts UTF-16 code units. Reject malformed or oversized inputs without truncation.
function careersText(string $key, int $limit, bool $required, bool $multiline = false): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value) || strlen($value) > 4 * $limit || !preg_match('//u', $value)
        || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
        || (!$multiline && strpbrk($value, "\r\n") !== false)) {
        careersReply(422, 'Please check the format and length of your answers.');
    }
    $value = trim($value);
    if ($required && $value === '') {
        careersReply(422, 'Please complete all required fields.');
    }
    if (preg_match_all('/./us', $value) + preg_match_all('/[\x{10000}-\x{10ffff}]/u', $value) > $limit) {
        careersReply(422, 'One of your answers is too long. Please shorten it.');
    }
    return $value;
}

function careersCheckEmail(string $email): void
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        careersReply(422, 'Please enter a valid email address.');
    }
}

// Only accept a genuine HTTP upload. Do not accept browser-supplied URLs or MIME claims.
function careersFile(string $key, bool $required): ?array
{
    $item = $_FILES[$key] ?? null;
    if (!$item || ($item['error'] ?? null) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            careersReply(422, 'Please attach the required file.');
        }
        return null;
    }
    if (in_array($item['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        careersReply(413, 'The document exceeds the upload limit. Please attach a smaller file.');
    }
    if (($item['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($item['tmp_name'] ?? null)
        || !is_string($item['name'] ?? null) || !is_uploaded_file($item['tmp_name'])) {
        careersReply(422, 'We could not read the attachment. Please select it again.');
    }
    $path = $item['tmp_name'];
    $size = filesize($path);
    if (!$size || $size > CAREERS_MAX_FILE) {
        careersReply(413, 'Please attach a non-empty document of up to 5 MB.');
    }
    $ext = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
    $head = file_get_contents($path, false, null, 0, 16);
    $mime = '';
    if ($ext === 'pdf' && strpos($head, '%PDF-') === 0
        && strpos(file_get_contents($path, false, null, max(0, $size - 2048)), '%%EOF') !== false) {
        $mime = 'application/pdf';
    } elseif ($ext === 'doc' && substr($head, 0, 8) === hex2bin('d0cf11e0a1b11ae1')
        && strpos(file_get_contents($path), "W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0") !== false) {
        $mime = 'application/msword';
    } elseif ($ext === 'docx' && substr($head, 0, 4) === "PK\x03\x04" && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) === true) {
            if ($zip->locateName('[Content_Types].xml') !== false
                && $zip->locateName('word/document.xml') !== false
                && $zip->locateName('word/vbaProject.bin', ZipArchive::FL_NOCASE) === false) {
                $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
            }
            $zip->close();
        }
    }
    if (!$mime) {
        careersReply(422, 'Please attach a valid PDF, DOC or DOCX document. If Word uploads fail, save as PDF.');
    }
    // Keep personal names out of upstream URLs, request headers and storage keys.
    return ['tmp' => $path, 'size' => $size, 'type' => $mime,
        'name' => 'application-' . bin2hex(random_bytes(8)) . '.' . $ext];
}

function careersAnswers(array $fields): array
{
    $answers = [];
    $files = [];
    $total = 0;
    $allowed = array_fill_keys(['slug', 'submissionId', 'fullName', 'email', 'phone'], true);
    $labels = [];
    foreach (array_values($fields) as $index => $field) {
        $key = 'field_' . $index;
        $label = $field['label'] ?? '';
        $type = $field['type'] ?? '';
        $required = !empty($field['required']);
        if (!is_string($label) || trim($label) === '' || isset($labels[$label])
            || in_array($label, ['__proto__', 'prototype', 'constructor'], true)
            || !in_array($type, ['text', 'textarea', 'email', 'phone', 'number', 'select', 'file'], true)) {
            careersReply(503, 'There is a problem with the questions for this role. Please contact Totem.');
        }
        $labels[$label] = true;
        if ($type === 'file') {
            $file = careersFile($key, $required);
            if ($file) {
                $total += $file['size'];
                if ($total > CAREERS_MAX_TOTAL) {
                    careersReply(413, 'Please keep all attachments together under 7 MB.');
                }
                $files[$key] = ['label' => $label, 'file' => $file];
            } elseif (isset($_FILES[$key])) {
                $files[$key] = null;
            }
            continue;
        }
        $allowed[$key] = true;
        $value = careersText($key, $type === 'textarea' ? 10000 : 2000, $required, $type === 'textarea');
        if ($value === '') {
            continue;
        }
        if ($type === 'select' && (!is_array($field['options'] ?? null) || !in_array($value, $field['options'], true))) {
            careersReply(422, 'Please select an available option for each question.');
        }
        if ($type === 'number' && (!is_numeric($value) || !is_finite((float) $value))) {
            careersReply(422, 'Please enter a valid number.');
        }
        if ($type === 'email') {
            careersCheckEmail($value);
        }
        // The existing CRM reviewer displays answer keys as the actual question text.
        $answers[$label] = $value;
    }
    if (array_diff_key($_POST, $allowed) || array_diff_key($_FILES, $files)) {
        careersReply(422, 'The form has changed. Please reload this opening before applying.');
    }
    return [$answers, array_filter($files)];
}

// One HTTPS request, no redirects, retries, browser cookies or forwarded headers.
function careersHttp(string $url, string $method, string $body = '', string $mime = '', string $filename = ''): array
{
    $headers = ['Accept: application/json', 'Expect:'];
    if ($mime !== '') {
        $headers[] = 'Content-Type: ' . $mime;
    }
    if ($filename !== '') {
        $headers[] = 'x-filename: ' . $filename;
    }
    $handle = curl_init($url);
    if (!$handle) {
        throw new RuntimeException();
    }
    $response = '';
    $options = [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => $filename || $method === 'PUT' ? 30 : 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_WRITEFUNCTION => static function ($handle, $chunk) use (&$response) {
            if (strlen($response) + strlen($chunk) > 65536) {
                return 0;
            }
            $response .= $chunk;
            return strlen($chunk);
        },
    ];
    if (defined('CURLOPT_PROTOCOLS_STR')) {
        $options[CURLOPT_PROTOCOLS_STR] = 'https';
    } else {
        $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    if ($method !== 'GET') {
        $options[CURLOPT_CUSTOMREQUEST] = $method;
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    try {
        if (!curl_setopt_array($handle, $options) || curl_exec($handle) === false) {
            throw new RuntimeException();
        }
        return [(int) curl_getinfo($handle, CURLINFO_HTTP_CODE), json_decode($response, true)];
    } finally {
        curl_close($handle);
    }
}

function careersHttpsHost(string $url): string
{
    $parts = parse_url($url);
    if (!$parts || ($parts['scheme'] ?? '') !== 'https' || ($parts['port'] ?? 443) !== 443
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
        || !filter_var($url, FILTER_VALIDATE_URL) || preg_match('~[\x00-\x20\\\\]~', $url)) {
        throw new RuntimeException();
    }
    return strtolower($parts['host'] ?? '');
}

function careersUpload(array $file): array
{
    $query = http_build_query(['filename' => $file['name'], 'contentType' => $file['type'],
        'fileSize' => $file['size']], '', '&', PHP_QUERY_RFC3986);
    [$status, $result] = careersHttp(CAREERS_API . '/storage/public/upload-config?' . $query, 'GET');
    if ($status !== 200 || ($result['success'] ?? false) !== true) {
        throw new RuntimeException();
    }
    $config = $result['data'] ?? [];
    $provider = $config['provider'] ?? '';
    $binary = file_get_contents($file['tmp']);
    if (!is_string($binary) || strlen($binary) !== $file['size']) {
        throw new RuntimeException();
    }
    if ($provider === 'LOCAL') {
        // The LOCAL config returns the authenticated path. Use the dedicated anonymous route.
        [$code, $uploaded] = careersHttp(CAREERS_API . '/storage/public/upload/local',
            'POST', $binary, $file['type'], $file['name']);
        $path = $uploaded['data']['fileUrl'] ?? '';
        if ($code !== 200 || ($uploaded['success'] ?? false) !== true
            || !preg_match('~^/api/storage/files/[0-9]{4}/[0-9]{2}/[a-f0-9-]{36}-'
                . preg_quote($file['name'], '~') . '$~D', $path)) {
            throw new RuntimeException();
        }
        $url = 'https://crm.totemservices.org' . $path;
    } elseif ($provider === 'S3' || $provider === 'R2') {
        $target = $config['uploadUrl'] ?? '';
        $host = careersHttpsHost($target);
        $url = $config['fileUrl'] ?? '';
        $key = $config['key'] ?? '';
        if (($config['method'] ?? '') !== 'PUT'
            || !preg_match('~^(?:[a-z0-9.-]+\.)?(?:s3(?:[.-][a-z0-9-]+)?\.amazonaws\.com|r2\.cloudflarestorage\.com)$~D', $host)
            || !preg_match('~[?&]X-Amz-Signature=[a-f0-9]{64}(?:&|$)~i', $target)
            || !preg_match('~^[0-9]{4}/[0-9]{2}/[a-f0-9-]{36}-' . preg_quote($file['name'], '~') . '$~D', $key)
            || !careersHttpsHost($url) || substr($url, -strlen($key)) !== $key
            || substr((string) parse_url($target, PHP_URL_PATH), -strlen($key)) !== $key) {
            throw new RuntimeException();
        }
        [$code] = careersHttp($target, 'PUT', $binary, $file['type']);
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException();
        }
    } else {
        // Never forward documents to arbitrary custom upload hosts.
        throw new RuntimeException();
    }
    return ['url' => $url, 'name' => $file['name'], 'size' => $file['size']];
}

// A random request ID is a receipt, not an identity. A dedicated cookie-free
// PHP session serialises concurrent first clicks and contains only a state flag.
// The CRM has no idempotency key. Commit "pending" before the single POST.
function careersLockReceipt(string $id): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        throw new RuntimeException();
    }
    session_name('TotemCareersReceipt');
    session_id(hash('sha256', 'totem-careers-receipt-v1/' . $id));
    if (!session_start(['use_cookies' => 0, 'use_only_cookies' => 1, 'use_trans_sid' => 0,
        'use_strict_mode' => 0, 'cache_limiter' => ''])) {
        throw new RuntimeException();
    }
}

function careersSuccess(): void
{
    careersReply(200, 'Thank you. Totem has received your application.');
}

$submitted = false;
try {
    careersCheckRequest();
    $id = careersText('submissionId', 36, true);
    $slug = careersText('slug', 250, true);
    if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $id)
        || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
        careersReply(422, 'Please reopen this job listing and try again.');
    }
    $name = careersText('fullName', 200, true);
    $email = careersText('email', 200, true);
    $phone = careersText('phone', 40, false);
    careersCheckEmail($email);

    require_once __DIR__ . '/jobs-lib.php';
    $job = totemFetchJob($slug);
    if ($job === null || ($job['status'] ?? '') !== 'OPEN') {
        careersReply(410, 'This position is no longer accepting applications.');
    }
    if (($job['slug'] ?? '') !== $slug || !is_array($job['formFields'] ?? [])) {
        throw new RuntimeException();
    }
    [$answers, $files] = careersAnswers($job['formFields'] ?? []);
    careersLockReceipt(strtolower($id));
    if (($_SESSION['state'] ?? '') === 'received') {
        session_write_close();
        careersSuccess();
    }
    if (isset($_SESSION['state'])) {
        session_write_close();
        careersUnknown();
    }

    foreach ($files as $attachment) {
        try {
            $answers[$attachment['label']] = careersUpload($attachment['file']);
        } catch (Throwable $e) {
            session_write_close();
            careersReply(503, 'We could not upload the attachment. Your application has not been sent. Please try again later.');
        }
    }
    $payload = json_encode(['fullName' => $name, 'email' => $email, 'phone' => $phone,
        'answers' => (object) $answers], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $_SESSION['state'] = 'pending';
    if (!session_write_close()) {
        throw new RuntimeException();
    }
    ignore_user_abort(true);
    $submitted = true;
    [$status, $result] = careersHttp(CAREERS_API . '/jobs/public/' . rawurlencode($slug) . '/apply',
        'POST', $payload, 'application/json');
    if ($status === 201 && ($result['success'] ?? false) === true && !empty($result['data']['id'])) {
        // Delivery is definitive even if updating the short-lived receipt fails.
        try {
            careersLockReceipt(strtolower($id));
            $_SESSION['state'] = 'received';
            session_write_close();
        } catch (Throwable $e) {
            // Leave the pending flag intact. Do not repeat the upstream POST.
        }
        careersSuccess();
    }
    if (in_array($status, [400, 404, 413, 422], true) && ($result['success'] ?? null) === false) {
        careersLockReceipt(strtolower($id));
        unset($_SESSION['state']);
        session_write_close();
        careersReply(422, 'We could not accept this application. Check your details and confirm the position is still open.');
    }
    careersUnknown();
} catch (Throwable $e) {
    if ($submitted) {
        careersUnknown();
    }
    careersReply(503, 'Applications are temporarily unavailable. Please try again later.');
}
