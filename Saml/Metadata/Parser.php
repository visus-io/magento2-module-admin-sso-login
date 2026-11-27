<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml\Metadata;

use DOMElement;
use DOMXPath;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Signature\KeyInfo;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Reads the entities of a SAML metadata document.
 *
 * The parser reads the parts of the identity provider role that a provider needs: the endpoints, the keys, the
 * NameID formats and the attributes. It ignores the service provider roles, and it does not check the signature of
 * the document. The admin who uploads a file trusts it.
 */
readonly class Parser
{
    public const int MAX_SIZE = 1048576;

    private const string XML_LANG_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';
    private const string WSFED_NAMESPACE = 'http://docs.oasis-open.org/wsfed/federation/200706';
    private const string WSFED_AUTH_NAMESPACE = 'http://docs.oasis-open.org/wsfed/authorization/200706';

    /**
     * @param XmlLoader $xmlLoader
     */
    public function __construct(
        private XmlLoader $xmlLoader
    ) {
    }

    /**
     * Get the entities of a metadata document.
     *
     * @param string $xml An EntityDescriptor or an EntitiesDescriptor document
     * @return EntityDescriptor[]
     * @throws LocalizedException When the document is not SAML metadata
     */
    public function parse(string $xml): array
    {
        if (trim($xml) === '') {
            throw new LocalizedException(__('The metadata file is empty.'));
        }

        if (strlen($xml) > self::MAX_SIZE) {
            throw new LocalizedException(__('The metadata file is larger than %1 bytes.', self::MAX_SIZE));
        }

        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new LocalizedException(__('The metadata file must not contain a document type declaration.'));
        }

        $document = $this->xmlLoader->load($xml);
        if ($document === null) {
            throw new LocalizedException(__('The metadata file is not a valid XML document.'));
        }

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('md', XmlNamespace::Metadata->value);
        $xpath->registerNamespace('ds', XmlNamespace::Signature->value);
        $xpath->registerNamespace('saml', XmlNamespace::Assertion->value);
        $xpath->registerNamespace('fed', self::WSFED_NAMESPACE);
        $xpath->registerNamespace('auth', self::WSFED_AUTH_NAMESPACE);

        $root = $document->documentElement;
        if ($root->namespaceURI !== XmlNamespace::Metadata->value) {
            throw new LocalizedException(__('The file is not SAML 2.0 metadata.'));
        }

        $elements = match ($root->localName) {
            'EntityDescriptor' => [$root],
            'EntitiesDescriptor' => array_values(array_filter(
                $this->getElements($xpath, './/md:EntityDescriptor', $root),
                static fn (DOMElement $element): bool => trim($element->getAttribute('entityID')) !== ''
            )),
            default => throw new LocalizedException(__('The file is not SAML 2.0 metadata.')),
        };

        return array_map(fn (DOMElement $element): EntityDescriptor => $this->readEntity($xpath, $element), $elements);
    }

    /**
     * Read an EntityDescriptor element.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element
     * @throws LocalizedException When the entity has no entity ID
     */
    private function readEntity(DOMXPath $xpath, DOMElement $element): EntityDescriptor
    {
        $entityId = trim($element->getAttribute('entityID'));
        if ($entityId === '') {
            throw new LocalizedException(__('An entity of the metadata file has no entity ID.'));
        }

        $organization = $this->getElements($xpath, 'md:Organization', $element)[0] ?? null;

        return new EntityDescriptor(
            $entityId,
            array_map(
                fn (DOMElement $idp): IdpSsoDescriptor => $this->readIdpSsoDescriptor($xpath, $idp),
                $this->getElements($xpath, 'md:IDPSSODescriptor', $element)
            ),
            [],
            $organization ? $this->readOrganization($xpath, $organization) : null,
            [],
            $this->getOptionalAttribute($element, 'ID'),
            offeredClaims: $this->readOfferedClaims($xpath, $element)
        );
    }

    /**
     * Read an IDPSSODescriptor element.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element
     */
    private function readIdpSsoDescriptor(DOMXPath $xpath, DOMElement $element): IdpSsoDescriptor
    {
        $protocols = preg_split(
            '/\s+/',
            trim($element->getAttribute('protocolSupportEnumeration')),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        return new IdpSsoDescriptor(
            $protocols ?: [],
            $this->readEndpoints($xpath, 'md:SingleSignOnService', $element),
            array_map(
                fn (DOMElement $key): KeyDescriptor => $this->readKeyDescriptor($xpath, $key),
                $this->getElements($xpath, 'md:KeyDescriptor', $element)
            ),
            $this->readEndpoints($xpath, 'md:SingleLogoutService', $element),
            $this->getTexts($xpath, 'md:NameIDFormat', $element),
            $this->readAttributes($xpath, $element),
            match (trim($element->getAttribute('WantAuthnRequestsSigned'))) {
                'true', '1' => true,
                'false', '0' => false,
                default => null,
            },
            $this->getOptionalAttribute($element, 'errorURL'),
            $this->getOptionalAttribute($element, 'ID')
        );
    }

    /**
     * Read the endpoints that have a binding and a location.
     *
     * @param DOMXPath $xpath
     * @param string $query
     * @param DOMElement $context
     * @return Endpoint[]
     */
    private function readEndpoints(DOMXPath $xpath, string $query, DOMElement $context): array
    {
        $endpoints = [];
        foreach ($this->getElements($xpath, $query, $context) as $element) {
            $binding = trim($element->getAttribute('Binding'));
            $location = trim($element->getAttribute('Location'));
            if ($binding !== '' && $location !== '') {
                $endpoints[] = new Endpoint(
                    $binding,
                    $location,
                    $this->getOptionalAttribute($element, 'ResponseLocation')
                );
            }
        }

        return $endpoints;
    }

    /**
     * Read a KeyDescriptor element.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element
     */
    private function readKeyDescriptor(DOMXPath $xpath, DOMElement $element): KeyDescriptor
    {
        $certificates = array_map(
            static fn (string $value): string => (string)preg_replace('/\s+/', '', $value),
            $this->getTexts($xpath, 'ds:KeyInfo/ds:X509Data/ds:X509Certificate', $element)
        );
        $encryptionMethods = [];
        foreach ($this->getElements($xpath, 'md:EncryptionMethod', $element) as $method) {
            $algorithm = trim($method->getAttribute('Algorithm'));
            if ($algorithm !== '') {
                $encryptionMethods[] = $algorithm;
            }
        }

        return new KeyDescriptor(
            new KeyInfo(
                array_values(array_filter($certificates, static fn (string $value): bool => $value !== '')),
                $this->getTexts($xpath, 'ds:KeyInfo/ds:KeyName', $element)[0] ?? null
            ),
            KeyUse::tryFrom(trim($element->getAttribute('use'))),
            $encryptionMethods
        );
    }

    /**
     * Read the claims that the WS-Federation roles of an entity offer.
     *
     * Microsoft Entra ID and AD FS list their claims there, and not as attributes of the SAML role.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element The EntityDescriptor element
     * @return Attribute[]
     */
    private function readOfferedClaims(DOMXPath $xpath, DOMElement $element): array
    {
        $claims = [];
        $query = 'md:RoleDescriptor/fed:ClaimTypesOffered/auth:ClaimType';
        foreach ($this->getElements($xpath, $query, $element) as $claim) {
            $uri = trim($claim->getAttribute('Uri'));
            if ($uri === '' || isset($claims[$uri])) {
                continue;
            }

            $claims[$uri] = new Attribute(
                $uri,
                null,
                $this->getTexts($xpath, 'auth:DisplayName', $claim)[0] ?? null
            );
        }

        return array_values($claims);
    }

    /**
     * Read the attributes that an identity provider role says it can supply.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element The IDPSSODescriptor element
     * @return Attribute[]
     */
    private function readAttributes(DOMXPath $xpath, DOMElement $element): array
    {
        $attributes = [];
        foreach ($this->getElements($xpath, 'saml:Attribute', $element) as $attribute) {
            $name = trim($attribute->getAttribute('Name'));
            if ($name === '') {
                continue;
            }

            $attributes[] = new Attribute(
                $name,
                $this->getOptionalAttribute($attribute, 'NameFormat'),
                $this->getOptionalAttribute($attribute, 'FriendlyName'),
                $this->getTexts($xpath, 'saml:AttributeValue', $attribute)
            );
        }

        return $attributes;
    }

    /**
     * Read an Organization element.
     *
     * @param DOMXPath $xpath
     * @param DOMElement $element
     */
    private function readOrganization(DOMXPath $xpath, DOMElement $element): Organization
    {
        return new Organization(
            $this->readLocalizedStrings($xpath, 'md:OrganizationName', $element),
            $this->readLocalizedStrings($xpath, 'md:OrganizationDisplayName', $element),
            $this->readLocalizedStrings($xpath, 'md:OrganizationURL', $element)
        );
    }

    /**
     * Read the elements that have a text and a language.
     *
     * @param DOMXPath $xpath
     * @param string $query
     * @param DOMElement $context
     * @return LocalizedString[]
     */
    private function readLocalizedStrings(DOMXPath $xpath, string $query, DOMElement $context): array
    {
        $strings = [];
        foreach ($this->getElements($xpath, $query, $context) as $element) {
            $value = trim($element->textContent);
            if ($value !== '') {
                $strings[] = new LocalizedString($value, $element->getAttributeNS(self::XML_LANG_NAMESPACE, 'lang'));
            }
        }

        return $strings;
    }

    /**
     * Get the trimmed texts of the elements that are not empty.
     *
     * @param DOMXPath $xpath
     * @param string $query
     * @param DOMElement $context
     * @return string[]
     */
    private function getTexts(DOMXPath $xpath, string $query, DOMElement $context): array
    {
        $texts = [];
        foreach ($this->getElements($xpath, $query, $context) as $element) {
            $text = trim($element->textContent);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * Get the elements that an XPath query finds.
     *
     * @param DOMXPath $xpath
     * @param string $query
     * @param DOMElement $context
     * @return DOMElement[]
     */
    private function getElements(DOMXPath $xpath, string $query, DOMElement $context): array
    {
        $nodes = $xpath->query($query, $context);
        if ($nodes === false) {
            return [];
        }

        $elements = [];
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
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
}
