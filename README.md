# RegalCms

RegalCms is a port of [RedGraniteCms](https://github.com/jasonabanico/RedGraniteCms) to **PHP Laravel** and **MySQL**.

- **Admin (unchanged):** React, Redux Toolkit and Apollo GraphQL, in `src/Client/RegalCms.Client.Web`.
- **API (new):** Laravel 13 with [Lighthouse](https://lighthouse-php.com) GraphQL, in `src/Server`.
- **Database:** MySQL 8.0.17 or later (multi-valued indexes and `JSON_OVERLAPS`).

The API keeps the shape of RedGraniteCms, so the admin runs against it as before. It covers three things:

| Area | What it does |
|---|---|
| **Items** | The universal content node (`GetItem`, `GetItems`, `AddItem`, `UpdateItem`, `DeleteItem`) |
| **Search** | A derived, rebuildable search table with typed filter slots, kept in step with Items (`Search`) |
| **Ledger** | An append-only table of events and series (`AppendLedgerEntry`, `LedgerLatest`, `LedgerHistory`) |

Sign-in is `POST /api/auth/register` and `/api/auth/login`, which return a JWT for the admin.

## Quick start

```sh
docker compose up -d                       # MySQL on 3306, with regalcms and regalcms_test

cd src/Server
composer install
cp .env.example .env
php artisan key:generate
# set JWT_KEY in .env to a random string of 32+ characters, e.g. `openssl rand -hex 32`
php artisan migrate
php artisan search:indexes
php artisan serve                          # http://localhost:8000/graphql

cd ../Client/RegalCms.Client.Web
npm install
npm start                                  # http://localhost:3000/admin/
```

Run the API tests with `php artisan test` in `src/Server` (they use the `regalcms_test` database).

## Docs

- [Setup](docs/setup.md)
- [GraphQL API](docs/graphql.md)
- [Ledger and Search](docs/ledger-and-search.md)
- [Porting notes](docs/porting-notes.md): what changed from RedGraniteCms and why
