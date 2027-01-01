<?php

namespace Clue\Tests\React\Docker;

use Clue\React\Docker\Client;
use React\Http\HttpServer;
use React\Http\Message\Response;
use React\Socket\SocketServer;

class ErrorResponseTest extends TestCase
{
    public function testContainerInspectRejectsWithDockerMessageFromRealHttpResponse()
    {
        $http = new HttpServer(function () {
            return new Response(404, array('Content-Type' => 'application/json'), '{"message":"No such container: foo"}');
        });
        $socket = new SocketServer('127.0.0.1:0');
        $http->listen($socket);

        $client = new Client(null, 'http://' . str_replace('tcp://', '', $socket->getAddress()) . '/');

        $error = null;
        try {
            \React\Async\await($client->containerInspect('foo'));
        } catch (\React\Http\Message\ResponseException $error) {
            // expected
        }

        // close before asserting so a failing test does not keep the loop running
        $socket->close();

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals(404, $error->getCode());
        $this->assertEquals('No such container: foo (404 Not Found)', $error->getMessage());
    }
}
