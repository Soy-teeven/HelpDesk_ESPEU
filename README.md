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

## API disponible

- `GET /api/health`: comprueba la conexión con MongoDB.
- `POST /api/auth/register`, `POST /api/auth/login`, `GET /api/auth/me`, `POST /api/auth/logout`.
- `GET|POST /api/activos`, `PUT|PATCH|DELETE /api/activos/{id}`, `GET /api/activos?codigo=...`.
- `GET|POST /api/tickets`, `GET|PATCH /api/tickets/{id}`, `POST /api/tickets/{id}/comentarios`.

Los tickets calculan automáticamente el SLA: crítica 2 h, alta 4 h, media 12 h y baja 24 h. El indicador usa verde cuando queda más del 25% del tiempo, amarillo en el último 25% y rojo al vencer.
