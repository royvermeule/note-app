<?php

['ok' => $ok, 'err' => $err, 'fold' => $fold] = require $root . '/lib/result.php';
$unwrap = $fold(
    onOk: static fn(mixed $value): array => ['value', $value],
    onErr: static fn(mixed $error): array => ['error', $error],
);
$same(['value', false], $unwrap($ok(false)), 'Fold preserves false values');
$same(['error', 'invalid'], $unwrap($err('invalid')), 'Fold passes validator errors through');

['json' => $json, 'html' => $html] = require $root . '/lib/http/response.php';
$same($ok(['status' => 202, 'headers' => ['Content-Type' => 'text/html'], 'body' => '<p>OK</p>']),
    $html(202, '<p>OK</p>'), 'HTML responder');
$same(true, $json(200, [INF])['error'] instanceof JsonException, 'JSON encoding failures carry a Throwable');

['guardDefinition' => $guardDefinition, 'applyGuards' => $applyGuards] = require $root . '/lib/http/guard.php';
$guardOrder = [];
$recordGuard = static function (string $name) use ($guardDefinition, &$guardOrder): Closure {
    return $guardDefinition(static function (Closure $err, Closure $next) use (&$guardOrder, $name): Closure {
        return static function (array $request) use (&$guardOrder, $name, $next): array {
            $guardOrder[] = $name;
            return $next($request);
        };
    });
};
$handler = static function (array $request) use (&$guardOrder, $json): array {
    $guardOrder[] = 'handler';
    return $json(200, []);
};
$same(200, $applyGuards([$recordGuard('first'), $recordGuard('second')], $handler)([])['value']['status'],
    'Guards pass the handler response through');
$same(['first', 'second', 'handler'], $guardOrder, 'Guards run in declaration order');
$guardOrder = [];
$deny = $guardDefinition(static fn(Closure $err, Closure $next): Closure => static fn(): array => $json(403, []));
$same(403, $applyGuards([$recordGuard('first'), $deny, $recordGuard('second')], $handler)([])['value']['status'],
    'A guard can return a client error');
$same(['first'], $guardOrder, 'Guard short-circuit skips later guards and the handler');

$validators = require $root . '/lib/validator.php';
$string = $validators['stringField']('value', 'Value', 2, 2);
$unicode = "\u{E9}\u{1F642}";
$same($ok($unicode), $string((object) ['value' => $unicode]), 'String bounds count Unicode characters');
$same($err('Value must be between 2 and 2 characters'), $string((object) ['value' => 'x']), 'String bounds');
$same($err('Value must be a string'), $string(['value' => 'xx']), 'Body fields require a JSON object');
foreach (['integerField' => 0, 'numberField' => 0.5, 'booleanField' => false, 'arrayField' => [], 'objectField' => new stdClass()] as $validator => $value) {
    $validate = $validators[$validator]('value', 'Value');
    $same($ok($value), $validate((object) ['value' => $value]), "$validator accepts its type");
    $same(false, $validate((object) ['value' => 'wrong type'])['ok'], "$validator rejects strings");
}
$same(false, $validators['numberField']('value', 'Value')((object) ['value' => INF])['ok'], 'Numbers must be finite');

$parseRequest = require $root . '/lib/http/request.php';
$request = $parseRequest(
    ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/items?filter=a%20b', 'CONTENT_TYPE' => 'Application/Vnd.Funcy+Json; charset=UTF-8'],
    '{"name":"test"}',
    ['filter' => 'a b'],
)['value'];
$same('/items', $request['path'], 'Request strips the query from the path');
$same('filter=a%20b', $request['query_str'], 'Request preserves the raw query');
$same(['filter' => 'a b'], $request['query'], 'Request uses its explicit query argument');
$same('test', $request['body']->name, 'Vendor JSON bodies are decoded');
$same(null, $parseRequest([], '')['value']['body'], 'An empty body becomes null');
$same([], $parseRequest([], '')['value']['session'], 'Parsed requests have an empty session until prepared');
$same(true, $parseRequest(['HTTP_HX_REQUEST' => 'true'], '')['value']['is_htmx'], 'HTMX information is an explicit request field');

['withChange' => $withSessionChange, 'refresh' => $refreshSession] = require $root . '/lib/http/session.php';
$loginChange = ['type' => 'login', 'user_id' => 7];
$loginResponse = $html(200);
$same($loginChange, $withSessionChange($loginResponse, $loginChange)['value']['session_change'], 'Session changes are attached to a response');
$same(false, isset($loginResponse['value']['session_change']), 'The original response is unchanged');
$same($err('failed'), $withSessionChange($err('failed'), $loginChange), 'A failed Result cannot carry a session change');
$same(['user_id' => 7, '_authenticated_at' => 100, '_last_activity_at' => 100],
    $refreshSession(['user_id' => 7], 100), 'Existing sessions receive authentication timestamps');
$same([], $refreshSession(['user_id' => 7, '_authenticated_at' => 100, '_last_activity_at' => 100], 1900), 'Idle sessions expire');
$same([], $refreshSession(['user_id' => 7, '_authenticated_at' => 100, '_last_activity_at' => 28899], 28900), 'Absolute session lifetime expires despite activity');
$same(['user_id' => 7, '_authenticated_at' => 100, '_last_activity_at' => 200],
    $refreshSession(['user_id' => 7, '_authenticated_at' => 100, '_last_activity_at' => 100], 200), 'Activity refreshes only the idle timestamp');

$authenticatedGuard = require $root . '/app/guards/is-authenticated.php';
$guestGuard = require $root . '/app/guards/is-guest.php';
$next = static fn(array $request): array => $html(200, 'continued');
$guestRequest = ['session' => [], 'is_htmx' => false];
$authenticatedRequest = ['session' => ['user_id' => 7], 'is_htmx' => true];
$same('/', $authenticatedGuard($next)($guestRequest)['value']['headers']['Location'], 'Guest is redirected from protected route');
$same('continued', $authenticatedGuard($next)($authenticatedRequest)['value']['body'], 'Authenticated request passes guard');
$same('/notes', $guestGuard($next)($authenticatedRequest)['value']['headers']['HX-Redirect'], 'Authenticated HTMX request is redirected from guest route');
$same('continued', $guestGuard($next)($guestRequest)['value']['body'], 'Guest request passes guest guard');

$formRequest = $parseRequest(
    ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/register', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8'],
    'username=sample%2Buser&password=sample+%26+phrase',
)['value'];
$same(['username' => 'sample+user', 'password' => 'sample & phrase'], (array) $formRequest['body'],
    'URL-encoded forms decode to an object on any route');

$router = require $root . '/lib/http/router.php';
$factory = static fn(): Closure => $handler;
$routes = [$router['get']('/items', $factory), $router['post']('/items', $factory), $router['get']('/items', $factory)];
$same($ok($factory), $router['resolve']($routes, $request), 'Router returns the matched factory');
$same(404, $router['resolve']($routes, ['method' => 'GET', 'path' => '/missing'])['error']['status'], 'Unknown route');
$same($err(['status' => 405, 'message' => 'Method not allowed', 'headers' => ['Allow' => 'GET, POST']]),
    $router['resolve']($routes, ['method' => 'PUT', 'path' => '/items']), 'Method mismatch lists unique allowed methods');
