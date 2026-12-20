<?php
// No patient data. Pending requests require a human match with the WhatsApp sender.
function totem_audit_normalize(array $raw): array {
    $get = static function ($key) use ($raw) {
        $v = $raw[$key] ?? '';
        if (!is_string($v) || preg_match('/[\x00-\x1f\x7f]/', $v) || !preg_match('//u', $v)) {
            throw new InvalidArgumentException('Please check the form fields and try again.');
        }
        return trim($v);
    };
    $out = ['FormType'=>'consultation', 'Industry'=>'Healthcare',
            'Service'=>'Hospital marketing audit - pending WhatsApp confirmation'];
    foreach (['Name'=>'your name', 'Business'=>'the full hospital name'] as $key=>$label) {
        $v = $get($key);
        if (preg_match_all('/\p{L}/u', $v) < ($key === 'Business' ? 3 : 2) ||
            preg_match('~(?:https?://|www\.|@)|^(?:test|fake|hospital|clinic|abc|xyz|none|na|dummy|unknown|other|n/?a)$|^(.)\1+$~iu', $v)) {
            throw new InvalidArgumentException('Please enter ' . $label . '.');
        }
        $out[$key] = $v;
    }
    $city = $get('City');
    $role = $get('Role');
    $department = $get('Department');
    if (!in_array($city, ['Kurukshetra','Karnal','Ambala','Kaithal','Yamunanagar'], true)) {
        throw new InvalidArgumentException('Choose one of the five listed hospital cities.');
    }
    if (!in_array($role, ['Hospital owner','Director','Medical director','Hospital administrator'], true)) {
        throw new InvalidArgumentException('Please choose your hospital management role.');
    }
    if (!in_array($department, ['General OPD','Eye care','Orthopaedics','Cardiology','Maternity','Fertility','Dental','Diagnostics','Other department'], true)) {
        throw new InvalidArgumentException('Choose one department for your audit.');
    }
    $number = preg_replace('/[ -]/', '', $get('Phone'));
    if (!preg_match('/^(?:(?:\+?91)|0)?([6-9]\d{9})$/D', $number, $m) ||
        preg_match('/^(\d)\1{9}$/D', $m[1]) || in_array($m[1], ['9876543210','9876543211','918278416000','8278416000'], true)) {
        throw new InvalidArgumentException('Enter an Indian mobile number that you use on WhatsApp.');
    }
    $out['Phone'] = '+91' . $m[1];
    $out['City'] = $city;
    $out['Challenge'] = 'Role: ' . $role . '. Department: ' . $department . '.';
    $out['started_at'] = $get('started_at');
    foreach (['source','medium','campaign','content','term'] as $key) {
        $tag = $get('UTM_' . $key);
        if ($tag !== '' && preg_match('/^[A-Za-z0-9._-]{1,100}$/D', $tag)) $out['UTM_' . $key] = $tag;
    }
    return $out;
}

function totem_audit_reply(int $status, string $message, string $reference = ''): void {
    http_response_code($status);
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer');
    if (strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>$status === 200,'message'=>$message,'reference'=>$reference,'verified'=>false]);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Hospital audit | Totem</title><link rel="stylesheet" href="/assets/hospital-audit.css"><main class="paper"><h1>Hospital audit</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    if ($reference !== '') {
        echo '<p>Reference <strong>' . $reference . '</strong></p><a class="btn" rel="noreferrer" href="https://wa.me/918278416000?text=' . rawurlencode('Please confirm my Totem hospital audit request ' . $reference) . '">Send reference on WhatsApp</a>';
    }
    echo '<p><a href="/hospital-marketing-audit/">Back to the audit</a> · <a href="tel:+918278416000">Call Totem</a></p></main></html>';
    exit;
}

// Store one opaque key per mobile for 30 minutes, under a single process-safe lock.
// Only the first request gets the reference. A retry can never recover it by phone.
function totem_audit_slot(string $root, string $phone, int $now, string $release = ''): ?string {
    $public = realpath($root);
    if ($root === '' || !$public || $public === dirname($public)) throw new RuntimeException('Missing root');
    $path = dirname($public) . '/private/totem-enquiry-limits';
    $dir = realpath($path);
    if (!$dir || $path !== $dir || !is_dir($dir)) throw new RuntimeException('No private storage');
    $lock = fopen($dir . '/audit.lock', 'c+b');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Busy');
    $temp = null;
    try {
        $target = $dir . '/audit.json';
        $state = ['salt'=>bin2hex(random_bytes(32)), 'slots'=>[]];
        if (file_exists($target)) {
            $stored = file_get_contents($target, false, null, 0, 1048577);
            if ($stored === false || strlen($stored) > 1048576) throw new RuntimeException('Unreadable');
            $state = json_decode($stored, true);
            if (!is_array($state['slots'] ?? null) || !is_string($state['salt'] ?? null)) throw new RuntimeException('Invalid state');
        }
        foreach ($state['slots'] as $k=>$row) {
            if (!is_int($row[0] ?? null) || !is_string($row[1] ?? null)) throw new RuntimeException('Invalid slot');
            if ($row[0] <= $now) unset($state['slots'][$k]);
        }
        $key = hash_hmac('sha256', $phone, $state['salt']);
        $ref = null;
        if ($release !== '') {
            if (($state['slots'][$key][1] ?? null) !== $release) return null;
            unset($state['slots'][$key]);
        } else {
            if (isset($state['slots'][$key])) return null;
            if (count($state['slots']) >= 4096) throw new RuntimeException('Capacity');
            $ref = 'HA-' . strtoupper(bin2hex(random_bytes(6)));
            $state['slots'][$key] = [$now+1800, $ref];
        }
        $data = json_encode($state);
        $temp = tempnam($dir, '.audit-');
        if (!$data || !$temp || realpath(dirname($temp)) !== $dir || !chmod($temp, 0600) ||
            file_put_contents($temp, $data) !== strlen($data) || !rename($temp, $target)) {
            throw new RuntimeException('Unavailable');
        }
        $temp = null;
        return $ref;
    } finally {
        if (is_string($temp) && file_exists($temp)) @unlink($temp);
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function totem_audit_begin(array &$validation, array &$post): string {
    $root = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $phone = $post['Phone'];
    try {
        $ref = totem_audit_slot($root, $phone, time());
    } catch (Throwable $e) {
        totem_audit_reply(503, 'Unable to reserve your request. Please call Totem on +91 82784 16000.');
    }
    if (!$ref) totem_audit_reply(409, 'We can accept one request per mobile every 30 minutes. Use your original reference or call Totem on +91 82784 16000.');
    // Release on failed delivery, unless an enquiry has already been queued.
    register_shutdown_function(static function () use ($root, $phone, $ref) {
        if (defined('TOTEM_AUDIT_RECORDED')) return;
        try { totem_audit_slot($root, $phone, time(), $ref); } catch (Throwable $ignored) {}
    });
    $post['Challenge'] .= "\nPending WhatsApp reference: " . $ref .
        "\nMatch both the sender number and reference before confirming the mobile. Check the hospital, role and city before counting a qualified lead." .
        "\nPage: https://totemservices.org/hospital-marketing-audit/";
    $validation['fields']['Challenge'] = $post['Challenge'];
    $validation['source_url'] = 'https://totemservices.org/hospital-marketing-audit/';
    return $ref;
}

function totem_audit_receipt(string $reference): void {
    if (!defined('TOTEM_AUDIT_RECORDED')) define('TOTEM_AUDIT_RECORDED', true);
    totem_audit_reply(200, 'Send this reference from the WhatsApp number you entered. Totem will match both details before arranging the call.', $reference);
}
