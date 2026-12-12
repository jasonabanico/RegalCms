<?php

namespace App\Ledger;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * An append-only table of events and series. The current value of anything is the newest entry
 * for its Kind and Key: $ledger->latest('fx-rate', 'USD').
 */
class Ledger
{
    public function __construct(private readonly LedgerKindRegistry $kinds) {}

    public function kinds(): LedgerKindRegistry
    {
        return $this->kinds;
    }

    public function append(LedgerDraft $draft): LedgerEntry
    {
        $kind = $this->kinds->get($draft->kind);
        $problems = $kind->check($draft);
        if ($problems !== []) {
            throw new LedgerValidationException($draft->kind, $problems);
        }

        $now = Carbon::now('UTC');
        $occurredAt = $draft->occurredAt !== null ? Carbon::instance($draft->occurredAt)->utc() : $now->copy();
        $expiresAt = match (true) {
            $draft->expiresAt !== null => Carbon::instance($draft->expiresAt)->utc(),
            $kind->retentionDays !== null => $occurredAt->copy()->addDays($kind->retentionDays),
            default => null,
        };

        $entry = new LedgerEntry([
            'kind' => $draft->kind,
            'subject_item_id' => $draft->subjectItemId,
            'key' => $draft->key,
            'occurred_at' => $occurredAt,
            'recorded_at' => $now,
            'number' => $draft->number,
            'text' => $draft->text,
            'data' => $draft->data ?? [],
            'actor_id' => $draft->actorId,
            'expires_at' => $expiresAt,
        ]);
        $entry->save();

        return $entry;
    }

    public function latest(string $kind, string $key, ?string $subjectItemId = null): ?LedgerEntry
    {
        return LedgerEntry::query()
            ->where('kind', $kind)
            ->where('key', $key)
            ->when($subjectItemId !== null, fn ($q) => $q->where('subject_item_id', $subjectItemId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('recorded_at')
            ->first();
    }

    /** @return Collection<int, LedgerEntry> */
    public function history(LedgerQuery $query): Collection
    {
        $direction = $query->newestFirst ? 'desc' : 'asc';

        return LedgerEntry::query()
            ->where('kind', $query->kind)
            ->when($query->key !== null, fn ($q) => $q->where('key', $query->key))
            ->when($query->subjectItemId !== null, fn ($q) => $q->where('subject_item_id', $query->subjectItemId))
            ->when($query->from !== null, fn ($q) => $q->where('occurred_at', '>=', Carbon::instance($query->from)->utc()))
            ->when($query->to !== null, fn ($q) => $q->where('occurred_at', '<=', Carbon::instance($query->to)->utc()))
            ->orderBy('occurred_at', $direction)
            ->orderBy('recorded_at', $direction)
            ->skip(max(0, $query->skip))
            ->take(min(max($query->take, 1), 1000))
            ->get();
    }

    /** Deletes expired entries and returns how many went. */
    public function purgeExpired(): int
    {
        $deleted = 0;
        LedgerEntry::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', Carbon::now('UTC'))
            ->chunkById(500, function ($entries) use (&$deleted) {
                foreach ($entries as $entry) {
                    $entry->delete();
                    $deleted++;
                }
            });

        return $deleted;
    }
}
