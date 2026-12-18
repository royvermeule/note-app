<?php

['json' => $json, 'emit' => $emit] = require __DIR__ . '/../lib/http/response.php';
['start' => $startSession, 'commit' => $commitSession, 'abort' => $abortSession] = require __DIR__ . '/../lib/http/session.php';
$sendBody = ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD';

try {
    $databasePath = require __DIR__ . '/../config/database-path.php';
    $openDatabase = require __DIR__ . '/../config/db.php';
    $connect = static function () use ($openDatabase, $databasePath): PDO {
        $path = getenv('DB_PATH');
        if (PHP_SAPI === 'cli-server' && ($path === false || $path === '')) {
            $loadEnvironment = require __DIR__ . '/../config/environment.php';
            $developmentPath = $loadEnvironment(getenv())['DB_DEV'] ?? '';
            if ($developmentPath === '') {
                throw new RuntimeException('DB_DEV is not configured');
            }

            return $openDatabase($developmentPath, mustExist: true);
        }

        return $openDatabase($databasePath($path, mustExist: true));
    };

    $router = require __DIR__ . '/../lib/http/router.php';
    $dispatch = require __DIR__ . '/../lib/http/dispatch.php';
    $parseRequest = require __DIR__ . '/../lib/http/request.php';
    $decodeBody = require __DIR__ . '/../lib/http/request-body.php';
    $routes = require __DIR__ . '/../app/routes.php';

    $server = $_SERVER;
    $secureCookie = PHP_SAPI !== 'cli-server' || (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off');
    $prepareRequest = static function (array $request, Closure $handler) use (
        $json, $decodeBody, $server, $startSession, $secureCookie
    ): array {
        $maxBytes = 64 * 1024;
        if ((float) ($server['CONTENT_LENGTH'] ?? 0) > $maxBytes) {
            return $json(413, ['error' => 'Request body too large']);
        }

        $rawBody = file_get_contents('php://input', length: $maxBytes + 1);
        if ($rawBody === false) {
            throw new RuntimeException('Could not read the request body');
        }
        if (strlen($rawBody) > $maxBytes) {
            return $json(413, ['error' => 'Request body too large']);
        }

        $body = $decodeBody($server['CONTENT_TYPE'] ?? '', $rawBody);
        if (!$body['ok']) {
            return $json($body['error']['status'], ['error' => $body['error']['message']]);
        }

        $request['body'] = $body['value'];
        $request['session'] = $startSession($secureCookie, time());
        return $handler($request);
    };

    $app = $dispatch($router['router']($routes($router)), $connect, $router['handlerDefinition'], $prepareRequest);
    $outcome = $app($parseRequest($server, '', $_GET)['value']);

    $response = match ($outcome['ok'] ?? null) {
        true => $outcome['value'] ?? throw new UnexpectedValueException('Successful HTTP Result is missing a response'),
        false => throw (($outcome['error'] ?? null) instanceof Throwable
            ? $outcome['error']
            : new UnexpectedValueException('Failed HTTP Result must carry a Throwable')),
        default => throw new UnexpectedValueException('Invalid HTTP Result'),
    };
    $commitSession($response['session_change'] ?? null, time());
    $emit($response, $sendBody);
} catch (Throwable $exception) {
    try {
        $abortSession();
    } catch (Throwable $sessionException) {
        error_log((string) $sessionException);
    }
    error_log((string) $exception);
    $emit($json(500, ['error' => 'Something went wrong'])['value'], $sendBody);
}
