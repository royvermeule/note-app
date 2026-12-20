<?php

$isAuthenticatedGuard = require __DIR__ . '/../guards/is-authenticated.php';
['add_note' => $addNote] = require __DIR__ . '/../repositories/note-repository.php';
$noteRow = require __DIR__ . '/../templates/partials/note-row.php';
[
    'validate_name' => $validateName,
    'validate_description' => $validateDescription
] = require __DIR__ . '/../validators/validate-note.php';

return static fn(Closure $connect, Closure $handlerDefinition) => $handlerDefinition(
    response: 'html',
    guards: [
        $isAuthenticatedGuard
    ],
    handler: static function (Closure $response, array $request) use (
        $addNote,
        $connect,
        $noteRow,
        $validateName,
        $validateDescription
    ) {
        $body = $request['body'];
        $userId = $request['session']['user_id'];

        $validateNameResult = $validateName($body);
        if (!$validateNameResult['ok']) {
            return $response(200, $validateNameResult['error']);
        }
        $validateDescriptionResult = $validateDescription($body);
        if (!$validateDescriptionResult['ok']) {
            return $response(200, $validateDescriptionResult['error']);
        }

        $createdAt = date('Y-m-d H:i:s');
        $addNoteResult = $addNote(
            conn: $connect(),
            userId: $userId,
            name: $validateNameResult['value'],
            description: $validateDescriptionResult['value'],
            createdAt: $createdAt
        );

        if (!$addNoteResult['ok']) {
            return $addNoteResult;
        }

        $value = $addNoteResult['value'];
        if ($value['row_count'] === 0) {
            return $response(200, "Note with that name already exists");
        }

        return $response(200, "Note added successfully", headers: [
            'HX-Trigger' => 'refreshNotes'
        ]);
    }
);
