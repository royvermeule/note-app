# FuncyPHP

FuncyPHP runs directly on PHP. First-class callable syntax requires PHP 8.1 or later. This checkout was verified on PHP 8.6.0 with SQLite 3.54.1. Use a supported PHP release with JSON and PCRE, plus PDO and `pdo_sqlite` for the bundled database handlers. The test command also uses `proc_open` and loopback TCP to run HTTP requests against PHP's development server.

The [framework guide](docs/README.md) explains the request lifecycle and walks through adding a route, handler, guard, and validator.

## Run locally

Start the PHP development server from the checkout. If `DB_PATH` is unset, the server uses the existing SQLite file configured by `DB_DEV` in `config/.env`.

```sh
php -S localhost:8000 -t public public/index.php
```

To use a separate database, set `DB_PATH` to an absolute SQLite file path in an existing, writable directory outside the checkout. Run the migration before starting the server. In PowerShell:

```powershell
$env:DB_PATH = Join-Path ([System.IO.Path]::GetTempPath()) 'funcyphp-local.sqlite'
php cli migrate production
php -S localhost:8000 -t public public/index.php
```

In a POSIX shell, set the path with `export DB_PATH=/absolute/path/funcyphp-local.sqlite`. The built-in server is for local development and tests. [PHP built-in web server](https://www.php.net/manual/en/features.commandline.webserver.php)

```sh
php tests/run.php
```

Run the same test command with the PHP binary and extensions used for deployment. It uses temporary databases and removes them when the suite ends. The CLI also accepts the explicit `dev`, `test`, and `all` migration targets for the bundled local databases. These targets use `DB_DEV` and `DB_TEST`.

## HTTP contract

Handlers and guards return a Result. Use `ok($response)` or a responder for any intentional response, including client errors. A failed HTTP Result carries a `Throwable`. The front controller logs failures and thrown exceptions and returns JSON `500` with `{"error":"Something went wrong"}`. Validators can use strings for their own failed Results. Handlers translate those strings into HTTP responses.

Unknown paths return `404`. A known path requested with an unsupported method returns `405` and an `Allow` header listing the registered methods. Matched requests can send up to 65,536 body bytes. Nonempty bodies accept `application/json`, `application/*+json`, or `application/x-www-form-urlencoded`, with optional media type parameters. Oversize bodies return `413`, unsupported media types return `415`, and malformed JSON returns `400`. An empty body is passed to the handler as `null`.

## Deploy with PHP-FPM

Set the server document root to the checkout's `public/` directory and route requests through `public/index.php`. Configure PHP-FPM with `display_errors=Off`, `log_errors=On`, and a persistent error log. Pass the explicit `DB_PATH` to the worker through its pool or service configuration, and ensure the PHP user can write to the SQLite file and its directory. Set the request body limit at ingress. This Nginx server fragment uses a 64 KiB cap and sends application requests to the front controller:

```nginx
root /srv/funcyphp/public;
client_max_body_size 64k;

location / {
    rewrite ^ /index.php last;
}

location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php;
    fastcgi_pass unix:/run/php/funcyphp.sock;
}
```

Use your PHP-FPM socket path. Check routing, the `Allow` header, and the 64 KiB limit through the configured ingress. A request rejected at ingress uses that server's error response. [Nginx request body limit](https://nginx.org/en/docs/http/ngx_http_core_module.html#client_max_body_size)

## Upgrade and recover SQLite

Use `php cli migrate production` with the same `DB_PATH` as PHP-FPM. The migration records schema version 1 in SQLite's `user_version`, upgrades unversioned bundled schemas, and commits only after `PRAGMA foreign_key_check` passes. New connections enable foreign-key enforcement. If migration reports an existing violation, resolve it on a copy and verify the data before upgrading the live database. [SQLite foreign-key support](https://www.sqlite.org/foreignkeys.html)

Before upgrading a live database, create a consistent snapshot with SQLite's backup command or `VACUUM INTO`. Restore it to a separate file on the deployment host. Run `PRAGMA integrity_check` (expect `ok`) and `PRAGMA foreign_key_check` (expect zero rows), then run the migration and exercise reads and writes in a separate app instance configured to use the restored file. Use the same backup and recovery procedure in your deployment runbook. [SQLite VACUUM INTO](https://www.sqlite.org/lang_vacuum.html)
