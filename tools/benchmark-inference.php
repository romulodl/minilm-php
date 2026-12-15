<?php

declare(strict_types=1);

use MinilmPhp\Model\MiniLM;

require dirname(__DIR__) . '/vendor/autoload.php';

$batches = [
    ['Hello!'],
    ['How can I reset my password?', 'Café near the station'],
    ['A dog runs.', 'My parcel has not arrived yet.', 'The weather is lovely today.',
        'When the last train left the station, the passengers who had missed it walked down to the river to find a bus that could take them home before midnight.'],
];
$start = hrtime(true);
$model = MiniLM::load(dirname(__DIR__) . '/models/all-minilm-l6-v2');
$load = (hrtime(true) - $start) / 1e6;
$cold = in_array('--cold', $argv, true);
for ($i = 0; $i <= ($cold ? 0 : 10); ++$i) {
    $result = [];
    $times = [];
    $begin = hrtime(true);
    foreach ($batches as $batch) {
        $t = hrtime(true);
        $result[] = $model->embedMany($batch);
        $times[] = (hrtime(true) - $t) / 1e6;
    }
    $ms = (hrtime(true) - $begin) / 1e6;
    if ($cold || $i > 0) {
        echo json_encode([$ms + ($cold ? $load : 0), $load, memory_get_peak_usage(), ...$times,
            hash('sha256', serialize($result))]), PHP_EOL;
    }
}
