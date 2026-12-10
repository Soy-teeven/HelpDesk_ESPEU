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

La colección [HelpDesk ESPEU para Postman](docs/HelpDesk_ESPEU.postman_collection.json) permite probar las consultas principales. Impórtala, define la variable `password`, inicia sesión y completa `ticketId` para consultar un ticket o descargar su acta. No guardes contraseñas reales en la colección compartida.

Los tickets calculan automáticamente el SLA: crítica 2 h, alta 4 h, media 12 h y baja 24 h. El indicador usa verde cuando queda más del 25% del tiempo, amarillo en el último 25% y rojo al vencer.

Al seleccionar o escanear un activo en «Nuevo ticket» se muestra su historial: el personal ve todos los tickets del equipo y el usuario final solo los suyos. Desde «Activos» el personal puede crear, editar o eliminar equipos; para conservar la trazabilidad, un activo con tickets asociados no se puede eliminar ni cambiar de código.

El plazo se calcula desde la creación del ticket. Al resolverlo o cerrarlo directamente se guarda si cumplió el plazo y la prioridad vigente; cerrar un ticket ya resuelto conserva ese resultado. Al reabrirlo se mantiene el historial y el plazo vuelve a calcularse desde la creación original. Para cambiar la prioridad de un ticket finalizado es necesario reabrirlo primero. Los tickets antiguos sin fecha de resolución se muestran sin resultado histórico.

## Uso del QR con celular

1. Inicia Apache desde XAMPP y asegúrate de que MongoDB esté en ejecución.
2. En la computadora, abre `http://localhost/ESPE/HelpDesk_ESPEU/public/`.
3. En el celular conectado a la misma Wi-Fi, abre la misma dirección sustituyendo `localhost` por la IP local de la computadora, por ejemplo `http://192.168.1.50/ESPE/HelpDesk_ESPEU/public/`.
4. Inicia sesión, abre **Nuevo ticket**, pulsa **Escanear QR** y autoriza la cámara.

El QR contiene solamente el código único del activo; el sistema lo consulta y preselecciona antes de crear la incidencia.

## Datos semilla para demostración

Ejecuta el siguiente comando para cargar datos de demostración. Es idempotente: borra y vuelve a crear solamente los documentos marcados como semilla.

```powershell
C:\xampp\php\php.exe scripts/seed_demo.php
```

Se crean 3 usuarios, 10 activos con QR y 15 tickets con comentarios y distintos estados/SLA. Cuenta de demostración administrativa: `admin.demo@espeu.local` / `Admin123!`.

> Estas credenciales son solo para desarrollo y sustentación local. No las uses en un despliegue real.
