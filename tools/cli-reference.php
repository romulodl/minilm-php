<?php

declare(strict_types=1);

require 'vendor/autoload.php';
ini_set('serialize_precision', '-1');
$model = MinilmPhp\Model\MiniLM::load('models/all-minilm-l6-v2');
while (($line = fgets(STDIN)) !== false) {
    echo json_encode($model->embed(rtrim($line, "\r\n")), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), "\n";
}
