<?php

$httpDatabase = $temporary . '/http.sqlite';
$address = stream_socket_server('tcp://127.0.0.1:0');
if ($address === false) {
    throw new RuntimeException('Could not reserve a port for the PHP test server');
}
$host = stream_socket_get_name($address, false);
fclose($address);

$serverLog = $temporary . '/server.log';
$environment = array_replace(getenv(), ['DB_PATH' => $httpDatabase]);
$server = proc_open(
    [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', "session.save_path=$temporary",
        '-d', 'session.name=PHPSESSID', '-d', 'session.save_handler=files', '-d', 'session.serialize_handler=php',
        '-S', $host, '-t', 'public', 'public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
    $pipes,
    $root,
    $environment,
);
if ($server === false) {
    throw new RuntimeException('Could not start the PHP test server');
}
fclose($pipes[0]);

$send = static function (string $method, string $path, string $body = '', string $type = '', array $headers = []) use ($host): array {
    if ($type !== '') {
        $headers[] = "Content-Type: $type";
    }
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => $headers,
        'content' => $body,
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 3,
    ]]);
    $stream = fopen("http://$host$path", 'r', false, $context);
    if ($stream === false) {
        throw new RuntimeException("HTTP request failed: $method $path");
    }

    $metadata = stream_get_meta_data($stream);
    $body = stream_get_contents($stream);
    fclose($stream);
    $headerLines = $metadata['wrapper_data'];
    $statusLine = array_shift($headerLines);
    $headers = [];
    foreach ($headerLines as $header) {
        [$name, $value] = explode(':', $header, 2);
        $headers[strtolower($name)] = trim($value);
    }

    return [(int) explode(' ', $statusLine)[1], $headers, $body];
};

try {
    $ready = false;
    for ($attempt = 0; $attempt < 50; $attempt++) {
        $connection = @stream_socket_client("tcp://$host", timeout: 0.1);
        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }
        usleep(100_000);
    }
    if (!$ready) {
        throw new RuntimeException('PHP test server did not start. ' . file_get_contents($serverLog));
    }

    [$status, $headers, $body] = $send('GET', '/');
    $same(200, $status, 'Home status');
    $same('text/html', explode(';', $headers['content-type'], 2)[0], 'Home content type');
    $same(true, str_contains($body, 'hx-post="/login"'), 'Home contains the login form');
    $same(true, str_contains($headers['set-cookie'], 'HttpOnly'), 'Session cookie is HTTP-only');
    $same(true, str_contains($headers['set-cookie'], 'SameSite=Lax'), 'Session cookie has SameSite protection');
    $guestCookie = explode(';', $headers['set-cookie'], 2)[0];
    $guestHeaders = ["Cookie: $guestCookie"];
    $same(404, $send('GET', '/missing')[0], 'Unknown path through the front controller');
    [$status, $headers] = $send('POST', '/', 'ignored', 'text/plain');
    $same(405, $status, 'Routing resolves method mismatches before body parsing');
    $same('GET', $headers['allow'], 'Allow header');
    [$status, $headers, $body] = $send('HEAD', '/');
    $same(405, $status, 'Unregistered HEAD status');
    $same('', $body, 'HEAD responses have no body');
    $same(400, $send('POST', '/login', '{', 'application/json')[0], 'Malformed JSON status');
    $same(415, $send('POST', '/login', '{}', 'text/plain')[0], 'Unsupported media type status');
    $same(413, $send('POST', '/login', str_repeat(' ', 65537), 'application/json')[0], 'Oversize status');
    $same(200, $send('GET', '/', 'null' . str_repeat(' ', 65532), 'application/json')[0], 'Exact size limit is accepted');
    $chunked = stream_socket_client("tcp://$host", timeout: 3);
    if ($chunked === false) {
        throw new RuntimeException('Could not send chunked test request');
    }
    try {
        stream_set_timeout($chunked, 3);
        fwrite($chunked, "POST /login HTTP/1.1\r\nHost: $host\r\nConnection: close\r\n"
            . "Content-Type: application/json\r\nTransfer-Encoding: chunked\r\n\r\n");
        for ($chunk = 0; $chunk < 65; $chunk++) {
            fwrite($chunked, "400\r\n" . str_repeat(' ', 1024) . "\r\n");
        }
        fwrite($chunked, "0\r\n\r\n");
        $same(413, (int) explode(' ', (string) fgets($chunked))[1], 'Body limit without Content-Length');
    } finally {
        fclose($chunked);
    }

    $credentials = 'username=example&password=example-password';
    $formType = 'application/x-www-form-urlencoded';
    foreach ([$send('POST', '/login', $credentials, $formType, $guestHeaders),
        $send('POST', '/register', $credentials . '&password_confirm=example-password', $formType, $guestHeaders)] as $failure) {
        [$status, $headers, $body] = $failure;
        $same(500, $status, 'Failed Result or thrown exception becomes HTTP 500');
        $same('application/json', $headers['content-type'], 'Generic failure content type');
        $same('{"error":"Something went wrong"}', $body, 'Generic failure body');
    }
    $same(2, substr_count(file_get_contents($serverLog), 'DB_PATH must point to an existing SQLite file'),
        'Database failures are logged');

    $cli = proc_open(
        [PHP_BINARY, 'cli', 'migrate', 'production'],
        [1 => ['pipe', 'w'], 2 => ['file', $serverLog, 'a']],
        $cliPipes,
        $root,
        $environment,
    );
    if ($cli === false) {
        throw new RuntimeException('Could not start the SQLite migration command');
    }
    $migrationOutput = stream_get_contents($cliPipes[1]);
    fclose($cliPipes[1]);
    $same(0, proc_close($cli), 'Production migration command exit status');
    $same("Migrated DB_PATH.\n", str_replace("\r\n", "\n", $migrationOutput), 'Production migration command output');

    [$status, $headers, $body] = $send('POST', '/register', $credentials . '&password_confirm=example-password', $formType, $guestHeaders);
    $same(200, $status, 'Register on migrated database');
    $same('/', $headers['hx-redirect'], 'Registration redirects to login');
    $same('Username already exists', $send('POST', '/register', $credentials . '&password_confirm=example-password', $formType, $guestHeaders)[2], 'Duplicate registration is rejected');

    [$status, $headers] = $send('GET', '/notes', headers: $guestHeaders);
    $same(302, $status, 'Anonymous session cannot access notes');
    $same('/', $headers['location'], 'Anonymous session redirects to login');
    [$status, $headers] = $send('GET', '/notes', headers: [...$guestHeaders, 'HX-Request: true']);
    $same(200, $status, 'HTMX guest redirect status');
    $same('/', $headers['hx-redirect'], 'HTMX guest redirect header');

    [$status, $headers, $body] = $send('POST', '/login', 'username=example&password=wrong-password', $formType, $guestHeaders);
    $same('Invalid username or password', $body, 'Incorrect credentials rejected');
    $same(false, isset($headers['hx-redirect']), 'Incorrect credentials do not trigger login');
    $same(302, $send('GET', '/notes', headers: $guestHeaders)[0], 'Failed login leaves the old session anonymous');

    [$status, $headers] = $send('POST', '/login', $credentials, $formType, $guestHeaders);
    $same(200, $status, 'Valid credentials authenticate');
    $same('/notes', $headers['hx-redirect'], 'Successful login redirects to notes');
    $authenticatedCookie = explode(';', $headers['set-cookie'], 2)[0];
    $same(false, $guestCookie === $authenticatedCookie, 'Login rotates the session ID');
    $authenticatedHeaders = ["Cookie: $authenticatedCookie"];
    $same(302, $send('GET', '/notes', headers: $guestHeaders)[0], 'Old session ID remains anonymous after login');
    [$status, $headers, $body] = $send('GET', '/notes', headers: $authenticatedHeaders);
    $same(200, $status, 'Authenticated session persists across requests');
    $same(true, str_contains($body, 'Your notes'), 'Authenticated user reaches notes');
    $same('/notes', $send('GET', '/', headers: $authenticatedHeaders)[1]['location'], 'Authenticated user is redirected away from login');

    $sessionId = explode('=', $authenticatedCookie, 2)[1];
    $expiredAt = time() - 1800;
    file_put_contents($temporary . '/sess_' . $sessionId,
        "user_id|i:1;_authenticated_at|i:$expiredAt;_last_activity_at|i:$expiredAt;");
    $same(302, $send('GET', '/notes', headers: $authenticatedHeaders)[0], 'Expired session cannot access notes');
    $same(302, $send('GET', '/notes', headers: $authenticatedHeaders)[0], 'Expiration persists across requests');

    [$status, $headers] = $send('GET', '/', headers: ['Cookie: PHPSESSID=uninitialized-session-id']);
    $same(200, $status, 'Unknown session ID gets a guest response');
    $same(false, str_starts_with($headers['set-cookie'], 'PHPSESSID=uninitialized-session-id;'), 'Strict mode rejects unknown session IDs');
} finally {
    proc_terminate($server);
    proc_close($server);
}
