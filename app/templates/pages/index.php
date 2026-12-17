<?php

return static function (array $data): string {
    return <<<HTML
        <main>
            <h1>
                Greetings {$data['name']}
            </h1>
        </main>
    HTML;
};
