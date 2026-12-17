<?php

// Lee solicitudes JSON y comprueba los tipos de texto antes de procesarlos.

declare(strict_types=1);

namespace HelpDesk\Http;

use InvalidArgumentException;
use JsonException;

final class Request
{
    /** @return array<string, mixed> */
    public static function json(): array
    {
        // Se limita el cuerpo antes de decodificarlo para no aceptar solicitudes JSON excesivamente grandes.
        $limit = 128 * 1024;
        $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
        if ($raw === false || strlen($raw) > $limit) {
            throw new JsonException('El cuerpo de la solicitud no se pudo leer o supera 128 KiB.');
        }
        if (!str_starts_with(ltrim($raw), '{')) {
            throw new JsonException('El cuerpo debe ser un objeto JSON.');
        }

        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $data */
    public static function text(array $data, string $field, string $default = ''): string
    {
        if (!array_key_exists($field, $data)) {
            return $default;
        }
        $value = $data[$field];
        if (!is_string($value) || str_contains($value, "\0")) {
            throw new InvalidArgumentException("El campo {$field} debe ser texto válido.");
        }
        return $value;
    }
}
