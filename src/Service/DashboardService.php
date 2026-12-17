<?php
// Agrupa datos de tickets en MongoDB para alimentar los gráficos del dashboard.
declare(strict_types=1);
namespace HelpDesk\Service;

use HelpDesk\Infrastructure\MongoConnection;

final class DashboardService
{
    public function __construct(private readonly MongoConnection $connection) {}

    public function metrics(): array
    {
        $tickets = $this->connection->database()->selectCollection('tickets');
        $states = $tickets->aggregate([
            ['$group' => ['_id' => '$estado', 'total' => ['$sum' => 1]]],
            ['$sort' => ['_id' => 1]],
        ])->toArray();
        $technicians = $tickets->aggregate([
            ['$match' => ['tecnico.id' => ['$exists' => true, '$ne' => null]]],
            ['$group' => ['_id' => ['id' => '$tecnico.id', 'nombre' => '$tecnico.nombre'], 'total' => ['$sum' => 1]]],
            ['$sort' => ['total' => -1, '_id.nombre' => 1]],
        ])->toArray();
        // Cuenta los estados de los tickets actualmente asignados a cada técnico.
        $technicianStates = $tickets->aggregate([
            ['$match' => ['tecnico.id' => ['$exists' => true, '$ne' => null]]],
            ['$group' => ['_id' => ['id' => '$tecnico.id', 'nombre' => '$tecnico.nombre', 'estado' => '$estado'], 'total' => ['$sum' => 1]]],
        ])->toArray();
        // Agrupa por mes de resolución: usa el resultado guardado o compara fechas en tickets antiguos.
        $sla = $tickets->aggregate([
            ['$match' => ['estado' => ['$in' => ['resuelto', 'cerrado']], 'resueltoEn' => ['$type' => 'date'], 'venceEn' => ['$type' => 'date']]],
            ['$group' => [
                '_id' => ['$dateToString' => ['format' => '%Y-%m', 'date' => '$resueltoEn', 'timezone' => 'America/Guayaquil']],
                'cumplidos' => ['$sum' => ['$cond' => [['$eq' => [['$ifNull' => ['$slaResolucion.resultado', ['$cond' => [['$lte' => ['$resueltoEn', '$venceEn']], 'cumplido', 'incumplido']]]], 'cumplido']], 1, 0]]],
                'incumplidos' => ['$sum' => ['$cond' => [['$eq' => [['$ifNull' => ['$slaResolucion.resultado', ['$cond' => [['$lte' => ['$resueltoEn', '$venceEn']], 'cumplido', 'incumplido']]]], 'incumplido']], 1, 0]]],
            ]],
            ['$sort' => ['_id' => 1]],
        ])->toArray();
        return [
            'estados' => array_map(static fn ($row) => ['estado' => $row->_id, 'total' => $row->total], $states),
            'tecnicos' => array_map(static fn ($row) => ['id' => $row->_id->id, 'nombre' => $row->_id->nombre, 'total' => $row->total], $technicians),
            'tecnicosDetalle' => array_map(static fn ($row) => ['id' => $row->_id->id, 'nombre' => $row->_id->nombre, 'estado' => $row->_id->estado, 'total' => $row->total], $technicianStates),
            'sla' => array_map(static function ($row) { $total = $row->cumplidos + $row->incumplidos; return ['periodo' => $row->_id, 'cumplidos' => $row->cumplidos, 'incumplidos' => $row->incumplidos, 'porcentajeCumplido' => $total ? round($row->cumplidos * 100 / $total, 1) : 0, 'porcentajeIncumplido' => $total ? round($row->incumplidos * 100 / $total, 1) : 0]; }, $sla),
        ];
    }
}
