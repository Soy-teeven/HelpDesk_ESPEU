<?php
declare(strict_types=1);

use HelpDesk\Controller\TicketController;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\SlaService;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

require dirname(__DIR__) . '/vendor/autoload.php';
$connection = new MongoConnection('mongodb://127.0.0.1:27017', 'helpdesk_espeu');
$database = $connection->database();
$assets = new AssetRepository($connection);
$repo = new TicketRepository($connection);
$controller = new TicketController($repo, $assets, new UserRepository($connection), new SlaService());
$code = 'TEST-SLA-' . strtoupper(bin2hex(random_bytes(6)));
$assetId = null;
$ticketId = null;
$assert = static function (bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); };
try {
    $assetId = $assets->create(['codigo' => $code, 'nombre' => 'Equipo de prueba', 'tipo' => 'Laptop', 'ubicacion' => 'Prueba']);
    $user = ['id' => '507f1f77bcf86cd799439011', 'nombre' => 'Prueba', 'email' => 'prueba@local.test', 'rol' => 'usuario'];
    $created = $controller->create(['activoCodigo' => $code, 'titulo' => 'Prueba de SLA', 'descripcion' => 'Incidencia temporal para probar el SLA.', 'prioridad' => 'critica'], $user);
    $ticketId = $created['id'];
    $resolved = $controller->update($ticketId, ['estado' => 'resuelto']);
    $assert($resolved['sla']['resultado'] === 'cumplido', 'Resolución dentro del plazo no registrada.');
    $firstResolution = $repo->findById($ticketId)->resueltoEn->toDateTime()->getTimestamp();
    $controller->update($ticketId, ['estado' => 'resuelto']);
    $closed = $controller->update($ticketId, ['estado' => 'cerrado']);
    $assert($closed['sla']['resultado'] === 'cumplido' && $repo->findById($ticketId)->resueltoEn->toDateTime()->getTimestamp() === $firstResolution, 'El cierre alteró la resolución.');
    try { $controller->update($ticketId, ['prioridad' => 'alta']); throw new RuntimeException('Se permitió cambiar prioridad finalizada.'); } catch (InvalidArgumentException $expected) {}
    $reopened = $controller->update($ticketId, ['estado' => 'abierto']);
    $assert($reopened['sla']['resultado'] === null && !isset($repo->findById($ticketId)->resueltoEn), 'La reapertura no limpió la resolución vigente.');
    $controller->update($ticketId, ['prioridad' => 'alta']);
    $database->selectCollection('tickets')->updateOne(['_id' => new ObjectId($ticketId)], ['$set' => ['venceEn' => new UTCDateTime((time() - 60) * 1000)]]);
    $late = $controller->update($ticketId, ['estado' => 'cerrado']);
    $stored = $repo->findById($ticketId);
    $assert($late['sla']['resultado'] === 'incumplido' && isset($stored->cerradoEn) && count($stored->historialSla) === 3, 'Cierre directo vencido o historial incorrectos.');
    echo "SLA: resolución, cierre, reapertura, prioridad e historial verificados.\n";
} finally {
    if ($ticketId !== null) $database->selectCollection('tickets')->deleteOne(['_id' => new ObjectId($ticketId)]);
    if ($assetId !== null) $database->selectCollection('activos')->deleteOne(['_id' => new ObjectId($assetId)]);
}
