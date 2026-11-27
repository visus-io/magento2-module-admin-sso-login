<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\ServiceProviderKey;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterface;
use Visus\AdminSsoLogin\Api\Data\ServiceProviderKeyInterfaceFactory;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;

/**
 * Creates, turns on and off, and deletes the service provider keys.
 *
 * The admin cannot deactivate or delete a key that a provider needs to sign its requests. The signing guard refuses the
 * full change before a key changes.
 */
readonly class KeyManager
{
    /**
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param ServiceProviderKeyInterfaceFactory $keyFactory
     * @param KeyPairValidator $keyPairValidator
     * @param Generator $generator
     * @param SigningGuard $signingGuard
     * @param StatusWarning $statusWarning
     */
    public function __construct(
        private ServiceProviderKeyRepositoryInterface $keyRepository,
        private ServiceProviderKeyInterfaceFactory $keyFactory,
        private KeyPairValidator $keyPairValidator,
        private Generator $generator,
        private SigningGuard $signingGuard,
        private StatusWarning $statusWarning
    ) {
    }

    /**
     * Save a key from a certificate and its private key.
     *
     * @param string $certificate PEM
     * @param string $privateKey PEM
     * @param bool $isActive
     * @throws LocalizedException When the pair is not valid, or the module cannot save it
     */
    public function import(
        string $certificate,
        #[\SensitiveParameter] string $privateKey,
        bool $isActive
    ): ServiceProviderKeyInterface {
        $certificate = trim($certificate);
        $privateKey = trim($privateKey);
        $errors = $this->keyPairValidator->validate($certificate, $privateKey);
        if ($errors) {
            throw new LocalizedException(__(implode(' ', array_map('strval', $errors))));
        }

        return $this->keyRepository->save(
            $this->keyFactory->create()
                ->setX509Cert($certificate . "\n")
                ->setPrivateKey($privateKey . "\n")
                ->setIsActive($isActive)
        );
    }

    /**
     * Generate and save an active key.
     *
     * @throws LocalizedException
     */
    public function generate(): ServiceProviderKeyInterface
    {
        return $this->keyRepository->save($this->generator->generate());
    }

    /**
     * Turn keys on or off.
     *
     * @param ServiceProviderKeyInterface[] $keys
     * @param bool $isActive
     * @return LocalizedException[] The failure of each key that the module could not save, by key ID
     * @throws LocalizedException When the module cannot turn off the keys, because a provider signs with them
     */
    public function setActive(array $keys, bool $isActive): array
    {
        if (!$isActive) {
            $this->signingGuard->assertCanRemove($this->getKeyIds($keys));
        }

        $failures = [];
        foreach ($keys as $key) {
            try {
                $this->keyRepository->save($key->setIsActive($isActive));
            } catch (LocalizedException $exception) {
                $failures[(int)$key->getKeyId()] = $exception;
            }
        }

        return $failures;
    }

    /**
     * Delete keys.
     *
     * @param ServiceProviderKeyInterface[] $keys
     * @return LocalizedException[] The failure of each key that the module could not delete, by key ID
     * @throws LocalizedException When the module cannot delete the keys, because a provider signs with them
     */
    public function delete(array $keys): array
    {
        $this->signingGuard->assertCanRemove($this->getKeyIds($keys));

        $failures = [];
        foreach ($keys as $key) {
            try {
                $this->keyRepository->delete($key);
            } catch (LocalizedException $exception) {
                $failures[(int)$key->getKeyId()] = $exception;
            }
        }

        return $failures;
    }

    /**
     * Get the warning about the keys that remain, if the providers lack one.
     */
    public function getStatusWarning(): ?Phrase
    {
        return $this->statusWarning->get();
    }

    /**
     * Get the IDs of keys.
     *
     * @param ServiceProviderKeyInterface[] $keys
     * @return int[]
     */
    private function getKeyIds(array $keys): array
    {
        return array_map(
            static fn (ServiceProviderKeyInterface $key): int => (int)$key->getKeyId(),
            array_values($keys)
        );
    }
}
