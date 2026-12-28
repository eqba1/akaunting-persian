<?php

/**
 * Controllable stand-in for the Kavenegar REST API.
 *
 * It exists so browser tests exercise the application's real server-side HTTP
 * path without sending SMS. Wire formats follow the official
 * documentation (kavenegar.com/rest.html).
 *
 * Control API (tests only):
 *   GET  /__mock/health
 *   POST /__mock/reset
 *   POST /__mock/scenario   {"kavenegar": {"send": "ok|error:418|http500|timeout", "status": 10}}
 *   GET  /__mock/requests?service=kavenegar
 *
 * API keys that appear in request paths are never recorded verbatim: only a
 * short SHA-256 fingerprint is kept, so reports cannot leak credentials.
 */

$stateDir = getenv('MOCK_STATE_DIR') ?: sys_get_temp_dir() . '/akaunting-mock';

if (! is_dir($stateDir)) {
    @mkdir($stateDir, 0777, true);
}

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
$rawBody = file_get_contents('php://input');

function state_update(string $dir, callable $fn)
{
    $file = $dir . '/state.json';
    $fp = fopen($file, 'c+');
    flock($fp, LOCK_EX);
    $json = stream_get_contents($fp);
    $state = $json ? json_decode($json, true) : null;
    $state = is_array($state) ? $state : default_state();
    $result = $fn($state);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    return $result;
}

function default_state(): array
{
    return [
        'scenario' => ['kavenegar' => ['send' => 'ok', 'status' => 1]],
        'requests' => [],
        'sms' => [],
        'seq' => 0,
    ];
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
}

function fingerprint(string $secret): string
{
    return substr(hash('sha256', $secret), 0, 12);
}

function record(array &$state, string $service, string $endpoint, array $payload, string $method, array $extra = []): void
{
    $state['seq']++;
    $state['requests'][] = array_merge([
        'seq' => $state['seq'],
        'service' => $service,
        'endpoint' => $endpoint,
        'method' => $method,
        'payload' => $payload,
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '',
        'at' => gmdate('c'),
    ], $extra);
}

function behaviour(string $value): array
{
    $parts = explode(':', $value, 2);

    return [$parts[0], $parts[1] ?? null];
}

// ---------------------------------------------------------------- control API
if ($path === '/__mock/health') {
    header('Content-Type: text/plain');
    echo 'ok';
    return true;
}

if ($path === '/__mock/reset' && $method === 'POST') {
    state_update($stateDir, function (&$state) {
        $state = default_state();
    });
    json_out(['reset' => true]);
    return true;
}

if ($path === '/__mock/scenario' && $method === 'POST') {
    $input = json_decode($rawBody, true) ?: [];
    $scenario = state_update($stateDir, function (&$state) use ($input) {
        foreach (['kavenegar'] as $service) {
            if (isset($input[$service]) && is_array($input[$service])) {
                $state['scenario'][$service] = array_merge($state['scenario'][$service], $input[$service]);
            }
        }

        return $state['scenario'];
    });
    json_out($scenario);
    return true;
}

if ($path === '/__mock/requests') {
    $service = $_GET['service'] ?? null;
    $requests = state_update($stateDir, fn (&$state) => $state['requests']);
    if ($service) {
        $requests = array_values(array_filter($requests, fn ($r) => $r['service'] === $service));
    }
    json_out($requests);
    return true;
}

if ($path === '/__mock/sms') {
    json_out(state_update($stateDir, fn (&$state) => $state['sms']));
    return true;
}

// ----------------------------------------------------------------- Kavenegar
if (preg_match('#^/v1/([^/]+)/(sms/send|sms/status|sms/statuslocalmessageid|verify/lookup)\.json$#', $path, $m)) {
    $apiKey = rawurldecode($m[1]);
    $endpoint = $m[2];
    $params = array_merge($_GET, $_POST);

    $result = state_update($stateDir, function (&$state) use ($apiKey, $endpoint, $params, $method) {
        record($state, 'kavenegar', $endpoint, $params, $method, ['key_fp' => fingerprint($apiKey)]);

        if (! str_starts_with($apiKey, 'e2e-valid-')) {
            return ['status', 403, 'کد شناسائی API-Key معتبر نمی‌باشد', null];
        }

        if ($endpoint === 'sms/send' || $endpoint === 'verify/lookup') {
            [$mode, $arg] = behaviour((string) $state['scenario']['kavenegar']['send']);
            if (in_array($mode, ['timeout', 'http500'], true)) {
                return [$mode, $arg, null, null];
            }
            if ($mode === 'error') {
                return ['status', (int) $arg, 'Scenario error', null];
            }
            // "lost:N": the message is accepted and recorded, then the response never arrives in time.
            $lost = $mode === 'lost';
            $receptor = (string) ($params['receptor'] ?? '');
            if ($receptor === '' || ($endpoint === 'sms/send' && trim((string) ($params['message'] ?? '')) === '')) {
                return ['status', 406, 'پارامترهای اجباری خالی ارسال شده اند', null];
            }
            if (! preg_match('/^(09\d{9}|00989\d{9}|\+989\d{9}|989\d{9})$/', $receptor)) {
                return ['status', 411, 'دریافت کننده نامعتبر است', null];
            }
            $localid = isset($params['localid']) ? (string) $params['localid'] : null;
            if ($localid !== null) {
                foreach ($state['sms'] as $existing) {
                    if ($existing['localid'] === $localid) {
                        $state['requests'][count($state['requests']) - 1]['deduplicated'] = true;

                        return ['ok', 200, 'تایید شد', [$existing]];
                    }
                }
            }
            $entry = [
                'messageid' => random_int(10000000, 99999999),
                'message' => (string) ($params['message'] ?? ''),
                'status' => 1,
                'statustext' => 'در صف ارسال',
                'sender' => (string) ($params['sender'] ?? '10004346'),
                'receptor' => $receptor,
                'date' => time(),
                'cost' => 120,
                'localid' => $localid,
            ];
            $state['sms'][] = $entry;

            if ($lost) {
                return ['timeout', $arg, null, null];
            }

            return ['ok', 200, 'تایید شد', [$entry]];
        }

        $ids = array_filter(explode(',', (string) ($params[$endpoint === 'sms/status' ? 'messageid' : 'localid'] ?? '')));
        $entries = [];
        foreach ($ids as $id) {
            $found = null;
            foreach ($state['sms'] as $existing) {
                if ((string) $existing[$endpoint === 'sms/status' ? 'messageid' : 'localid'] === (string) $id) {
                    $found = $existing;
                }
            }
            if (! $found) {
                $missing = ['messageid' => (int) $id, 'status' => 100, 'statustext' => 'شناسه پیامک نامعتبر است'];
                if ($endpoint === 'sms/statuslocalmessageid') {
                    // Documented output structure: messageid, localid, status, statustext.
                    $missing['localid'] = (string) $id;
                }
                $entries[] = $missing;
                continue;
            }
            $status = (int) $state['scenario']['kavenegar']['status'];
            $texts = [1 => 'در صف ارسال', 2 => 'زمان بندی شده', 4 => 'ارسال شده به مخابرات', 5 => 'ارسال شده به مخابرات', 6 => 'خطا در ارسال پیام', 10 => 'رسیده به گیرنده', 11 => 'نرسیده به گیرنده', 13 => 'لغو شده', 14 => 'بلاک شده'];
            $entries[] = ['messageid' => $found['messageid'], 'localid' => $found['localid'], 'status' => $status, 'statustext' => $texts[$status] ?? ''];
        }

        return ['ok', 200, 'تایید شد', $entries];
    });

    [$mode, $status, $message, $entries] = $result;
    if ($mode === 'timeout') {
        sleep((int) ($status ?: 15));
        http_response_code(504);
        return true;
    }
    if ($mode === 'http500') {
        http_response_code(500);
        echo 'Internal Server Error';
        return true;
    }

    json_out(['return' => ['status' => $status, 'message' => $message], 'entries' => $entries], $status);
    return true;
}

json_out(['error' => 'not found', 'path' => $path], 404);
return true;
