<?php
/**
 * Author: Jairo Rodríguez <jairo@bfunky.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BFunky\Test\HttpParser;

use BFunky\HttpParser\Entity\HttpField;
use BFunky\HttpParser\Entity\HttpFieldCollection;
use BFunky\HttpParser\Entity\HttpRequestHeader;
use BFunky\HttpParser\Exception\HttpFieldNotFoundOnCollection;
use BFunky\HttpParser\Exception\HttpParserBadFormatException;
use BFunky\HttpParser\HttpRequestParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HttpRequestParserTest extends TestCase
{
    public function testParseHttpRequestHeader()
    {
        $parser = new HttpRequestParser();
        $raw = <<<RAW
POST /path HTTP/1.1
User-Agent: PHP-SOAP/\BeSimple\SoapClient
Host: url.com:80
Accept: */*
Accept-Encoding: deflate, gzip
Content-Type:text/xml; charset=utf-8
Content-Length: 1108
Expect: 100-continue

RAW;
        $parser->parse($raw);
        $this->assertEquals($parser->get('User-Agent'), 'PHP-SOAP/\BeSimple\SoapClient');
        $this->assertEquals($parser->get('Host'), 'url.com:80');
        $this->assertEquals($parser->get('Accept'), '*/*');
        $this->assertEquals($parser->get('Accept-Encoding'), 'deflate, gzip');
        $this->assertEquals($parser->get('Content-Type'), 'text/xml; charset=utf-8');
        $this->assertEquals($parser->get('Content-Length'), '1108');
        $this->assertEquals($parser->get('Expect'), '100-continue');
        /**
         * @var HttpRequestHeader $entityHeader
         */
        $entityHeader = $parser->getHeader();
        $this->assertInstanceOf('\BFunky\HttpParser\Entity\HttpRequestHeader', $entityHeader);
        $this->assertEquals($entityHeader->getMethod(), 'POST');
        $this->assertEquals($entityHeader->getPath(), '/path');
        $this->assertEquals($entityHeader->getProtocol(), 'HTTP/1.1');
    }

    public function testThrownExceptionIfWrongRawData()
    {
        $this->expectException(HttpParserBadFormatException::class);
        $parser = new HttpRequestParser();
        $raw = <<<RAW
POST /path
User-Agent: PHP-SOAP/\BeSimple\SoapClient

RAW;
        $parser->parse($raw);
    }

    public function testParsesCrLfHeadersAndValuesContainingColons(): void
    {
        $parser = new HttpRequestParser();
        $parser->parse("GET http://example.test/path HTTP/1.1\r\nLocation:http://example.test/next?a=1:2\r\n\r\n");

        $this->assertSame('http://example.test/next?a=1:2', $parser->get('location'));
        $this->assertSame('GET', $parser->getHeader()->getMethod());
        $this->assertSame('http://example.test/path', $parser->getHeader()->getPath());
    }

    public function testParsingAgainDoesNotRetainFieldsFromPreviousMessage(): void
    {
        $parser = new HttpRequestParser();
        $parser->parse("GET /first HTTP/1.1\nX-First: one\n\n");
        $parser->parse("GET /second HTTP/1.1\nX-Second: two\n\n");

        $this->assertSame('/second', $parser->getHeader()->getPath());
        $this->expectException(HttpFieldNotFoundOnCollection::class);
        $parser->get('X-First');
    }

    public function testEmptyInputIsRejected(): void
    {
        $this->expectException(HttpParserBadFormatException::class);

        (new HttpRequestParser())->parse("\r\n\r\n");
    }

    public function testStopsReadingRequestFieldsAtTheEmptyLine(): void
    {
        $parser = new HttpRequestParser();
        $parser->parse("POST /notes HTTP/1.1\r\nContent-Type: text/plain\r\n\r\nTitle: Example note\r\n");

        $this->assertSame('text/plain', $parser->get('Content-Type'));
        $this->assertArrayNotHasKey('title', $parser->getHttpFieldCollection()->getHttpFields());
    }

    #[DataProvider('invalidRequestHeaders')]
    public function testRejectsMalformedRequests(string $raw): void
    {
        $this->expectException(HttpParserBadFormatException::class);

        (new HttpRequestParser())->parse($raw);
    }

    public static function invalidRequestHeaders(): array
    {
        return [
            'invalid protocol' => ["GET / EXAMPLE/1.1\n"],
            'invalid method' => ["G(ET / HTTP/1.1\n"],
            'bare carriage return' => ["GET / HTTP/1.1\rX-Example: note\r"],
            'invalid field name' => ["GET / HTTP/1.1\nX-Example : note\n"],
            'indented field line' => ["GET / HTTP/1.1\n X-Example: note\n"],
            'invalid field value' => ["GET / HTTP/1.1\nX-Example: note\x00\n"],
            'duplicate host field' => ["GET / HTTP/1.1\nHost: example.test\nhost: example.test\n"],
            'duplicate content length' => ["POST / HTTP/1.1\nContent-Length: 0\ncontent-length: 0\n"],
            'invalid content length' => ["POST / HTTP/1.1\nContent-Length: -1\n"],
            'conflicting framing fields' => ["POST / HTTP/1.1\nContent-Length: 0\nTransfer-Encoding: chunked\n"],
        ];
    }

    public function testRejectedParseDiscardsPreviousAndPartialMessageData(): void
    {
        $parser = new HttpRequestParser();
        $parser->parse("GET /previous HTTP/1.1\nX-Previous: example\n");

        try {
            $parser->parse("GET /current HTTP/1.1\nX-Current: example\nInvalid field line\n");
            $this->fail('Expected invalid request to be rejected');
        } catch (HttpParserBadFormatException) {
            $this->assertSame([], $parser->getHttpFieldCollection()->getHttpFields());
        }

        $this->expectException(HttpParserBadFormatException::class);
        $parser->getHeader();
    }

    public function testParserFieldCollectionsHaveIndependentValues(): void
    {
        $defaultField = HttpField::fromKeyAndValue('X-Example', 'default');
        $parser = new HttpRequestParser(new HttpFieldCollection([$defaultField]));
        $defaultField->setValue('changed outside the parser');

        $parser->parse("GET / HTTP/1.1\nX-Example: parsed\n");
        $fields = $parser->getHttpFieldCollection()->get('X-Example');
        $fields[0]->setValue('changed in the copied collection');
        $fields[1]->setValue('changed in the copied collection');

        $this->assertSame("default\nparsed", $parser->get('X-Example'));
        $parser->parse("GET / HTTP/1.1\n");
        $this->assertSame('default', $parser->get('X-Example'));
    }
}
