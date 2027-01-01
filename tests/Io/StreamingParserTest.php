<?php

namespace Clue\Tests\React\Docker\Io;

use Clue\React\Docker\Io\StreamingParser;
use Clue\Tests\React\Docker\TestCase;
use React\Http\Message\Response;
use React\Http\Message\ResponseException;
use React\Promise;
use React\Promise\Deferred;
use React\Stream\ThroughStream;

class StreamingParserTest extends TestCase
{
    private $parser;

    /**
     * @before
     */
    public function setUpParser()
    {
        $this->parser = new StreamingParser();
    }

    public function testJsonPassingRejectedPromiseResolvesWithClosedStream()
    {
        $stream = $this->parser->parseJsonStream(Promise\reject(new \RuntimeException()));

        $this->assertInstanceOf('React\Stream\ReadableStreamInterface', $stream);
        $this->assertFalse($stream->isReadable());
    }

    public function testPlainStreamWithErrorResponseRejectsWithDockerMessageOnceBodyIsRead()
    {
        $body = new ThroughStream();
        $response = new Response(404, array(), $body);

        $stream = $this->parser->parsePlainStream(Promise\resolve($response));

        $error = null;
        $stream->on('error', function ($e) use (&$error) {
            $error = $e;
        });
        $stream->on('close', $this->expectCallableOnce());

        $body->write('{"message":"No such ');
        $this->assertNull($error);

        $body->end('image: foo"}');

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals('No such image: foo (404 Not Found)', $error->getMessage());
        $this->assertEquals(404, $error->getCode());
        $this->assertFalse($stream->isReadable());
    }

    public function testPlainStreamWithErrorResponseWithEmptyJsonMessageKeepsDefaultMessage()
    {
        $body = new ThroughStream();
        $stream = $this->parser->parsePlainStream(Promise\resolve(new Response(404, array(), $body)));

        $error = null;
        $stream->on('error', function ($e) use (&$error) {
            $error = $e;
        });

        $body->end('{"message":""}');

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals('HTTP status code 404 (Not Found)', $error->getMessage());
    }

    public function testPlainStreamWithInformationalResponseEmitsResponseException()
    {
        $body = new ThroughStream();
        $response = new Response(199, array(), $body);

        $stream = $this->parser->parsePlainStream(Promise\resolve($response));

        $error = null;
        $stream->on('error', function ($e) use (&$error) {
            $error = $e;
        });

        $body->end('');

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals(199, $error->getCode());
    }

    public function testPlainStreamWithErrorResponseAndBrokenBodyEmitsResponseExceptionWithDefaultMessage()
    {
        $body = new ThroughStream();
        $response = new Response(404, array(), $body);

        $stream = $this->parser->parsePlainStream(Promise\resolve($response));

        $error = null;
        $stream->on('error', function ($e) use (&$error) {
            $error = $e;
        });

        $body->write('{"message":"No such ');
        $body->emit('error', array(new \RuntimeException('Connection lost')));

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals('HTTP status code 404 (Not Found)', $error->getMessage());
        $this->assertEquals(404, $error->getCode());
        $this->assertSame($response, $error->getResponse());
    }

    public function testJsonStreamWithErrorResponseWithoutJsonMessageKeepsDefaultMessage()
    {
        $body = new ThroughStream();
        $response = new Response(400, array(), $body);

        $stream = $this->parser->parseJsonStream(Promise\resolve($response));

        $error = null;
        $stream->on('error', function ($e) use (&$error) {
            $error = $e;
        });

        $body->end('plain text');

        $this->assertInstanceOf('React\Http\Message\ResponseException', $error);
        $this->assertEquals('HTTP status code 400 (Bad Request)', $error->getMessage());
        $this->assertEquals(400, $error->getCode());
    }

    public function testJsonRejectingPromiseWillEmitErrorAndCloseEvent()
    {
        $deferred = new Deferred();

        $stream = $this->parser->parseJsonStream($deferred->promise());

        $this->assertTrue($stream->isReadable());

        $exception = new \RuntimeException();

        $stream->on('error', $this->expectCallableOnceWith($exception));
        $stream->on('close', $this->expectCallableOnce());

        $deferred->reject($exception);

        $this->assertFalse($stream->isReadable());
    }

    public function testJsonResolvingPromiseWithWrongValueWillEmitErrorAndCloseEvent()
    {
        $deferred = new Deferred();

        $stream = $this->parser->parseJsonStream($deferred->promise());

        $this->assertTrue($stream->isReadable());

        $stream->on('error', $this->expectCallableOnce());
        $stream->on('close', $this->expectCallableOnce());

        $deferred->resolve('not a stream');

        $this->assertFalse($stream->isReadable());
    }

    public function testPlainPassingRejectedPromiseResolvesWithClosedStream()
    {
        $stream = $this->parser->parsePlainStream(Promise\reject(new \RuntimeException()));

        $this->assertInstanceOf('React\Stream\ReadableStreamInterface', $stream);
        $this->assertFalse($stream->isReadable());
    }

    public function testBufferedClosedStreamWillResolveWithEmptyString()
    {
        $stream = new ThroughStream();
        $stream->close();

        $promise = $this->parser->bufferedStream($stream);

        $this->expectPromiseResolveWith('', $promise);
    }

    public function testBufferedStreamDataEventsWillBeBufferedAndResolvedOnClose()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->bufferedStream($stream);

        $stream->write('hello');
        $stream->end('world');

        $this->expectPromiseResolveWith('helloworld', $promise);
    }

    public function testBufferedStreamErrorEventWillRejectPromise()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->bufferedStream($stream);

        $stream->write('hello');
        $stream->emit('error', array(new \RuntimeException('Boom', 42)));

        $promise->then(null, $this->expectCallableOnceWith(new \RuntimeException(
            'An error occured on the underlying stream while buffering: Boom',
            42,
            new \RuntimeException('Boom', 42)
        )));
    }

    public function testBufferedStreamErrorEventWithResponseExceptionWillRejectPromiseWithSameException()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->bufferedStream($stream);

        $error = new ResponseException(new Response(404), 'No such container: foo (404 Not Found)');
        $stream->emit('error', array($error));

        $promise->then(null, $this->expectCallableOnceWith($this->identicalTo($error)));
    }

    public function testBufferedCancelingPromiseWillRejectPromiseAndStopBuffering()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->bufferedStream($stream);

        assert(method_exists($promise, 'cancel'));
        $promise->cancel();

        $promise->then(null, $this->expectCallableOnceWith(new \RuntimeException('Cancelled buffering')));
        $this->assertCount(0, $stream->listeners('data'));
    }

    public function testBufferedCancelingPromiseWillClearBufferToAvoidGarbageReferences()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->bufferedStream($stream);

        $stream->write('hello');

        assert(method_exists($promise, 'cancel'));
        $promise->cancel();

        $promise->then(null, $this->expectCallableOnce());
        $listeners = $stream->listeners('close');
        $ref = new \ReflectionFunction(end($listeners));
        $variables = $ref->getStaticVariables();
        $this->assertSame('', $variables['buffer']);
    }

    public function testDeferredClosedStreamWillReject()
    {
        $stream = $this->getMockBuilder('React\Stream\ReadableStreamInterface')->getMock();
        $stream->expects($this->once())->method('isReadable')->will($this->returnValue(false));

        $promise = $this->parser->deferredStream($stream);
        $this->expectPromiseReject($promise);
    }

    public function testDeferredStreamEventsWillBeEmittedAndBuffered()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->deferredStream($stream);

        $stream->emit('ignored', array('ignored'));
        $stream->emit('data', array('a'));
        $stream->emit('data', array('b'));

        $stream->close();

        $this->expectPromiseResolveWith(array('a', 'b'), $promise);
    }

    public function testDeferredStreamErrorEventWillRejectPromise()
    {
        $stream = new ThroughStream();

        $promise = $this->parser->deferredStream($stream);

        $stream->emit('ignored', array('ignored'));

        $stream->emit('data', array('a'));

        $stream->emit('error', array(new \RuntimeException()));

        $stream->close();

        $this->expectPromiseReject($promise);
        $promise->then(null, $this->expectCallableOnceWith($this->isInstanceOf('RuntimeException')));
    }

    public function testDeferredCancelingPromiseWillCloseStream()
    {
        $stream = $this->getMockBuilder('React\Stream\ReadableStreamInterface')->getMock();
        $stream->expects($this->once())->method('isReadable')->willReturn(true);

        $promise = $this->parser->deferredStream($stream);

        $stream->expects($this->once())->method('close');

        assert(method_exists($promise, 'cancel'));
        $promise->cancel();
    }

    public function testDemultiplexStreamWillReturnReadable()
    {
        $stream = new ThroughStream();

        $out = $this->parser->demultiplexStream($stream);

        $this->assertInstanceOf('React\Stream\ReadableStreamInterface', $out);
    }
}
