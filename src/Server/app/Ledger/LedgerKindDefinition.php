<?php

namespace App\Ledger;

use Closure;
use InvalidArgumentException;

/** A registered category of ledger entry and what each entry of it must carry. */
final class LedgerKindDefinition
{
    /**
     * @param  string[]  $requiredData  Keys that must be present in Data.
     * @param  ?Closure(LedgerDraft): iterable<string>  $validate  Extra checks; returns problems.
     */
    public function __construct(
        public readonly string $kind,
        public readonly bool $requireSubject = false,
        public readonly bool $requireKey = false,
        public readonly bool $requireNumber = false,
        public readonly bool $requireText = false,
        public readonly array $requiredData = [],
        public readonly ?int $retentionDays = null,
        public readonly ?Closure $validate = null,
    ) {
        if (trim($kind) === '' || strlen($kind) > 64) {
            throw new InvalidArgumentException('Kind must be 1 to 64 characters.');
        }
    }

    /** Builds a definition from a config/ledger.php entry. */
    public static function fromConfig(string $kind, array $options): self
    {
        $validate = $options['validate'] ?? null;
        if (is_string($validate)) {
            $validator = app($validate);
            $validate = Closure::fromCallable($validator);
        }

        return new self(
            kind: $kind,
            requireSubject: (bool) ($options['require_subject'] ?? false),
            requireKey: (bool) ($options['require_key'] ?? false),
            requireNumber: (bool) ($options['require_number'] ?? false),
            requireText: (bool) ($options['require_text'] ?? false),
            requiredData: $options['required_data'] ?? [],
            retentionDays: $options['retention_days'] ?? null,
            validate: $validate,
        );
    }

    /** @return string[] */
    public function check(LedgerDraft $draft): array
    {
        $problems = [];
        if ($this->requireSubject && blank($draft->subjectItemId)) {
            $problems[] = 'SubjectItemId is required.';
        }
        if ($this->requireKey && blank($draft->key)) {
            $problems[] = 'Key is required.';
        }
        if ($this->requireNumber && $draft->number === null) {
            $problems[] = 'Number is required.';
        }
        if ($this->requireText && blank($draft->text)) {
            $problems[] = 'Text is required.';
        }
        foreach ($this->requiredData as $name) {
            if ($draft->data === null || ! array_key_exists($name, $draft->data)) {
                $problems[] = "Data.{$name} is required.";
            }
        }
        if ($this->validate !== null) {
            foreach (($this->validate)($draft) as $problem) {
                $problems[] = $problem;
            }
        }

        return $problems;
    }
}
