<?php
/**
 * Author: jairo.rodriguez <jairo@bfunky.net>
 */

namespace BFunky\HttpParser;

use BFunky\HttpParser\Entity\HttpDataValidation;
use BFunky\HttpParser\Entity\HttpField;
use BFunky\HttpParser\Entity\HttpFieldCollection;
use BFunky\HttpParser\Entity\HttpHeaderInterface;
use BFunky\HttpParser\Exception\HttpFieldNotFoundOnCollection;
use BFunky\HttpParser\Exception\HttpParserBadFormatException;

abstract class AbstractHttpParser implements HttpParserInterface
{
    protected string $httpRaw;

    protected HttpHeaderInterface $httpHeader;

    protected HttpFieldCollection $httpFieldCollection;

    private HttpFieldCollection $initialHttpFieldCollection;

    /** HttpParser constructor. */
    public function __construct(?HttpFieldCollection $httpFieldCollection = null)
    {
        $this->initialHttpFieldCollection = $httpFieldCollection === null
            ? new HttpFieldCollection()
            : clone $httpFieldCollection;
        $this->resetParsedMessage();
    }

    public function parse(string $rawHttpHeader): void
    {
        $this->resetParsedMessage();

        try {
            $this->process($rawHttpHeader);
        } catch (\Throwable $error) {
            $this->resetParsedMessage();
            throw $error;
        }
    }

    /** @throws HttpFieldNotFoundOnCollection */
    public function get(string $headerFieldName): string
    {
        $httpField = $this->httpFieldCollection->get($headerFieldName);
        if (is_array($httpField)) {
            $values = array_map(fn (HttpField $line): string => trim($line->getValue()), $httpField);

            return implode("\n", $values);
        }

        return $httpField->getValue();
    }

    /** @throws HttpParserBadFormatException */
    public function getHeader(): HttpHeaderInterface
    {
        return $this->httpHeader ?? throw new HttpParserBadFormatException();
    }

    public function getHttpFieldCollection(): HttpFieldCollection
    {
        return clone $this->httpFieldCollection;
    }

    /** @throws HttpParserBadFormatException */
    protected function process(string $rawHttp): void
    {
        $this->setHttpRaw($rawHttp);
        $this->extract();
    }

    /**
     * Read fields within each header block.
     *
     * @throws HttpParserBadFormatException
     */
    protected function extract(): void
    {
        $expectStartLine = true;

        foreach ($this->readLines() as $headerLine) {
            if ($headerLine === '') {
                if (isset($this->httpHeader) && !$this->allowsAdditionalHeaders()) {
                    break;
                }

                $expectStartLine = true;
                continue;
            }

            if ($expectStartLine) {
                if (isset($this->httpHeader)) {
                    if (!str_starts_with($headerLine, 'HTTP/')) {
                        break;
                    }

                    $this->validateFields();
                    $this->httpFieldCollection = clone $this->initialHttpFieldCollection;
                }

                if (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $headerLine) === 1) {
                    throw new HttpParserBadFormatException();
                }

                $this->addHeader($headerLine);
                $expectStartLine = false;
                continue;
            }

            if (!HttpDataValidation::isField($headerLine)) {
                throw new HttpParserBadFormatException();
            }

            $this->addField($headerLine);
        }

        if (!isset($this->httpHeader)) {
            throw new HttpParserBadFormatException();
        }

        $this->validateFields();
    }

    protected function allowsAdditionalHeaders(): bool
    {
        return false;
    }

    /** @throws HttpParserBadFormatException */
    protected function validateFields(): void
    {
        $fields = $this->httpFieldCollection->getHttpFields();
        $contentLength = $fields['content-length'] ?? null;

        if ($contentLength !== null && (
            isset($fields['transfer-encoding'])
            || is_array($contentLength)
            || preg_match('/\A[0-9]+\z/', $contentLength->getValue()) !== 1
        )) {
            throw new HttpParserBadFormatException();
        }
    }

    /** @throws HttpParserBadFormatException */
    protected function addHeader(string $headerLine): void
    {
        [$method, $path, $protocol] = array_pad(explode(' ', $headerLine, 3), 3, '');
        HttpDataValidation::checkHeaderOrRaiseError($method, $path, $protocol);
        $this->setHttpHeader($method, $path, $protocol);
    }

    protected function addField(string $headerLine): void
    {
        [$fieldKey, $fieldValue] = $this->splitRawLine($headerLine);
        $this->httpFieldCollection->add(HttpField::fromKeyAndValue($fieldKey, $fieldValue));
    }

    abstract protected function setHttpHeader(string $method, string $path, string $protocol): void;

    protected function splitRawLine(string $line): array
    {
        [$name, $value] = explode(':', $line, 2);

        return [$name, trim($value, " \t")];
    }

    protected function setHttpRaw(string $httpRaw): HttpParserInterface
    {
        $this->httpRaw = $httpRaw;

        return $this;
    }

    private function resetParsedMessage(): void
    {
        unset($this->httpHeader, $this->httpRaw);
        $this->httpFieldCollection = clone $this->initialHttpFieldCollection;
    }

    /** @return \Generator<int, string> */
    private function readLines(): \Generator
    {
        $offset = 0;
        $length = strlen($this->httpRaw);

        while ($offset < $length) {
            $newline = strpos($this->httpRaw, "\n", $offset);
            if ($newline === false) {
                yield substr($this->httpRaw, $offset);

                return;
            }

            $end = $newline > $offset && $this->httpRaw[$newline - 1] === "\r" ? $newline - 1 : $newline;
            yield substr($this->httpRaw, $offset, $end - $offset);
            $offset = $newline + 1;
        }
    }
}
