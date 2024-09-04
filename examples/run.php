<?php

// this example shows how to run a command in a new container, similar to `docker run --rm`.
// demonstrates creating, starting, waiting for and removing a container and dumping its output,
// while the program keeps doing other things as long as the container is running
//
// $ php examples/run.php alpine:latest sh -c 'sleep 2 && echo hello world'

use React\EventLoop\Loop;
use function React\Async\await;

require __DIR__ . '/../vendor/autoload.php';

$image = $argv[1] ?? 'alpine:latest';
$cmd = array_slice($argv, 2) ?: ['sh', '-c', 'sleep 2 && echo hello world'];
echo 'Running "' . implode(' ', $cmd) . '" in image "' . $image . '" (pass image:tag and command as arguments to this example)' . PHP_EOL;

$docker = new Clue\React\Docker\Client();

// pull image unless it is already available, just like `docker run` does
try {
    await($docker->imageInspect($image));
} catch (Exception $e) {
    await($docker->imageCreate($image));
}

$container = await($docker->containerCreate([
    'Image' => $image,
    'Cmd' => $cmd
]));

// keep doing other things while the container runs in the background
$start = microtime(true);
$timer = Loop::addPeriodicTimer(0.5, function () use ($start) {
    echo 'Still running after ' . round(microtime(true) - $start, 1) . 's' . PHP_EOL;
});

try {
    await($docker->containerStart($container['Id']));
    $result = await($docker->containerWait($container['Id']));

    echo await($docker->containerLogs($container['Id']));
    echo 'Container exited with code ' . $result['StatusCode'] . PHP_EOL;
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
}

// remove container when done, just like `docker run --rm` does
Loop::cancelTimer($timer);
await($docker->containerRemove($container['Id'], false, true));
