<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Assertion\Attribute;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Metadata\Endpoint;
use Visus\AdminSsoLogin\Saml\Metadata\EntityDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\IdpSsoDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\KeyUse;
use Visus\AdminSsoLogin\Saml\Metadata\LocalizedString;
use Visus\AdminSsoLogin\Saml\Metadata\Organization;
use Visus\AdminSsoLogin\Saml\Metadata\Parser;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Ui\DataProvider\Provider\FormDataProvider;

/**
 * Turns the metadata of identity providers into values of the provider form.
 *
 * The import saves nothing. The admin examines the values in the form, and the save checks them as usual.
 */
readonly class MetadataImporter
{
    public const string ENTITY_ID = 'entity_id';
    public const string VALUES = 'values';
    public const string WARNINGS = 'warnings';
    public const string ERROR = 'error';
    public const string AVAILABLE_ATTRIBUTES = 'available_attributes';

    /**
     * @param Parser $parser
     * @param CertificateFormatter $certificateFormatter
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param AttributeAliases $attributeAliases
     * @param AttributePresets $attributePresets
     */
    public function __construct(
        private Parser $parser,
        private CertificateFormatter $certificateFormatter,
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private AttributeAliases $attributeAliases,
        private AttributePresets $attributePresets
    ) {
    }

    /**
     * Get the form values of each identity provider of a metadata document.
     *
     * Each item has the entity ID. An item that the form can import also has the form values, the warnings and the
     * attributes that the IdP says it supplies. Each other item has the reason why the import is not possible. The form
     * values use the data scopes of the form fields, such as "settings.want_assertions_signed".
     *
     * @param string $xml
     * @return array<int,array<string,mixed>>
     * @throws LocalizedException When the document is not SAML metadata, or describes no identity provider
     */
    public function import(string $xml): array
    {
        $providers = [];
        foreach ($this->parser->parse($xml) as $entity) {
            $descriptor = $this->getSaml2Descriptor($entity);
            if ($descriptor === null) {
                continue;
            }

            try {
                $providers[] = [self::ENTITY_ID => $entity->entityId] + $this->toFormValues($entity, $descriptor);
            } catch (LocalizedException $exception) {
                $providers[] = [self::ENTITY_ID => $entity->entityId, self::ERROR => $exception->getMessage()];
            }
        }

        if (!$providers) {
            throw new LocalizedException(__('The metadata file does not describe a SAML 2.0 identity provider.'));
        }

        return $providers;
    }

    /**
     * Get the first identity provider role of an entity that supports SAML 2.0.
     *
     * @param EntityDescriptor $entity
     */
    private function getSaml2Descriptor(EntityDescriptor $entity): ?IdpSsoDescriptor
    {
        return array_find(
            $entity->idpSsoDescriptors,
            fn (IdpSsoDescriptor $descriptor): bool => in_array(
                XmlNamespace::Protocol->value,
                $descriptor->protocolSupportEnumeration,
                true
            )
        );
    }

    /**
     * Get the form values and the warnings of an identity provider.
     *
     * @param EntityDescriptor $entity
     * @param IdpSsoDescriptor $descriptor
     * @return array<string,mixed>
     * @throws LocalizedException When the provider has no HTTP-Redirect endpoint or no usable signing certificate
     */
    private function toFormValues(EntityDescriptor $entity, IdpSsoDescriptor $descriptor): array
    {
        $warnings = [];
        $certificates = $this->getSigningCertificates($descriptor, $warnings);
        $values = [
            ProviderInterface::IDP_ENTITY_ID => $entity->entityId,
            ProviderInterface::IDP_SSO_URL => $this->getSsoUrl($descriptor),
            ProviderInterface::IDP_X509_CERT => $certificates,
            FormDataProvider::CERTIFICATE_SUMMARY => $this->certificateFormatter->format($certificates),
        ];

        $nameIdFormat = $this->getNameIdFormat($descriptor);
        if ($nameIdFormat !== null) {
            $values[ProviderInterface::NAME_ID_FORMAT] = $nameIdFormat->value;
        }

        if ($descriptor->wantAuthnRequestsSigned) {
            $values[ProviderInterface::SETTINGS . '.' . Settings::SIGN_AUTHN_REQUEST] = '1';
            if (!$this->keyRepository->getSigningList()) {
                $warnings[] = (string)__(
                    'The IdP wants signed authentication requests. Activate or generate a service provider key that'
                    . ' has not expired before you save.'
                );
            }
        }

        $name = $entity->organization ? $this->getDisplayName($entity->organization) : null;
        if ($name !== null) {
            $values[ProviderInterface::NAME] = $name;
        }

        // The attributes of the SAML role come first, then the claims of the WS-Federation roles.
        $attributes = [...$descriptor->attributes, ...$entity->offeredClaims];
        $mapping = $this->attributeAliases->match($attributes);
        if (!$mapping) {
            $mapping = $this->getPresetMapping($entity->entityId, $warnings);
        }

        $values += $this->toMappingValues($mapping);

        return [
            self::VALUES => $values,
            self::WARNINGS => $warnings,
            self::AVAILABLE_ATTRIBUTES => array_map(
                static fn (Attribute $attribute): array => [
                    'name' => $attribute->name,
                    'friendly_name' => $attribute->friendlyName,
                ],
                $attributes
            ),
        ];
    }

    /**
     * Get the mapping of the preset of an IdP, for metadata that lists no attributes.
     *
     * @param string $entityId
     * @param string[] $warnings Gets a warning when a preset applies
     * @return array<string,string> The attribute name of each target, as AttributeAliases::match() returns it
     */
    private function getPresetMapping(string $entityId, array &$warnings): array
    {
        $code = $this->attributePresets->detect($entityId);
        if ($code === null) {
            return [];
        }

        $preset = $this->attributePresets->getAll()[$code];
        $warnings[] = (string)__(
            'The metadata lists no attributes. The %1 preset filled in the attribute mapping. Compare it with the'
            . ' claims of the IdP.',
            __($preset[AttributePresets::LABEL])
        );
        if ($preset[AttributePresets::NOTE] !== null) {
            $warnings[] = (string)__($preset[AttributePresets::NOTE]);
        }

        $mapping = $preset[AttributePresets::MAPPING];
        if ($preset[AttributePresets::GROUPS] !== null) {
            $mapping[AttributeAliases::GROUPS] = $preset[AttributePresets::GROUPS];
        }

        return $mapping;
    }

    /**
     * Get the form values of the attribute mapping and of the group attribute.
     *
     * @param array<string,string> $mapping The attribute name of each user field and of AttributeAliases::GROUPS
     * @return array<string,string>
     */
    private function toMappingValues(array $mapping): array
    {
        $values = [];
        foreach ($mapping as $target => $name) {
            $scope = match ($target) {
                AttributeAliases::GROUPS => Settings::ROLE_MAPPING . '.' . Settings::ATTRIBUTE,
                default => Settings::ATTRIBUTE_MAPPING . '.' . $target,
            };
            $values[ProviderInterface::SETTINGS . '.' . $scope] = $name;
        }

        return $values;
    }

    /**
     * Get the HTTP-Redirect single sign-on URL, the only binding that the module sends requests with.
     *
     * @param IdpSsoDescriptor $descriptor
     * @throws LocalizedException When the provider has no HTTP-Redirect endpoint
     */
    private function getSsoUrl(IdpSsoDescriptor $descriptor): string
    {
        $endpoint = array_find(
            $descriptor->singleSignOnServices,
            fn (Endpoint $endpoint): bool => $endpoint->binding === Binding::HttpRedirect->value
        );

        return $endpoint?->location
            ?? throw new LocalizedException(__('The IdP has no single sign-on URL with the HTTP-Redirect binding.'));
    }

    /**
     * Get the signing certificates in PEM format, one after the other.
     *
     * A key without a use signs and encrypts, so it counts as a signing key.
     *
     * @param IdpSsoDescriptor $descriptor
     * @param string[] $warnings Gets a warning for each expired certificate
     * @throws LocalizedException When the provider has no signing certificate, or a certificate does not parse or
     *     is not an RSA certificate
     */
    private function getSigningCertificates(IdpSsoDescriptor $descriptor, array &$warnings): string
    {
        $certificates = [];
        foreach ($descriptor->keyDescriptors as $key) {
            if ($key->use === KeyUse::Encryption) {
                continue;
            }

            foreach ($key->keyInfo->x509Certificates as $base64) {
                $certificates[$base64] = "-----BEGIN CERTIFICATE-----\n"
                    . chunk_split($base64, 64, "\n")
                    . '-----END CERTIFICATE-----';
            }
        }

        if (!$certificates) {
            throw new LocalizedException(__('The IdP has no signing certificate.'));
        }

        foreach (array_values($certificates) as $index => $pem) {
            $details = openssl_x509_parse($pem);
            if ($details === false) {
                throw new LocalizedException(
                    __('IdP signing certificate %1 is not a valid X.509 certificate.', $index + 1)
                );
            }

            if (!$this->certificateFormatter->isRsa($pem)) {
                throw new LocalizedException(
                    __(
                        'IdP signing certificate %1 is not an RSA certificate. The module does not support ECDSA.',
                        $index + 1
                    )
                );
            }

            if ((int)$details['validTo_time_t'] < time()) {
                $warnings[] = (string)__(
                    'IdP signing certificate %1 expired on %2.',
                    $this->certificateFormatter->formatFingerprint($pem),
                    gmdate('Y-m-d', (int)$details['validTo_time_t'])
                );
            }
        }

        return implode("\n", $certificates);
    }

    /**
     * Get the NameID format to request: the email address if the IdP supports it, or the only supported format.
     *
     * @param IdpSsoDescriptor $descriptor
     * @return NameIdFormat|null Null to keep the value of the form
     */
    private function getNameIdFormat(IdpSsoDescriptor $descriptor): ?NameIdFormat
    {
        $formats = [];
        foreach ($descriptor->nameIdFormats as $value) {
            $format = NameIdFormat::tryFrom($value);
            if ($format?->isSupported()) {
                $formats[$format->value] = $format;
            }
        }

        $formats = array_values($formats);

        if (in_array(NameIdFormat::EmailAddress, $formats, true)) {
            return NameIdFormat::EmailAddress;
        }

        return count($formats) === 1 ? $formats[0] : null;
    }

    /**
     * Get the English display name of the organization, or its first display name or name.
     *
     * @param Organization $organization
     */
    private function getDisplayName(Organization $organization): ?string
    {
        $names = $organization->displayNames ?: $organization->names;
        $name = array_find(
            $names,
            fn (LocalizedString $name): bool => str_starts_with(strtolower($name->lang), 'en')
        ) ?? $names[0] ?? null;

        return $name === null ? null : mb_substr($name->value, 0, 255);
    }
}
