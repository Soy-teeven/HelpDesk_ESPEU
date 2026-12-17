<?php

// Herramienta de terminal para crear una cuenta administradora en el entorno configurado.

declare(strict_types=1);

if ($argc !== 4) {
    fwrite(STDERR, "Uso: php scripts/create_admin.php \"Nombre\" correo@espeu.edu.ec \"ContraseñaSegura\"\n");
    exit(1);
}

$app = require dirname(__DIR__) . '/bootstrap.php';
$name = $argv[1];
$email = $argv[2];
$password = $argv[3];

try {
    $id = $app['users']->create($name, $email, $password, 'administrador');
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
echo "Administrador creado: {$id}\n";
