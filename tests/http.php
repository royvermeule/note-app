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
    [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', $host, '-t', 'public', 'public/index.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
    $pipes,
    $root,
    $environment,
);
if ($server === false) {
    throw new RuntimeException('Could not start the PHP test server');
}
fclose($pipes[0]);

$send = static function (string $method, string $path, string $body = '', string $type = '') use ($host): array {
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => $type === '' ? [] : ["Content-Type: $type"],
        'content' => $body,
        'ignore_errors' => true,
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
    $same('application/json', $headers['content-type'], 'Home content type');
    $same('{"message":"hello world"}', $body, 'Home body');
    $same(404, $send('GET', '/missing')[0], 'Unknown path through the front controller');
    [$status, $headers] = $send('POST', '/', 'ignored', 'text/plain');
    $same(405, $status, 'Routing resolves method mismatches before body parsing');
    $same('GET', $headers['allow'], 'Allow header');
    [$status, $headers, $body] = $send('HEAD', '/');
    $same(405, $status, 'Unregistered HEAD status');
    $same('', $body, 'HEAD responses have no body');
    $same(400, $send('POST', '/add-user', '{', 'application/json')[0], 'Malformed JSON status');
    $same(415, $send('POST', '/add-user', '{}', 'text/plain')[0], 'Unsupported media type status');
    $same(413, $send('POST', '/add-user', str_repeat(' ', 65537), 'application/json')[0], 'Oversize status');
    $same(200, $send('GET', '/', 'null' . str_repeat(' ', 65532), 'application/json')[0], 'Exact size limit is accepted');
    $chunked = stream_socket_client("tcp://$host", timeout: 3);
    if ($chunked === false) {
        throw new RuntimeException('Could not send chunked test request');
    }
    try {
        stream_set_timeout($chunked, 3);
        fwrite($chunked, "POST /add-user HTTP/1.1\r\nHost: $host\r\nConnection: close\r\n"
            . "Content-Type: application/json\r\nTransfer-Encoding: chunked\r\n\r\n");
        for ($chunk = 0; $chunk < 65; $chunk++) {
            fwrite($chunked, "400\r\n" . str_repeat(' ', 1024) . "\r\n");
        }
        fwrite($chunked, "0\r\n\r\n");
        $same(413, (int) explode(' ', (string) fgets($chunked))[1], 'Body limit without Content-Length');
    } finally {
        fclose($chunked);
    }

    $note = '{"name":"example","description":"An example note"}';
    [$status, $headers, $body] = $send('POST', '/add-note', $note, 'application/json');
    $same(400, $status, 'Missing note user ID is a client error');
    $same('{"error":"user_id is not set"}', $body, 'Missing note user ID message');
    foreach ([$send('GET', '/get-users'), $send('POST', '/add-note?user_id=1', $note, 'application/json')] as $failure) {
        [$status, $headers, $body] = $failure;
        $same(500, $status, 'Failed Result or thrown exception becomes HTTP 500');
        $same('application/json', $headers['content-type'], 'Generic failure content type');
        $same('{"error":"Something went wrong"}', $body, 'Generic failure body');
    }
    $same(2, substr_count(file_get_contents($serverLog), 'DB_PATH must point to an existing SQLite file'),
        'Failed Result and thrown exception are both logged');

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

    [$status, $headers, $body] = $send('POST', '/add-user', '{"username":"example"}', 'application/json');
    $same(201, $status, 'Write on the migrated database. ' . ($status === 201 ? '' : file_get_contents($serverLog)));
    $userId = json_decode($body, true, flags: JSON_THROW_ON_ERROR)['user_id'];
    $same(409, $send('POST', '/add-user', '{"username":"example"}', 'application/json')[0], 'Duplicate user is a client error');
    $same(201, $send('POST', "/add-note?user_id=$userId", $note, 'application/json')[0], 'Create a note for the supplied query user');
    [$status, $headers, $body] = $send('GET', '/get-users');
    $same(200, $status, 'Read on the migrated database');
    $same('example', json_decode($body, true, flags: JSON_THROW_ON_ERROR)['users'][0]['username'], 'Read returns the created user');
} finally {
    proc_terminate($server);
    proc_close($server);
}
