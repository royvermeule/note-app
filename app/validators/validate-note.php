<?php

['stringField' => $stringField] = require __DIR__ . '/../../lib/validator.php';

return [
    'validateName' => $stringField('name', 'Note name', 1, 20),
    'validateDescription' => $stringField('description', 'Note description', 12, 400),
];
