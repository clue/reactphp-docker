# clue/reactphp-docker

[![CI status](https://github.com/clue/reactphp-docker/actions/workflows/ci.yml/badge.svg)](https://github.com/clue/reactphp-docker/actions)
[![code coverage](https://img.shields.io/badge/code%20coverage-100%25-success)](#tests)
[![installs on Packagist](https://img.shields.io/packagist/dt/clue/docker-react?color=blue&label=installs%20on%20Packagist)](https://packagist.org/packages/clue/docker-react)

Async, event-driven access to the [Docker Engine API](https://docs.docker.com/develop/sdk/), built on top of [ReactPHP](https://reactphp.org/).

[Docker](https://www.docker.com/) is a popular open source platform
to run and share applications within isolated, lightweight containers.
The [Docker Engine API](https://docs.docker.com/develop/sdk/)
allows you to control and monitor your containers and images.
Among others, it can be used to list existing images, download new images,
execute arbitrary commands within isolated containers, stop running containers and much more.
This lightweight library provides an efficient way to work with the Docker Engine API
from within PHP. It enables you to work with its images and containers or use
its event-driven model to react to changes and events happening.

* **Async execution of Actions** -
  Send any number of actions (commands) to your Docker daemon in parallel and
  process their responses as soon as results come in.
  The Promise-based design provides a *sane* interface to working with out of order responses.
* **Lightweight, SOLID design** -
  Provides a thin abstraction that is [*just good enough*](https://en.wikipedia.org/wiki/Principle_of_good_enough)
  and does not get in your way.
  This library is merely a very thin wrapper around the [Docker Engine API](https://docs.docker.com/develop/sdk/).
* **Good test coverage** -
  Comes with an automated tests suite and is regularly tested in the *real world*.

**Table of contents**

* [Support us](#support-us)
* [Quickstart example](#quickstart-example)
* [Usage](#usage)
    * [Client](#client)
        * [Commands](#commands)
        * [Promises](#promises)
        * [Blocking](#blocking)
        * [Command streaming](#command-streaming)
        * [TAR streaming](#tar-streaming)
        * [JSON streaming](#json-streaming)
* [Install](#install)
* [Tests](#tests)
* [License](#license)

## Support us

I maintain an ecosystem of open-source projects that have been downloaded
hundreds of millions of times and are actively maintained and continuously
improved. If you find any of these projects useful, please consider
[becoming a sponsor on GitHub](https://github.com/sponsors/clue). Your support
helps ensure long-term maintenance and continued development. Thank you! 🚀

## Quickstart example

Once [installed](#install) together with [reactphp/async](https://github.com/reactphp/async),
you can use the following code to run a command in a new container on your local
Docker daemon, similar to `docker run --rm alpine echo hello world`:

```php
<?php

use function React\Async\await;

require __DIR__ . '/vendor/autoload.php';

$docker = new Clue\React\Docker\Client();

// pull image unless it is already available, just like `docker run` does
try {
    await($docker->imageInspect('alpine:latest'));
} catch (Exception $e) {
    await($docker->imageCreate('alpine:latest'));
}

$container = await($docker->containerCreate([
    'Image' => 'alpine:latest',
    'Cmd' => ['echo', 'hello world']
]));

await($docker->containerStart($container['Id']));
await($docker->containerWait($container['Id']));

echo await($docker->containerLogs($container['Id']));
await($docker->containerRemove($container['Id']));
```

See also the [examples](examples/), such as how to keep doing other things
while [running a container in the background](examples/run.php).

## Usage

### Client

The `Client` is responsible for assembling and sending HTTP requests to the Docker Engine API.

```php
$docker = new Clue\React\Docker\Client();
```

This class takes an optional `LoopInterface|null $loop` parameter that can be used to
pass the event loop instance to use for this object. You can use a `null` value
here in order to use the [default loop](https://github.com/reactphp/event-loop#loop).
This value SHOULD NOT be given unless you're sure you want to explicitly use a
given event loop instance.

If your Docker Engine API is not accessible using the default `unix:///var/run/docker.sock`
Unix domain socket path, you may optionally pass an explicit URL like this:

```php
// explicitly use given UNIX socket path
$docker = new Clue\React\Docker\Client(null, 'unix:///var/run/docker.sock');

// or connect via TCP/IP to a remote Docker Engine API
$docker = new Clue\React\Docker\Client(null, 'http://10.0.0.2:8000/');
```

#### Commands

All public methods on the `Client` resemble the API described in the [Docker Engine API documentation](https://docs.docker.com/develop/sdk/) like this:

```php
$docker->containerList($all, $size);
$docker->containerCreate($config, $name);
$docker->containerStart($container);
$docker->containerWait($container, $condition);
$docker->containerLogs($container, $follow, $stdout, $stderr, $since, $timestamps, $tail);
$docker->containerKill($container, $signal);
$docker->containerRemove($container, $v, $force);

$docker->imageList($all);
$docker->imageSearch($term);
$docker->imageInspect($image);
$docker->imageCreate($fromImage, $fromSrc, $repo, $tag, $registry, $registryAuth);

$docker->info();
$docker->version();

// many, many more…
```

Listing all available commands is out of scope here, please refer to the
[Docker Engine API documentation](https://docs.docker.com/develop/sdk/)
or the [class outline](src/Client.php).

Each of these commands supports async operation and either *resolves* with its *results*
or *rejects* with an `Exception`.
Please see the following section about [promises](#promises) for more details.

#### Promises

Sending requests is async (non-blocking), so you can actually send multiple requests in parallel.
Docker will respond to each request with a response message, the order is not guaranteed.
Sending requests uses a [Promise](https://github.com/reactphp/promise)-based
interface that makes it easy to react to when a command is completed
(i.e. either successfully fulfilled or rejected with an error):

```php
$docker->version()->then(
    function ($result) {
        var_dump('Result received', $result);
    },
    function (Exception $e) {
        echo 'Error: ' . $e->getMessage() . PHP_EOL;
    }
);
```

If this looks strange to you, you can also use the more traditional [blocking API](#blocking).

#### Blocking

As stated above, this library provides you a powerful, async API by default.

You can also integrate this into your traditional, blocking environment by using
[reactphp/async](https://github.com/reactphp/async). This allows you to simply
await commands on the client like this:

```php
use function React\Async\await;

$docker = new Clue\React\Docker\Client();

$promise = $docker->imageInspect('alpine');

try {
    $results = await($promise);
    // results successfully received
} catch (Exception $e) {
    // an error occurred while performing the request
}
```

Similarly, you can also process multiple commands concurrently and await an array of results:

```php
use function React\Async\await;
use function React\Promise\all;

$promises = array(
    $docker->imageInspect('alpine'),
    $docker->imageInspect('ubuntu'),
);

$inspections = await(all($promises));
```

This is made possible thanks to fibers available in PHP 8.1+ and our
compatibility API that also works on all supported PHP versions.
Please refer to [reactphp/async](https://github.com/reactphp/async#readme) for more details.

#### Command streaming

The following API endpoints resolve with a buffered string of the command output
(STDOUT and/or STDERR):

```php
$docker->containerAttach($container);
$docker->containerLogs($container);
$docker->execStart($exec);
```

Keep in mind that this means the whole string has to be kept in memory.
If you want to access the individual output chunks as they happen or
for bigger command outputs, it's usually a better idea to use a streaming
approach.

This works for (any number of) commands of arbitrary sizes.
The following API endpoints complement the default Promise-based API and return
a [`Stream`](https://github.com/reactphp/stream) instance instead:

```php
$stream = $docker->containerAttachStream($container);
$stream = $docker->containerLogsStream($container);
$stream = $docker->execStartStream($exec);
```

The resulting stream is a well-behaving readable stream that will emit
the normal stream events:

```php
$stream = $docker->execStartStream($exec, $tty);

$stream->on('data', function ($data) {
    // data will be emitted in multiple chunk
    echo $data;
});

$stream->on('error', function (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
});

$stream->on('close', function () {
    // the stream just ended, this could(?) be a good thing
    echo 'Ended' . PHP_EOL;
});
```

Note that by default the output of both STDOUT and STDERR will be emitted
as normal `data` events. You can optionally pass a custom event name which
will be used to emit STDERR data so that it can be handled separately.
Note that the normal streaming primitives likely do not know about this
event, so special care may have to be taken.
Also note that this option has no effect if you execute with a TTY.

```php
$stream = $docker->execStartStream($exec, $tty, 'stderr');

$stream->on('data', function ($data) {
    echo 'STDOUT data: ' . $data;
});

$stream->on('stderr', function ($data) {
    echo 'STDERR data: ' . $data;
});
```

See also the [streaming exec example](examples/exec-stream.php) and the [exec benchmark example](examples/benchmark-exec.php).

The TTY mode should be set depending on whether your command needs a TTY
or not. Note that toggling the TTY mode affects how/whether you can access
the STDERR stream and also has a significant impact on performance for
larger streams (relevant for hundreds of megabytes and more). See also the TTY
mode on the `execStart*()` call.

Running the provided benchmark example on a range of systems, it suggests that
this library can process several gigabytes per second and may in fact outperform
the Docker client and seems to be limited only by the Docker Engine implementation.
Instead of posting more details here, you're encouraged to re-run the benchmarks
yourself and see for yourself.
The key takeway here is: *PHP is faster than you probably thought*.

#### TAR streaming

The following API endpoints resolve with a string in the [TAR file format](https://en.wikipedia.org/wiki/Tar_%28computing%29):

```php
$docker->containerExport($container);
$docker->containerArchive($container, $path);
```

Keep in mind that this means the whole string has to be kept in memory.
This is easy to get started and works reasonably well for smaller files/containers.

For bigger containers it's usually a better idea to use a streaming approach,
where only small chunks have to be kept in memory.
This works for (any number of) files of arbitrary sizes.
The following API endpoints complement the default Promise-based API and return
a [`Stream`](https://github.com/reactphp/stream) instance instead:

```php
$stream = $docker->containerExportStream($image);
$stream = $docker->containerArchiveStream($container, $path);
```

Accessing individual files in the TAR file format string or stream is out of scope
for this library.
Several libraries are available, one that is known to work is [clue/reactphp-tar](https://github.com/clue/reactphp-tar).

See also the [archive example](examples/archive.php) and the [export example](examples/export.php).

#### JSON streaming

The following API endpoints take advantage of [JSON streaming](https://en.wikipedia.org/wiki/JSON_Streaming):

```php
$docker->imageCreate();
$docker->imagePush();
$docker->events();
```

What this means is that these endpoints actually emit any number of progress
events (individual JSON objects).
At the HTTP level, a common response message could look like this:

```
HTTP/1.1 200 OK
Content-Type: application/json

{"status":"loading","current":1,"total":10}
{"status":"loading","current":2,"total":10}
…
{"status":"loading","current":10,"total":10}
{"status":"done","total":10}
```

The user-facing API hides this fact by resolving with an array of all individual
progress events once the stream ends:

```php
$docker->imageCreate('clue/streamripper')->then(
    function (array $data) {
        // $data is an array of *all* elements in the JSON stream
        var_dump($data);
    },
    function (Exception $e) {
        // an error occurred (possibly after receiving *some* elements)
        echo 'Error: ' . $e->getMessage() . PHP_EOL;
    }
);
```

Keep in mind that due to resolving with an array of all progress events,
this API has to keep all event objects in memory until the Promise resolves.
This is easy to get started and usually works reasonably well for the above
API endpoints.

If you're dealing with lots of concurrent requests (100+) or 
if you want to access the individual progress events as they happen, you
should consider using a streaming approach instead,
where only individual progress event objects have to be kept in memory.
The following API endpoints complement the default Promise-based API and return
a [`Stream`](https://github.com/reactphp/stream) instance instead:
     
```php
$stream = $docker->imageCreateStream();
$stream = $docker->imagePushStream();
$stream = $docker->eventsStream();
$stream = $docker->containerStatsStream($container);
```

The resulting stream will emit the following events:

* `data`:  for *each* element in the update stream
* `error`: once if an error occurs, will close() stream then
  * Will emit a `RuntimeException` if an individual progress message contains an error message
    or any other `Exception` in case of an transport error, like invalid request etc.
* `close`: once the stream ends (either finished or after "error")

```php
$stream = $docker->imageCreateStream('clue/redis-benchmark');

$stream->on('data', function (array $data) {
    // data will be emitted for *each* complete element in the JSON stream
    echo $data['status'] . PHP_EOL;
});

$stream->on('error', function (Exception $e) {
    echo 'Error: ' . $e->getMessage() . PHP_EOL;
});

$stream->on('close', function () {
    // the JSON stream just ended, this could(?) be a good thing
    echo 'Ended' . PHP_EOL;
});
```

See also the [pull example](examples/pull.php) and the [push example](examples/push.php).

## Install

The recommended way to install this library is [through Composer](https://getcomposer.org/).
[New to Composer?](https://getcomposer.org/doc/00-intro.md)

This project follows [SemVer](https://semver.org/).
This will install the latest supported version:

```bash
composer require clue/docker-react:^1.7
```

See also the [CHANGELOG](CHANGELOG.md) for details about version upgrades.

This project aims to run on any platform and thus does not require any PHP
extensions and supports running on legacy PHP 5.3 through current PHP 8+.
It's *highly recommended to use the latest supported PHP version* for this project.

## Tests

To run the test suite, you first need to clone this repo and then install all
dependencies [through Composer](https://getcomposer.org/):

```bash
composer install
```

To run the test suite, go to the project root and run:

```bash
vendor/bin/phpunit
```

The test suite is set up to always ensure 100% code coverage across all
supported environments. If you have the Xdebug extension installed, you can also
generate a code coverage report locally like this:

```bash
XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-text
```

## License

This project is released under the permissive [MIT license](LICENSE).

> Do you use this project in a commercial setting? Sponsoring with invoicing is
  available, contact me ([@clue](https://github.com/clue)) for details.
