# HelpDesk ESPEU

Sistema web de Mesa de Ayuda y gestión de tickets TI con MongoDB, SLA, QR y reportes PDF.

Para preparar la explicación del código, consulta la [guía del flujo para la defensa](docs/FLUJO_DEFENSA.md).

## Requisito de continuidad

Antes de realizar cambios, consulta la memoria local de Obsidian del proyecto si tu equipo te la ha compartido.

## Probar en local

Instala PHP 8.5 con las extensiones MongoDB 2.5 o posterior dentro de la serie 2.x, GD, DOM, iconv y mbstring. Ten Composer en el PATH e inicia MongoDB Community en `127.0.0.1:27017` o configura tu propia conexión en `.env`.

Desde PowerShell:

```powershell
git clone https://github.com/Soy-teeven/HelpDesk_ESPEU.git
cd HelpDesk_ESPEU
php -v
composer check-platform-reqs --lock
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php scripts/seed_demo.php
php -S 127.0.0.1:8000 -t public public/index.php
```

Comprueba que [el endpoint de salud](http://127.0.0.1:8000/api/health) devuelve `"database": true` y abre [Otter helpdesk](http://127.0.0.1:8000/). Ejecuta la semilla en una base de desarrollo vacía. Repetirla reemplaza los registros demo.

| Rol | Correo | Contraseña local |
| --- | --- | --- |
| Administrador | `admin.demo@espeu.local` | `Admin123!` |
| Técnico | `tecnico.demo@espeu.local` | `Tecnico123!` |
| Usuario final | `usuario.demo@espeu.local` | `Usuario123!` |

Bootstrap se sirve desde el proyecto. Chart.js y html5-qrcode requieren acceso a sus CDN. Para crear un administrador propio sin ejecutar la semilla, usa:

```powershell
php scripts/create_admin.php "Tu nombre" correo@ejemplo.com "UnaClaveSegura123!"
```

## Recuperar contraseña

Al registrarte, responde las dos preguntas de seguridad. Las cuentas existentes pueden añadirlas o cambiarlas desde el candado de la barra de cuenta, previa confirmación de la contraseña actual. Para restablecerla, usa **Olvidé mi contraseña** e introduce el correo de tu cuenta, las dos respuestas y la contraseña nueva. El correo identifica la cuenta. Las respuestas se guardan como hashes, se admiten hasta cinco intentos por cuenta en 15 minutos y el cambio invalida las sesiones anteriores.

## Pruebas con Bruno

Abre `docs/bruno/` como colección en Bruno o ejecuta `bru run` desde esa carpeta con Bruno CLI instalado. La colección apunta a `http://127.0.0.1:8000`, crea una cuenta temporal en la base de desarrollo e incluye pruebas de permisos y recuperación.

## API disponible

- `GET /api/health`: comprueba la conexión con MongoDB.
- `POST /api/auth/register`, `POST /api/auth/login`, `GET /api/auth/me`, `POST /api/auth/logout`.
- `POST /api/auth/configurar-recuperacion` con sesión y `POST /api/auth/recuperar` para restablecer la contraseña.
- `GET /api/usuarios`, `PATCH /api/usuarios/{id}` y `DELETE /api/usuarios/{id}`: gestión exclusiva de administradores. Para eliminar, envía `{"password":"contraseña del administrador"}`; la cuenta actual y las cuentas con tickets o comentarios asociados no se pueden eliminar. Se pueden desactivar para conservar el historial.
- `GET|POST /api/activos`, `PUT|PATCH|DELETE /api/activos/{id}`, `GET /api/activos?codigo=...`.
- `GET|POST /api/tickets`, `GET|PATCH /api/tickets/{id}`, `POST /api/tickets/{id}/comentarios`.

La colección [HelpDesk ESPEU para Postman](docs/HelpDesk_ESPEU.postman_collection.json) permite probar las consultas principales. Impórtala, define la variable `password`, ajusta `baseUrl` si usas otro servidor, inicia sesión y completa `ticketId` para consultar un ticket o descargar su acta. No guardes contraseñas reales en la colección compartida.

Los tickets calculan automáticamente el SLA: crítica 2 h, alta 4 h, media 12 h y baja 24 h. El indicador usa verde cuando queda más del 25% del tiempo, amarillo en el último 25% y rojo al vencer.

En el dashboard, «Detalle por técnico» permite elegir un integrante del personal y ver sus tickets actualmente asignados: atendidos (resueltos o cerrados), pendientes (abiertos o en proceso) y cancelados. Si un ticket cambia de técnico, se cuenta para su asignación actual; el sistema no reconstruye quién lo atendió antes de una reasignación.

Al seleccionar o escanear un activo en «Nuevo ticket» se muestra su historial: el personal ve todos los tickets del equipo y el usuario final solo los suyos. Desde «Activos» el personal puede crear, editar o eliminar equipos; para conservar la trazabilidad, un activo con tickets asociados no se puede eliminar ni cambiar de código.

El plazo se calcula desde la creación del ticket. Al resolverlo o cerrarlo directamente se guarda si cumplió el plazo y la prioridad vigente; cerrar un ticket ya resuelto conserva ese resultado. Al reabrirlo se mantiene el historial y el plazo vuelve a calcularse desde la creación original. Para cambiar la prioridad de un ticket finalizado es necesario reabrirlo primero. Los tickets antiguos sin fecha de resolución se muestran sin resultado histórico.

Los tickets creados por error pueden marcarse como cancelados por el personal. Conservan sus comentarios e historial, aparecen en el filtro de cancelados y no cuentan como resueltos para el SLA. Para resolver un ticket cancelado o cancelar uno resuelto, primero hay que reabrirlo.

## Uso del QR con celular

1. Configura un servidor HTTPS que sirva el directorio `public/`, sea accesible desde el teléfono en la misma Wi-Fi y use un certificado que el navegador móvil acepte. El comando de arranque local en `127.0.0.1` solo permite acceder desde la propia computadora.
2. En el teléfono, abre la dirección HTTPS, inicia sesión y ve a **Nuevo ticket → Escanear QR**. Escanea el QR de un equipo para preseleccionarlo y guarda la incidencia desde el teléfono.
3. Si prefieres recibir el código en el escritorio, abre la aplicación por HTTPS en la computadora y pulsa **Escanear con celular**. Escanea primero el QR temporal de conexión con el teléfono y, cuando se abra el lector, escanea el QR del equipo.

El QR contiene solamente el código único del activo; el sistema lo consulta y preselecciona antes de crear la incidencia.

La cámara en vivo requiere un contexto seguro. El QR de conexión adopta el protocolo con el que se abrió la aplicación en la computadora; para generar una dirección HTTPS directamente se debe acceder al sistema por HTTPS y configurar un certificado confiable en los dispositivos. El certificado predeterminado de XAMPP puede no ser confiable para otros teléfonos. HTTP sin cifrar solo es apropiado para pruebas en una red de confianza.

## Datos semilla para demostración

Ejecuta el siguiente comando para cargar datos de demostración. Al repetirlo borra y vuelve a crear los documentos marcados como semilla y sus QR: **se perderán los cambios o comentarios hechos en esos registros demo**. No lo ejecutes de nuevo si necesitas conservarlos; respáldalos antes.

```powershell
php scripts/seed_demo.php
```

Se crean 3 usuarios, 10 activos con QR y 15 tickets con comentarios y distintos estados/SLA. Cuenta de demostración administrativa: `admin.demo@espeu.local` / `Admin123!`.

> Estas credenciales son solo para desarrollo y sustentación local. No las uses en un despliegue real.

### Exportar colecciones de demostración

Para preparar los archivos JSON de MongoDB requeridos por la entrega, elige una carpeta que **todavía no exista** y ejecuta:

```powershell
php scripts/export_demo.php storage/exportaciones/entrega-demo
```

Se exportan únicamente documentos marcados como semilla a tres archivos en formato MongoDB Extended JSON, conservando identificadores y fechas. Los documentos semilla pueden haberse modificado durante las pruebas: **revisa su contenido antes de compartirlos**. Los archivos se ignoran en Git para evitar publicar datos por accidente. La exportación no modifica la base de datos.

Para importar los archivos en otra instalación con MongoDB Database Tools, crea primero una base de datos vacía y usa, por ejemplo:

```powershell
mongoimport --db helpdesk_espeu --collection usuarios --file storage/exportaciones/entrega-demo/usuarios.json --jsonArray
mongoimport --db helpdesk_espeu --collection activos --file storage/exportaciones/entrega-demo/activos.json --jsonArray
mongoimport --db helpdesk_espeu --collection tickets --file storage/exportaciones/entrega-demo/tickets.json --jsonArray
```

La importación añade documentos y puede fallar si sus identificadores ya existen. Instala MongoDB Database Tools por separado y no la ejecutes sobre datos que quieras conservar sin preparar un respaldo.
