<?php
// routes/web.php — таблица маршрутов.

use App\Controllers\Api\AuthController;
use App\Controllers\Api\AreaApiController;
use App\Controllers\Api\BookingApiController;
use App\Controllers\Api\UserApiController;
use App\Controllers\Api\NotificationApiController;
use App\Controllers\Api\ReportApiController;
use App\Controllers\HomeController;

use App\Controllers\Api\EventApiController;
use App\Controllers\Api\SearchApiController;
use App\Controllers\Api\DebugController;

$router->get('/api/search', [SearchApiController::class, 'index']);
$router->get('/api/events', [EventApiController::class, 'index']);
$router->get('/api/debug/error', [DebugController::class, 'error']);

$router->get('/', [HomeController::class, 'index']);

// ---------- Вход и выход ----------
$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);

// ---------- REST API ----------
$router->get('/api/reports/bookings', [BookingApiController::class, 'summary']);
$router->get('/api/bookings', [BookingApiController::class, 'index']);
$router->post('/api/bookings', [BookingApiController::class, 'store']);
$router->get('/api/bookings/{id}', [BookingApiController::class, 'show']);
$router->put('/api/bookings/{id}', [BookingApiController::class, 'update']);
$router->patch('/api/bookings/{id}', [BookingApiController::class, 'update']);
$router->delete('/api/bookings/{id}', [BookingApiController::class, 'destroy']);

$router->get('/api/areas', [AreaApiController::class, 'index']);
$router->post('/api/areas', [AreaApiController::class, 'store']);
$router->get('/api/areas/{id}', [AreaApiController::class, 'show']);
$router->put('/api/areas/{id}', [AreaApiController::class, 'update']);
$router->patch('/api/areas/{id}', [AreaApiController::class, 'update']);
$router->delete('/api/areas/{id}', [AreaApiController::class, 'destroy']);
$router->get('/api/areas/{id}/bookings', [AreaApiController::class, 'bookings']);

$router->get('/api/users', [UserApiController::class, 'index']);
$router->post('/api/users', [UserApiController::class, 'store']);
$router->get('/api/users/{id}', [UserApiController::class, 'show']);
$router->put('/api/users/{id}', [UserApiController::class, 'update']);
$router->patch('/api/users/{id}', [UserApiController::class, 'update']);
$router->delete('/api/users/{id}', [UserApiController::class, 'destroy']);

$router->get('/api/notifications', [NotificationApiController::class, 'index']);
$router->post('/api/reports', [ReportApiController::class, 'create']);
$router->get('/api/reports/{id}', [ReportApiController::class, 'show']);
$router->get('/api/reports/{id}/download', [ReportApiController::class, 'download']);

use App\Controllers\Api\AiApiController;
$router->post('/api/bookings/{id}/ai/summary', [AiApiController::class, 'summary']);              // резюме брони
$router->post('/api/bookings/{id}/ai/classify', [AiApiController::class, 'classify']);            // совет по приоритету и тегам (JSON)
$router->post('/api/areas/{id}/ai/summary', [AiApiController::class, 'createAreaSummary']);   // резюме площадки в фоне (ответ 202)
$router->post('/api/ai/describe', [AiApiController::class, 'describe']);                       // описание брони по названию
$router->post('/api/ai/ask', [AiApiController::class, 'ask']);                                 // помощник: ответ по найденным задачам
$router->get('/api/ai/jobs/{id}', [AiApiController::class, 'showJob']);                        // состояние фоновой AI-брони
$router->get('/api/ai/status', [AiApiController::class, 'status']);                            // какой AI подключён (руководитель)

$router->post('/api/bookings/{id}/ai/equipment', [AiApiController::class, 'equipment']);
