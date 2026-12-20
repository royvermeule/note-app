<?php

return static function (array $data): string {
    return <<<HTML
<main>
    <p>your notes:</p>
    <button popovertarget="add-note-form">
        Add note
    </button>
    <dialog id="add-note-form" popover>
        <p>Add a new note</p>
        <form
            hx-post="/add-note"
            hx-target="#response"
            hx-on::after-request="if(event.detail.successful) this.closest('[popover]').hidePopover()"
        >
            <div id="response"></div>
            <label>
                <input type="text" name="name">
            </label>
            <label>
                <textarea name="description" cols="30" rows="10"></textarea>
            </label>
            <button type="submit">Save</button>
            <button
                type="button"
                popovertarget="add-note-form"
                popovertargetaction="hide"
            >
                Close
            </button>
        </form>
    </dialog>
    <div
        hx-get="/get-notes?order=newest" 
        hx-trigger="load, refreshNotes from:body"
        hx-swap="innerHTML"
    ></div>
</main>
HTML;

};