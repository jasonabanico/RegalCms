# Setup

## Requirements

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `intl`
- Composer 2
- MySQL 8.0.17+ (8.4 LTS recommended), or Docker for `docker compose up -d`
- Node 20+ for the admin

## API (`src/Server`)

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

| Setting | Use |
|---|---|
| `DB_*` | MySQL connection. The defaults match `docker-compose.yml` |
| `JWT_KEY` | Signing key for admin tokens, 32+ characters |
| `JWT_ISSUER`, `JWT_AUDIENCE`, `JWT_TTL_HOURS` | Token claims and lifetime (24 hours by default) |
| `SITE_KEY` | The search site key this host writes Items under |
| `CORS_ALLOWED_ORIGINS` | Comma-separated origins allowed to call `/graphql` and `/api` |

Then:

```sh
php artisan migrate
php artisan search:indexes     # indexes for the search slots config/search.php uses; rerun after changing schemas
php artisan serve
```

Commands:

| Command | What it does |
|---|---|
| `php artisan search:indexes` | Creates the missing slot indexes |
| `php artisan search:reindex` | Rebuilds this site's search rows from every Item |
| `php artisan ledger:purge` | Deletes expired ledger entries. Scheduled daily; run `php artisan schedule:work` or the `schedule:run` cron line |
| `php artisan test` | Runs the test suite against `regalcms_test` |

GraphiQL is not installed. Use Postman, Insomnia or Altair against `http://localhost:8000/graphql`.

## Admin (`src/Client/RegalCms.Client.Web`)

```sh
npm install
npm start                       # dev server on http://localhost:3000/admin/
npm run publish:server          # builds into src/Server/public/admin, served at /admin/login
```

`VITE_GRAPHQL_URL` in `.env.development` points the admin at the API (`http://localhost:8000/graphql`).
The production build uses `/graphql` on the same host. The auth endpoints are found beside it.

Under `php artisan serve`, open `/admin/login` rather than `/admin/`: PHP's built-in server answers
the bare folder itself. Nginx or Apache with the usual Laravel rewrite serve `/admin/` too.
