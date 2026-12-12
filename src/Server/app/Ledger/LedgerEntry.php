<?php

namespace App\Ledger;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One row of the append-only ledger: one thing that happened.
 * Rows cannot be edited, and can be deleted only after they expire.
 *
 * @property string $id
 * @property string $kind
 * @property ?string $subject_item_id
 * @property ?string $key
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property \Illuminate\Support\Carbon $recorded_at
 * @property ?string $number
 * @property ?string $text
 * @property array $data
 * @property ?string $actor_id
 * @property ?\Illuminate\Support\Carbon $expires_at
 */
class LedgerEntry extends Model
{
    use HasUuids;

    protected $table = 'ledger_entries';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'recorded_at' => 'datetime',
            'expires_at' => 'datetime',
            'number' => 'decimal:4',
            'data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // The Eloquent counterpart of LedgerAppendOnlyInterceptor.
        static::updating(function () {
            throw new LogicException('Ledger entries cannot be changed. Append a new entry instead.');
        });

        static::deleting(function (LedgerEntry $entry) {
            if ($entry->expires_at === null || $entry->expires_at->isAfter(now())) {
                throw new LogicException('Ledger entries can be deleted only after they expire.');
            }
        });
    }
}
