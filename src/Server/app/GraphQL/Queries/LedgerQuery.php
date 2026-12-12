<?php

namespace App\GraphQL\Queries;

use App\Ledger\Ledger;
use App\Ledger\LedgerEntry;
use App\Ledger\LedgerKindDefinition;
use App\Ledger\LedgerQuery as HistoryQuery;
use Illuminate\Support\Collection;

final class LedgerQuery
{
    public function __construct(private readonly Ledger $ledger) {}

    public function latest(mixed $root, array $args): ?LedgerEntry
    {
        return $this->ledger->latest($args['kind'], $args['key'], $args['subjectItemId'] ?? null);
    }

    public function history(mixed $root, array $args): Collection
    {
        return $this->ledger->history(new HistoryQuery(
            kind: $args['kind'],
            key: $args['key'] ?? null,
            subjectItemId: $args['subjectItemId'] ?? null,
            from: $args['from'] ?? null,
            to: $args['to'] ?? null,
            skip: $args['skip'] ?? 0,
            take: $args['take'] ?? 100,
            newestFirst: $args['newestFirst'] ?? true,
        ));
    }

    public function kinds(): array
    {
        return array_map(fn (LedgerKindDefinition $k) => [
            'kind' => $k->kind,
            'requireSubject' => $k->requireSubject,
            'requireKey' => $k->requireKey,
            'requireNumber' => $k->requireNumber,
            'requireText' => $k->requireText,
            'requiredData' => $k->requiredData,
            'retentionDays' => $k->retentionDays,
        ], $this->ledger->kinds()->all());
    }
}
