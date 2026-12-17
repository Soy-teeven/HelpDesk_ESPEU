# Flujo del proyecto para la defensa

## Cómo viaja una solicitud

1. `public/app.html` presenta los formularios y `public/assets/app.css` define el diseño.
2. `public/assets/app.js` recibe las acciones del usuario y envía solicitudes HTTP con `fetch`.
3. `public/index.php` identifica la ruta, revisa la sesión y el rol cuando corresponde, y llama al controlador.
4. Los controladores validan las reglas de la operación y coordinan repositorios y servicios.
5. Los repositorios utilizan `MongoConnection` para consultar o actualizar las colecciones de MongoDB.
6. `JsonResponse` devuelve JSON y la interfaz muestra el resultado. El acta es una excepción: se devuelve como PDF.

Ejemplo: crear un ticket sigue `app.js` → `POST /api/tickets` en `index.php` → `TicketController` → `TicketRepository` → colección `tickets`. `SlaService` calcula el vencimiento según la prioridad.

## Carpetas principales

- `public/`: interfaz y punto de entrada de la API.
- `src/Controller/`: coordina autenticación, activos y tickets.
- `src/Repository/`: concentra operaciones de MongoDB para cada colección.
- `src/Service/`: lógica reutilizable de SLA, dashboard, QR y acta PDF.
- `src/Http/`: lectura de solicitudes y respuestas JSON.
- `src/Security/`: sesión y cookie de autenticación.
- `src/Infrastructure/`: conexión MongoDB.
- `scripts/`: utilidades de terminal para administración, demostración y exportación.
- `tests/`: pruebas automatizadas de reglas de activos y SLA.
- `docs/`: documentación y colección de Postman.

## Composer y archivos generados

`composer.json` es la configuración del proyecto: declara las dependencias y el autocargado de clases. `composer.lock` es generado y actualizado por Composer para fijar las versiones instaladas; se conserva en Git para reproducir la instalación. `composer install` usa ambos archivos para instalar las bibliotecas en `vendor/` y generar `vendor/autoload.php`. La carpeta `vendor/` contiene código de terceros y no se edita manualmente ni se versiona.

Composer instala bibliotecas, pero no es la base de datos ni sustituye la extensión PHP de MongoDB. El flujo es: Composer carga la biblioteca → PHP usa la extensión MongoDB → la conexión accede al servidor MongoDB configurado.

## Bloques que conviene explicar

- QR móvil: `index.php` genera un enlace temporal; el celular envía el código y la computadora consulta el resultado asociado a su sesión. El token se guarda como hash y el enlace caduca.
- PDF: `TicketActService` escapa los datos, construye HTML con incidencia, QR e historial y dompdf lo convierte a PDF.
- SLA: `SlaService` define plazos; `TicketController` conserva el resultado al finalizar y registra la reapertura.
- Dashboard: `DashboardService` utiliza agregaciones MongoDB para estados, asignaciones y cumplimiento mensual.

Los comentarios explican la implementación actual y deben revisarse cuando cambie el código. No sustituyen la comprobación funcional ni una auditoría de seguridad.
