<?php
/**
 * Author: jairo.rodriguez <jairo@bfunky.net>
 */

namespace BFunky\HttpParser\Entity;

use BFunky\HttpParser\Exception\HttpParserBadFormatException;

class HttpDataValidation
{
    private const TOKEN = "[!#$%&'*+.^_`|~0-9A-Za-z-]+";

    private const HTTP_VERSION = 'HTTP/[0-9](?:\.[0-9])?';

    public static function isField(string $httpLine): bool
    {
        return preg_match('@\A' . self::TOKEN . ':[\x09\x20-\x7e\x80-\xff]*\z@', $httpLine) === 1;
    }

    /**
     * @throws HttpParserBadFormatException
     */
    public static function checkHeaderOrRaiseError(string $method, string $path, string $protocol): void
    {
        if (preg_match('@\A' . self::TOKEN . '\z@', $method) !== 1
            || preg_match('/\A[^\x00-\x20\x7f]+\z/', $path) !== 1
            || !self::isHttpVersion($protocol)
        ) {
            throw new HttpParserBadFormatException();
        }
    }

    /**
     * @throws HttpParserBadFormatException
     */
    public static function checkResponseHeaderOrRaiseError(string $protocol, string $code): void
    {
        if (!self::isHttpVersion($protocol) || preg_match('/\A[1-5][0-9]{2}\z/', $code) !== 1) {
            throw new HttpParserBadFormatException();
        }
    }

    private static function isHttpVersion(string $protocol): bool
    {
        return preg_match('@\A' . self::HTTP_VERSION . '\z@', $protocol) === 1;
    }
}
