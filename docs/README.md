# FuncyPHP framework guide

FuncyPHP applications are assembled from PHP files that return closures or arrays of closures. Routes select a handler factory. The factory receives its dependencies and builds a handler that turns a request array into a response Result.

For installation, local startup, PHP-FPM, and backup recovery, see the [project README](../README.md).

## Project layout

| Location | Responsibility |
| --- | --- |
| [`public/index.php`](../public/index.php) | Reads PHP request inputs, wires the router and database factory, and emits the final response. |
| [`app/routes.php`](../app/routes.php) | Registers the application's routes. |
| [`app/handlers/`](../app/handlers/) | Holds the handler factories for individual routes. |
| [`app/validators/`](../app/validators/) | Holds application-specific field validators built from the framework's validator factories. |
| [`lib/http/`](../lib/http/) | Contains request parsing, routing, dispatch, guard composition, response construction, and emission. |
| [`lib/result.php`](../lib/result.php) and [`lib/validator.php`](../lib/validator.php) | Provide Result helpers and reusable field validators. |
| [`config/`](../config/) and [`db/migrate.php`](../db/migrate.php) | Configure the SQLite connection and apply schema upgrades. |
| [`tests/`](../tests/) | Runs core, SQLite, and HTTP regression checks. |

## How a request becomes a response

1. The web server sends the request to `public/index.php`. The front controller passes server metadata and PHP's parsed query parameters to the request parser.
2. The router compares the request method and path with the registered routes. An unknown path produces JSON `404`. A known path with an unsupported method produces JSON `405` and an `Allow` header listing its registered methods. Matching is exact and case-sensitive, so `/get-users/` and `/get-users` are different paths. The query string is excluded from matching. The router helpers register `GET` and `POST`, and `GET` does not implicitly register `HEAD`.
3. For a matched route, the front controller reads up to 65,537 bytes so it can reject a body that exceeds the 65,536-byte limit with `413`, even when `Content-Length` is absent. A nonempty body must use `application/json`, an `application/*+json` media type such as `application/vnd.example+json`, or `application/x-www-form-urlencoded`. Parameters such as `charset=utf-8` are allowed. The front controller returns `415` for unsupported media types and `400` for malformed JSON.
4. Dispatch calls the matching factory with `$connect` and `$handlerDefinition`. The factory selects a responder and assembles the handler with its guards. Guards run in declaration order. A guard may call the next closure with the request or return a response immediately.
5. The handler returns a Result. The front controller emits the status, headers, and body of a successful response Result. It omits the body for `HEAD` requests. A failed HTTP Result or a thrown exception reaches the error boundary, which logs the problem and emits JSON `500` with `{"error":"Something went wrong"}`.

### Request fields

| Key | Value |
| --- | --- |
| `method` | HTTP method from the server, defaulting to `GET`. |
| `path` | Path from the request URI, with the query string removed. |
| `host` | Host header supplied to PHP, or an empty string. |
| `remote_addr` | Remote address reported to PHP, or an empty string. |
| `query_str` | Raw query string without the leading `?`. |
| `query` | PHP's parsed query parameters. Check a value's type before using it because query parameters can be strings or arrays. |
| `body` | The decoded request body. Form fields and JSON objects become `stdClass`, JSON arrays become PHP arrays, and empty bodies and JSON `null` both yield `null`. |
| `is_htmx` | Whether the request has an `HX-Request: true` header. |
| `session` | The session snapshot loaded during request preparation. It is empty in a directly parsed request. |

The request parser in [`lib/http/request.php`](../lib/http/request.php) can also be called directly with `$parseRequest($server, $rawBody, $queryValues)`. Supply the query values explicitly in tests. The front controller handles body size limits, so a direct parser call takes an already available body string.

## Results, validators, and responders

The closures exported by [`lib/result.php`](../lib/result.php) wrap any value in a tagged array.

| Operation | Return value |
| --- | --- |
| `$ok($value)` | `['ok' => true, 'value' => $value]` |
| `$err($error)` | `['ok' => false, 'error' => $error]` |
| `$fold(onOk: $onOk, onErr: $onErr)` | A closure that accepts a Result and passes its value or error to the corresponding callback. |

Check `$result['ok']` before reading `value` or `error`. A value like `false` or `0` can still be a successful Result.

Field validators receive the decoded request body. They expect a JSON object and return the validated field value or a human-readable error string. The factories in [`lib/validator.php`](../lib/validator.php) take a field name and a display label. `stringField($field, $label, $min, $max)` also takes inclusive character bounds. Use `integerField` for PHP integers, `numberField` for finite integers or floats, and `booleanField`, `arrayField`, or `objectField` for the corresponding JSON types. Validators leave field values in their original types.

Every expected HTTP outcome, including a client error such as a validation failure, should return a response Result from a responder. For example, return `$json(400, ['error' => $name['error']])` after a failed name validator. Use `$err($exception)` with a `Throwable` only for an unexpected HTTP failure, or let the exception propagate to the front controller.

| Responder | Arguments | Content type |
| --- | --- | --- |
| `json` | Status, array payload, optional headers | `application/json` |
| `html` | Status, optional string body, optional headers | `text/html` |
| `plain` | Status, optional string body, optional headers | `text/plain` |
| `css` | Status, optional string body, optional headers | `text/css` |

Responders return a successful Result whose `value` is a response array with `status` (integer), `headers` (header names mapped to string values), and `body` (string). The JSON responder can return a failed Result containing a `JsonException` if encoding fails. Return the Result directly so the emitter can send it.

## Sessions

Read session data from `$request['session']` in handlers and guards. For example, `$request['session']['user_id'] ?? null` gives the authenticated user's ID. Request preparation loads the native PHP session after routing and body validation.

To request a session change, import `withChange` from `lib/http/session.php` and attach the change to a response Result.

```php
['withChange' => $withSessionChange] = require __DIR__ . '/../../lib/http/session.php';

return $withSessionChange(
    $response(200, headers: ['HX-Redirect' => '/notes']),
    ['type' => 'login', 'user_id' => $userId]
);
```

The supported changes are `login` with a positive integer `user_id`, and `logout`, which clears the session and rotates its ID. The logout change is available for future handlers. The front controller commits the change before emitting the response. Unexpected failures abort an active session. Native session locking stays in place until the commit so concurrent requests cannot overwrite a stale session snapshot.

Authenticated sessions expire after 30 minutes of inactivity or eight hours from login. Existing sessions receive timestamps on first use. Cookies are session-only, HTTP-only, SameSite Lax, and Secure outside the local PHP development server. Serve deployments over HTTPS. Session ID rotation occurs before authenticated data is stored, so a previous ID cannot access the new authenticated session.

## Add a route with validation and a guard

This example adds `POST /greet`. It reads a name from the JSON body and uses the optional `lang` query parameter to select an English or Spanish greeting. It works without a database connection.

### 1. Create the handler factory

Save this file as `app/handlers/greet.php`.

```php
<?php

['stringField' => $stringField] = require __DIR__ . '/../../lib/validator.php';
['guardDefinition' => $guardDefinition] = require __DIR__ . '/../../lib/http/guard.php';
['json' => $json] = require __DIR__ . '/../../lib/http/response.php';

$validateName = $stringField('name', 'Name', 1, 40);

$requireSupportedLanguage = $guardDefinition(
    static fn(Closure $err, Closure $next): Closure =>
        static function (array $request) use ($json, $next): array {
            $language = $request['query']['lang'] ?? 'en';
            if (!in_array($language, ['en', 'es'], true)) {
                return $json(400, ['error' => 'lang must be en or es']);
            }

            return $next($request);
        },
);

return static fn(Closure $connect, Closure $handlerDefinition): Closure =>
    $handlerDefinition(
        response: 'json',
        handler: static function (Closure $json, array $request) use ($validateName): array {
            $name = $validateName($request['body']);
            if (!$name['ok']) {
                return $json(400, ['error' => $name['error']]);
            }

            $language = $request['query']['lang'] ?? 'en';
            $greeting = $language === 'es' ? 'Hola' : 'Hello';
            return $json(200, ['message' => $greeting . ', ' . $name['value'] . '!']);
        },
        guards: [$requireSupportedLanguage],
    );
```

The factory accepts both dependencies because dispatch supplies them for every route. `$handlerDefinition` passes the selected responder and the request to the handler. `guardDefinition` supplies `$err` and `$next` to the guard's factory. The guard imports its responder directly because it wraps the handler, which is where `$handlerDefinition` injects the selected responder.

### 2. Register the route

In [`app/routes.php`](../app/routes.php), add the factory import above the return statement.

```php
$greet = require __DIR__ . '/handlers/greet.php';
```

Add this entry inside the returned array.

```php
$router['post']('/greet', $greet),
```

### 3. Try the route

Start the local server from the checkout.

```sh
php -S 127.0.0.1:8080 -t public public/index.php
```

From a second terminal, call the route.

```sh
curl -i -H 'Content-Type: application/json' --data '{"name":"Ada"}' 'http://127.0.0.1:8080/greet?lang=es'
```

In PowerShell, use `Invoke-WebRequest`.

```powershell
Invoke-WebRequest -Method Post -ContentType 'application/json' -Body '{"name":"Ada"}' -Uri 'http://127.0.0.1:8080/greet?lang=es'
```

Expect `200` with `{"message":"Hola, Ada!"}`. Change `lang` to `fr` to get a `400` from the guard. Use `{}` with `lang=es` to get a `400` from the name validator. Send a `GET` request to `/greet` to get `405` with `Allow: POST`.

## Use SQLite from a handler

Handlers open the database by calling `$connect()`. Capture `$connect` with `use ($connect)` when the handler needs it. Open the connection after request validation, use PDO prepared statements with bound values, and return a responder Result once the operation succeeds.

The [create-user handler](../app/handlers/add-user.php) shows the whole pattern. It validates `username`, opens a connection, inserts the user with a bound parameter, and returns `201` with the new ID or `409` when the username already exists. The [list-users handler](../app/handlers/get-users.php) shows a read, and the [create-note handler](../app/handlers/add-note.php) reads a user ID from the query string.

The front controller opens SQLite only when a handler calls `$connect()`. The web process uses `DB_PATH`, which must point to an existing absolute SQLite file outside the checkout. Run `php cli migrate production` with the same `DB_PATH` before serving the bundled database-backed routes. The connection factory enables foreign-key enforcement. The migration handles fresh and unversioned bundled schemas, records the schema version in SQLite's `user_version`, and checks foreign keys before committing. See the [database setup and recovery instructions](../README.md#upgrade-and-recover-sqlite).

## Run and extend the tests

From the checkout, run `php tests/run.php`. The runner exits with a nonzero status if a suite fails. To run individual suites, pass their names, for example `php tests/run.php core http`.

- [`tests/core.php`](../tests/core.php) calls framework closures directly to test Results, guard order, validators, and route resolution. A request parser test can pass ordinary server and query arrays.
- [`tests/sqlite.php`](../tests/sqlite.php) uses temporary databases to verify migration, rollback, foreign keys, and snapshot restoration.
- [`tests/http.php`](../tests/http.php) starts PHP's development server on loopback and sends real requests through `public/index.php`. It checks routing errors, body handling, generic failures, and database reads and writes. Follow that pattern when a change depends on emitted status codes, headers, or response bodies.
