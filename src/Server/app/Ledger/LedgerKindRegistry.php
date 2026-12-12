<?php

namespace App\Ledger;

use LogicException;

final class LedgerKindRegistry
{
    /** @var array<string, LedgerKindDefinition> */
    private array $kinds = [];

    public function register(LedgerKindDefinition $definition): self
    {
        if (isset($this->kinds[$definition->kind])) {
            throw new LogicException("Ledger kind '{$definition->kind}' is already registered.");
        }
        $this->kinds[$definition->kind] = $definition;

        return $this;
    }

    public function has(string $kind): bool
    {
        return isset($this->kinds[$kind]);
    }

    public function get(string $kind): LedgerKindDefinition
    {
        return $this->kinds[$kind] ?? throw new UnknownLedgerKindException($kind);
    }

    /** @return LedgerKindDefinition[] */
    public function all(): array
    {
        return array_values($this->kinds);
    }
}
