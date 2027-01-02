<?php

namespace Clue\React\Docker\Io;

use Psr\Http\Message\ResponseInterface;
use React\Http\Message\ResponseException;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Stream\ReadableStreamInterface;
use RuntimeException;

/**
 * StreamingParser is a simple helper to work with the streaming body of HTTP response objects
 *
 * @internal
 * @see ResponseParser for working with buffered bodies
 */
class StreamingParser
{
    /**
     * Returns a readable JSON stream for the given ResponseInterface
     *
     * @param PromiseInterface $promise Promise<ResponseInterface>
     * @return ReadableStreamInterface
     * @uses self::parsePlainSream()
     */
    public function parseJsonStream(PromiseInterface $promise)
    {
        // application/json

        return new ReadableJsonStream($this->parsePlainStream($promise));
    }

    /**
     * Returns a readable plain text stream for the given ResponseInterface
     *
     * @param PromiseInterface $promise Promise<ResponseInterface>
     * @return ReadableStreamInterface
     */
    public function parsePlainStream(PromiseInterface $promise)
    {
        // text/plain

        $that = $this;

        return new ReadableUnwrapStream($promise->then(function (ResponseInterface $response) use ($that) {
            // error response: wait for the body to report Docker's error message
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 400) {
                return $that->bufferedStream($response->getBody())->then(function ($body) use ($response) {
                    $message = null;

                    $data = json_decode($body, true);
                    if (is_array($data) && isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
                        $message = $data['message'] . ' (' . $response->getStatusCode() . ' ' . $response->getReasonPhrase() . ')';
                    }

                    throw new ResponseException($response, $message);
                }, function () use ($response) {
                    // body could not be read: fall back to default message
                    throw new ResponseException($response);
                });
            }

            return $response->getBody();
        }));
    }

    /**
     * Returns a readable plain text stream for the given multiplexed stream using Docker's "attach multiplexing protocol"
     *
     * @param ReadableStreamInterface $input
     * @param string $stderrEvent
     * @return ReadableStreamInterface
     */
    public function demultiplexStream(ReadableStreamInterface $input, $stderrEvent = null)
    {
        return new ReadableDemultiplexStream($input, $stderrEvent);
    }

    /**
     * Returns a promise which resolves with the buffered stream contents of the given stream
     *
     * @param ReadableStreamInterface $stream
     * @return PromiseInterface<string>
     */
    public function bufferedStream(ReadableStreamInterface $stream)
    {
        // stream already closed => resolve with empty buffer
        if (!$stream->isReadable()) {
            return \React\Promise\resolve('');
        }

        $buffer = '';
        $bufferer = function ($data) use (&$buffer) {
            $buffer .= $data;
        };
        $stream->on('data', $bufferer);

        // cancelling the deferred will stop buffering and clear buffered data
        $deferred = new Deferred(function () use ($stream, $bufferer, &$buffer) {
            $stream->removeListener('data', $bufferer);
            $buffer = '';

            throw new RuntimeException('Cancelled buffering');
        });

        // error event rejects (stream closes afterwards)
        $stream->on('error', function ($e) use ($deferred) {
            // pass on HTTP error responses as is to keep Docker's error message
            if ($e instanceof ResponseException) {
                $deferred->reject($e);
                return;
            }

            $deferred->reject(new RuntimeException(
                'An error occured on the underlying stream while buffering: ' . $e->getMessage(),
                $e->getCode(),
                $e
            ));
        });

        // close event resolves with buffered data (unless already rejected)
        $stream->on('close', function () use ($deferred, &$buffer) {
            $deferred->resolve($buffer);
        });

        return $deferred->promise();
    }

    /**
     * Returns a promise which resolves with an array of all "data" events
     *
     * @param ReadableStreamInterface $stream
     * @return PromiseInterface Promise<array, Exception>
     */
    public function deferredStream(ReadableStreamInterface $stream)
    {
        // cancelling the deferred will (try to) close the stream
        $deferred = new Deferred(function () use ($stream) {
            $stream->close();

            throw new RuntimeException('Cancelled');
        });

        if ($stream->isReadable()) {
            // buffer all data events for deferred resolving
            $buffered = array();
            $stream->on('data', function ($data) use (&$buffered) {
                $buffered []= $data;
            });

            // error event rejects
            $stream->on('error', function ($error) use ($deferred) {
                $deferred->reject($error);
            });

            // close event resolves with buffered events (unless already error'ed)
            $stream->on('close', function () use ($deferred, &$buffered) {
                $deferred->resolve($buffered);
            });
        } else {
            $deferred->reject(new RuntimeException('Stream already ended, looks like it could not be opened'));
        }

        return $deferred->promise();
    }
}
