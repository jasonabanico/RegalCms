<?php

namespace Tests\Feature;

use App\Search\SearchDocument;
use Illuminate\Foundation\Testing\DatabaseTruncation;

/** Items flow into the search index; the Search query reads it. */
class ItemSearchTest extends GraphQLTestCase
{
    use DatabaseTruncation;

    protected $tablesToTruncate = ['items', 'search_documents', 'users'];

    private function search(string $input): \Illuminate\Testing\TestResponse
    {
        return $this->gql("{ Search(input: {$input}) { total items { itemId title url imageUrl contentType attributes } } }");
    }

    public function test_published_public_items_are_indexed(): void
    {
        $this->signIn();
        $id = $this->addItem([
            'contentType' => 'blog-post', 'title' => 'Roasting at home', 'slug' => 'roasting-at-home',
            'content' => '<p>Use a <b>popcorn</b> machine</p>', 'status' => 'Published', 'visibility' => 'Public',
            'tags' => ['Coffee', 'DIY'], 'metadataJson' => '{"hero_image_url":"https://img/hero.jpg"}',
        ]);
        $this->addItem(['contentType' => 'blog-post', 'title' => 'Draft about popcorn', 'content' => 'popcorn']);
        $this->addItem(['contentType' => 'blog-post', 'title' => 'Private popcorn', 'status' => 'Published', 'content' => 'popcorn']);

        $this->search('{ text: "popcorn" }')
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.Search.total', 1)
            ->assertJsonPath('data.Search.items.0.itemId', $id)
            ->assertJsonPath('data.Search.items.0.url', '/blog-post/roasting-at-home')
            ->assertJsonPath('data.Search.items.0.imageUrl', 'https://img/hero.jpg')
            ->assertJsonPath('data.Search.items.0.attributes.tag', ['Coffee', 'DIY']);

        $this->assertSame('Use a popcorn machine Coffee DIY', SearchDocument::query()->value('search_text'));

        $this->search('{ terms: [{ attribute: "tag", anyOf: ["DIY"] }] }')->assertJsonPath('data.Search.total', 1);
    }

    public function test_updates_and_deletes_keep_the_index_in_step(): void
    {
        $this->signIn();
        $id = $this->addItem(['contentType' => 'cms-page', 'title' => 'About', 'content' => 'espresso', 'status' => 'Published', 'visibility' => 'Public']);
        $this->search('{ text: "espresso" }')->assertJsonPath('data.Search.total', 1);

        // Unpublishing removes the row.
        $this->gql('mutation($i: ItemInput!) { UpdateItem(item: $i) { id } }', ['i' => ['id' => $id, 'contentType' => 'cms-page', 'title' => 'About', 'content' => 'espresso', 'visibility' => 'Public']]);
        $this->search('{ text: "espresso" }')->assertJsonPath('data.Search.total', 0);

        $this->gql('mutation($i: ItemInput!) { UpdateItem(item: $i) { id } }', ['i' => ['id' => $id, 'contentType' => 'cms-page', 'title' => 'About us', 'content' => 'latte', 'status' => 'Published', 'visibility' => 'Public']]);
        $this->search('{ text: "latte" }')->assertJsonPath('data.Search.items.0.title', 'About us');

        $this->gql('mutation($id: String!) { DeleteItem(id: $id) }', ['id' => $id]);
        $this->assertSame(0, SearchDocument::query()->count());
    }

    public function test_reindex_command_rebuilds_from_items(): void
    {
        $this->signIn();
        $this->addItem(['contentType' => 'cms-page', 'title' => 'One', 'status' => 'Published', 'visibility' => 'Public']);
        $this->addItem(['contentType' => 'cms-page', 'title' => 'Two', 'status' => 'Published', 'visibility' => 'Public']);
        SearchDocument::query()->delete();

        $this->artisan('search:reindex')->expectsOutput('Indexed 2 items.')->assertSuccessful();
        $this->assertSame(2, SearchDocument::query()->count());
    }

    public function test_search_is_open_to_anonymous_callers(): void
    {
        $this->search('{ text: "anything" }')->assertJsonMissingPath('errors')->assertJsonPath('data.Search.total', 0);
    }
}
