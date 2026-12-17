<?php

// Construye el acta de cierre a partir de los datos del ticket y la convierte a PDF con dompdf.

declare(strict_types=1);

namespace HelpDesk\Service;

use Dompdf\Dompdf;

final class TicketActService
{
    public function render(array $ticket, ?string $qr): string
    {
        // Los datos del usuario se escapan antes de insertarlos en el HTML que dompdf renderiza.
        $escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $comments = '';
        foreach ($ticket['comentarios'] as $comment) {
            $comments .= '<li><strong>' . $escape($comment['autor']['nombre']) . '</strong> (' . $escape($comment['creadoEn']) . '): ' . $escape($comment['mensaje']) . '</li>';
        }
        $html = '<meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#222}h1{font-size:19px}h2{font-size:14px;margin-top:22px}.qr{width:110px}.firma{margin-top:55px;border-top:1px solid #333;width:240px;padding-top:7px}</style>'
            . '<h1>Acta de cierre de ticket</h1><p><strong>Código:</strong> ' . $escape($ticket['codigo']) . '<br><strong>Estado:</strong> Cerrado<br><strong>Prioridad:</strong> ' . $escape($ticket['prioridad']) . '</p>'
            . '<h2>Equipo e incidencia</h2><p><strong>Activo:</strong> ' . $escape($ticket['activo']['codigo']) . ' — ' . $escape($ticket['activo']['nombre']) . '<br><strong>Ubicación:</strong> ' . $escape($ticket['activo']['ubicacion']) . '<br><strong>Reportado por:</strong> ' . $escape($ticket['reportero']['nombre']) . '<br><strong>Técnico:</strong> ' . $escape($ticket['tecnico']['nombre'] ?? 'Sin asignar') . '</p>'
            . ($qr ? '<img class="qr" src="' . $escape($qr) . '" alt="Código QR del equipo">' : '<p>QR no disponible.</p>')
            . '<p><strong>Incidencia:</strong> ' . $escape($ticket['titulo']) . '<br>' . nl2br($escape($ticket['descripcion'])) . '</p><h2>Historial de seguimiento</h2>' . ($comments ? '<ul>' . $comments . '</ul>' : '<p>Sin comentarios.</p>')
            . '<p class="firma">Firma o espacio de conformidad</p>';
        // El HTML incluye incidencia, equipo, QR e historial; dompdf devuelve los bytes del PDF.
        $pdf = new Dompdf();
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        return $pdf->output();
    }
}
