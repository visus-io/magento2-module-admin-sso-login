<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Protocol;

use DateTimeZone;
use DOMDocument;
use DOMElement;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Writes an AuthnRequest document.
 *
 * The writer writes the parts of a request that a service provider sends. These are the issuer, the NameID policy and
 * the requested authentication context, in the order of the SAML protocol schema. The writer does not sign the
 * document, because the HTTP-Redirect binding signs the query string.
 */
readonly class AuthnRequestWriter
{
    /**
     * Get the document of a request.
     *
     * @param AuthnRequest $request
     */
    public function write(AuthnRequest $request): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $root = $document->createElementNS(XmlNamespace::Protocol->value, 'samlp:AuthnRequest');
        $document->appendChild($root);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:saml', XmlNamespace::Assertion->value);
        $root->setAttribute('ID', $request->id);
        $root->setAttribute('Version', $request->version);
        $root->setAttribute(
            'IssueInstant',
            $request->issueInstant->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
        );
        $this->setOptionalAttribute($root, 'Destination', $request->destination);
        $this->setOptionalAttribute($root, 'ForceAuthn', $request->forceAuthn);
        $this->setOptionalAttribute($root, 'IsPassive', $request->isPassive);
        $this->setOptionalAttribute($root, 'ProtocolBinding', $request->protocolBinding);
        $this->setOptionalAttribute($root, 'AssertionConsumerServiceURL', $request->assertionConsumerServiceUrl);
        $this->setOptionalAttribute($root, 'ProviderName', $request->providerName);

        if ($request->issuer !== null) {
            $this->append($root, 'saml:Issuer', $request->issuer->value, XmlNamespace::Assertion);
        }

        if ($request->nameIdPolicy !== null) {
            $policy = $this->append($root, 'samlp:NameIDPolicy');
            $this->setOptionalAttribute($policy, 'Format', $request->nameIdPolicy->format);
            $this->setOptionalAttribute($policy, 'SPNameQualifier', $request->nameIdPolicy->spNameQualifier);
            $this->setOptionalAttribute($policy, 'AllowCreate', $request->nameIdPolicy->allowCreate);
        }

        if ($request->requestedAuthnContext !== null) {
            $context = $this->append($root, 'samlp:RequestedAuthnContext');
            $this->setOptionalAttribute($context, 'Comparison', $request->requestedAuthnContext->comparison?->value);
            foreach ($request->requestedAuthnContext->classRefs as $classRef) {
                $this->append($context, 'saml:AuthnContextClassRef', $classRef, XmlNamespace::Assertion);
            }

            foreach ($request->requestedAuthnContext->declRefs as $declRef) {
                $this->append($context, 'saml:AuthnContextDeclRef', $declRef, XmlNamespace::Assertion);
            }
        }

        return (string)$document->saveXML($root);
    }

    /**
     * Set an attribute, unless its value is null.
     *
     * @param DOMElement $element
     * @param string $name
     * @param string|bool|null $value
     */
    private function setOptionalAttribute(DOMElement $element, string $name, string|bool|null $value): void
    {
        if ($value !== null) {
            $element->setAttribute($name, is_bool($value) ? ($value ? 'true' : 'false') : $value);
        }
    }

    /**
     * Append a child element, with a text or not.
     *
     * @param DOMElement $parent
     * @param string $name The qualified name
     * @param string|null $text
     * @param XmlNamespace $namespace
     */
    private function append(
        DOMElement $parent,
        string $name,
        ?string $text = null,
        XmlNamespace $namespace = XmlNamespace::Protocol
    ): DOMElement {
        $document = $parent->ownerDocument;
        $element = $document->createElementNS($namespace->value, $name);
        $parent->appendChild($element);
        if ($text !== null) {
            $element->appendChild($document->createTextNode($text));
        }

        return $element;
    }
}
