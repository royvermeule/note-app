<?php

['stringField' => $stringField] = require __DIR__ . '/../../lib/validator.php';

return [
    'validateUsername' => $stringField('username', 'Username', 5, 12),
    'validatePassword' => $stringField('password', 'Password', 8, 60)
];
