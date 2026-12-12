<?php

namespace Tests\Feature;

use App\Search\MySqlSearchIndex;
use App\Search\SearchDocument;
use App\Search\SearchDocumentBuilder;
use App\Search\SearchRequest;
use App\Search\SearchSchemaRegistry;
use App\Search\SearchSlotIndexes;
use App\Search\SearchSort;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\Unit\SearchSchemaTest;

/**
 * Runs against MySQL. InnoDB full-text indexes only see committed rows, so these tests truncate
 * tables instead of wrapping each test in a transaction.
 */
class SearchIndexTest extends TestCase
{
    use DatabaseTruncation;

    protected $tablesToTruncate = ['search_documents'];

    private SearchSchemaRegistry $schemas;

    private MySqlSearchIndex $index;

    protected function setUp(): void
    {
        parent::setUp();
        $this->schemas = SearchSchemaTest::registry();
        $this->index = new MySqlSearchIndex($this->schemas);
        SearchSlotIndexes::apply($this->schemas);
    }

    private function project(string $id, string $title, array $developers, ?float $price, string $published, array $extra = []): SearchDocument
    {
        $b = (new SearchDocumentBuilder($this->schemas, 'pp', 'project', $id))
            ->display($id, "/project/{$id}", $title, 'Summary of '.$title)
            ->text($extra['text'] ?? 'condominium tower')
            ->dates(Carbon::parse($published), Carbon::parse($published))
            ->term('developer', ...$developers)
            ->number('priceMin', $price)
            ->flag('rfo', $extra['rfo'] ?? false);
        if (isset($extra['place'])) {
            $b->place(...$extra['place']);
        }
        if (isset($extra['boost'])) {
            $b->boost($extra['boost']);
        }
        if (isset($extra['restrict'])) {
            $b->restrict($extra['restrict']);
        }

        return $b->build();
    }

    private function seedProjects(): void
    {
        $this->index->upsert($this->project('p1', 'Makati Heights', ['Ayala'], 9000000, '2026-01-01', ['text' => 'luxury pool gym', 'rfo' => true, 'place' => [14.5547, 121.0244]]));
        $this->index->upsert($this->project('p2', 'Taguig Towers', ['SMDC', 'Ayala'], 5000000, '2026-02-01', ['text' => 'affordable pool', 'place' => [14.5176, 121.0509]]));
        $this->index->upsert($this->project('p3', 'Cebu Bay', ['Megaworld'], null, '2026-03-01', ['text' => 'beach front', 'place' => [10.3157, 123.8854]]));
        $this->index->upsert($this->project('p4', 'Secret Project', ['Ayala'], 1000000, '2026-04-01', ['restrict' => 'members']));
        $this->index->upsert((new SearchDocumentBuilder($this->schemas, 'pp', 'guide', 'g1'))
            ->display('g1', '/guide/g1', 'Buying in Makati', null)->text('how to buy a pool condominium')
            ->term('district', 'Makati')->dates(Carbon::parse('2026-05-01'), Carbon::parse('2026-05-01'))->build());
    }

    private function ids(SearchRequest $request): array
    {
        return $this->index->search($request)->items->pluck('item_id')->all();
    }

    public function test_upsert_replaces_the_row_and_delete_removes_it(): void
    {
        $this->index->upsert($this->project('p1', 'First', ['Ayala'], 1, '2026-01-01'));
        $this->index->upsert($this->project('p1', 'Second', ['Ayala'], 1, '2026-01-01'));

        $this->assertSame(['Second'], SearchDocument::query()->pluck('title')->all());
        $this->assertSame(1, $this->index->delete('pp', 'p1'));
        $this->assertSame(0, SearchDocument::query()->count());
    }

    public function test_text_search_ranks_and_counts(): void
    {
        $this->seedProjects();

        $result = $this->index->search(new SearchRequest('pp', text: 'pool'));
        $this->assertSame(3, $result->total);
        $this->assertEqualsCanonicalizing(['p1', 'p2', 'g1'], $result->items->pluck('item_id')->all());

        $this->assertSame(['p2'], $this->ids(new SearchRequest('pp', text: 'pool affordable')));
        $this->assertSame(['p1', 'g1'], $this->ids(new SearchRequest('pp', text: 'pool -affordable', sort: SearchSort::Oldest)));
        $this->assertSame(['p1'], $this->ids(new SearchRequest('pp', text: 'Makati Heights')));
        $this->assertSame(0, $this->index->search(new SearchRequest('pp', text: 'nothing-like-this'))->total);
    }

    public function test_private_rows_need_the_access_key(): void
    {
        $this->seedProjects();

        $this->assertNotContains('p4', $this->ids(new SearchRequest('pp', take: 50)));
        $this->assertContains('p4', $this->ids(new SearchRequest('pp', accessKeys: ['members'], take: 50)));
    }

    public function test_term_range_and_flag_filters(): void
    {
        $this->seedProjects();

        $this->assertSame(['p1', 'p2'], $this->ids(new SearchRequest('pp', terms: [['attribute' => 'developer', 'anyOf' => ['Ayala']]], sort: SearchSort::Oldest)));
        $this->assertSame(['p2', 'p3'], $this->ids(new SearchRequest('pp', terms: [['attribute' => 'developer', 'anyOf' => ['SMDC', 'Megaworld']]], sort: SearchSort::Oldest)));
        $this->assertSame(['p2'], $this->ids(new SearchRequest('pp', ranges: [['attribute' => 'priceMin', 'max' => 6000000]])));
        $this->assertSame(['p1'], $this->ids(new SearchRequest('pp', flags: [['attribute' => 'rfo', 'value' => true]])));
        $this->assertSame(['g1'], $this->ids(new SearchRequest('pp', terms: [['attribute' => 'district', 'anyOf' => ['Makati']]])));
        $this->assertSame([], $this->ids(new SearchRequest('pp', terms: [['attribute' => 'colour', 'anyOf' => ['red']]])));
    }

    public function test_sort_by_number_puts_missing_values_last(): void
    {
        $this->seedProjects();

        $this->assertSame(['p2', 'p1', 'p3'], $this->ids(new SearchRequest('pp', contentTypes: ['project'], orderByNumber: ['attribute' => 'priceMin'])));
        $this->assertSame(['p1', 'p2', 'p3'], $this->ids(new SearchRequest('pp', contentTypes: ['project'], orderByNumber: ['attribute' => 'priceMin', 'descending' => true])));
    }

    public function test_near_finds_rows_within_the_radius(): void
    {
        $this->seedProjects();

        // About 5 km between the Makati and Taguig points; Cebu is hundreds of km away.
        $this->assertSame(['p1'], $this->ids(new SearchRequest('pp', near: ['latitude' => 14.5547, 'longitude' => 121.0244, 'radiusMetres' => 1000])));
        $this->assertEqualsCanonicalizing(['p1', 'p2'], $this->ids(new SearchRequest('pp', near: ['latitude' => 14.5547, 'longitude' => 121.0244, 'radiusMetres' => 10000])));
    }

    public function test_paging_keeps_the_total(): void
    {
        $this->seedProjects();

        $page = $this->index->search(new SearchRequest('pp', sort: SearchSort::Newest, skip: 1, take: 2));
        $this->assertSame(4, $page->total);
        $this->assertSame(['p3', 'p2'], $page->items->pluck('item_id')->all());
    }

    public function test_reindex_replaces_a_site(): void
    {
        $this->seedProjects();
        $this->index->upsert((new SearchDocumentBuilder($this->schemas, 'other', 'post', 'o1'))->display('o1', '/o1', 'Other')->build());

        $written = $this->index->reindexSite('pp', [$this->project('n1', 'New', ['Ayala'], 1, '2026-01-01')]);

        $this->assertSame(1, $written);
        $this->assertEqualsCanonicalizing(['n1', 'o1'], SearchDocument::query()->pluck('item_id')->all());
    }

    public function test_reindex_refuses_another_sites_documents(): void
    {
        $this->expectException(\LogicException::class);
        $this->index->reindexSite('pp', [(new SearchDocumentBuilder($this->schemas, 'other', 'post', 'o1'))->display('o1', '/o1', 'Other')->build()]);
    }

    public function test_slot_indexes_exist_for_used_slots_only(): void
    {
        $names = collect(\DB::select("SELECT DISTINCT INDEX_NAME AS n FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'search_documents'"))->pluck('n');

        $this->assertTrue($names->contains('ix_search_documents_term1'));
        $this->assertTrue($names->contains('ix_search_documents_num2'));
        $this->assertFalse($names->contains('ix_search_documents_term9'));
        $this->assertSame([], SearchSlotIndexes::apply($this->schemas));
    }
}
