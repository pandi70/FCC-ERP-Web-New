<?php

namespace App\Support;

/**
 * The plant unit the user is working in, chosen at login and kept in the
 * session. Replaces the desktop unitlocno passed on the command line.
 */
class UnitContext
{
    private const SESSION_KEY = 'fcc.unit';

    /** @return array<int, string> */
    public function all(): array
    {
        return config('fcc.units', []);
    }

    public function isValid(?int $unit): bool
    {
        return $unit !== null && array_key_exists($unit, $this->all());
    }

    public function set(int $unit): void
    {
        session()->put(self::SESSION_KEY, $unit);
    }

    public function id(): ?int
    {
        $unit = session(self::SESSION_KEY);

        return $this->isValid($unit) ? (int) $unit : null;
    }

    public function name(): ?string
    {
        $id = $this->id();

        return $id === null ? null : $this->all()[$id];
    }
}
