<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Writes the metadata document of an entity.
 *
 * The writer writes the service provider roles, the organization and the contacts of the entity, in the order of the
 * SAML metadata schema. It does not write the identity provider roles, and it does not sign the document.
 */
readonly class Writer
{
    private const string XMLNS_NAMESPACE = 'http://www.w3.org/2000/xmlns/';
    private const string XML_LANG_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';

    /**
     * Get the metadata document of an entity.
     *
     * @param EntityDescriptor $entity
     */
    public function write(EntityDescriptor $entity): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;

        // Each element goes into the document before its children, so the children use the prefixes of the root.
        $root = $document->createElementNS(XmlNamespace::Metadata->value, 'md:EntityDescriptor');
        $document->appendChild($root);
        $root->setAttributeNS(self::XMLNS_NAMESPACE, 'xmlns:ds', XmlNamespace::Signature->value);
        $root->setAttribute('entityID', $entity->entityId);
        $this->setValidity($root, $entity->id, $entity->validUntil, $entity->cacheDuration);

        foreach ($entity->spSsoDescriptors as $descriptor) {
            $this->appendSpSsoDescriptor($root, $descriptor);
        }

        if ($entity->organization !== null) {
            $this->appendOrganization($root, $entity->organization);
        }

        foreach ($entity->contactPersons as $contact) {
            $this->appendContactPerson($root, $contact);
        }

        return (string)$document->saveXML();
    }

    /**
     * Append an SPSSODescriptor element.
     *
     * @param DOMElement $parent
     * @param SpSsoDescriptor $descriptor
     */
    private function appendSpSsoDescriptor(DOMElement $parent, SpSsoDescriptor $descriptor): void
    {
        $element = $this->append($parent, 'md:SPSSODescriptor');
        $this->setValidity($element, $descriptor->id, $descriptor->validUntil, $descriptor->cacheDuration);
        $element->setAttribute('protocolSupportEnumeration', implode(' ', $descriptor->protocolSupportEnumeration));
        $this->setOptionalAttribute($element, 'errorURL', $descriptor->errorUrl);
        $this->setOptionalAttribute($element, 'AuthnRequestsSigned', $descriptor->authnRequestsSigned);
        $this->setOptionalAttribute($element, 'WantAssertionsSigned', $descriptor->wantAssertionsSigned);

        foreach ($descriptor->keyDescriptors as $key) {
            $this->appendKeyDescriptor($element, $key);
        }

        foreach ($descriptor->singleLogoutServices as $endpoint) {
            $this->appendEndpoint($element, 'md:SingleLogoutService', $endpoint);
        }

        foreach ($descriptor->nameIdFormats as $format) {
            $this->append($element, 'md:NameIDFormat', $format);
        }

        foreach ($descriptor->assertionConsumerServices as $endpoint) {
            $this->appendEndpoint($element, 'md:AssertionConsumerService', $endpoint);
        }

        foreach ($descriptor->attributeConsumingServices as $service) {
            $this->appendAttributeConsumingService($element, $service);
        }
    }

    /**
     * Append a KeyDescriptor element.
     *
     * @param DOMElement $parent
     * @param KeyDescriptor $key
     */
    private function appendKeyDescriptor(DOMElement $parent, KeyDescriptor $key): void
    {
        $element = $this->append($parent, 'md:KeyDescriptor');
        $this->setOptionalAttribute($element, 'use', $key->use?->value);

        $keyInfo = $this->append($element, 'ds:KeyInfo', namespace: XmlNamespace::Signature);
        if ($key->keyInfo->keyName !== null) {
            $this->append($keyInfo, 'ds:KeyName', $key->keyInfo->keyName, XmlNamespace::Signature);
        }

        if ($key->keyInfo->x509Certificates) {
            $x509Data = $this->append($keyInfo, 'ds:X509Data', namespace: XmlNamespace::Signature);
            foreach ($key->keyInfo->x509Certificates as $certificate) {
                $this->append($x509Data, 'ds:X509Certificate', $certificate, XmlNamespace::Signature);
            }
        }

        foreach ($key->encryptionMethods as $algorithm) {
            $this->append($element, 'md:EncryptionMethod')->setAttribute('Algorithm', $algorithm);
        }
    }

    /**
     * Append an endpoint element, indexed or not.
     *
     * @param DOMElement $parent
     * @param string $name
     * @param Endpoint|IndexedEndpoint $endpoint
     */
    private function appendEndpoint(DOMElement $parent, string $name, Endpoint|IndexedEndpoint $endpoint): void
    {
        $element = $this->append($parent, $name);
        $element->setAttribute('Binding', $endpoint->binding);
        $element->setAttribute('Location', $endpoint->location);
        $this->setOptionalAttribute($element, 'ResponseLocation', $endpoint->responseLocation);
        if ($endpoint instanceof IndexedEndpoint) {
            $element->setAttribute('index', (string)$endpoint->index);
            $this->setOptionalAttribute($element, 'isDefault', $endpoint->isDefault);
        }
    }

    /**
     * Append an AttributeConsumingService element.
     *
     * @param DOMElement $parent
     * @param AttributeConsumingService $service
     */
    private function appendAttributeConsumingService(DOMElement $parent, AttributeConsumingService $service): void
    {
        $element = $this->append($parent, 'md:AttributeConsumingService');
        $element->setAttribute('index', (string)$service->index);
        $this->setOptionalAttribute($element, 'isDefault', $service->isDefault);
        $this->appendLocalizedStrings($element, 'md:ServiceName', $service->serviceNames);
        $this->appendLocalizedStrings($element, 'md:ServiceDescription', $service->serviceDescriptions);

        foreach ($service->requestedAttributes as $attribute) {
            $requested = $this->append($element, 'md:RequestedAttribute');
            $requested->setAttribute('Name', $attribute->name);
            $this->setOptionalAttribute($requested, 'NameFormat', $attribute->nameFormat);
            $this->setOptionalAttribute($requested, 'FriendlyName', $attribute->friendlyName);
            $this->setOptionalAttribute($requested, 'isRequired', $attribute->isRequired);
            foreach ($attribute->values as $value) {
                $this->append($requested, 'saml:AttributeValue', $value, XmlNamespace::Assertion);
            }
        }
    }

    /**
     * Append an Organization element.
     *
     * @param DOMElement $parent
     * @param Organization $organization
     */
    private function appendOrganization(DOMElement $parent, Organization $organization): void
    {
        $element = $this->append($parent, 'md:Organization');
        $this->appendLocalizedStrings($element, 'md:OrganizationName', $organization->names);
        $this->appendLocalizedStrings($element, 'md:OrganizationDisplayName', $organization->displayNames);
        $this->appendLocalizedStrings($element, 'md:OrganizationURL', $organization->urls);
    }

    /**
     * Append a ContactPerson element.
     *
     * @param DOMElement $parent
     * @param ContactPerson $contact
     */
    private function appendContactPerson(DOMElement $parent, ContactPerson $contact): void
    {
        $element = $this->append($parent, 'md:ContactPerson');
        $element->setAttribute('contactType', $contact->contactType->value);
        $children = [
            'md:Company' => [$contact->company],
            'md:GivenName' => [$contact->givenName],
            'md:SurName' => [$contact->surName],
            'md:EmailAddress' => $contact->emailAddresses,
            'md:TelephoneNumber' => $contact->telephoneNumbers,
        ];
        foreach ($children as $name => $values) {
            foreach ($values as $value) {
                if ($value !== null && $value !== '') {
                    $this->append($element, $name, $value);
                }
            }
        }
    }

    /**
     * Append an element with a language for each string.
     *
     * @param DOMElement $parent
     * @param string $name
     * @param LocalizedString[] $strings
     */
    private function appendLocalizedStrings(DOMElement $parent, string $name, array $strings): void
    {
        foreach ($strings as $string) {
            $this->append($parent, $name, $string->value)
                ->setAttributeNS(self::XML_LANG_NAMESPACE, 'xml:lang', $string->lang);
        }
    }

    /**
     * Set the ID and the validity attributes that an element has.
     *
     * @param DOMElement $element
     * @param string|null $id
     * @param DateTimeImmutable|null $validUntil
     * @param string|null $cacheDuration
     */
    private function setValidity(
        DOMElement $element,
        ?string $id,
        ?DateTimeImmutable $validUntil,
        ?string $cacheDuration
    ): void {
        $this->setOptionalAttribute($element, 'ID', $id);
        $this->setOptionalAttribute(
            $element,
            'validUntil',
            $validUntil?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
        );
        $this->setOptionalAttribute($element, 'cacheDuration', $cacheDuration);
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
     * The text is a node, so the document escapes it.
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
        XmlNamespace $namespace = XmlNamespace::Metadata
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
