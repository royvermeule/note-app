<?php

return static function (array $data): string {
    return <<<HTML
    <main>
        <form hx-post="/login" hx-target="#response">
            <div id="response"></div>
            <label>
                Username
                <input type="text" name="username">
            </label>
            <label>
                Password
                <input type="password" name="password">
            </label>
            <button type="submit">Login</button>
        </form>
    </main>
    HTML;
};
