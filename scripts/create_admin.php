<?php

declare(strict_types=1);

if ($argc !== 4) {
    fwrite(STDERR, "Uso: php scripts/create_admin.php \"Nombre\" correo@espeu.edu.ec \"ContraseñaSegura\"\n");
    exit(1);
}

$app = require dirname(__DIR__) . '/bootstrap.php';
$name = $argv[1];
$email = $argv[2];
$password = $argv[3];

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen(trim($name)) < 3 || strlen($password) < 8) {
    fwrite(STDERR, "Nombre, correo válido y contraseña de mínimo 8 caracteres son obligatorios.\n");
    exit(1);
}

if ($app['users']->findByEmail($email) !== null) {
    fwrite(STDERR, "El correo ya está registrado.\n");
    exit(1);
}

$id = $app['users']->create($name, $email, $password, 'administrador');
echo "Administrador creado: {$id}\n";
