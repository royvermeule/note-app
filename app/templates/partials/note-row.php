<?php

return static function (int $id, string $name, string $description, string $created) {
    $escape = static fn(string $value) => htmlspecialchars($value);

    $escapedId = $escape($id);
    $escapedName = $escape($name);
    $escapedDescription = $escape($description);
    $escapedCreated = $escape($created);

    return <<<HTML
<tr>
    <td>
        {$escapedName}
    </td>
    <td>
        {$escapedCreated}
    </td>
    <td>
        <button popovertarget="note-description-$escapedId">
            View
        </button>
        <button
            hx-delete="/delete-note?id=$escapedId"
        >Delete</button>
    </td>
</tr>
<dialog id="note-description-$escapedId" popover>
    <p>$escapedDescription</p>
    <button  popovertargetaction="hide">Close</button>
</dialog>
HTML;

};
