<?php

namespace Tests\Unit;

use App\Search\SearchRequest;
use App\Search\SearchSchemaException;
use App\Search\SearchSort;
use App\Search\SearchSqlBuilder;
use PHPUnit\Framework\TestCase;

class SearchSqlBuilderTest extends TestCase
{
    public function test_minimal_search_is_site_and_public_only(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp'), SearchSchemaTest::registry());

        $this->assertStringContainsString("d.site_key = ?\n  AND d.visibility = 'public'", $sql->select);
        $this->assertStringContainsString('ORDER BY d.boost DESC, d.published_at DESC, d.item_id', $sql->select);
        $this->assertStringContainsString('LIMIT 20 OFFSET 0', $sql->select);
        $this->assertSame(['pp'], $sql->countBindings);
    }

    public function test_access_keys_include_private_rows(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', accessKeys: ['k1', 'k2']), SearchSchemaTest::registry());

        $this->assertStringContainsString("(d.visibility = 'public' OR d.access_key IN (?, ?))", $sql->select);
        $this->assertSame(['pp', 'k1', 'k2'], $sql->countBindings);
    }

    public function test_text_uses_full_text_match_and_ranks_by_it(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', text: 'coffee shop'), SearchSchemaTest::registry());

        $this->assertStringContainsString('MATCH(d.title, d.search_text) AGAINST (? IN BOOLEAN MODE)', $sql->count);
        $this->assertStringContainsString('ORDER BY MATCH(d.title, d.search_text) AGAINST (? IN BOOLEAN MODE) * d.boost DESC', $sql->select);
        $this->assertSame(['pp', '+coffee +shop', '+coffee +shop'], $sql->selectBindings);
    }

    public function test_text_with_no_words_matches_nothing(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', text: '+++'), SearchSchemaTest::registry());
        $this->assertStringContainsString('AND FALSE', $sql->count);
    }

    public function test_an_attribute_resolves_to_its_column_per_content_type(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', terms: [['attribute' => 'district', 'anyOf' => ['Makati']]]), SearchSchemaTest::registry());

        $this->assertStringContainsString(
            '((d.content_type = ? AND JSON_OVERLAPS(d.term2, CAST(? AS JSON))) OR (d.content_type = ? AND JSON_OVERLAPS(d.term3, CAST(? AS JSON))))',
            $sql->count);
        $this->assertSame(['pp', 'project', '["Makati"]', 'guide', '["Makati"]'], $sql->countBindings);
    }

    public function test_any_type_scope_excludes_the_declared_types(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', terms: [['attribute' => 'tag', 'anyOf' => ['x']]]), SearchSchemaTest::registry());

        $this->assertStringContainsString('(d.content_type NOT IN (?, ?) AND JSON_OVERLAPS(d.term1, CAST(? AS JSON)))', $sql->count);
    }

    public function test_content_types_narrow_the_scopes(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', contentTypes: ['project'], ranges: [['attribute' => 'priceMin', 'min' => 1, 'max' => 2]]), SearchSchemaTest::registry());

        $this->assertStringContainsString('d.content_type IN (?)', $sql->count);
        $this->assertStringContainsString('((d.content_type IN (?) AND d.num1 BETWEEN ? AND ?))', $sql->count);
        $this->assertSame(['pp', 'project', 'project', 1, 2], $sql->countBindings);
    }

    public function test_an_undeclared_attribute_matches_nothing(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', flags: [['attribute' => 'pool', 'value' => true]]), SearchSchemaTest::registry());
        $this->assertStringContainsString('AND FALSE', $sql->count);
    }

    public function test_open_ranges_dates_and_flags(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', contentTypes: ['project'],
            ranges: [['attribute' => 'areaMin', 'min' => 30]],
            dateRanges: [['attribute' => 'turnover', 'to' => '2027-01-01T00:00:00+08:00']],
            flags: [['attribute' => 'rfo', 'value' => false]],
        ), SearchSchemaTest::registry());

        $this->assertStringContainsString('d.num2 >= ?', $sql->count);
        $this->assertStringContainsString('d.date1 <= ?', $sql->count);
        $this->assertStringContainsString('d.flag1 = ?', $sql->count);
        $this->assertContains('2026-12-31 16:00:00.000000', $sql->countBindings);
        $this->assertContains(0, $sql->countBindings);
    }

    public function test_near_adds_a_bounding_box_and_distance(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', near: ['latitude' => 14.55, 'longitude' => 121.02, 'radiusMetres' => 1000]), SearchSchemaTest::registry());

        $this->assertStringContainsString('d.latitude BETWEEN ? AND ?', $sql->count);
        $this->assertStringContainsString('d.longitude BETWEEN ? AND ?', $sql->count);
        $this->assertStringContainsString('(6371000 * 2 * ASIN(SQRT(', $sql->count);
    }

    public function test_near_needs_a_positive_radius(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SearchSqlBuilder::build(new SearchRequest('pp', near: ['latitude' => 0, 'longitude' => 0, 'radiusMetres' => 0]), SearchSchemaTest::registry());
    }

    public function test_sorts(): void
    {
        $r = SearchSchemaTest::registry();
        $this->assertStringContainsString('ORDER BY d.published_at DESC', SearchSqlBuilder::build(new SearchRequest('pp', sort: SearchSort::Newest), $r)->select);
        $this->assertStringContainsString('ORDER BY d.published_at ASC', SearchSqlBuilder::build(new SearchRequest('pp', sort: SearchSort::Oldest), $r)->select);
        $this->assertStringContainsString('ORDER BY d.updated_at DESC', SearchSqlBuilder::build(new SearchRequest('pp', sort: SearchSort::Updated), $r)->select);

        $byPrice = SearchSqlBuilder::build(new SearchRequest('pp', contentTypes: ['project', 'guide'], orderByNumber: ['attribute' => 'priceMin', 'descending' => true]), $r);
        $this->assertStringContainsString('ORDER BY d.num1 IS NULL, d.num1 DESC, d.item_id', $byPrice->select);
    }

    public function test_sorting_by_a_number_needs_one_shared_column(): void
    {
        $this->expectException(SearchSchemaException::class);
        SearchSqlBuilder::build(new SearchRequest('pp', orderByNumber: ['attribute' => 'bedrooms']), SearchSchemaTest::registry());
    }

    public function test_take_and_skip_are_clamped(): void
    {
        $sql = SearchSqlBuilder::build(new SearchRequest('pp', skip: -5, take: 1000), SearchSchemaTest::registry(), maxTake: 100);
        $this->assertStringContainsString('LIMIT 100 OFFSET 0', $sql->select);
    }
}
