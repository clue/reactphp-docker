<?php

// this simple example executes a "sleep 2" within the given running container

require __DIR__ . '/../vendor/autoload.php';

$container = 'asd';
//$cmd = array('echo', 'hello world');
//$cmd = array('sleep', '2');
$cmd = array('sh', '-c', 'echo -n hello && sleep 1 && echo world && sleep 1 && env');
//$cmd = array('cat', 'invalid-path');

if (isset($argv[1])) {
    $container = $argv[1];
    $cmd = array_slice($argv, 2);
}

$docker = new Clue\React\Docker\Client();

$docker->execCreate($container, $cmd)->then(function ($info) use ($docker) {
    echo 'Created with info: ' . json_encode($info) . PHP_EOL;

    return $docker->execInspect($info['Id']);
})->then(function ($info) use ($docker) {
    echo 'Inspected after creation: ' . json_encode($info, JSON_PRETTY_PRINT) . PHP_EOL;

    return $docker->execStart($info['ID'])->then(function ($out) use ($docker, $info) {
        echo 'Starting returned: ';
        var_dump($out);

        return $docker->execInspect($info['ID']);
    });
})->then(function ($info) {
    echo 'Inspected after execution: ' . json_encode($info, JSON_PRETTY_PRINT) . PHP_EOL;
}, function (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
});
