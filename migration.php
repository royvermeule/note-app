<?php

$argv = [__FILE__, 'migrate', ...array_slice($argv ?? [], 1)];
require __DIR__ . '/cli';
