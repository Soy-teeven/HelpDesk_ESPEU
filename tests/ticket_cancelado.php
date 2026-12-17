<?php
declare(strict_types=1);

use HelpDesk\Controller\TicketController;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\SlaService;
use MongoDB\BSON\ObjectId;

require dirname(__DIR__) . '/vendor/autoload.php';
$connection = new MongoConnection('mongodb://127.0.0.1:27017', 'helpdesk_espeu');
$database = $connection->database();
$assets = new AssetRepository($connection);
$tickets = new TicketRepository($connection);
$controller = new TicketController($tickets, $assets, new UserRepository($connection), new SlaService());
$code = 'TEST-CANCEL-' . strtoupper(bin2hex(random_bytes(6)));
$assetId = null;
$ticketId = null;
try {
    $assetId = $assets->create(['codigo' => $code, 'nombre' => 'Equipo de prueba', 'tipo' => 'Laptop', 'ubicacion' => 'Prueba']);
    $user = ['id' => '507f1f77bcf86cd799439011', 'nombre' => 'Prueba', 'email' => 'prueba@local.test', 'rol' => 'usuario'];
    $created = $controller->create(['activoCodigo' => $code, 'titulo' => 'Ticket de prueba', 'descripcion' => 'Incidencia temporal para probar cancelación.', 'prioridad' => 'alta'], $user);
    $ticketId = $created['id'];
    $cancelled = $controller->update($ticketId, ['estado' => 'cancelado']);
    $stored = $tickets->findById($ticketId);
    if ($cancelled['estado'] !== 'cancelado' || $cancelled['sla']['resultado'] !== null || $cancelled['sla']['semaforo'] !== null || isset($stored->resueltoEn) || $stored->historialSla[0]->evento !== 'cancelacion') throw new RuntimeException('Cancelación incorrecta.');
    try { $controller->update($ticketId, ['estado' => 'cerrado']); throw new RuntimeException('Se cerró un ticket cancelado sin reabrir.'); } catch (InvalidArgumentException $expected) {}
    $controller->update($ticketId, ['estado' => 'abierto']);
    $resolved = $controller->update($ticketId, ['estado' => 'resuelto']);
    if ($resolved['sla']['resultado'] !== 'cumplido') throw new RuntimeException('El ticket reabierto no pudo resolverse.');
    try { $controller->update($ticketId, ['estado' => 'cancelado']); throw new RuntimeException('Se canceló un ticket resuelto sin reabrir.'); } catch (InvalidArgumentException $expected) {}
    echo "Cancelación, historial, reapertura y resolución verificados.\n";
} finally {
    if ($ticketId !== null) $database->selectCollection('tickets')->deleteOne(['_id' => new ObjectId($ticketId)]);
    if ($assetId !== null) $database->selectCollection('activos')->deleteOne(['_id' => new ObjectId($assetId)]);
}
