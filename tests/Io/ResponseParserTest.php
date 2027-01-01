<?php

namespace Clue\Tests\React\Docker\Io;

use Clue\React\Docker\Io\ResponseParser;
use Clue\Tests\React\Docker\TestCase;
use React\Http\Message\Response;
use React\Http\Message\ResponseException;

class ResponseParserTest extends TestCase
{
    private $parser;

    /**
     * @before
     */
    public function setUpParser()
    {
        $this->parser = new ResponseParser();
    }

    public function testPlain()
    {
        $body = 'OK';
        $this->assertEquals($body, $this->parser->expectPlain($this->createResponse($body)));
    }

    public function testJson()
    {
        $json = array('test' => 'value');
        $this->assertEquals($json, $this->parser->expectJson($this->createResponse(json_encode($json))));
    }

    public function testEmpty()
    {
        $this->assertEquals('', $this->parser->expectEmpty($this->createResponse()));
    }

    public function testErrorResponseRejectsWithDockerMessage()
    {
        $response = new Response(404, array(), '{"message":"No such container: foo"}');

        foreach (array('expectPlain', 'expectJson', 'expectEmpty') as $method) {
            try {
                $this->parser->$method($response);
                $this->fail($method . ' should throw');
            } catch (ResponseException $e) {
                $this->assertEquals('No such container: foo (404 Not Found)', $e->getMessage());
                $this->assertEquals(404, $e->getCode());
                $this->assertSame($response, $e->getResponse());
            }
        }
    }

    public function testResponseStatusBoundariesRejectOnlyBelow200AndFrom400()
    {
        try {
            $this->parser->expectPlain(new Response(199, array(), ''));
            $this->fail('should throw');
        } catch (ResponseException $e) {
            $this->assertEquals(199, $e->getCode());
        }

        $this->assertEquals('ok', $this->parser->expectPlain(new Response(200, array(), 'ok')));
        $this->assertEquals('ok', $this->parser->expectPlain(new Response(399, array(), 'ok')));

        try {
            $this->parser->expectPlain(new Response(400, array(), 'nope'));
            $this->fail('should throw');
        } catch (ResponseException $e) {
            $this->assertEquals(400, $e->getCode());
        }
    }

    public function testErrorResponseWithoutJsonMessageKeepsDefaultMessage()
    {
        $bodies = array('not json', '', '{"foo":"bar"}', '{"message":""}', '{"message":["a"]}', '"text"');

        foreach ($bodies as $body) {
            try {
                $this->parser->expectJson(new Response(500, array(), $body));
                $this->fail('should throw');
            } catch (ResponseException $e) {
                $this->assertEquals('HTTP status code 500 (Internal Server Error)', $e->getMessage());
                $this->assertEquals(500, $e->getCode());
            }
        }
    }

    private function createResponse($body = '')
    {
        return new Response(200, array(), $body);
    }

}
