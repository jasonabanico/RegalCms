# GraphQL API

Endpoint: `POST /graphql`. Mutations and Ledger queries need `Authorization: Bearer <token>`, from
`POST /api/auth/login` or `/api/auth/register` (`{ "email", "password" }` in, `{ "token", "email" }` out).

The schema is in `src/Server/graphql/schema.graphql`. Root fields are PascalCase and enum values upper
case, as in RedGraniteCms.

## Errors

Every error carries `extensions.code`:

| Code | When |
|---|---|
| `NOT_FOUND` | The item does not exist. `entityType` and `entityId` say which |
| `VALIDATION_ERROR` | Input failed validation. Extensions hold messages per field (`Title`, `Slug`, ...) or `problems` for ledger entries |
| `INVALID_ARGUMENT` | A bad argument, such as `count` over 500, no `id` or `slug`, or an unknown ledger kind |
| `AUTH_NOT_AUTHENTICATED` | The field needs a signed-in user |
| `INTERNAL_ERROR` | Anything else. Details are logged, not returned |

## Items

```graphql
query { GetItem(slug: "about", status: PUBLISHED, visibility: PUBLIC) { id title content publishedAt } }

query { GetItems(contentType: "blog-post", status: PUBLISHED, count: 20, skip: 0) { id title slug summary status } }
# Paging by date: GetItems(isoMaxDate: "2026-01-01T00:00:00Z", count: 10)
# count defaults to 50 and is capped at 500.
# Published lists sort by sortOrder, then newest publish; other lists by newest change.

mutation {
  AddItem(item: {
    contentType: "blog-post"
    title: "Hello"
    summary: "First post"
    content: "<p>Hi</p>"
    status: "Published"          # Draft (default), Published, Archived; any case
    visibility: "Public"         # Public, Authenticated, Restricted, Private (default)
    slug: "hello"                # lowercase words joined by hyphens
    tags: ["News"]
    metadataJson: "{\"og\":{\"image\":\"https://...\"}}"
  }) { id }
}

mutation { UpdateItem(item: { id: "...", contentType: "blog-post", title: "Hello again", status: "Published", visibility: "Public" }) { id } }
mutation { DeleteItem(id: "...") }
```

`Item` fields: `id ownerId contentType title summary content parentId ancestorIds sortOrder metadata tags
status publishedAt publishedBy visibility slug language createdAt createdBy lastModifiedAt lastModifiedBy`.
Dates are ISO 8601 in UTC.

## Search

Open to anonymous callers; returns this site's published, public items.

```graphql
query {
  Search(input: {
    text: "coffee -decaf"                                   # words AND'ed, "phrases", -exclude, a or b
    contentTypes: ["blog-post"]
    terms: [{ attribute: "tag", anyOf: ["News", "Intro"] }]
    ranges: [{ attribute: "priceMin", min: 1000000 }]
    dateRanges: [{ attribute: "turnoverDate", to: "2027-12-31T00:00:00Z" }]
    flags: [{ attribute: "rfo", value: true }]
    near: { latitude: 14.55, longitude: 121.02, radiusMetres: 5000 }
    sort: RELEVANCE                                          # NEWEST, OLDEST, UPDATED
    orderByNumber: { attribute: "priceMin", descending: false }
    skip: 0
    take: 20                                                 # capped at 100
  }) {
    total
    items { itemId contentType title summary url imageUrl publishedAt attributes extras }
  }
}
```

Attribute names come from the site's schema in `config/search.php`. `attributes` on a hit holds its filter
values by name.

## Ledger

```graphql
mutation {
  AppendLedgerEntry(entry: { kind: "audit", key: "title", subjectItemId: "...", text: "Renamed", dataJson: "{\"from\":\"Old\"}" }) {
    id occurredAt actorId
  }
}

query { LedgerLatest(kind: "fx-rate", key: "USD") { number occurredAt } }
query { LedgerHistory(kind: "audit", subjectItemId: "...", from: "2026-01-01T00:00:00Z", take: 50) { key text occurredAt } }
query { LedgerKinds { kind requireKey retentionDays } }
```

The actor is the signed-in user. Kinds are registered in `config/ledger.php`.
