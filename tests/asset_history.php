<?php
declare(strict_types=1);

use HelpDesk\Controller\AssetController;
use HelpDesk\Controller\TicketController;
use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Repository\AssetRepository;
use HelpDesk\Repository\TicketRepository;
use HelpDesk\Repository\UserRepository;
use HelpDesk\Service\QrCodeService;
use HelpDesk\Service\SlaService;
use MongoDB\BSON\ObjectId;

require dirname(__DIR__) . '/vendor/autoload.php';
$db = new MongoConnection('mongodb://127.0.0.1:27017', 'helpdesk_espeu');
$assetRepo = new AssetRepository($db);
$ticketRepo = new TicketRepository($db);
$qr = new QrCodeService(dirname(__DIR__) . '/storage/qrcodes');
$assets = new AssetController($assetRepo, $qr, $ticketRepo);
$tickets = new TicketController($ticketRepo, $assetRepo, new UserRepository($db), new SlaService());
$code = 'TEST-ASSET-' . strtoupper(bin2hex(random_bytes(6)));
$asset = null; $ticket = null;
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
try {
    $asset = $assets->create(['codigo' => $code, 'tipo' => 'Laptop', 'nombre' => 'Equipo temporal', 'ubicacion' => 'Laboratorio']);
    $owner = ['id' => '507f1f77bcf86cd799439011', 'nombre' => 'Prueba', 'email' => 'prueba@local.test', 'rol' => 'usuario'];
    $ticket = $tickets->create(['activoCodigo' => $code, 'titulo' => 'Falla de prueba', 'descripcion' => 'Descripción temporal de la falla.'], $owner);
    $assert(count($tickets->list($owner, $code)) === 1, 'El reportero no ve su historial.');
    $assert(count($tickets->list(['id' => '507f1f77bcf86cd799439012', 'rol' => 'usuario'], $code)) === 0, 'Otro usuario puede ver tickets ajenos.');
    $assert(count($tickets->list(['id' => '507f1f77bcf86cd799439013', 'rol' => 'tecnico'], $code)) === 1, 'El técnico no ve el historial.');
    $updated = $assets->update($asset['id'], ['codigo' => $code, 'tipo' => 'Laptop', 'nombre' => 'Equipo actualizado']);
    $assert($updated['nombre'] === 'Equipo actualizado', 'No se actualizó el activo.');
    try { $assets->update($asset['id'], ['codigo' => $code . '-NUEVO', 'tipo' => 'Laptop', 'nombre' => 'Equipo actualizado']); throw new RuntimeException('Se permitió cambiar un código con tickets.'); } catch (InvalidArgumentException $expected) {}
    try { $assets->delete($asset['id']); throw new RuntimeException('Se permitió eliminar un activo con tickets.'); } catch (InvalidArgumentException $expected) {}
    echo "Historial por rol, edición y protección de activos verificados.\n";
} finally {
    if ($ticket !== null) $db->database()->selectCollection('tickets')->deleteOne(['_id' => new ObjectId($ticket['id'])]);
    if ($asset !== null) { $db->database()->selectCollection('activos')->deleteOne(['_id' => new ObjectId($asset['id'])]); $qr->remove($code); }
}
