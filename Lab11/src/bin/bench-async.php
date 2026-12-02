<?php
// bin/bench-async.php — сколько пользователь ждёт ответа: с очередью и без неё.
//
// Запуск (сервер и Redis должны работать; воркер нужен только для последнего замера, заказа отчёта, задание 5.1):
//     php bin/bench-async.php                       # по 5 запросов на режим

//

//   Режим «sync»: заголовок «X-Queue-Mode: sync» просит сервер выполнить уведомление прямо в запросе (так было бы без очереди).
//   Режим «async»: обычная работа: задача кладётся в очередь, ответ приходит сразу.
// Задачи, накопившиеся в очереди во время замера, потом выполнит воркер (или bin/reset-db.php их удалит).

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

$options = getopt('', ['url::', 'n::', 'json::']);
$base = rtrim((string) ($options['url'] ?? 'http://127.0.0.1:8000'), '/');
$n = max(2, (int) ($options['n'] ?? 5));

function request(string $method, string $url, ?string $token, ?array $body = null, array $extra = []): array
{
    $headers = ['Accept: application/json', 'Content-Type: application/json', ...$extra];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60,
        CURLOPT_POSTFIELDS => $body === null ? null : json_encode($body),
    ]);
    $start = hrtime(true);
    $response = curl_exec($ch);
    $ms = (hrtime(true) - $start) / 1e6;
    if ($response === false) {
        fwrite(STDERR, "Не удалось подключиться к $url. Запущен ли сервер?\n");
        exit(2);
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $head = substr($response, 0, curl_getinfo($ch, CURLINFO_HEADER_SIZE));
    unset($ch);
    preg_match('/^x-job-id:\s*(\S+)/mi', $head, $m);
    return [$ms, $status, $m[1] ?? '-', json_decode(substr($response, strlen($head)), true)];
}

// Вход под участником: возвращает токен
function login(string $base, string $email): ?string
{
    $login = json_decode((string) @file_get_contents($base . '/api/auth/login', false, stream_context_create(['http' => [
        'method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => json_encode(['email' => $email, 'password' => '123456']),
        'ignore_errors' => true,
    ]])), true);
    return $login['token'] ?? null;
}

$token = login($base, 'igor@example.com');
if ($token === null) {
    fwrite(STDERR, "Не удалось войти. Запущен ли сервер ($base) и загружена ли база (php bin/reset-db.php)?\n");
    exit(2);
}

echo "Сервер: $base. Запросов на режим: $n. «Отправка уведомления» занимает NOTIFY_SECONDS секунд (по умолчанию 2).\n\n";

[, $readCode, , $item] = request('GET', $base . '/api/equipment/2', $token);
if ($readCode !== 200) { fwrite(STDERR, "Не найдено оборудование №2\n"); exit(2); }
$lastStatus = $item['status'];
$rows = [];
foreach (['sync' => ['X-Queue-Mode: sync'], 'async' => []] as $mode => $extra) {
    $times = [];
    for ($i = 0; $i < $n; $i++) {
        $status = $lastStatus === 'in_repair' ? 'archived' : 'in_repair';             // каждый раз другой статус: иначе уведомления не будет
        [$ms, $code, $job] = request('PATCH', $base . '/api/equipment/2', $token, ['status' => $status], $extra);
        if ($code !== 200 || ($mode === 'sync' ? $job !== 'sync' : strlen($job) !== 16)) {
            fwrite(STDERR, "PATCH вернул код $code\n");
            exit(2);
        }
        $lastStatus = $status;
        $times[] = $ms;
    }
    $rows[$mode] = $times;
    printf("режим %-5s: среднее %.0f мс, самый медленный %.0f мс, самый быстрый %.0f мс\n", $mode, array_sum($times) / $n, max($times), min($times));
}

$sync = array_sum($rows['sync']) / $n;
$async = array_sum($rows['async']) / $n;
echo "\n| Режим | Среднее время ответа, мс | Что происходит |\n|-------|-------------------------:|----------------|\n";
printf("| sync (без очереди) | %.0f | пользователь ждёт, пока отправится уведомление |\n", $sync);
printf("| async (с очередью) | %.0f | задача положена в очередь, ответ сразу; уведомление создаст воркер |\n", $async);
printf("\nОтвет с очередью быстрее в %.0f раз(а).\n", $sync / max(0.1, $async));

echo "\nЗаказ отчёта (запустите воркер: php bin/worker.php):\n";

$waited = hrtime(true);
while (array_sum(array_intersect_key(App\Core\Queue::stats(), ['waiting' => 1, 'processing' => 1])) > 0 && (hrtime(true) - $waited) / 1e9 < 30) {
    usleep(200_000);
}
printf("очередь разобрана за %.0f мс (воркер выполнял накопившиеся уведомления)\n", (hrtime(true) - $waited) / 1e6);
$backlogMs = (hrtime(true) - $waited) / 1e6;
if (array_sum(array_intersect_key(App\Core\Queue::stats(), ['waiting'=>1,'processing'=>1,'delayed'=>1])) !== 0) { fwrite(STDERR, "Очередь не разобрана: проверьте воркер\n"); exit(1); }
$manager = login($base, 'anna@example.com');

$start = hrtime(true);
[$answerMs, $code, , $report] = request('POST', $base . '/api/reports', $manager, []);
if ($code !== 202 || !isset($report['id'])) {
    fwrite(STDERR, "Заказ отчёта вернул HTTP $code\n"); exit(1);
}
printf("POST /api/reports: HTTP %d, ответ %.0f мс, статус %s\n", $code, $answerMs, $report['status']);
$ready = null;
while ((hrtime(true) - $start) / 1e9 < 30) {
    [, $code, , $state] = request('GET', $base . '/api/reports/' . $report['id'], $manager);
    if ($code !== 200 || ($state['status'] ?? '') === 'failed') {
        fwrite(STDERR, 'Отчёт не построен: ' . ($state['error'] ?? "HTTP $code") . "\n"); exit(1);
    }
    if (($state['status'] ?? '') === 'done') {
        $ready = (hrtime(true) - $start) / 1e6; break;
    }
    usleep(200_000);
}
if ($ready === null) {
    fwrite(STDERR, "Отчёт не появился за 30 секунд: проверьте воркер\n"); exit(1);
}
printf("Отчёт готов через %.0f мс после заказа, строк: %d.\n", $ready, $state['rows_count']);
if (isset($options['json'])) {
    file_put_contents($options['json'], json_encode([
        'n'=>$n,'sync_samples_ms'=>$rows['sync'],'async_samples_ms'=>$rows['async'],
        'sync_mean_ms'=>$sync,'async_mean_ms'=>$async,'report_response_ms'=>$answerMs,
        'report_ready_ms'=>$ready,'backlog_ms'=>$backlogMs,'rows_count'=>$state['rows_count'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}
