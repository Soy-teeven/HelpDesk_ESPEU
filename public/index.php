<?php

// Entrada web y API: identifica la ruta, comprueba permisos y delega la operación al controlador o servicio.

declare(strict_types=1);

use HelpDesk\Http\JsonResponse;
use HelpDesk\Http\Request;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Controller\AuthController;
use HelpDesk\Controller\AssetController;
use HelpDesk\Controller\TicketController;
use HelpDesk\Security\SessionAuth;
use HelpDesk\Service\DashboardService;
use HelpDesk\Service\TicketActService;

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
header('Cache-Control: no-store, private');
$auth = new AuthController($app['users']);
$assets = new AssetController($app['assets'], $app['qrCodes'], $app['tickets']);
$tickets = new TicketController($app['tickets'], $app['assets'], $app['users'], $app['sla']);
$requireUser = static function () use ($auth): array {
    $user = $auth->current($_SESSION['user_id'] ?? null, $_SESSION['version_sesion'] ?? null);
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
$requireAdmin = static function () use ($requireUser): array {
    $user = $requireUser();
    if ($user['rol'] !== 'administrador') {
        JsonResponse::send(['error' => 'Solo un administrador puede gestionar usuarios.'], 403);
    }
    return $user;
};

try {
    // Vinculación: la computadora crea un token temporal; el celular envía el código y la sesión propietaria lo recoge.
    if ($path === '/api/enlace-movil' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $user = $requireUser();
        $localAddress = $_SERVER['SERVER_ADDR'] ?? '';
        if (!filter_var($localAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || str_starts_with($localAddress, '127.')) {
            // Una conexión UDP no envía datos: permite consultar la interfaz de salida del sistema.
            $socket = @stream_socket_client('udp://8.8.8.8:53', $socketError, $socketMessage, 1);
            $localAddress = $socket ? (string) stream_socket_get_name($socket, false) : '';
            if ($socket) fclose($socket);
            $localAddress = explode(':', $localAddress)[0];
        }
        if (!filter_var($localAddress, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || str_starts_with($localAddress, '127.')) {
            JsonResponse::send(['error' => 'No se detectó una dirección de red local. Conecta la computadora a la misma red que el celular e inténtalo nuevamente.'], 503);
        }
        $token = bin2hex(random_bytes(32));
        $port = (int) ($_SERVER['SERVER_PORT'] ?? 80);
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
        $url = $scheme . '://' . $localAddress . (in_array($port, [80, 443], true) ? '' : ':' . $port) . $basePath . '/?enlace=' . $token;
        $qr = (new \Endroid\QrCode\Writer\PngWriter())->write(new \Endroid\QrCode\QrCode(data: $url, size: 360, margin: 12))->getDataUri();
        $links = $app['database']->database()->selectCollection('enlaces_moviles');
        // MongoDB limpia enlaces vencidos mediante TTL; solo se almacena el hash, no el token original.
        $links->createIndex(['expiresAt' => 1], ['expireAfterSeconds' => 0]);
        $links->insertOne(['tokenHash' => hash('sha256', $token), 'userId' => $user['id'], 'expiresAt' => new \MongoDB\BSON\UTCDateTime((time() + 300) * 1000), 'codigo' => null]);
        JsonResponse::send(['token' => $token, 'qr' => $qr, 'vigenciaSegundos' => 300], 201);
    }
    if ($path === '/api/enlace-movil/recibir' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $data = Request::json();
        $token = $data['token'] ?? '';
        $codigo = $data['codigo'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token) || !is_string($codigo) || !preg_match('/^[A-Z0-9-]{5,60}$/', $codigo) || $assets->byCode($codigo) === null) {
            JsonResponse::send(['error' => 'Código de activo o enlace inválido.'], 422);
        }
        $result = $app['database']->database()->selectCollection('enlaces_moviles')->updateOne(['tokenHash' => hash('sha256', $token), 'expiresAt' => ['$gt' => new \MongoDB\BSON\UTCDateTime()], 'codigo' => null], ['$set' => ['codigo' => $codigo]]);
        if ($result->getModifiedCount() !== 1) JsonResponse::send(['error' => 'El enlace venció o ya fue utilizado.'], 410);
        JsonResponse::send(['message' => 'Código enviado a la computadora.']);
    }
    if ($path === '/api/enlace-movil/resultado' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $user = $requireUser();
        $token = Request::json()['token'] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) JsonResponse::send(['error' => 'Enlace inválido.'], 422);
        $collection = $app['database']->database()->selectCollection('enlaces_moviles');
        $filter = ['tokenHash' => hash('sha256', $token), 'userId' => $user['id'], 'expiresAt' => ['$gt' => new \MongoDB\BSON\UTCDateTime()]];
        $link = $collection->findOne($filter);
        if ($link === null) JsonResponse::send(['error' => 'El enlace venció. Genera otro.'], 410);
        if ($link->codigo !== null) { $collection->deleteOne($filter); JsonResponse::send(['codigo' => $link->codigo]); }
        JsonResponse::send(['codigo' => null]);
    }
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

    if ($path === '/api/auth/configurar-recuperacion' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $user = $requireUser();
        $auth->configureRecovery($user['id'], Request::json());
        JsonResponse::send(['message' => 'Preguntas de seguridad guardadas.']);
    }

    if ($path === '/api/auth/recuperar' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $auth->recover(Request::json());
        SessionAuth::logout();
        JsonResponse::send(['message' => 'Contraseña actualizada. Inicia sesión con tu nueva contraseña.']);
    }

    if ($path === '/api/auth/me' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $user = $auth->current($_SESSION['user_id'] ?? null, $_SESSION['version_sesion'] ?? null);
        if ($user === null) {
            JsonResponse::send(['error' => 'No autenticado.'], 401);
        }

        JsonResponse::send(['user' => $user]);
    }

    if ($path === '/api/auth/logout' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        SessionAuth::logout();
        JsonResponse::send(['message' => 'Sesión cerrada.']);
    }

    if ($path === '/api/usuarios' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireAdmin();
        JsonResponse::send(['users' => $auth->listUsers()]);
    }
    if (preg_match('#^/api/usuarios/([a-f\d]{24})$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'PATCH') {
        $admin = $requireAdmin();
        $auth->changeAccess($matches[1], Request::json(), $admin['id']);
        JsonResponse::send(['message' => 'Acceso actualizado.']);
    }
    if (preg_match('#^/api/usuarios/([a-f\d]{24})$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'DELETE') {
        $admin = $requireAdmin();
        $auth->deleteUser($matches[1], $admin['id'], Request::text(Request::json(), 'password'), $app['tickets']);
        JsonResponse::send(['message' => 'Usuario eliminado.']);
    }
    if ($path === '/api/usuarios/tecnicos' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireStaff();
        JsonResponse::send(['users' => $auth->staff()]);
    }

    if ($path === '/api/activos' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $requireUser();
        $code = trim(Request::text($_GET, 'codigo'));
        if ($code !== '') {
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
        JsonResponse::send(['tickets' => $tickets->list($user, trim(Request::text($_GET, 'activoCodigo')))]);
    }

    if ($path === '/api/tickets' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        JsonResponse::send(['ticket' => $tickets->create(Request::json(), $requireUser())], 201);
    }

    if (preg_match('#^/api/tickets/([a-f\d]{24})/acta$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $ticket = $tickets->get($matches[1], $requireUser());
        if ($ticket === null) {
            JsonResponse::send(['error' => 'Ticket no encontrado.'], 404);
        }
        if ($ticket['estado'] !== 'cerrado') {
            JsonResponse::send(['error' => 'El acta está disponible para tickets cerrados.'], 422);
        }
        $qr = $assets->qr($ticket['activo']['codigo']);
        $pdf = (new TicketActService())->render($ticket, $qr);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="acta-' . $ticket['codigo'] . '.pdf"');
        echo $pdf;
        exit;
    }

    if (preg_match('#^/api/tickets/([a-f\d]{24})/comentarios$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $data = Request::json();
        JsonResponse::send(['ticket' => $tickets->addComment($matches[1], Request::text($data, 'mensaje'), $requireUser())]);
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
            $user = $requireStaff();
            JsonResponse::send(['ticket' => $tickets->update($matches[1], Request::json(), $user)]);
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
} catch (JsonException $exception) {
    JsonResponse::send(['error' => 'El cuerpo debe contener un objeto JSON válido de hasta 128 KiB.'], 400);
} catch (InvalidArgumentException $exception) {
    JsonResponse::send(['error' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    JsonResponse::send([
        'error' => 'Error interno del servidor.',
        'detail' => $app['appEnv'] === 'development' ? $exception->getMessage() : null,
    ], 500);
}
