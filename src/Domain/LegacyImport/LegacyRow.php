<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * A row of a legacy table with typed access to its columns (the old schema uses 0 and '' for "none").
 */
final readonly class LegacyRow
{
    /**
     * @param array<string, scalar|null> $values column => value
     */
    public function __construct(
        private array $values,
    ) {}

    /**
     * @param array<string, scalar|null> $values columns to replace
     */
    public function with(array $values): self
    {
        return new self([...$this->values, ...$values]);
    }

    public function int(string $column): int
    {
        $value = $this->values[$column] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    public function string(string $column): string
    {
        $value = $this->values[$column] ?? null;

        return null === $value ? '' : trim((string) $value);
    }

    public function nullableString(string $column): ?string
    {
        $value = $this->string($column);

        return '' === $value ? null : $value;
    }
}
