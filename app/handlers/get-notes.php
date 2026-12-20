<?php

$isAuthenticatedGuard = require __DIR__ . '/../guards/is-authenticated.php';

/** @var Closure $noteRow */
$noteRow = require __DIR__ . '/../templates/partials/note-row.php';

['fetch_notes_by_user_id' => $fetchNotesByUserId] = require __DIR__ . '/../repositories/note-repository.php';

return static fn(Closure $connect, Closure $handlerDefinition) => $handlerDefinition(
    response: 'html',
    guards: [
        $isAuthenticatedGuard
    ],
    handler: static function (Closure $response, array $request) use (
        $noteRow,
        $connect,
        $fetchNotesByUserId
    ) {
        $userId = $request['session']['user_id'];
        $order = $request['query']['order'];

        /** @var PDO $conn */
        $conn = $connect();
        $result = $fetchNotesByUserId($conn, $userId, $order);

        if (!$result['ok']) {
            return $result;
        }

        $notes = $result['value'];
        $noteRows = ($notes === []) ? "Can't find any notes" : implode("\n", array_map(
            static fn(array $note) => $noteRow(
                id: $note['id'],
                name: $note['note_name'],
                description: $note['note_description'],
                created: new \DateTime($note['created_at'])->format('Y:m:d H:i:s')
            ),
            $notes
        ));

        $reverseOrder = ($order === 'newest' ? 'oldest' : 'newest');

        $thead = ($noteRows === "Can't find any notes") ? '' : <<<HTML
            <thead>
                <tr>
                    <td>Name</td>
                    <td
                        hx-get="/get-notes?order=$reverseOrder"
                        hx-target="#rowTable"
                        hx-swap="outerHTML"
                        style="cursor: pointer"
                    >Created</td>
                </tr>
            </thead>
            HTML;


        $html = <<<HTML
            <table id="rowTable">
                $thead
                <tbody id="noteRows">$noteRows</tbody>
            </table>
            HTML;

        return $response(200, $html);
    }
);
