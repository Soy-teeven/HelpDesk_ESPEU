# Guía para completar el informe en Overleaf

1. Crea un proyecto vacío en Overleaf y sube `informe_helpdesk.tex`.
2. En Overleaf, selecciona ese archivo como documento principal y el compilador **pdfLaTeX**.
3. Crea una carpeta llamada `capturas` y sube las imágenes PNG usando exactamente los nombres de la tabla.
4. Comprueba los datos de `\docente` y `\fechaentrega` al inicio del archivo. Revisa la redacción y sustituye todos los marcadores pendientes.
5. Compila dos veces para actualizar los índices y comprueba que no haya figuras cortadas, páginas vacías accidentales ni textos pendientes.

El índice de contenido, tablas y figuras se incluye por la consigna de la asignatura. Las figuras sin imagen muestran un recuadro de aviso para que el documento pueda compilarse mientras se prepara el informe.

| Archivo en `capturas/` | Qué capturar |
| --- | --- |
| `01_acceso.png` | Pantalla de inicio de sesión, sin contraseñas visibles. |
| `02_activos_qr.png` | Panel de activos como administrador, mostrando un equipo y su QR. |
| `03_lectura_movil.png` | Teléfono leyendo el QR de un equipo y, si es posible, el equipo/QR en la computadora. No mostrar el enlace temporal. |
| `04_tickets_sla.png` | Lista de tickets con filtros, prioridades y estados SLA. |
| `05_detalle_ticket.png` | Detalle de un ticket con técnico y comentarios de demostración. |
| `06_dashboard.png` | Dashboard con los tres gráficos y sus títulos visibles. |
| `07_acta_pdf.png` | Acta de cierre abierta, mostrando datos y QR de un ticket de demostración. |
| `08_postman.png` | Postman con una petición y respuesta correctas, sin contraseña, cookie ni token. |

Usa únicamente datos que quieras mostrar en la entrega. La pantalla del teléfono puede fotografiarse con otro dispositivo si no permite capturas mientras la cámara está activa. Revisa el resultado final antes de entregar; los textos de prueba no deben presentarse como resultados reales si aún no se han ejecutado.
