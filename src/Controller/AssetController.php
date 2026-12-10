<?php

declare(strict_types=1);

namespace HelpDesk\Controller;

use HelpDesk\Repository\AssetRepository;
use HelpDesk\Service\QrCodeService;
use InvalidArgumentException;

final class AssetController
{
    public function __construct(
        private readonly AssetRepository $assets,
        private readonly QrCodeService $qrCodes,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return array_map(fn (object $asset): array => $this->serialize($asset), $this->assets->all());
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): array
    {
        $asset = $this->validate($data);
        if ($this->assets->findByCode($asset['codigo']) !== null) {
            throw new InvalidArgumentException('El código del activo ya existe.');
        }

        $asset['creadoEn'] = new \MongoDB\BSON\UTCDateTime();
        $asset['actualizadoEn'] = new \MongoDB\BSON\UTCDateTime();
        $id = $this->assets->create($asset);
        $asset['_id'] = new \MongoDB\BSON\ObjectId($id);
        $asset['qr'] = $this->qrCodes->generate($asset['codigo']);

        return $this->serialize((object) $asset);
    }

    /** @param array<string, mixed> $data */
    public function update(string $id, array $data): array
    {
        $previous = $this->assets->findById($id);
        if ($previous === null) {
            throw new InvalidArgumentException('Activo no encontrado.');
        }
        $asset = $this->validate($data);
        $existing = $this->assets->findByCode($asset['codigo']);
        if ($existing !== null && (string) $existing->_id !== $id) {
            throw new InvalidArgumentException('El código del activo ya existe.');
        }
        $asset['actualizadoEn'] = new \MongoDB\BSON\UTCDateTime();
        $this->assets->update($id, $asset);

        $asset['_id'] = new \MongoDB\BSON\ObjectId($id);
        if ($previous->codigo !== $asset['codigo']) {
            $this->qrCodes->remove($previous->codigo);
        }
        $asset['qr'] = $this->qrCodes->generate($asset['codigo']);
        return $this->serialize((object) $asset);
    }

    public function delete(string $id): void
    {
        $asset = $this->assets->findById($id);
        if ($asset === null) {
            throw new InvalidArgumentException('Activo no encontrado.');
        }
        if (!$this->assets->delete($id)) {
            throw new InvalidArgumentException('Activo no encontrado.');
        }
        $this->qrCodes->remove($asset->codigo);
    }

    public function byCode(string $code): ?array
    {
        $asset = $this->assets->findByCode($code);
        return $asset === null ? null : $this->serialize($asset);
    }

    public function qr(string $code): ?string
    {
        return $this->qrCodes->dataUri($code);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function validate(array $data): array
    {
        $codigo = strtoupper(trim((string) ($data['codigo'] ?? '')));
        $tipo = trim((string) ($data['tipo'] ?? ''));
        $nombre = trim((string) ($data['nombre'] ?? ''));

        if (!preg_match('/^[A-Z0-9-]{5,60}$/', $codigo)) {
            throw new InvalidArgumentException('El código debe tener 5 a 60 caracteres: mayúsculas, números o guiones.');
        }
        if ($tipo === '' || $nombre === '') {
            throw new InvalidArgumentException('Tipo y nombre del activo son obligatorios.');
        }

        return [
            'codigo' => $codigo,
            'tipo' => $tipo,
            'nombre' => $nombre,
            'marca' => trim((string) ($data['marca'] ?? '')),
            'modelo' => trim((string) ($data['modelo'] ?? '')),
            'serie' => trim((string) ($data['serie'] ?? '')),
            'ubicacion' => trim((string) ($data['ubicacion'] ?? '')),
            'estado' => (string) ($data['estado'] ?? 'operativo'),
            'descripcion' => trim((string) ($data['descripcion'] ?? '')),
        ];
    }

    /** @return array<string, mixed> */
    private function serialize(object $asset): array
    {
        return [
            'id' => (string) $asset->_id,
            'codigo' => $asset->codigo,
            'tipo' => $asset->tipo,
            'nombre' => $asset->nombre,
            'marca' => $asset->marca,
            'modelo' => $asset->modelo,
            'serie' => $asset->serie,
            'ubicacion' => $asset->ubicacion,
            'estado' => $asset->estado,
            'descripcion' => $asset->descripcion,
            'qr' => $this->qrCodes->dataUri($asset->codigo),
        ];
    }
}
