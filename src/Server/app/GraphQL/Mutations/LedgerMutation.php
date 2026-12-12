<?php

namespace App\GraphQL\Mutations;

use App\Exceptions\ValidationException;
use App\Ledger\Ledger;
use App\Ledger\LedgerDraft;
use App\Ledger\LedgerEntry;
use Illuminate\Support\Facades\Auth;

final class LedgerMutation
{
    public function __construct(private readonly Ledger $ledger) {}

    public function append(mixed $root, array $args): LedgerEntry
    {
        $in = $args['entry'];
        $data = null;
        if (isset($in['dataJson'])) {
            $data = json_decode($in['dataJson'], true);
            if (! is_array($data)) {
                throw ValidationException::forProperty('DataJson', 'Data must be a JSON object.');
            }
        }

        return $this->ledger->append(new LedgerDraft(
            kind: $in['kind'],
            subjectItemId: $in['subjectItemId'] ?? null,
            key: $in['key'] ?? null,
            occurredAt: $in['occurredAt'] ?? null,
            number: $in['number'] ?? null,
            text: $in['text'] ?? null,
            data: $data,
            actorId: (string) Auth::id(),
            expiresAt: $in['expiresAt'] ?? null,
        ));
    }
}
