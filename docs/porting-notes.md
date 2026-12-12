# Porting notes

RegalCms was ported from RedGraniteCms at commit `d281990` ("add Ledger and Search libraries, move to
Postgres only"), which was on the local machine and not yet on GitHub.

## Kept

- The admin, unchanged apart from its name, the API URL, and how the auth base URL is worked out (so a
  relative `/graphql` works in production).
- The GraphQL shape: `GetItem`, `GetItems`, `AddItem`, `UpdateItem`, `DeleteItem`, the `ItemInput` fields,
  the `ItemStatus` and `ItemVisibility` enums, and the error codes the admin reads.
- The Item model: content type, metadata, tags, hierarchy fields, status, visibility, slug, language,
  publish and audit stamps, and its rules (slug format, required values, case-insensitive tags).
- Validation messages, the 500-item cap, the default page of 50, and the list sort orders.
- JWT sign-in with the same endpoints and response, and Identity's default password rules.
- The Ledger and Search rules and tests, ported to PHPUnit.

## Changed

| RedGraniteCms | RegalCms | Why |
|---|---|---|
| ASP.NET Core, HotChocolate, EF Core | Laravel 13, Lighthouse 6, Eloquent | The brief |
| PostgreSQL | MySQL 8 | The brief. See [Ledger and Search](ledger-and-search.md) for the search mapping |
| `Item.Id` as GraphQL `UUID` | `ID` | Lighthouse convention. Values are still UUIDs |
| `PublishedAt` set only by `Publish()` | Set on the first move to Published, by any path | Items published from the admin form had no publish date, and search fell back to the creation date |
| Users from ASP.NET Identity (string ids) | Laravel `users` table (integer ids) | `ownerId`, `createdBy` and `actorId` hold the id as a string |
| Ledger kinds and search schemas in `Program.cs` | `config/ledger.php` and `config/search.php` | Laravel convention |
| Background services for retention and slot indexes | `ledger:purge` on the scheduler; `search:indexes` command | No hosted services in PHP |
| Search results returned raw slot columns | `SearchHit.attributes` gives values by attribute name | Slot numbers are an internal detail |

## Not ported

- `RedGraniteCms.Server.Web` (the MVC public site and page controllers). The API only covers Items,
  Search and Ledger. The built admin can still be served from Laravel at `/admin`.
- The SQLite and Azure AD paths, already removed or unused in the source.
- The "Base needs next" items in RedGraniteCms's `PORTING.md` (item relationships, tag join table,
  resource authorisation, uploads, facet counts and so on).
