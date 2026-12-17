<?php

// Carga datos de demostración; repetirlo reemplaza los registros marcados como semilla.

declare(strict_types=1);

use HelpDesk\Service\SlaService;
use MongoDB\BSON\UTCDateTime;

$app = require dirname(__DIR__) . '/bootstrap.php';
$database = $app['database']->database();
$assets = $database->selectCollection('activos');
$tickets = $database->selectCollection('tickets');
$users = $database->selectCollection('usuarios');
$qrCodes = $app['qrCodes'];
$sla = new SlaService();

// La semilla es idempotente: solo elimina documentos identificados como semilla.
foreach ($assets->find(['semilla' => true]) as $asset) {
    $qrCodes->remove($asset->codigo);
}
$tickets->deleteMany(['semilla' => true]);
$assets->deleteMany(['semilla' => true]);
$users->deleteMany(['semilla' => true]);

$seedUsers = [
    ['nombre' => 'Administrador Demo', 'email' => 'admin.demo@espeu.local', 'rol' => 'administrador', 'password' => 'Admin123!'],
    ['nombre' => 'Técnico Demo', 'email' => 'tecnico.demo@espeu.local', 'rol' => 'tecnico', 'password' => 'Tecnico123!'],
    ['nombre' => 'Usuario Demo', 'email' => 'usuario.demo@espeu.local', 'rol' => 'usuario', 'password' => 'Usuario123!'],
];

$usersByRole = [];
foreach ($seedUsers as $seedUser) {
    $document = [
        'nombre' => $seedUser['nombre'],
        'email' => $seedUser['email'],
        'passwordHash' => password_hash($seedUser['password'], PASSWORD_DEFAULT),
        'rol' => $seedUser['rol'],
        'activo' => true,
        'semilla' => true,
        'creadoEn' => new UTCDateTime(),
    ];
    $document['_id'] = $users->insertOne($document)->getInsertedId();
    $usersByRole[$seedUser['rol']] = $document;
}

$seedAssets = [
    ['ACT-LAB01-001', 'Laptop', 'Dell Latitude 5420', 'Dell', 'Latitude 5420', 'DL5420-001', 'Laboratorio 01'],
    ['ACT-LAB01-002', 'Laptop', 'Lenovo ThinkPad E14', 'Lenovo', 'ThinkPad E14', 'LNVE14-002', 'Laboratorio 01'],
    ['ACT-LAB02-003', 'Proyector', 'Epson PowerLite X49', 'Epson', 'PowerLite X49', 'EPSX49-003', 'Laboratorio 02'],
    ['ACT-BIB-004', 'Impresora', 'HP LaserJet Pro M404dn', 'HP', 'LaserJet Pro M404dn', 'HPM404-004', 'Biblioteca'],
    ['ACT-ADM-005', 'Switch', 'Cisco Catalyst 1000', 'Cisco', 'C1000-24T-4G-L', 'CSC1000-005', 'Administración'],
    ['ACT-LAB03-006', 'Laptop', 'HP ProBook 450 G8', 'HP', 'ProBook 450 G8', 'HPPB450-006', 'Laboratorio 03'],
    ['ACT-AUD-007', 'Proyector', 'BenQ MW560', 'BenQ', 'MW560', 'BNQMW560-007', 'Auditorio'],
    ['ACT-RED-008', 'Switch', 'TP-Link TL-SG1024', 'TP-Link', 'TL-SG1024', 'TPL1024-008', 'Cuarto de redes'],
    ['ACT-SEC-009', 'Impresora', 'Brother DCP-L2550DW', 'Brother', 'DCP-L2550DW', 'BRL2550-009', 'Secretaría'],
    ['ACT-LAB04-010', 'Laptop', 'Acer Aspire 5', 'Acer', 'Aspire 5', 'ACASP5-010', 'Laboratorio 04'],
];

$assetDocuments = [];
foreach ($seedAssets as [$codigo, $tipo, $nombre, $marca, $modelo, $serie, $ubicacion]) {
    $asset = [
        'codigo' => $codigo,
        'tipo' => $tipo,
        'nombre' => $nombre,
        'marca' => $marca,
        'modelo' => $modelo,
        'serie' => $serie,
        'ubicacion' => $ubicacion,
        'estado' => 'operativo',
        'descripcion' => 'Activo de demostración para pruebas del sistema HelpDesk.',
        'semilla' => true,
        'creadoEn' => new UTCDateTime(),
        'actualizadoEn' => new UTCDateTime(),
    ];
    $asset['_id'] = $assets->insertOne($asset)->getInsertedId();
    $qrCodes->generate($codigo);
    $assetDocuments[] = $asset;
}

$subjects = [
    'No enciende al iniciar la clase', 'Pantalla azul al encender', 'No proyecta imagen',
    'Atasco de papel recurrente', 'Pérdida de conexión de red', 'Batería descargada rápidamente',
    'Imagen con parpadeos', 'Puertos sin conectividad', 'Impresión con líneas', 'Teclado no responde',
    'Sistema demasiado lento', 'No reconoce dispositivo USB', 'No imprime desde red', 'Ventilador con ruido',
    'Aplicación institucional no abre',
];
$priorities = ['critica', 'alta', 'media', 'baja'];
$states = ['abierto', 'en_proceso', 'resuelto', 'cerrado'];
$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

for ($index = 0; $index < 15; $index++) {
    $asset = $assetDocuments[$index % count($assetDocuments)];
    $priority = $priorities[$index % count($priorities)];
    $state = $states[$index % count($states)];
    $created = $now->sub(new DateInterval('PT' . (($index + 1) * 3) . 'H'));
    $createdAt = new UTCDateTime($created);
    $dueAt = $sla->dueAt($createdAt, $priority);
    $ticket = [
        'codigo' => sprintf('TCK-SEM-%03d', $index + 1),
        'activo' => ['codigo' => $asset['codigo'], 'nombre' => $asset['nombre'], 'tipo' => $asset['tipo'], 'ubicacion' => $asset['ubicacion']],
        'titulo' => $subjects[$index],
        'descripcion' => 'Incidencia de demostración creada para mostrar el flujo de atención, seguimiento y control de SLA.',
        'prioridad' => $priority,
        'estado' => $state,
        'reportero' => ['id' => (string) $usersByRole['usuario']['_id'], 'nombre' => $usersByRole['usuario']['nombre'], 'email' => $usersByRole['usuario']['email']],
        'tecnico' => $index % 3 === 0 ? null : ['id' => (string) $usersByRole['tecnico']['_id'], 'nombre' => $usersByRole['tecnico']['nombre'], 'email' => $usersByRole['tecnico']['email']],
        'comentarios' => [
            ['autor' => ['id' => (string) $usersByRole['usuario']['_id'], 'nombre' => $usersByRole['usuario']['nombre'], 'rol' => 'usuario'], 'mensaje' => 'Se solicita revisión del equipo.', 'creadoEn' => $createdAt],
            ['autor' => ['id' => (string) $usersByRole['tecnico']['_id'], 'nombre' => $usersByRole['tecnico']['nombre'], 'rol' => 'tecnico'], 'mensaje' => 'Se registró el diagnóstico inicial.', 'creadoEn' => new UTCDateTime($created->add(new DateInterval('PT30M')))],
        ],
        'creadoEn' => $createdAt,
        'actualizadoEn' => new UTCDateTime($created->add(new DateInterval('PT1H'))),
        'venceEn' => $dueAt,
        'semilla' => true,
    ];
    if ($state === 'resuelto' || $state === 'cerrado') {
        $ticket['resueltoEn'] = new UTCDateTime($created->add(new DateInterval('PT2H')));
    }
    if ($state === 'cerrado') {
        $ticket['cerradoEn'] = new UTCDateTime($created->add(new DateInterval('PT3H')));
    }
    $tickets->insertOne($ticket);
}

echo "Datos semilla creados: 3 usuarios, 10 activos y 15 tickets.\n";
echo "Acceso demo: admin.demo@espeu.local / Admin123!\n";
