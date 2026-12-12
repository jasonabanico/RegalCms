<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;

class ItemGraphQLTest extends GraphQLTestCase
{
    use RefreshDatabase;

    private const FIELDS = 'id ownerId contentType title summary content status visibility slug language tags metadata sortOrder ancestorIds publishedAt createdAt createdBy lastModifiedAt';

    public function test_add_item_returns_the_saved_item(): void
    {
        $user = $this->signIn();

        $response = $this->gql('mutation($i: ItemInput!) { AddItem(item: $i) { '.self::FIELDS.' } }', ['i' => [
            'contentType' => 'blog-post',
            'title' => 'Hello',
            'summary' => 'First post',
            'status' => 'published',
            'visibility' => 'Public',
            'slug' => 'hello',
            'tags' => ['News', 'news', 'Intro'],
            'metadataJson' => '{"seo":{"title":"Hi"}}',
            'ancestorIds' => ['root'],
            'sortOrder' => 3,
        ]]);

        $response->assertJsonMissingPath('errors')
            ->assertJsonPath('data.AddItem.ownerId', (string) $user->id)
            ->assertJsonPath('data.AddItem.createdBy', (string) $user->id)
            ->assertJsonPath('data.AddItem.status', 'PUBLISHED')
            ->assertJsonPath('data.AddItem.visibility', 'PUBLIC')
            ->assertJsonPath('data.AddItem.language', 'en')
            ->assertJsonPath('data.AddItem.tags', ['News', 'Intro'])
            ->assertJsonPath('data.AddItem.metadata.seo.title', 'Hi')
            ->assertJsonPath('data.AddItem.ancestorIds', ['root'])
            ->assertJsonPath('data.AddItem.sortOrder', 3);
        $this->assertNotNull($response->json('data.AddItem.publishedAt'));
    }

    public function test_new_items_default_to_draft_and_private(): void
    {
        $this->signIn();
        $id = $this->addItem(['contentType' => 'cms-page', 'title' => 'Draft']);

        $this->gql('query($id: String) { GetItem(id: $id) { status visibility publishedAt metadata } }', ['id' => $id])
            ->assertJsonPath('data.GetItem.status', 'DRAFT')
            ->assertJsonPath('data.GetItem.visibility', 'PRIVATE')
            ->assertJsonPath('data.GetItem.publishedAt', null)
            ->assertJsonPath('data.GetItem.metadata', []);
    }

    public function test_get_item_by_slug_with_status_and_visibility_filters(): void
    {
        $this->signIn();
        $this->addItem(['contentType' => 'cms-page', 'title' => 'About', 'slug' => 'about', 'status' => 'Published', 'visibility' => 'Public']);

        $this->gql('{ GetItem(slug: "about", status: PUBLISHED, visibility: PUBLIC) { title } }')
            ->assertJsonPath('data.GetItem.title', 'About');

        $this->gql('{ GetItem(slug: "about", status: DRAFT) { title } }')
            ->assertJsonPath('errors.0.extensions.code', 'NOT_FOUND');
    }

    public function test_get_item_needs_an_id_or_slug(): void
    {
        $this->gql('{ GetItem { id } }')->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT');
    }

    public function test_get_item_reports_not_found(): void
    {
        $this->gql('{ GetItem(id: "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d") { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'NOT_FOUND')
            ->assertJsonPath('errors.0.extensions.entityType', 'Item');
    }

    public function test_get_items_filters_sorts_and_pages(): void
    {
        $this->signIn();
        $this->addItem(['contentType' => 'blog-post', 'title' => 'B', 'status' => 'Published', 'sortOrder' => 2]);
        $this->addItem(['contentType' => 'blog-post', 'title' => 'A', 'status' => 'Published', 'sortOrder' => 1]);
        $this->addItem(['contentType' => 'cms-page', 'title' => 'Page', 'status' => 'Published']);
        $this->addItem(['contentType' => 'blog-post', 'title' => 'Draft']);

        $this->gql('{ GetItems(contentType: "blog-post", status: PUBLISHED) { title } }')
            ->assertJsonPath('data.GetItems', [['title' => 'A'], ['title' => 'B']]);

        $this->gql('{ GetItems(count: 2) { title } }')->assertJsonCount(2, 'data.GetItems');
        $this->gql('{ GetItems(count: 2, skip: 3) { title } }')->assertJsonCount(1, 'data.GetItems');

        // Not published: newest change first.
        $this->gql('{ GetItems { title } }')->assertJsonPath('data.GetItems.0.title', 'Draft');
    }

    public function test_get_items_pages_by_last_modified_date(): void
    {
        $this->signIn();
        $this->addItem(['contentType' => 'cms-page', 'title' => 'Old']);
        $this->travel(5)->minutes();
        $this->addItem(['contentType' => 'cms-page', 'title' => 'New']);

        $cutoff = now()->subMinute()->toIso8601ZuluString();
        $this->gql('query($d: String) { GetItems(isoMaxDate: $d) { title } }', ['d' => $cutoff])
            ->assertJsonPath('data.GetItems', [['title' => 'Old']]);
    }

    public function test_get_items_caps_the_count(): void
    {
        $this->gql('{ GetItems(count: 501) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'INVALID_ARGUMENT')
            ->assertJsonPath('errors.0.extensions.parameterName', 'count');
    }

    public function test_update_item_changes_the_item(): void
    {
        $user = $this->signIn();
        $id = $this->addItem(['contentType' => 'cms-page', 'title' => 'Before', 'tags' => ['keep']]);

        $this->gql('mutation($i: ItemInput!) { UpdateItem(item: $i) { title status visibility tags lastModifiedAt publishedAt } }', ['i' => [
            'id' => $id, 'contentType' => 'cms-page', 'title' => 'After', 'status' => 'Published', 'visibility' => 'Public',
        ]])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.UpdateItem.title', 'After')
            ->assertJsonPath('data.UpdateItem.status', 'PUBLISHED')
            ->assertJsonPath('data.UpdateItem.tags', ['keep']);

        $this->assertDatabaseHas('items', ['id' => $id, 'last_modified_by' => (string) $user->id, 'published_by' => (string) $user->id]);
    }

    public function test_update_item_needs_an_existing_id(): void
    {
        $this->signIn();

        $this->gql('mutation { UpdateItem(item: { contentType: "x", title: "y" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.0.extensions.Id.0', 'Item ID is required for updates.');

        $this->gql('mutation { UpdateItem(item: { id: "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d", contentType: "x", title: "y" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'NOT_FOUND');
    }

    public function test_validation_errors_are_reported_per_field(): void
    {
        $this->signIn();

        $this->gql('mutation { AddItem(item: { contentType: "", title: "x", slug: "Not A Slug", status: "Live", visibility: "Everyone" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.0.extensions.ContentType.0', 'Content type is required.')
            ->assertJsonPath('errors.0.extensions.Slug.0', 'Slug must be lowercase alphanumeric words separated by hyphens.')
            ->assertJsonPath('errors.0.extensions.Status.0', 'Invalid status value. Allowed: Draft, Published, Archived.')
            ->assertJsonPath('errors.0.extensions.Visibility.0', 'Invalid visibility value. Allowed: Public, Authenticated, Restricted, Private.');
    }

    public function test_delete_item_removes_it(): void
    {
        $this->signIn();
        $id = $this->addItem(['contentType' => 'cms-page', 'title' => 'Gone']);

        $this->gql('mutation($id: String!) { DeleteItem(id: $id) }', ['id' => $id])->assertJsonPath('data.DeleteItem', true);
        $this->assertDatabaseMissing('items', ['id' => $id]);

        $this->gql('mutation($id: String!) { DeleteItem(id: $id) }', ['id' => $id])
            ->assertJsonPath('errors.0.extensions.code', 'NOT_FOUND');
    }

    public function test_mutations_need_a_signed_in_user(): void
    {
        $this->gql('mutation { AddItem(item: { contentType: "x", title: "y" }) { id } }')
            ->assertJsonPath('errors.0.extensions.code', 'AUTH_NOT_AUTHENTICATED');
        $this->gql('mutation { DeleteItem(id: "x") }')
            ->assertJsonPath('errors.0.extensions.code', 'AUTH_NOT_AUTHENTICATED');

        $this->token = 'not-a-token';
        $this->gql('mutation { DeleteItem(id: "x") }')
            ->assertJsonPath('errors.0.extensions.code', 'AUTH_NOT_AUTHENTICATED');
    }
}
