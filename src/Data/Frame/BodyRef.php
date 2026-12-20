<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

use DivineaLabs\Swisseph\Enums\BodyKind;
use DivineaLabs\Swisseph\Enums\PlanetBody;

final readonly class BodyRef
{
    public function __construct(
        public BodyKind $kind,
        public int|string $id,
        public string $name,
    ) {}

    public static function planet(PlanetBody $body): self
    {
        return new self(BodyKind::PLANET, $body->value, $body->name);
    }

    public static function star(string $name): self
    {
        return new self(BodyKind::FIXED_STAR, $name, $name);
    }

    public static function asteroid(int $mpcNumber): self
    {
        return new self(BodyKind::ASTEROID, $mpcNumber, (string) $mpcNumber);
    }

    public static function planetaryMoon(int $number): self
    {
        return new self(BodyKind::MOON, $number, (string) $number);
    }

    public function key(): string
    {
        return match ($this->kind) {
            BodyKind::PLANET, BodyKind::FICTITIOUS => strtolower($this->name),
            BodyKind::FIXED_STAR => 'star:'.$this->id,
            BodyKind::ASTEROID => 'asteroid:'.$this->id,
            BodyKind::MOON => 'moon:'.$this->id,
        };
    }

    /** @return array{kind: string, id: int|string, name: string, key: string} */
    public function toArray(): array
    {
        return ['kind' => $this->kind->value, 'id' => $this->id, 'name' => $this->name, 'key' => $this->key()];
    }
}
