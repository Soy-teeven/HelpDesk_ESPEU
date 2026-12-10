<?php

declare(strict_types=1);

namespace HelpDesk\Http;

use InvalidArgumentException;

final class Request
{
    /** @return array<string, mixed> */
    public static function json(): array
    {
        $raw = file_get_contents('php://input') ?: '';

        if ($raw === '') {
            return [];
        }

        $data = json_decode($raw, true);

        if (!is_array($data)) {
            throw new InvalidArgumentException('El cuerpo debe contener JSON válido.');
        }

        return $data;
    }
}
