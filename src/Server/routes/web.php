<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['name' => config('app.name'), 'graphql' => url('/graphql')]));

// The built admin (npm run publish:server in src/Client/RegalCms.Client.Web) lives in public/admin.
// Its assets are served as static files; every other /admin path gets the app shell for the router.
// The shell is shell.html, not index.html: PHP's built-in server (artisan serve) would otherwise
// treat public/admin as the script root and hand Laravel the wrong path.
Route::get('/admin/{path?}', function () {
    $shell = public_path('admin/shell.html');
    abort_unless(is_file($shell), 404, 'The admin is not built. Run npm run publish:server in src/Client/RegalCms.Client.Web.');

    return response()->file($shell);
})->where('path', '.*');
