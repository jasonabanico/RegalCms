<?php

namespace App\Search;

final class TypeSchemaBuilder
{
    /** @var SearchAttribute[] */
    private array $attributes = [];

    public function __construct(private readonly string $siteKey, private readonly string $contentType) {}

    public function term(int $slot, string $name, ?string $label = null): self
    {
        return $this->add(SlotKind::Term, $slot, $name, $label);
    }

    public function number(int $slot, string $name, ?string $label = null): self
    {
        return $this->add(SlotKind::Number, $slot, $name, $label);
    }

    public function date(int $slot, string $name, ?string $label = null): self
    {
        return $this->add(SlotKind::Date, $slot, $name, $label);
    }

    public function flag(int $slot, string $name, ?string $label = null): self
    {
        return $this->add(SlotKind::Flag, $slot, $name, $label);
    }

    public function add(SlotKind $kind, int $slot, string $name, ?string $label = null): self
    {
        $where = "{$this->siteKey}/{$this->contentType}";
        if (trim($name) === '') {
            throw new SearchSchemaException("An attribute on {$where} has no name.");
        }
        if ($slot < 1 || $slot > $kind->slots()) {
            throw new SearchSchemaException("{$kind->name} slot {$slot} on {$where} is outside 1 to {$kind->slots()}.");
        }
        foreach ($this->attributes as $a) {
            if ($a->name === $name) {
                throw new SearchSchemaException("Attribute '{$name}' is declared twice on {$where}.");
            }
            if ($a->kind === $kind && $a->slot === $slot) {
                throw new SearchSchemaException("{$kind->name} slot {$slot} on {$where} is used by '{$a->name}' and '{$name}'.");
            }
        }
        $this->attributes[] = new SearchAttribute($name, $kind, $slot, $label);

        return $this;
    }

    public function create(): SearchTypeSchema
    {
        return new SearchTypeSchema($this->siteKey, $this->contentType, $this->attributes);
    }
}
