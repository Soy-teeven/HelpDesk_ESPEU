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
header('Cache-Control: no-store, private');
$auth = new AuthController($app['users']);
$assets = new AssetController($app['assets'], $app['qrCodes'], $app['tickets']);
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

    if (preg_match('#^/api/tickets/([a-f\d]{24})/acta$#i', $path, $matches) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $ticket = $tickets->get($matches[1], $requireUser());
        if ($ticket === null) {
            JsonResponse::send(['error' => 'Ticket no encontrado.'], 404);
        }
        if ($ticket['estado'] !== 'cerrado') {
            JsonResponse::send(['error' => 'El acta está disponible para tickets cerrados.'], 422);
        }
        $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $qr = $assets->qr($ticket['activo']['codigo']);
        $comments = '';
        foreach ($ticket['comentarios'] as $comment) {
            $comments .= '<li><strong>' . $escape($comment['autor']['nombre']) . '</strong> (' . $escape($comment['creadoEn']) . '): ' . $escape($comment['mensaje']) . '</li>';
        }
        $html = '<meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}h1{font-size:19px}h2{font-size:14px;margin-top:22px}.qr{width:110px}.firma{margin-top:55px;border-top:1px solid #333;width:240px;padding-top:7px}</style>'
            . '<h1>Acta de cierre de ticket</h1><p><strong>Código:</strong> ' . $escape($ticket['codigo']) . '<br><strong>Estado:</strong> Cerrado<br><strong>Prioridad:</strong> ' . $escape($ticket['prioridad']) . '</p>'
            . '<h2>Equipo e incidencia</h2><p><strong>Activo:</strong> ' . $escape($ticket['activo']['codigo']) . ' — ' . $escape($ticket['activo']['nombre']) . '<br><strong>Ubicación:</strong> ' . $escape($ticket['activo']['ubicacion']) . '<br><strong>Reportado por:</strong> ' . $escape($ticket['reportero']['nombre']) . '<br><strong>Técnico:</strong> ' . $escape($ticket['tecnico']['nombre'] ?? 'Sin asignar') . '</p>'
            . ($qr ? '<img class="qr" src="' . $escape($qr) . '" alt="Código QR del equipo">' : '<p>QR no disponible.</p>')
            . '<p><strong>Incidencia:</strong> ' . $escape($ticket['titulo']) . '<br>' . nl2br($escape($ticket['descripcion'])) . '</p><h2>Historial de seguimiento</h2>' . ($comments ? '<ul>' . $comments . '</ul>' : '<p>Sin comentarios.</p>')
            . '<p class="firma">Firma o espacio de conformidad</p>';
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="acta-' . $ticket['codigo'] . '.pdf"');
        echo $pdf->output();
        exit;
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
