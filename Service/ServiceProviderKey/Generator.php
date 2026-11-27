<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Exception\LocalizedException;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterfaceFactory;

/**
 * Creates a service provider key pair with a self-signed certificate.
 *
 * SAML uses the certificate only to carry the public key, so it does not need a certificate authority.
 */
readonly class Generator
{
    public const int KEY_BITS = 3072;
    public const int VALIDITY_DAYS = 1095;

    private const string DIGEST = 'sha256';
    private const string ORGANIZATION = 'Magento Admin SSO';

    /**
     * @param ServiceProviderKeyInterfaceFactory $serviceProviderKeyFactory
     * @param UrlInterface $backendUrl
     */
    public function __construct(
        private ServiceProviderKeyInterfaceFactory $serviceProviderKeyFactory,
        private UrlInterface $backendUrl
    ) {
    }

    /**
     * Create an RSA key and its certificate.
     *
     * This method does not save the key. The certificate subject is the host name of the admin.
     *
     * @param bool $isActive
     * @throws LocalizedException
     */
    public function generate(bool $isActive = true): ServiceProviderKeyInterface
    {
        $options = ['digest_alg' => self::DIGEST];
        $key = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => self::KEY_BITS,
        ] + $options);
        if ($key === false) {
            $this->fail();
        }

        $request = openssl_csr_new(
            ['commonName' => $this->getCommonName(), 'organizationName' => self::ORGANIZATION],
            $key,
            $options
        );
        if ($request === false || $request === true) {
            $this->fail();
        }

        $serial = random_int(1, PHP_INT_MAX);
        $certificate = openssl_csr_sign($request, null, $key, self::VALIDITY_DAYS, $options, $serial);
        if ($certificate === false
            || !openssl_x509_export($certificate, $certificatePem)
            || !openssl_pkey_export($key, $privateKeyPem)
        ) {
            $this->fail();
        }

        return $this->serviceProviderKeyFactory->create()
            ->setX509Cert($certificatePem)
            ->setPrivateKey($privateKeyPem)
            ->setIsActive($isActive);
    }

    /**
     * Get the host name of the admin.
     */
    private function getCommonName(): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $host = parse_url($this->backendUrl->getBaseUrl(), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? substr($host, 0, 64) : 'magento';
    }

    /**
     * Report the OpenSSL error.
     *
     * @throws LocalizedException
     */
    private function fail(): never
    {
        $messages = [];

        while (($message = openssl_error_string()) !== false) {
            $messages[] = $message;
        }

        throw new LocalizedException(
            __('The module cannot generate the service provider key: %1', implode('; ', $messages) ?: 'OpenSSL error')
        );
    }
}
