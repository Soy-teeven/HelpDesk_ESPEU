# HelpDesk ESPEU

Sistema web de Mesa de Ayuda y gestión de tickets TI con MongoDB, SLA, QR y reportes PDF.

## Requisito de continuidad

Antes de realizar cambios, consulta la memoria local de Obsidian del proyecto si tu equipo te la ha compartido.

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
2. En la computadora, abre `http://localhost/ESPE/HelpDesk_ESPEU/public/`, inicia sesión y entra en **Nuevo ticket**.
3. Pulsa **Escanear con celular** y escanea con el teléfono el QR de conexión mostrado; el enlace es temporal y de un solo uso.
4. En el celular abre el enlace mediante HTTPS confiable, autoriza la cámara y escanea el QR del equipo. El código se envía al formulario de la computadora.

El QR contiene solamente el código único del activo; el sistema lo consulta y preselecciona antes de crear la incidencia.

La cámara en vivo requiere un contexto seguro. El QR de conexión adopta el protocolo con el que se abrió la aplicación en la computadora; para generar una dirección HTTPS directamente se debe acceder al sistema por HTTPS y configurar un certificado confiable en los dispositivos. El certificado predeterminado de XAMPP puede no ser confiable para otros teléfonos. HTTP sin cifrar solo es apropiado para pruebas en una red de confianza.

## Datos semilla para demostración

Ejecuta el siguiente comando para cargar datos de demostración. Al repetirlo borra y vuelve a crear los documentos marcados como semilla y sus QR: **se perderán los cambios o comentarios hechos en esos registros demo**. No lo ejecutes de nuevo si necesitas conservarlos; respáldalos antes.

```powershell
C:\xampp\php\php.exe scripts/seed_demo.php
```

Se crean 3 usuarios, 10 activos con QR y 15 tickets con comentarios y distintos estados/SLA. Cuenta de demostración administrativa: `admin.demo@espeu.local` / `Admin123!`.

> Estas credenciales son solo para desarrollo y sustentación local. No las uses en un despliegue real.

### Exportar colecciones de demostración

Para preparar los archivos JSON de MongoDB requeridos por la entrega, elige una carpeta que **todavía no exista** y ejecuta:

```powershell
C:\xampp\php\php.exe scripts/export_demo.php storage/exportaciones/entrega-demo
```

Se exportan únicamente documentos marcados como semilla a tres archivos en formato MongoDB Extended JSON, conservando identificadores y fechas. Los documentos semilla pueden haberse modificado durante las pruebas: **revisa su contenido antes de compartirlos**. Los archivos se ignoran en Git para evitar publicar datos por accidente. La exportación no modifica la base de datos.

Para importar los archivos en otra instalación con MongoDB Database Tools, crea primero una base de datos vacía y usa, por ejemplo:

```powershell
mongoimport --db helpdesk_espeu --collection usuarios --file storage/exportaciones/entrega-demo/usuarios.json --jsonArray
mongoimport --db helpdesk_espeu --collection activos --file storage/exportaciones/entrega-demo/activos.json --jsonArray
mongoimport --db helpdesk_espeu --collection tickets --file storage/exportaciones/entrega-demo/tickets.json --jsonArray
```

La importación añade documentos y puede fallar si sus identificadores ya existen. Instala MongoDB Database Tools por separado y no la ejecutes sobre datos que quieras conservar sin preparar un respaldo.
