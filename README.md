# HelpDesk ESPEU

Sistema web de Mesa de Ayuda y gestión de tickets TI con MongoDB, SLA, QR y reportes PDF.

## Requisito de continuidad

Antes de realizar cambios, leer [AI_MEMORY_REQUIRED.md](AI_MEMORY_REQUIRED.md).

## Entorno local

- PHP 8.5 (XAMPP)
- MongoDB Community Server local
- URL MongoDB: `mongodb://127.0.0.1:27017`

## Instalación

```powershell
$env:Path = "C:\xampp\php;$env:Path"
composer install
Copy-Item .env.example .env
```

## Crear el primer administrador

```powershell
C:\xampp\php\php.exe scripts/create_admin.php "Tu nombre" correo@ejemplo.com "UnaClaveSegura123!"
```
