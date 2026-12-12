<?php

namespace App\GraphQL\Mutations;

use App\Enums\ItemStatus;
use App\Enums\ItemVisibility;
use App\Exceptions\ValidationException;
use App\Models\Item;
use App\Services\ItemService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Item mutations. Every one needs a signed-in user (@guard in the schema). */
final class ItemMutation
{
    public function __construct(private readonly ItemService $items) {}

    public function addItem(mixed $root, array $args): Item
    {
        $input = $args['item'];
        self::validate($input, requireId: false);
        $userId = self::userId();

        return $this->items->addItem(Item::build([
            'owner_id' => $userId,
            'created_by' => $userId,
            ...self::values($input),
            'status' => ItemStatus::tryParse($input['status'] ?? null) ?? ItemStatus::Draft,
            'visibility' => ItemVisibility::tryParse($input['visibility'] ?? null) ?? ItemVisibility::Private,
            'language' => $input['language'] ?? 'en',
        ]));
    }

    public function updateItem(mixed $root, array $args): Item
    {
        $input = $args['item'];
        self::validate($input, requireId: true);

        // As in RedGraniteCms, a missing status or visibility on update resets it to Draft or Private.
        return $this->items->updateItem($input['id'], [
            ...self::values($input),
            'status' => ItemStatus::tryParse($input['status'] ?? null) ?? ItemStatus::Draft,
            'visibility' => ItemVisibility::tryParse($input['visibility'] ?? null) ?? ItemVisibility::Private,
            'language' => $input['language'] ?? 'en',
        ], self::userId());
    }

    public function deleteItem(mixed $root, array $args): bool
    {
        $id = $args['id'] ?? '';
        if (trim($id) === '') {
            throw ValidationException::forProperty('id', 'Item ID is required.');
        }
        if (! Str::isUuid($id)) {
            throw ValidationException::forProperty('id', 'Item ID is not valid.');
        }
        $this->items->deleteItem($id);

        return true;
    }

    private static function values(array $input): array
    {
        return [
            'content_type' => $input['contentType'],
            'title' => $input['title'],
            'summary' => $input['summary'] ?? null,
            'content' => $input['content'] ?? null,
            'slug' => blank($input['slug'] ?? null) ? null : $input['slug'],
            'parent_id' => $input['parentId'] ?? null,
            'ancestor_ids' => $input['ancestorIds'] ?? null,
            'sort_order' => $input['sortOrder'] ?? 0,
            'metadata' => isset($input['metadataJson']) ? json_decode($input['metadataJson'], true) : null,
            'tags' => $input['tags'] ?? null,
        ];
    }

    /** The rules of ItemInputValidator and ItemInputUpdateValidator. */
    private static function validate(array $input, bool $requireId): void
    {
        $statuses = implode(', ', array_map(fn ($c) => $c->value, ItemStatus::cases()));
        $visibilities = implode(', ', array_map(fn ($c) => $c->value, ItemVisibility::cases()));

        $rules = [
            'contentType' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:500'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'language' => ['nullable', 'string', 'max:10'],
            'slug' => ['nullable', 'string', 'regex:'.Item::SLUG_PATTERN],
            'status' => ['nullable', fn ($a, $v, $fail) => ItemStatus::tryParse($v) === null && $fail("Invalid status value. Allowed: {$statuses}.")],
            'visibility' => ['nullable', fn ($a, $v, $fail) => ItemVisibility::tryParse($v) === null && $fail("Invalid visibility value. Allowed: {$visibilities}.")],
            'metadataJson' => ['nullable', fn ($a, $v, $fail) => ! is_array(json_decode((string) $v, true)) && $fail('Metadata must be a JSON object.')],
        ];
        if ($requireId) {
            $rules['id'] = ['required', 'uuid'];
        }

        $messages = [
            'contentType.required' => 'Content type is required.',
            'contentType.max' => 'Content type must not exceed 100 characters.',
            'title.required' => 'Title is required.',
            'title.max' => 'Title must not exceed 500 characters.',
            'summary.max' => 'Summary must not exceed 2000 characters.',
            'language.max' => 'Language code must not exceed 10 characters.',
            'slug.regex' => 'Slug must be lowercase alphanumeric words separated by hyphens.',
            'id.required' => 'Item ID is required for updates.',
            'id.uuid' => 'Item ID is not valid.',
        ];

        $validator = Validator::make($input, $rules, $messages);
        if ($validator->fails()) {
            $errors = [];
            foreach ($validator->errors()->messages() as $field => $list) {
                $errors[ucfirst($field)] = $list;
            }
            throw ValidationException::withErrors($errors);
        }
    }

    private static function userId(): string
    {
        return (string) Auth::id();
    }
}
