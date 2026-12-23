<?php
// public/index.php — единая точка входа (front controller).

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

// CORS
if (is_api_request()) {
    header('X-Request-Id: ' . App\Core\Events::requestId());
    send_cors_headers();
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        no_content();
    }
}

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';

try {
    if (is_api_request() && !is_public_api()) {
        require_auth();
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (Throwable $e) {
    if (is_api_request()) {
        App\Core\Events::log('server_error', 'Ошибка обработки запроса', [
            'user_id' => null,
            'details' => ['class' => get_class($e), 'method' => $_SERVER['REQUEST_METHOD'], 'code' => $e->getCode() === 503 ? 503 : 500],
        ]);
        if ($e->getCode() === 503) {
            json_error($e->getMessage(), 503);
        }
        json_error(config('debug') ? $e->getMessage() : 'Внутренняя ошибка сервера', 500);
    }
    http_response_code(500);
    echo '<h1>500</h1><p>' . (config('debug') ? e($e->getMessage()) : 'Внутренняя ошибка сервера') . '</p>';
}
