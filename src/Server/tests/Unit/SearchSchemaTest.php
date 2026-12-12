<?php

namespace Tests\Unit;

use App\Search\FullTextQuery;
use App\Search\SearchDocumentBuilder;
use App\Search\SearchSchemaException;
use App\Search\SearchSchemaRegistry;
use App\Search\SlotKind;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class SearchSchemaTest extends TestCase
{
    public static function registry(): SearchSchemaRegistry
    {
        return SearchSchemaRegistry::build()
            ->forSite('pp')
                ->forType('project', fn ($t) => $t->term(1, 'developer')->term(2, 'district')
                    ->number(1, 'priceMin')->number(2, 'areaMin')->date(1, 'turnover')->flag(1, 'rfo'))
                ->forType('guide', fn ($t) => $t->term(1, 'topic')->term(3, 'district')->number(1, 'priceMin'))
                ->forAnyType(fn ($t) => $t->term(1, 'tag'))
            ->done()
            ->forSite('other')
                ->forType('post', fn ($t) => $t->term(1, 'tag'))
            ->done()
            ->create();
    }

    public function test_resolve_prefers_the_exact_type_then_any_type(): void
    {
        $r = self::registry();
        $this->assertSame('project', $r->resolve('pp', 'project')->contentType);
        $this->assertSame('*', $r->resolve('pp', 'blog-post')->contentType);
        $this->assertNull($r->resolve('other', 'page'));
        $this->assertSame('term2', $r->resolve('pp', 'project')->get('district', SlotKind::Term)->column());
        $this->assertSame('term3', $r->resolve('pp', 'guide')->get('district', SlotKind::Term)->column());
    }

    public function test_a_slot_cannot_be_used_twice(): void
    {
        $this->expectExceptionMessage("Term slot 1 on s/t is used by 'a' and 'b'.");
        SearchSchemaRegistry::build()->forSite('s')->forType('t', fn ($t) => $t->term(1, 'a')->term(1, 'b'));
    }

    public function test_slots_are_bounded(): void
    {
        $this->expectException(SearchSchemaException::class);
        SearchSchemaRegistry::build()->forSite('s')->forType('t', fn ($t) => $t->date(6, 'late'));
    }

    public function test_a_name_cannot_be_declared_twice(): void
    {
        $this->expectExceptionMessage("Attribute 'a' is declared twice on s/t.");
        SearchSchemaRegistry::build()->forSite('s')->forType('t', fn ($t) => $t->term(1, 'a')->number(1, 'a'));
    }

    public function test_from_config_reads_kind_slot_and_label(): void
    {
        $r = SearchSchemaRegistry::fromConfig(['s' => ['*' => ['tag' => ['term', 2, 'Tag']], 'p' => ['price' => ['number', 4]]]]);
        $this->assertSame('term2', $r->resolve('s', 'x')->find('tag')->column());
        $this->assertSame('Tag', $r->resolve('s', 'x')->find('tag')->label);
        $this->assertSame('num4', $r->resolve('s', 'p')->find('price')->column());
    }

    public function test_builder_writes_through_the_schema(): void
    {
        $doc = (new SearchDocumentBuilder(self::registry(), 'pp', 'project', 'id-1'))
            ->display('slug', '/project/slug', 'Title')
            ->term('developer', ' Ayala ', 'Ayala', '', 'SMDC')
            ->number('priceMin', 1500000)
            ->date('turnover', Carbon::parse('2027-06-01T08:00:00+08:00'))
            ->flag('rfo', true)
            ->build();

        $this->assertSame(['Ayala', 'SMDC'], $doc->term1);
        $this->assertSame('1500000.0000', $doc->num1);
        $this->assertSame('2027-06-01 00:00:00', $doc->date1->utc()->format('Y-m-d H:i:s'));
        $this->assertTrue($doc->flag1);
    }

    public function test_builder_refuses_undeclared_names_and_wrong_kinds(): void
    {
        $builder = new SearchDocumentBuilder(self::registry(), 'pp', 'project', 'id-1');

        try {
            $builder->term('colour', 'red');
            $this->fail('Expected an undeclared attribute to throw.');
        } catch (SearchSchemaException $e) {
            $this->assertStringContainsString("'colour' is not declared", $e->getMessage());
        }

        $this->expectExceptionMessage('is a Number attribute, not Term');
        $builder->term('priceMin', '1');
    }

    public function test_builder_needs_a_title_and_a_schema(): void
    {
        try {
            (new SearchDocumentBuilder(self::registry(), 'pp', 'project', 'id-1'))->build();
            $this->fail('Expected a missing title to throw.');
        } catch (\LogicException) {
        }

        $this->expectException(SearchSchemaException::class);
        new SearchDocumentBuilder(self::registry(), 'other', 'page', 'id-1');
    }

    public function test_full_text_query_reads_like_a_web_search(): void
    {
        $this->assertSame('+coffee +shop', FullTextQuery::toBoolean('coffee shop'));
        $this->assertSame('+"coffee shop"', FullTextQuery::toBoolean('"coffee shop"'));
        $this->assertSame('+coffee -decaf', FullTextQuery::toBoolean('coffee -decaf'));
        $this->assertSame('+(tea coffee) +cake', FullTextQuery::toBoolean('tea or coffee cake'));
        $this->assertSame('-"bad words"', FullTextQuery::toBoolean('-"bad words"'));
        $this->assertSame('+drop +table', FullTextQuery::toBoolean('drop* (table) >'));
        $this->assertSame('', FullTextQuery::toBoolean('+++ ~'));
    }
}
