<?php

$isAuthenticatedGuard = require __DIR__ . '/../guards/is-authenticated.php';
['delete_note' => $deleteNote] = require __DIR__ . '/../repositories/note-repository.php';

return fn (Closure $connect, Closure $handlerDefinition) => $handlerDefinition(
    response: 'html',
    guards: [
        $isAuthenticatedGuard
    ],
    handler: static function (Closure $response, array $request) use (
        $connect,
        $deleteNote
    ) {
        $noteId = $request['query']['id'];
        $userId = $request['session']['user_id'];

        $result = $deleteNote(
            conn: $connect(),
            noteId: $noteId,
            userId: $userId
        );

        if (!$result['ok']) {
            return $result;
        }

        return $response(200, headers: [
            'HX-Trigger' => 'refreshNotes'
        ]);
    }
);
