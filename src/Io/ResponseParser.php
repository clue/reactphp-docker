<?php

namespace Clue\React\Docker\Io;

use Psr\Http\Message\ResponseInterface;
use React\Http\Message\ResponseException;

/**
 * ResponseParser is a simple helper to return the buffered body of HTTP response objects
 *
 * @internal
 * @see StreamingParser for working with streaming bodies
 */
class ResponseParser
{
    /**
     * Returns the plain text body of the given $response
     *
     * @param ResponseInterface $response
     * @return string
     */
    public function expectPlain(ResponseInterface $response)
    {
        // text/plain

        // error response: report Docker's error message from a JSON body such as `{"message":"…"}`
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 400) {
            $message = null;

            $data = json_decode((string) $response->getBody(), true);
            if (is_array($data) && isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
                $message = $data['message'] . ' (' . $response->getStatusCode() . ' ' . $response->getReasonPhrase() . ')';
            }

            throw new ResponseException($response, $message);
        }

        return (string)$response->getBody();
    }

    /**
     * Returns the parsed JSON body of the given $response
     *
     * @param ResponseInterface $response
     * @return array
     */
    public function expectJson(ResponseInterface $response)
    {
        // application/json

        return json_decode($this->expectPlain($response), true);
    }

    /**
     * Returns the empty plain text body of the given $response
     *
     * @param ResponseInterface $response
     * @return string
     */
    public function expectEmpty(ResponseInterface $response)
    {
        // 204 No Content
        // no content-type

        return $this->expectPlain($response);
    }
}
