<?php

// Exporta solo documentos de demostración a una carpeta nueva, en MongoDB Extended JSON.

declare(strict_types=1);

use MongoDB\BSON\Document;

if ($argc !== 2) {
    fwrite(STDERR, "Uso: php scripts/export_demo.php RUTA_DE_CARPETA_NUEVA\n");
    exit(1);
}

$destination = $argv[1];
if (file_exists($destination)) {
    fwrite(STDERR, "La carpeta de destino ya existe. Elige una carpeta nueva para evitar sobrescribir archivos.\n");
    exit(1);
}

$app = require dirname(__DIR__) . '/bootstrap.php';
$database = $app['database']->database();
$demoEmails = ['admin.demo@espeu.local', 'tecnico.demo@espeu.local', 'usuario.demo@espeu.local'];
$filters = [
    'usuarios' => ['semilla' => true, 'email' => ['$in' => $demoEmails]],
    'activos' => ['semilla' => true],
    'tickets' => ['semilla' => true],
];

// Estos datos pueden haber sido editados después de cargarlos. No publicar sin revisarlos.
$documents = [];
foreach ($filters as $name => $filter) {
    $documents[$name] = [];
    foreach ($database->selectCollection($name)->find($filter, ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]) as $document) {
        $documents[$name][] = Document::fromPHP($document)->toCanonicalExtendedJSON();
    }
}
if (count($documents['usuarios']) !== 3 || count($documents['activos']) < 10 || count($documents['tickets']) < 15) {
    throw new RuntimeException('Faltan datos semilla: se requieren 3 usuarios demo, 10 activos y 15 tickets. No se creó la exportación.');
}
if (!mkdir($destination, 0770, true)) {
    throw new RuntimeException('No se pudo crear la carpeta de destino.');
}
foreach ($documents as $name => $items) {
    $path = $destination . DIRECTORY_SEPARATOR . $name . '.json';
    if (file_put_contents($path, "[\n" . implode(",\n", $items) . "\n]\n", LOCK_EX) === false) {
        throw new RuntimeException("No se pudo escribir {$path}.");
    }
    echo $name . ': ' . count($items) . " documentos\n";
}
echo "Exportación creada. Revisa su contenido antes de compartirla.\n";
