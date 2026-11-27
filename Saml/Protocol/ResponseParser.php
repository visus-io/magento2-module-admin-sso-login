<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use DateTimeImmutable;
use DOMElement;
use DOMNode;
use DOMXPath;
use Visus\AdminSsoLogin\Saml\Assertion\Assertion;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Assertion\AttributeStatement;
use Visus\AdminSsoLogin\Saml\Assertion\AudienceRestriction;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContext;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnStatement;
use Visus\AdminSsoLogin\Saml\Assertion\Conditions;
use Visus\AdminSsoLogin\Saml\Assertion\NameId;
use Visus\AdminSsoLogin\Saml\Assertion\Subject;
use Visus\AdminSsoLogin\Saml\Assertion\SubjectConfirmation;
use Visus\AdminSsoLogin\Saml\Assertion\SubjectConfirmationData;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Reads a SAML Response document.
 *
 * The parser reads only the parts that a signature can cover, to prevent signature wrapping attacks. The Response
 * element must be the root, and the assertions must be its direct children. Each ID can occur only one time in the
 * document. The parser does not check the signatures and does not decrypt. It keeps the encrypted assertions for the
 * validator, which decrypts them and reads the result with parseAssertion(). An encrypted NameID gives a subject
 * without a NameID.
 */
readonly class ResponseParser
{
    public const int MAX_SIZE = 524288;

    private const string DATE_TIME_PATTERN = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

    /**
     * @param XmlLoader $xmlLoader
     */
    public function __construct(
        private XmlLoader $xmlLoader
    ) {
    }

    /**
     * Read a response document.
     *
     * @param string $xml
     * @throws ResponseException
     */
    public function parse(string $xml): ParsedResponse
    {
        if (strlen($xml) > self::MAX_SIZE) {
            throw new ResponseException(sprintf('The response is larger than %d bytes.', self::MAX_SIZE));
        }

        $document = $this->xmlLoader->load($xml);
        if ($document === null) {
            throw new ResponseException('The response is not a valid XML document.');
        }

        $root = $document->documentElement;
        if (!$this->is($root, XmlNamespace::Protocol, 'Response')) {
            throw new ResponseException('The document is not a SAML 2.0 Response.');
        }

        $xpath = new DOMXPath($document);
        $this->checkUniqueIds($xpath);

        $assertionElements = $this->getChildren($root, XmlNamespace::Assertion, 'Assertion');
        $issuer = $this->getChild($root, XmlNamespace::Assertion, 'Issuer');
        $status = $this->getRequiredChild($root, XmlNamespace::Protocol, 'Status');
        $statusCode = $this->getRequiredChild($status, XmlNamespace::Protocol, 'StatusCode');
        $statusMessage = $this->getChild($status, XmlNamespace::Protocol, 'StatusMessage');

        $response = new Response(
            $this->getRequiredAttribute($root, 'ID'),
            $this->getDateTime($root, 'IssueInstant'),
            new Status($this->readStatusCode($statusCode), $statusMessage?->textContent),
            $root->getAttribute('Version'),
            $this->getOptionalAttribute($root, 'InResponseTo'),
            $this->getOptionalAttribute($root, 'Destination'),
            $this->getOptionalAttribute($root, 'Consent'),
            $issuer === null ? null : $this->readNameId($issuer),
            null,
            array_map(fn (DOMElement $element): Assertion => $this->readAssertion($element), $assertionElements)
        );

        $encryptedAssertionElements = $this->getChildren($root, XmlNamespace::Assertion, 'EncryptedAssertion');

        return new ParsedResponse(
            $response,
            $root,
            $assertionElements,
            count($encryptedAssertionElements),
            $encryptedAssertionElements
        );
    }

    /**
     * Read a decrypted Assertion element.
     *
     * The decryptor gives the element in a document of its own. Each ID can occur only one time in this document.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    public function parseAssertion(DOMElement $element): Assertion
    {
        if (!$this->is($element, XmlNamespace::Assertion, 'Assertion')) {
            throw new ResponseException('The decrypted element is not a SAML 2.0 Assertion.');
        }

        $this->checkUniqueIds(new DOMXPath($element->ownerDocument));

        return $this->readAssertion($element);
    }

    /**
     * Refuse a document in which an ID appears twice.
     *
     * @param DOMXPath $xpath
     * @throws ResponseException
     */
    private function checkUniqueIds(DOMXPath $xpath): void
    {
        $ids = [];
        foreach ($xpath->query('//@ID | //@Id | //@id') ?: [] as $attribute) {
            $id = $attribute->nodeValue;
            if (isset($ids[$id])) {
                throw new ResponseException('An ID appears more than once in the response.');
            }

            $ids[$id] = true;
        }
    }

    /**
     * Read a StatusCode element and its sub-codes.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readStatusCode(DOMElement $element): StatusCode
    {
        $subCode = $this->getChild($element, XmlNamespace::Protocol, 'StatusCode');

        return new StatusCode(
            $this->getRequiredAttribute($element, 'Value'),
            $subCode === null ? null : $this->readStatusCode($subCode)
        );
    }

    /**
     * Read an Assertion element.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readAssertion(DOMElement $element): Assertion
    {
        $subject = $this->getChild($element, XmlNamespace::Assertion, 'Subject');
        $conditions = $this->getChild($element, XmlNamespace::Assertion, 'Conditions');

        return new Assertion(
            $this->getRequiredAttribute($element, 'ID'),
            $this->getDateTime($element, 'IssueInstant'),
            $this->readNameId($this->getRequiredChild($element, XmlNamespace::Assertion, 'Issuer')),
            $element->getAttribute('Version'),
            null,
            $subject === null ? null : $this->readSubject($subject),
            $conditions === null ? null : $this->readConditions($conditions),
            array_map(
                fn (DOMElement $statement): AuthnStatement => $this->readAuthnStatement($statement),
                $this->getChildren($element, XmlNamespace::Assertion, 'AuthnStatement')
            ),
            array_map(
                fn (DOMElement $statement): AttributeStatement => $this->readAttributeStatement($statement),
                $this->getChildren($element, XmlNamespace::Assertion, 'AttributeStatement')
            )
        );
    }

    /**
     * Read a Subject element.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readSubject(DOMElement $element): Subject
    {
        $nameId = $this->getChild($element, XmlNamespace::Assertion, 'NameID');

        $confirmations = [];
        foreach ($this->getChildren($element, XmlNamespace::Assertion, 'SubjectConfirmation') as $confirmation) {
            $data = $this->getChild($confirmation, XmlNamespace::Assertion, 'SubjectConfirmationData');
            $confirmations[] = new SubjectConfirmation(
                $this->getRequiredAttribute($confirmation, 'Method'),
                null,
                $data === null ? null : new SubjectConfirmationData(
                    $this->getOptionalDateTime($data, 'NotBefore'),
                    $this->getOptionalDateTime($data, 'NotOnOrAfter'),
                    $this->getOptionalAttribute($data, 'Recipient'),
                    $this->getOptionalAttribute($data, 'InResponseTo'),
                    $this->getOptionalAttribute($data, 'Address')
                )
            );
        }

        return new Subject($nameId === null ? null : $this->readNameId($nameId), null, $confirmations);
    }

    /**
     * Read a Conditions element.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readConditions(DOMElement $element): Conditions
    {
        $restrictions = [];
        foreach ($this->getChildren($element, XmlNamespace::Assertion, 'AudienceRestriction') as $restriction) {
            $restrictions[] = new AudienceRestriction(array_map(
                static fn (DOMElement $audience): string => trim($audience->textContent),
                $this->getChildren($restriction, XmlNamespace::Assertion, 'Audience')
            ));
        }

        return new Conditions(
            $this->getOptionalDateTime($element, 'NotBefore'),
            $this->getOptionalDateTime($element, 'NotOnOrAfter'),
            $restrictions,
            $this->getChild($element, XmlNamespace::Assertion, 'OneTimeUse') !== null
        );
    }

    /**
     * Read an AuthnStatement element.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readAuthnStatement(DOMElement $element): AuthnStatement
    {
        $context = $this->getChild($element, XmlNamespace::Assertion, 'AuthnContext');
        $classRef = $context === null
            ? null
            : $this->getChild($context, XmlNamespace::Assertion, 'AuthnContextClassRef');

        return new AuthnStatement(
            $this->getDateTime($element, 'AuthnInstant'),
            new AuthnContext($classRef === null ? null : trim($classRef->textContent)),
            $this->getOptionalAttribute($element, 'SessionIndex'),
            $this->getOptionalDateTime($element, 'SessionNotOnOrAfter')
        );
    }

    /**
     * Read an AttributeStatement element.
     *
     * @param DOMElement $element
     * @throws ResponseException
     */
    private function readAttributeStatement(DOMElement $element): AttributeStatement
    {
        $attributes = [];
        foreach ($this->getChildren($element, XmlNamespace::Assertion, 'Attribute') as $attribute) {
            $attributes[] = new Attribute(
                $this->getRequiredAttribute($attribute, 'Name'),
                $this->getOptionalAttribute($attribute, 'NameFormat'),
                $this->getOptionalAttribute($attribute, 'FriendlyName'),
                array_map(
                    static fn (DOMElement $value): string => $value->textContent,
                    $this->getChildren($attribute, XmlNamespace::Assertion, 'AttributeValue')
                )
            );
        }

        return new AttributeStatement($attributes);
    }

    /**
     * Read a NameID or an Issuer element.
     *
     * The value is the full text of the element, so a comment in the value cannot make the value shorter.
     *
     * @param DOMElement $element
     */
    private function readNameId(DOMElement $element): NameId
    {
        return new NameId(
            trim($element->textContent),
            $this->getOptionalAttribute($element, 'Format'),
            $this->getOptionalAttribute($element, 'NameQualifier'),
            $this->getOptionalAttribute($element, 'SPNameQualifier'),
            $this->getOptionalAttribute($element, 'SPProvidedID')
        );
    }

    /**
     * Get a time attribute.
     *
     * @param DOMElement $element
     * @param string $name
     * @throws ResponseException When the attribute is missing or is not an xs:dateTime
     */
    private function getDateTime(DOMElement $element, string $name): DateTimeImmutable
    {
        return $this->getOptionalDateTime($element, $name)
            ?? throw new ResponseException(sprintf('The %s element has no %s.', $element->localName, $name));
    }

    /**
     * Get a time attribute, or null if the element does not have it.
     *
     * @param DOMElement $element
     * @param string $name
     * @throws ResponseException When the attribute is not an xs:dateTime
     */
    private function getOptionalDateTime(DOMElement $element, string $name): ?DateTimeImmutable
    {
        $value = $this->getOptionalAttribute($element, $name);
        if ($value === null) {
            return null;
        }

        // DateTime reads six fraction digits at most, and some IdPs send seven.
        $time = preg_match(self::DATE_TIME_PATTERN, $value, $matches)
            ? DateTimeImmutable::createFromFormat(
                'Y-m-d\TH:i:s.uP',
                $matches[1] . '.' . str_pad(substr($matches[2], 1, 6), 6, '0') . $matches[3]
            )
            : false;
        // DateTime moves a date that does not exist, such as February 30, into the next month.
        if ($time !== false && $time->format('Y-m-d\TH:i:s') === $matches[1]) {
            return $time;
        }

        throw new ResponseException(
            sprintf('The %s of the %s element is not a valid time.', $name, $element->localName)
        );
    }

    /**
     * Get an attribute that the element must have.
     *
     * @param DOMElement $element
     * @param string $name
     * @throws ResponseException
     */
    private function getRequiredAttribute(DOMElement $element, string $name): string
    {
        return $this->getOptionalAttribute($element, $name)
            ?? throw new ResponseException(sprintf('The %s element has no %s.', $element->localName, $name));
    }

    /**
     * Get an attribute, or null if the element does not have it.
     *
     * @param DOMElement $element
     * @param string $name
     */
    private function getOptionalAttribute(DOMElement $element, string $name): ?string
    {
        $value = trim($element->getAttribute($name));

        return $value === '' ? null : $value;
    }

    /**
     * Get the only child of an element with a name.
     *
     * @param DOMElement $parent
     * @param XmlNamespace $namespace
     * @param string $name
     * @throws ResponseException When the element has no such child or more than one
     */
    private function getRequiredChild(DOMElement $parent, XmlNamespace $namespace, string $name): DOMElement
    {
        return $this->getChild($parent, $namespace, $name)
            ?? throw new ResponseException(sprintf('The %s element has no %s.', $parent->localName, $name));
    }

    /**
     * Get the only child of an element with a name, or null if there is none.
     *
     * @param DOMElement $parent
     * @param XmlNamespace $namespace
     * @param string $name
     * @throws ResponseException When the element has more than one such child
     */
    private function getChild(DOMElement $parent, XmlNamespace $namespace, string $name): ?DOMElement
    {
        $children = $this->getChildren($parent, $namespace, $name);
        if (count($children) > 1) {
            throw new ResponseException(sprintf('The %s element has more than one %s.', $parent->localName, $name));
        }

        return $children[0] ?? null;
    }

    /**
     * Get the children of an element with a name.
     *
     * @param DOMElement $parent
     * @param XmlNamespace $namespace
     * @param string $name
     * @return DOMElement[]
     */
    private function getChildren(DOMElement $parent, XmlNamespace $namespace, string $name): array
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            if ($this->is($child, $namespace, $name)) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * Tell if a node is an element with a name.
     *
     * @param DOMNode|null $node
     * @param XmlNamespace $namespace
     * @param string $name
     * @phpstan-assert-if-true DOMElement $node
     */
    private function is(?DOMNode $node, XmlNamespace $namespace, string $name): bool
    {
        return $node instanceof DOMElement && $node->namespaceURI === $namespace->value && $node->localName === $name;
    }
}
