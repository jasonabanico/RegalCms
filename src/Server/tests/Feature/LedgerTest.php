<?php

namespace Tests\Feature;

use App\Ledger\Ledger;
use App\Ledger\LedgerDraft;
use App\Ledger\LedgerEntry;
use App\Ledger\LedgerKindDefinition;
use App\Ledger\LedgerKindRegistry;
use App\Ledger\LedgerQuery;
use App\Ledger\LedgerValidationException;
use App\Ledger\UnknownLedgerKindException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;

class LedgerTest extends GraphQLTestCase
{
    use RefreshDatabase;

    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $kinds = (new LedgerKindRegistry)
            ->register(new LedgerKindDefinition('fx-rate', requireKey: true, requireNumber: true))
            ->register(new LedgerKindDefinition('enquiry', requireKey: true, requiredData: ['email'], retentionDays: 730))
            ->register(new LedgerKindDefinition('note', validate: fn (LedgerDraft $d) => str_contains((string) $d->text, 'bad') ? ['Text is bad.'] : []));
        $this->ledger = new Ledger($kinds);
    }

    public function test_append_records_the_entry(): void
    {
        $entry = $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: '56.1234', actorId: 'tool'));

        $this->assertDatabaseHas('ledger_entries', ['id' => $entry->id, 'kind' => 'fx-rate', 'key' => 'USD', 'number' => '56.1234', 'actor_id' => 'tool']);
        $this->assertNull($entry->expires_at);
    }

    public function test_an_unregistered_kind_is_refused(): void
    {
        $this->expectException(UnknownLedgerKindException::class);
        $this->ledger->append(new LedgerDraft('unknown'));
    }

    public function test_a_kind_checks_what_it_requires(): void
    {
        try {
            $this->ledger->append(new LedgerDraft('enquiry'));
            $this->fail('Expected a validation failure.');
        } catch (LedgerValidationException $e) {
            $this->assertSame(['Key is required.', 'Data.email is required.'], $e->problems);
        }

        $this->expectException(LedgerValidationException::class);
        $this->ledger->append(new LedgerDraft('note', text: 'a bad note'));
    }

    public function test_retention_sets_the_expiry_from_when_it_occurred(): void
    {
        $occurred = Carbon::parse('2026-01-01T00:00:00Z');
        $entry = $this->ledger->append(new LedgerDraft('enquiry', key: 'E1', occurredAt: $occurred, data: ['email' => 'a@b.co']));

        $this->assertTrue($entry->expires_at->equalTo($occurred->copy()->addDays(730)));
    }

    public function test_latest_is_the_newest_entry_for_kind_and_key(): void
    {
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', occurredAt: Carbon::parse('2026-01-01'), number: 55));
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', occurredAt: Carbon::parse('2026-03-01'), number: 57));
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', occurredAt: Carbon::parse('2026-02-01'), number: 56));
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'EUR', occurredAt: Carbon::parse('2026-04-01'), number: 60));

        $this->assertSame('57.0000', $this->ledger->latest('fx-rate', 'USD')->number);
        $this->assertNull($this->ledger->latest('fx-rate', 'JPY'));
    }

    public function test_history_filters_orders_and_pages(): void
    {
        foreach (['2026-01-01', '2026-02-01', '2026-03-01', '2026-04-01'] as $i => $date) {
            $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', occurredAt: Carbon::parse($date), number: $i));
        }

        $newest = $this->ledger->history(new LedgerQuery('fx-rate', key: 'USD', from: Carbon::parse('2026-02-01'), to: Carbon::parse('2026-03-31')));
        $this->assertSame(['2.0000', '1.0000'], $newest->pluck('number')->all());

        $oldest = $this->ledger->history(new LedgerQuery('fx-rate', skip: 1, take: 2, newestFirst: false));
        $this->assertSame(['1.0000', '2.0000'], $oldest->pluck('number')->all());
    }

    public function test_entries_cannot_be_changed(): void
    {
        $entry = $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: 1));

        $this->expectException(LogicException::class);
        $entry->update(['number' => 2]);
    }

    public function test_entries_can_be_deleted_only_after_they_expire(): void
    {
        $live = $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: 1));
        $this->expectException(LogicException::class);
        $live->delete();
    }

    public function test_purge_deletes_expired_entries_only(): void
    {
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: 1, expiresAt: Carbon::now()->subDay()));
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: 2, expiresAt: Carbon::now()->addDay()));
        $this->ledger->append(new LedgerDraft('fx-rate', key: 'USD', number: 3));

        $this->assertSame(1, $this->ledger->purgeExpired());
        $this->assertSame(2, LedgerEntry::query()->count());

        $this->artisan('ledger:purge')->assertSuccessful();
    }

    public function test_graphql_append_and_read(): void
    {
        $user = $this->signIn();

        $this->gql('mutation { AppendLedgerEntry(entry: { kind: "audit", key: "title", text: "Renamed", dataJson: "{\"from\":\"A\"}" }) { kind key text data actorId occurredAt } }')
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.AppendLedgerEntry.actorId', (string) $user->id)
            ->assertJsonPath('data.AppendLedgerEntry.data.from', 'A');

        $this->gql('{ LedgerLatest(kind: "audit", key: "title") { text } LedgerHistory(kind: "audit") { key } LedgerKinds { kind requireKey } }')
            ->assertJsonPath('data.LedgerLatest.text', 'Renamed')
            ->assertJsonPath('data.LedgerHistory.0.key', 'title')
            ->assertJsonPath('data.LedgerKinds', [['kind' => 'audit', 'requireKey' => true]]);
    }

    public function test_graphql_reports_ledger_errors(): void
    {
        $this->signIn();

        $this->gql('mutation { AppendLedgerEntry(entry: { kind: "nope" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');
        $this->gql('mutation { AppendLedgerEntry(entry: { kind: "audit" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.0.extensions.problems', ['Key is required.']);
    }

    public function test_graphql_ledger_needs_a_signed_in_user(): void
    {
        $this->gql('{ LedgerKinds { kind } }')->assertJsonPath('errors.0.extensions.code', 'AUTH_NOT_AUTHENTICATED');
    }
}
