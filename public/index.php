<?php

declare(strict_types=1);

use HelpDesk\Http\JsonResponse;
use HelpDesk\Http\Request;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Controller\AuthController;
use HelpDesk\Controller\AssetController;
use HelpDesk\Controller\TicketController;
use HelpDesk\Security\SessionAuth;
use HelpDesk\Service\DashboardService;

// Permite que el servidor de desarrollo de PHP entregue los archivos estáticos.
$requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($requestedPath, '/assets/') && is_file(__DIR__ . $requestedPath)) {
    return false;
}

/** @var array{database: MongoConnection, appEnv: string} $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$path = $requestedPath;
if (($apiPosition = strpos($path, '/api/')) !== false) {
    $path = substr($path, $apiPosition);
}

if (in_array($path, ['/', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/'), rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', $_SERVER['SCRIPT_NAME']], true) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/app.html');
    exit;
}

SessionAuth::start($app['sessionName']);
$auth = new AuthController($app['users']);
$assets = new AssetController($app['assets'], $app['qrCodes']);
$tickets = new TicketController($app['tickets'], $app['assets'], $app['users'], $app['sla']);
$requireUser = static function () use ($auth): array {
    $user = $auth->current($_SESSION['user_id'] ?? null);
    if ($user === null) {
        JsonResponse::send(['error' => 'No autenticado.'], 401);
    }
    return $user;
};
$requireStaff = static function () use ($requireUser): array {
    $user = $requireUser();
    if (!in_array($user['rol'], ['administrador', 'tecnico'], true)) {
        JsonResponse::send(['error' => 'No tienes permisos para gestionar activos.'], 403);
    }
    return $user;
};

try {
    if ($path === '/api/dashboard' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireStaff();
        JsonResponse::send((new DashboardService($app['database']))->metrics());
    }
    if ($path === '/api/health' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        JsonResponse::send([
            'status' => 'ok',
            'service' => 'HelpDesk ESPEU API',
            'environment' => $app['appEnv'],
            'database' => $app['database']->ping(),
        ]);
    }

    if ($path === '/api/auth/register' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        JsonResponse::send(['user' => $auth->register(Request::json())], 201);
    }

    if ($path === '/api/auth/login' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        JsonResponse::send(['user' => $auth->login(Request::json())]);
    }

    if ($path === '/api/auth/me' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $user = $auth->current($_SESSION['user_id'] ?? null);
        if ($user === null) {
            JsonResponse::send(['error' => 'No autenticado.'], 401);
        }

        JsonResponse::send(['user' => $user]);
    }

    if ($path === '/api/auth/logout' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        SessionAuth::logout();
        JsonResponse::send(['message' => 'Sesión cerrada.']);
    }

    if ($path === '/api/usuarios/tecnicos' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireStaff();
        JsonResponse::send(['users' => $auth->staff()]);
    }

    if ($path === '/api/activos' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireUser();
        $code = $_GET['codigo'] ?? null;
        if (is_string($code) && $code !== '') {
            $asset = $assets->byCode($code);
            if ($asset === null) {
                JsonResponse::send(['error' => 'Activo no encontrado.'], 404);
            }
            JsonResponse::send(['asset' => $asset]);
        }
        JsonResponse::send(['assets' => $assets->list()]);
    }

    if ($path === '/api/activos' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $requireStaff();
        JsonResponse::send(['asset' => $assets->create(Request::json())], 201);
    }

    if ($path === '/api/tickets' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $user = $requireUser();
        JsonResponse::send(['tickets' => $tickets->list($user, is_string($_GET['activoCodigo'] ?? null) ? $_GET['activoCodigo'] : null)]);
    }

    if ($path === '/api/tickets' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        JsonResponse::send(['ticket' => $tickets->create(Request::json(), $requireUser())], 201);
    }

    if (preg_match('#^/api/tickets/([a-f\d]{24})/comentarios$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $data = Request::json();
        JsonResponse::send(['ticket' => $tickets->addComment($matches[1], (string) ($data['mensaje'] ?? ''), $requireUser())]);
    }

    if (preg_match('#^/api/tickets/([a-f\d]{24})$#i', $path, $matches)) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $ticket = $tickets->get($matches[1], $requireUser());
            if ($ticket === null) {
                JsonResponse::send(['error' => 'Ticket no encontrado.'], 404);
            }
            JsonResponse::send(['ticket' => $ticket]);
        }
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['PUT', 'PATCH'], true)) {
            $requireStaff();
            JsonResponse::send(['ticket' => $tickets->update($matches[1], Request::json())]);
        }
    }

    if (preg_match('#^/api/activos/([A-Z0-9-]+)/qr$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireUser();
        $qr = $assets->qr($matches[1]);
        if ($qr === null) {
            JsonResponse::send(['error' => 'QR no encontrado.'], 404);
        }
        JsonResponse::send(['codigo' => strtoupper($matches[1]), 'qr' => $qr]);
    }

    if (preg_match('#^/api/activos/([a-f\d]{24})$#i', $path, $matches)) {
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['PUT', 'PATCH'], true)) {
            $requireStaff();
            JsonResponse::send(['asset' => $assets->update($matches[1], Request::json())]);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'DELETE') {
            $requireStaff();
            $assets->delete($matches[1]);
            JsonResponse::send(['message' => 'Activo eliminado.']);
        }
    }

    JsonResponse::send([
        'error' => 'Ruta no encontrada.',
    ], 404);
} catch (InvalidArgumentException $exception) {
    JsonResponse::send(['error' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    JsonResponse::send([
        'error' => 'Error interno del servidor.',
        'detail' => $app['appEnv'] === 'development' ? $exception->getMessage() : null,
    ], 500);
}
