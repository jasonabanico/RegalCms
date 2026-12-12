# RegalCms API

Laravel 13 + Lighthouse GraphQL + MySQL. See the [repository README](../../README.md) and [docs](../../docs).

| Path | What |
|---|---|
| `graphql/schema.graphql` | The GraphQL schema |
| `app/Models/Item.php`, `app/Services/ItemService.php` | Items |
| `app/GraphQL` | Resolvers, scalars and the error handler |
| `app/Ledger` | The append-only ledger |
| `app/Search` | The search index, schemas, SQL builder and Item sync |
| `app/Auth`, `app/Http/Controllers/Auth` | JWT sign-in for the admin |
| `config/ledger.php`, `config/search.php`, `config/jwt.php` | Site settings |
