<?php
declare(strict_types=1);

// Public vacancy data only. Never forward staff credentials, browser headers or cookies.
function careersReadPublic(string $suffix): ?array {
    $url = 'https://crm.totemservices.org/api/jobs/public' . $suffix;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Totem Careers/1.0'
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    } else {
        $ctx = stream_context_create(['http'=>[
            'timeout'=>10, 'ignore_errors'=>true, 'follow_location'=>0,
            'header'=>"Accept: application/json\r\nUser-Agent: Totem Careers/1.0\r\n"
        ]]);
        $body = @file_get_contents($url, false, $ctx, 0, 2000000);
        $code = (int)explode(' ', $http_response_header[0] ?? 'HTTP 0')[1];
    }
    if ($code === 404 && $suffix !== '') return null;
    if ($code !== 200 || !is_string($body)) throw new RuntimeException('Vacancies temporarily unavailable');
    $payload = json_decode($body, true);
    if (empty($payload['success']) || !is_array($payload['data'] ?? null)) throw new RuntimeException('Unexpected vacancy data');
    return $payload['data'];
}

function validJobSlug($slug): bool {
    return is_string($slug) && preg_match('/\A[a-z0-9][a-z0-9-]{0,159}\z/D', $slug) === 1;
}

function totemFetchJobs(): array {
    $all = careersReadPublic('');
    return array_values(array_filter($all, static function($job) {
        return is_array($job) && ($job['status'] ?? '') === 'OPEN' && validJobSlug($job['slug'] ?? null) && !empty($job['title']);
    }));
}

function totemFetchJob(string $slug): ?array {
    if (!validJobSlug($slug)) return null;
    $job = careersReadPublic('/' . rawurlencode($slug));
    if ($job !== null && (($job['slug'] ?? '') !== $slug || empty($job['title']))) throw new RuntimeException('Role mismatch');
    return $job;
}
