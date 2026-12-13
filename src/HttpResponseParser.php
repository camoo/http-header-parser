<?php
/**
 * Author: Jairo Rodríguez <jairo@bfunky.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace BFunky\HttpParser;

use BFunky\HttpParser\Entity\HttpDataValidation;
use BFunky\HttpParser\Entity\HttpResponseHeader;
use BFunky\HttpParser\Exception\HttpParserBadFormatException;

class HttpResponseParser extends AbstractHttpParser
{
    protected function allowsAdditionalHeaders(): bool
    {
        return true;
    }

    /** @throws HttpParserBadFormatException */
    protected function addHeader(string $headerLine): void
    {
        [$protocol, $code, $message] = array_pad(explode(' ', $headerLine, 3), 3, '');
        HttpDataValidation::checkResponseHeaderOrRaiseError($protocol, $code);
        $this->setHttpHeader($protocol, $code, trim($message, " \t"));
    }

    /** @inheritdoc */
    protected function setHttpHeader(string $method, string $path, string $protocol): void
    {
        $this->httpHeader = new HttpResponseHeader($method, $path, $protocol);
    }
}
