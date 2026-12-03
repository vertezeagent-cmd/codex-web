<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

exit(\CodexWeb\Worker::main($argv));
