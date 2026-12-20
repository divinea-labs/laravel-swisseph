<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use ArrayIterator;
use Carbon\CarbonInterface;
use Countable;
use IteratorAggregate;
use Traversable;

/** @implements IteratorAggregate<int, AstroTimeFrame> */
final readonly class AstroTimeSeries implements Countable, IteratorAggregate
{
    /** @var list<AstroTimeFrame> */
    public array $frames;

    /** @param array<int, AstroTimeFrame> $frames time-ordered */
    public function __construct(array $frames)
    {
        $this->frames = array_values($frames);
    }

    public function count(): int
    {
        return count($this->frames);
    }

    /** @return Traversable<int, AstroTimeFrame> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->frames);
    }

    public function at(CarbonInterface $instant): ?AstroTimeFrame
    {
        foreach ($this->frames as $frame) {
            if ($frame->at->equalTo($instant)) {
                return $frame;
            }
        }

        return null;
    }

    public function first(): ?AstroTimeFrame
    {
        return $this->frames[0] ?? null;
    }

    public function last(): ?AstroTimeFrame
    {
        return $this->frames[count($this->frames) - 1] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function toArray(): array
    {
        return array_map(static fn (AstroTimeFrame $f): array => $f->toArray(), $this->frames);
    }
}
