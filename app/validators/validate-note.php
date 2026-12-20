<?php

['stringField' => $stringField] = require __DIR__ . '/../../lib/validator.php';

return [
    'validate_name' => $stringField('name', 'Note name', 1, 20),
    'validate_description' => $stringField('description', 'Note description', 12, 400),
];
