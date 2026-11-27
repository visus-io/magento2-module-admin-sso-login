<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Saml\Encryption\BlockEncryptionAlgorithm;
use Visus\AdminSsoLogin\Saml\Encryption\KeyTransportAlgorithm;
use Visus\AdminSsoLogin\Saml\Binding;
use Visus\AdminSsoLogin\Saml\Metadata\EntityDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\IndexedEndpoint;
use Visus\AdminSsoLogin\Saml\Metadata\KeyDescriptor;
use Visus\AdminSsoLogin\Saml\Metadata\KeyUse;
use Visus\AdminSsoLogin\Saml\Metadata\SpSsoDescriptor;
use Visus\AdminSsoLogin\Saml\Signature\KeyInfo;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\ServiceProvider\Endpoints;

/**
 * Builds the service provider metadata that an identity provider needs.
 *
 * The metadata lists the certificates of the active service provider keys that have not expired. Thus the IdP knows the
 * next key before a rollover. The metadata lists the certificates only for the uses that the provider settings enable.
 * An encryption key lists the algorithms that the decryptor accepts, AES-GCM first, so the IdP can choose one.
 */
readonly class SpMetadataBuilder
{
    /**
     * The encryption algorithms that the metadata offers, in the order of preference.
     */
    private const array ENCRYPTION_METHODS = [
        BlockEncryptionAlgorithm::Aes256Gcm,
        BlockEncryptionAlgorithm::Aes128Gcm,
        BlockEncryptionAlgorithm::Aes256Cbc,
        BlockEncryptionAlgorithm::Aes128Cbc,
        KeyTransportAlgorithm::RsaOaepMgf1p,
        KeyTransportAlgorithm::RsaOaep,
    ];

    /**
     * @param Endpoints $endpoints
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param Settings $settings
     * @param CertificateFormatter $certificateFormatter
     */
    public function __construct(
        private Endpoints $endpoints,
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private Settings $settings,
        private CertificateFormatter $certificateFormatter
    ) {
    }

    /**
     * Get the service provider entity of a provider.
     *
     * @param ProviderInterface $provider
     * @throws LocalizedException When the provider signs or encrypts, and there is no usable key
     */
    public function build(ProviderInterface $provider): EntityDescriptor
    {
        $settings = $this->settings->normalize($provider->getSettings());
        $uses = array_keys(array_filter([
            KeyUse::Signing->value => $settings[Settings::SIGN_AUTHN_REQUEST],
            KeyUse::Encryption->value => $settings[Settings::WANT_ASSERTIONS_ENCRYPTED],
        ]));
        $nameIdFormat = (string)$provider->getNameIdFormat();
        $isFormatAdvertised = $nameIdFormat !== '' && NameIdFormat::tryFrom($nameIdFormat)?->isSupported() !== false;

        return new EntityDescriptor(
            $this->endpoints->getEntityId($provider),
            spSsoDescriptors: [
                new SpSsoDescriptor(
                    [XmlNamespace::Protocol->value],
                    [new IndexedEndpoint(Binding::HttpPost->value, $this->endpoints->getAcsUrl($provider), 0, true)],
                    $uses ? $this->getKeyDescriptors($uses) : [],
                    nameIdFormats: $isFormatAdvertised ? [$nameIdFormat] : [],
                    authnRequestsSigned: (bool)$settings[Settings::SIGN_AUTHN_REQUEST],
                    wantAssertionsSigned: (bool)$settings[Settings::WANT_ASSERTIONS_SIGNED]
                ),
            ]
        );
    }

    /**
     * Get a key descriptor for each use of each usable key.
     *
     * @param string[] $uses
     * @return KeyDescriptor[]
     * @throws LocalizedException When there is no usable key
     */
    private function getKeyDescriptors(array $uses): array
    {
        $certificates = [];
        foreach ($this->keyRepository->getSigningList() as $key) {
            foreach ($this->certificateFormatter->split((string)$key->getX509Cert()) as $pem) {
                $certificates[] = (string)preg_replace('/-----[A-Z ]+-----|\s+/', '', $pem);
            }
        }

        if (!$certificates) {
            throw new LocalizedException(__(
                'This identity provider signs authentication requests or encrypts assertions. There is no active '
                . 'service provider key that has not expired. Generate a service provider key first.'
            ));
        }

        $descriptors = [];
        foreach ($uses as $use) {
            foreach ($certificates as $certificate) {
                $keyUse = KeyUse::from($use);
                $descriptors[] = new KeyDescriptor(
                    new KeyInfo([$certificate]),
                    $keyUse,
                    $keyUse === KeyUse::Encryption
                        ? array_map(static fn (\BackedEnum $method): string => $method->value, self::ENCRYPTION_METHODS)
                        : []
                );
            }
        }

        return $descriptors;
    }
}
