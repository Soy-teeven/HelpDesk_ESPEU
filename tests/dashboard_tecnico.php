<?php
declare(strict_types=1);

use HelpDesk\Infrastructure\MongoConnection;
use HelpDesk\Service\DashboardService;

require dirname(__DIR__) . '/vendor/autoload.php';
$connection = new MongoConnection('mongodb://127.0.0.1:27017', 'helpdesk_espeu');
$collection = $connection->database()->selectCollection('tickets');
$tag = bin2hex(random_bytes(12));
try {
    foreach (['abierto', 'en_proceso', 'resuelto', 'cerrado', 'cancelado'] as $state) {
        $collection->insertOne(['codigo' => 'TEST-DASH-' . $tag . '-' . $state, 'estado' => $state, 'tecnico' => ['id' => $tag, 'nombre' => 'Técnico Prueba'], 'pruebaDashboard' => $tag]);
    }
    $metrics = (new DashboardService($connection))->metrics();
    $rows = array_values(array_filter($metrics['tecnicosDetalle'], static fn ($row) => $row['id'] === $tag));
    $counts = array_column($rows, 'total', 'estado');
    foreach (['abierto', 'en_proceso', 'resuelto', 'cerrado', 'cancelado'] as $state) {
        if (($counts[$state] ?? null) !== 1) throw new RuntimeException('Conteo incorrecto para ' . $state);
    }
    if (count($rows) !== 5) throw new RuntimeException('Se mezclaron tickets de otro técnico.');
    echo "Dashboard: estados y aislamiento por técnico verificados.\n";
} finally {
    $collection->deleteMany(['pruebaDashboard' => $tag]);
}
