<?php
// routes/web.php — таблица маршрутов: «какой адрес — какой контроллер и метод».
// Переменная $router создаётся в public/index.php. Все маршруты готовы.

use App\Controllers\Api\AiApiController;
use App\Controllers\Api\AuthController;
use App\Controllers\Api\NotificationApiController;
use App\Controllers\Api\CategoryApiController;
use App\Controllers\Api\ReportApiController;
use App\Controllers\Api\EquipmentApiController;
use App\Controllers\Api\EmployeeApiController;
use App\Controllers\HomeController;

$router->get('/', [HomeController::class, 'index']);       // главная отправляет в клиентское приложение /client/

// ---------- Вход и выход ----------
$router->post('/api/auth/login', [AuthController::class, 'login']);     // единственный адрес API без входа
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

// ---------- REST API ----------
$router->get('/api/equipment', [EquipmentApiController::class, 'index']);
$router->post('/api/equipment', [EquipmentApiController::class, 'store']);
$router->get('/api/equipment/{id}', [EquipmentApiController::class, 'show']);
$router->put('/api/equipment/{id}', [EquipmentApiController::class, 'update']);
$router->patch('/api/equipment/{id}', [EquipmentApiController::class, 'update']);
$router->delete('/api/equipment/{id}', [EquipmentApiController::class, 'destroy']);

$router->get('/api/categories', [CategoryApiController::class, 'index']);
$router->post('/api/categories', [CategoryApiController::class, 'store']);
$router->get('/api/categories/{id}', [CategoryApiController::class, 'show']);
$router->put('/api/categories/{id}', [CategoryApiController::class, 'update']);
$router->patch('/api/categories/{id}', [CategoryApiController::class, 'update']);
$router->delete('/api/categories/{id}', [CategoryApiController::class, 'destroy']);
$router->get('/api/categories/{id}/equipment', [CategoryApiController::class, 'equipment']);

$router->get('/api/reports/summary', [ReportApiController::class, 'summary']);          // этот маршрут должен стоять выше /api/reports/{id}
$router->post('/api/reports', [ReportApiController::class, 'create']);                  // заказать отчёт (строится в фоне, ответ 202)
$router->get('/api/reports/{id}', [ReportApiController::class, 'show']);                // состояние заявки на отчёт
$router->get('/api/reports/{id}/download', [ReportApiController::class, 'download']);   // скачать готовый файл

$router->get('/api/notifications', [NotificationApiController::class, 'index']);        // уведомления вошедшего участника

$router->get('/api/employees', [EmployeeApiController::class, 'index']);
$router->post('/api/employees', [EmployeeApiController::class, 'store']);
$router->get('/api/employees/{id}', [EmployeeApiController::class, 'show']);
$router->put('/api/employees/{id}', [EmployeeApiController::class, 'update']);
$router->patch('/api/employees/{id}', [EmployeeApiController::class, 'update']);
$router->delete('/api/employees/{id}', [EmployeeApiController::class, 'destroy']);

$router->get('/api/events', [\App\Controllers\Api\EventApiController::class, 'index']);
$router->get('/api/debug/error', [\App\Controllers\Api\DebugController::class, 'error']);

$router->get('/api/search', [\App\Controllers\Api\SearchApiController::class, 'index']);

$router->post('/api/equipment/{id}/ai/summary', [AiApiController::class, 'summary']);
$router->post('/api/equipment/{id}/ai/classify', [AiApiController::class, 'classify']);
$router->post('/api/categories/{id}/ai/summary', [AiApiController::class, 'createCategorySummary']);
$router->post('/api/ai/describe', [AiApiController::class, 'describe']);
$router->post('/api/ai/ask', [AiApiController::class, 'ask']);
$router->get('/api/ai/jobs/{id}', [AiApiController::class, 'showJob']);
$router->get('/api/ai/status', [AiApiController::class, 'status']);
