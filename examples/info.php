<?php

// this simple example displays system wide information from Docker as a simple JSON

require __DIR__ . '/../vendor/autoload.php';

$docker = new Clue\React\Docker\Client();

$docker->info()->then(function ($info) {
    echo json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}, function (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
});
