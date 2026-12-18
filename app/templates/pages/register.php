<?php

return static function (array $data): string {
    return <<<HTML
    <main>
        <form hx-post="/register" hx-target="#response">
            <div id="response"></div>
            <label>
                Username
                <input type="text" name="username">
            </label>
            <label>
                Password
                <input type="password" name="password">
            </label>
            <label>
                Confirm your password
                <input type="password" name="password_confirm">
            </label>
            <button type="submit">Register</button>
        </form>
    </main>
    HTML;
};
