<?php

declare(strict_types=1);

namespace Firebed\AadeMyData\Xml;

use DOMDocument;
use DOMElement;
use Firebed\AadeMyData\Exceptions\ErrorResponseException;
use Firebed\AadeMyData\Exceptions\InvalidResponseException;
use Firebed\AadeMyData\Models\Model;

/**
 * @template T of Model
 */
abstract class XMLReader
{
    private ?DOMDocument $document = null;

    /**
     * Whether this reader reads a ResponseDoc. Every other reader takes a ResponseDoc
     * as myDATA reporting errors instead of the expected document, and throws them.
     */
    protected bool $readsResponseDoc = false;

    /**
     * @throws ErrorResponseException
     * @throws InvalidResponseException When the string is not XML, e.g. a plain-text or HTML error page
     */
    protected function loadXML(string $xmlString, Model $parent): void
    {
        $this->document = null;
        $document = new DOMDocument;
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;

        // Report malformed XML with the exception below instead of PHP warnings
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xmlString);
            $error = libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $loaded) {
            throw new InvalidResponseException('The response is not XML'.($error ? ': '.trim($error->message) : '.'));
        }

        $this->loadDocument($document, $parent);
    }

    /**
     * @param  DOMDocument  $document  Loaded without whitespace nodes (preserveWhiteSpace = false)
     *
     * @throws ErrorResponseException
     * @throws InvalidResponseException When the document has no root element or is an HTML page
     */
    protected function loadDocument(DOMDocument $document, Model $parent): void
    {
        $this->document = $document;
        $root = $document->documentElement;

        // An HTML page that happens to be well-formed XML (a maintenance page or a proxy's
        // error page answered with HTTP 200) would otherwise read as an empty document
        if ($root === null || strcasecmp($root->localName ?? $root->nodeName, 'html') === 0) {
            throw new InvalidResponseException('The response is not a myDATA document'.($root ? ": <$root->nodeName>." : '.'));
        }

        if (! $this->readsResponseDoc && ($error = ErrorResponseException::fromDocument($document)) !== null) {
            throw $error;
        }

        // myDATA may answer with values this package does not know (e.g. a newly
        // added invoice type). Those are read as null instead of failing the whole document.
        Model::lenient(fn () => $this->parseDOMElement($root, $parent));
    }

    /**
     * Fills the model with the child elements of the given element.
     */
    protected function parseDOMElement(DOMElement $element, Model $model): void
    {
        for ($child = $element->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
            $this->parseSimpleElement($child, $model);
        }
    }

    /**
     * Reads one element into the parent, as the parent's cast for it says: a model or
     * collection cast gets a model built from the children (an empty wrapper such as
     * <receptionEmails/> gives an empty collection), anything else gets the text.
     * Elements the parent declares nothing for are ignored, so XML myDATA extends
     * with elements this package does not know still parses.
     */
    protected function parseSimpleElement(DOMElement $element, Model $parent): void
    {
        $name = $element->localName ?? $element->nodeName;
        $cast = $parent->cast($name);

        if ($element->childElementCount === 0 && ! $cast?->isCollection()) {
            $parent->set($name, $element->nodeValue);

            return;
        }

        $model = $cast?->newModel();

        if ($model === null) {
            return;
        }

        $this->parseDOMElement($element, $model);

        // A list attribute (Arr::of) collects repeated elements, a single one is replaced
        $parent->set($name, $model);
    }

    /**
     * The document read last, null when nothing was read or the string was not XML.
     */
    public function getDomDocument(): ?DOMDocument
    {
        return $this->document;
    }

    /**
     * @return T
     */
    abstract public function parseXml(string $xmlString): mixed;
}
