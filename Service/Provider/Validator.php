<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Magento\Framework\Phrase;
use Visus\AdminSsoLogin\Api\Data\ProviderInterface;
use Visus\AdminSsoLogin\Api\ServiceProviderKeyRepositoryInterface;
use Visus\AdminSsoLogin\Model\Source\AdminRole;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison;
use Visus\AdminSsoLogin\Service\CertificateFormatter;
use Visus\AdminSsoLogin\Service\ServiceProviderKey\RequestSigningKey;

/**
 * Checks a provider before the save.
 *
 * The repository calls it, so a save through the admin forms or through code that uses the repository passes the same
 * checks.
 *
 * An inactive provider can be a draft without the IdP details. The admin gives the service provider metadata to the IdP
 * first, and imports the IdP metadata later. The details that a draft has must be valid.
 *
 * @noinspection PhpClassCanBeReadonlyInspection
 */
class Validator
{
    public const string CODE_PATTERN = '/^[a-z0-9_-]{1,64}$/';

    private const int MAX_NAME_LENGTH = 255;
    private const int MAX_URL_LENGTH = 1024;

    /**
     * The NameID formats that can be the email address, when no attribute gives the email address. An unspecified
     * NameID is frequently the email address.
     */
    private const array EMAIL_NAME_ID_FORMATS = [null, NameIdFormat::Unspecified, NameIdFormat::EmailAddress];

    /**
     * @param CertificateFormatter $certificateFormatter
     * @param Settings $settingsShape
     * @param ServiceProviderKeyRepositoryInterface $keyRepository
     * @param AdminRole $adminRoles
     * @param RequestSigningKey $requestSigningKey
     */
    public function __construct(
        private readonly CertificateFormatter $certificateFormatter,
        private readonly Settings $settingsShape,
        private readonly ServiceProviderKeyRepositoryInterface $keyRepository,
        private readonly AdminRole $adminRoles,
        private readonly RequestSigningKey $requestSigningKey
    ) {
    }

    /**
     * Get the problems of a provider.
     *
     * @param ProviderInterface $provider
     * @return Phrase[] Empty when the provider is valid
     */
    public function validate(ProviderInterface $provider): array
    {
        $errors = [];

        if (!preg_match(self::CODE_PATTERN, (string)$provider->getCode())) {
            $errors[] = __(
                'The provider code must have 1 to 64 characters: lowercase letters, digits, "_" and "-".'
            );
        }

        $name = trim((string)$provider->getName());
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            $errors[] = __('The provider name must have 1 to %1 characters.', self::MAX_NAME_LENGTH);
        }

        array_push($errors, ...$this->validateIdentityProvider($provider));

        $settings = $this->settingsShape->normalize($provider->getSettings());
        $nameIdFormat = $provider->getNameIdFormat();
        if ($nameIdFormat !== null && $nameIdFormat !== '' && NameIdFormat::tryFrom($nameIdFormat) === null) {
            $errors[] = __('The "%1" NameID format is unknown.', $nameIdFormat);
        } elseif (NameIdFormat::tryFrom((string)$nameIdFormat)?->isSupported() === false) {
            $errors[] = __(
                'The module does not support the "%1" NameID format. Use the email address, persistent or'
                . ' unspecified format.',
                $nameIdFormat
            );
        } elseif ($provider->isActive()
            && $settings[Settings::ATTRIBUTE_MAPPING]['email'] === null
            && !in_array(NameIdFormat::tryFrom((string)$nameIdFormat), self::EMAIL_NAME_ID_FORMATS, true)
        ) {
            $errors[] = __(
                'Enter the email attribute, or use the email address NameID format. A NameID of the "%1" format is'
                . ' not an email address.',
                $nameIdFormat
            );
        }

        // When the provider refuses a user that matches no rule, the rules give the role of each user.
        $roleMapping = $settings[Settings::ROLE_MAPPING];
        $isRoleFromRules = $roleMapping[Settings::DENY_UNMATCHED] && $roleMapping[Settings::RULES];
        $roleId = $provider->getDefaultRoleId();
        if ($provider->isAutoProvision() && !$roleId && !$isRoleFromRules) {
            $errors[] = __('Select the role for the users that the provider creates.');
        } elseif ($roleId && !$this->isAdminRole($roleId)) {
            $errors[] = __('The role with the "%1" ID is not an admin user role.', $roleId);
        }

        array_push($errors, ...$this->validateSettings($provider->getSettings()));
        array_push($errors, ...$this->validateUserFieldRows($provider->getSettings()));
        array_push($errors, ...$this->validateCustomAttributes($provider->getSettings()));
        array_push($errors, ...$this->validateRoleMapping($provider->getSettings()));
        array_push($errors, ...$this->validateSecurity($provider));

        return $errors;
    }

    /**
     * Check the IdP details, which an active provider needs, and which a draft may leave empty.
     *
     * @param ProviderInterface $provider
     * @return Phrase[]
     */
    private function validateIdentityProvider(ProviderInterface $provider): array
    {
        $isRequired = $provider->isActive();
        $entityId = trim((string)$provider->getIdpEntityId());
        $ssoUrl = trim((string)$provider->getIdpSsoUrl());
        $certificates = trim((string)$provider->getIdpX509Cert());
        if ($isRequired && $entityId === '' && $ssoUrl === '' && $certificates === '') {
            return [__(
                'To activate the provider, enter the IdP details, or import the IdP metadata. '
                . 'You can save an inactive provider without them.'
            )];
        }

        $errors = [];
        if ($entityId === '' ? $isRequired : strlen($entityId) > self::MAX_URL_LENGTH) {
            $errors[] = __('The IdP entity ID must have 1 to %1 characters.', self::MAX_URL_LENGTH);
        }

        if ($ssoUrl === '' ? $isRequired : !$this->isHttpsUrl($ssoUrl)) {
            $errors[] = __('The IdP single sign-on URL must be an HTTPS URL.');
        }

        if ($certificates !== '' || $isRequired) {
            array_push($errors, ...$this->validateCertificates($certificates));
        }

        return $errors;
    }

    /**
     * Check that the value contains at least one certificate, and that each certificate parses.
     *
     * @param string $value
     * @return Phrase[]
     */
    private function validateCertificates(string $value): array
    {
        $certificates = $this->certificateFormatter->split($value);
        if (!$certificates) {
            return [__('Enter at least one IdP signing certificate in PEM format.')];
        }

        $errors = [];
        foreach ($certificates as $index => $pem) {
            // openssl_x509_read() gives a warning for a certificate that does not parse.
            if (openssl_x509_parse($pem) === false) {
                $errors[] = __('IdP signing certificate %1 is not a valid X.509 certificate.', $index + 1);
            } elseif (!$this->certificateFormatter->isRsa($pem)) {
                $errors[] = __(
                    'IdP signing certificate %1 is not an RSA certificate. The module does not support ECDSA.',
                    $index + 1
                );
            }
        }

        return $errors;
    }

    /**
     * Check the enum values of the settings.
     *
     * Settings::normalize() replaces an unknown or prohibited value with the default. A typo must not change the
     * signing options without a message, so the save fails instead.
     *
     * @param array<string,mixed> $settings
     * @return Phrase[]
     */
    private function validateSettings(array $settings): array
    {
        $errors = [];
        $signatureAlgorithm = $settings[Settings::SIGNATURE_ALGORITHM] ?? null;
        if ($signatureAlgorithm !== null && $signatureAlgorithm !== ''
            && !$this->settingsShape->isSignatureAlgorithmAllowed($signatureAlgorithm)
        ) {
            $errors[] = __(
                'The module does not support the signature algorithm. Do not use SHA-1 or ECDSA algorithms.'
            );
        }

        $digestAlgorithm = $settings[Settings::DIGEST_ALGORITHM] ?? null;
        if ($digestAlgorithm !== null && $digestAlgorithm !== ''
            && !$this->settingsShape->isDigestAlgorithmAllowed($digestAlgorithm)
        ) {
            $errors[] = __('The module does not support the digest algorithm. Do not use SHA-1 algorithms.');
        }

        $comparison = $settings[Settings::AUTHN_CONTEXT_COMPARISON] ?? null;
        if ($comparison !== null && $comparison !== ''
            && (!is_string($comparison) || AuthnContextComparison::tryFrom($comparison) === null)
        ) {
            $errors[] = __('The authentication context comparison is unknown.');
        } elseif (is_string($comparison) && AuthnContextComparison::tryFrom($comparison)?->isSupported() === false) {
            $errors[] = __('The module does not support the "%1" authentication context comparison.', $comparison);
        }

        // An empty multiselect posts an empty string.
        $classes = $settings[Settings::REQUESTED_AUTHN_CONTEXT] ?? [];
        foreach (is_array($classes) ? $classes : [$classes] as $class) {
            if ($class === null || $class === '') {
                continue;
            }

            if (!is_string($class) || AuthnContextClass::tryFrom($class) === null) {
                $errors[] = __('The requested authentication context contains an unknown class.');
                break;
            }

            if (AuthnContextClass::from($class)->isSupported() === false) {
                $errors[] = __('The module does not support the "%1" authentication context class.', $class);
            }
        }

        return $errors;
    }

    /**
     * Check the additional user field rows that the form posts.
     *
     * Each row needs a known field and an attribute, and a field has one row.
     *
     * @param array<string,mixed> $settings
     * @return Phrase[]
     */
    private function validateUserFieldRows(array $settings): array
    {
        $errors = [];
        $fields = [];
        $labels = $this->settingsShape->getAdditionalUserFields();
        foreach ($this->getRows($settings[Settings::ADDITIONAL_USER_FIELDS] ?? null) as $row) {
            $field = $this->getText($row[Settings::FIELD] ?? null);
            $attribute = $this->getText($row[Settings::ATTRIBUTE] ?? null);
            if ($field === '' && $attribute === '') {
                continue;
            }

            if ($field === '') {
                $errors[] = __('Select the admin user field that the "%1" attribute fills.', $attribute);
            } elseif (!isset($labels[$field])) {
                $errors[] = __('An IdP attribute cannot fill the "%1" admin user field.', $field);
            } elseif (in_array($field, $fields, true)) {
                $errors[] = __('The "%1" admin user field has more than one row.', $labels[$field]);
            } elseif ($attribute === '') {
                $errors[] = __('Enter the IdP attribute that fills the "%1" admin user field.', $labels[$field]);
            }

            $fields[] = $field;
        }

        return $errors;
    }

    /**
     * Check the custom attribute rows.
     *
     * Settings::normalize() removes an incomplete row, or a row with an invalid or duplicate code. Thus the save fails
     * instead. The check ignores a row without a code and an attribute, because it is an empty dynamic row.
     *
     * @param array<string,mixed> $settings
     * @return Phrase[]
     */
    private function validateCustomAttributes(array $settings): array
    {
        $errors = [];
        $codes = [];
        foreach ($this->getRows($settings[Settings::CUSTOM_ATTRIBUTES] ?? null) as $row) {
            $code = $this->getText($row[Settings::CODE] ?? null);
            $attribute = $this->getText($row[Settings::ATTRIBUTE] ?? null);
            if ($code === '' && $attribute === '') {
                continue;
            }

            if ($code === '') {
                $errors[] = __('Enter a code for the custom attribute that reads "%1".', $attribute);
            } elseif (!preg_match(Settings::CUSTOM_CODE_PATTERN, $code)) {
                $errors[] = __(
                    'The "%1" custom attribute code must start with a lowercase letter, and have up to 64 lowercase'
                    . ' letters, digits and "_".',
                    $code
                );
            } elseif (in_array($code, $codes, true)) {
                $errors[] = __('Two or more custom attributes use the "%1" code.', $code);
            } elseif ($attribute === '') {
                $errors[] = __('Enter the IdP attribute of the "%1" custom attribute.', $code);
            }

            $codes[] = $code;
        }

        return $errors;
    }

    /**
     * Check the role mapping.
     *
     * Each rule needs a value and an admin role, a group has one rule, and the rules need the group attribute. The
     * options that act on the rules need at least one rule.
     *
     * @param array<string,mixed> $settings
     * @return Phrase[]
     */
    private function validateRoleMapping(array $settings): array
    {
        $roleMapping = is_array($settings[Settings::ROLE_MAPPING] ?? null) ? $settings[Settings::ROLE_MAPPING] : [];
        $errors = [];
        $ruleCount = 0;
        $values = [];
        foreach ($this->getRows($roleMapping[Settings::RULES] ?? null) as $rule) {
            $value = $this->getText($rule[Settings::VALUE] ?? null);
            $roleId = $this->getText($rule[Settings::ROLE_ID] ?? null);
            if ($value === '' && $roleId === '') {
                continue;
            }

            $ruleCount++;
            if ($value === '') {
                $errors[] = __('Enter the group value of each role rule.');
            } elseif (in_array($value, $values, true)) {
                // Only the first rule of a group can match.
                $errors[] = __('The "%1" group has more than one role rule.', $value);
            }

            $values[] = $value;
            if ($roleId === '') {
                $errors[] = __('Select the role of the "%1" group.', $value);
            } elseif (!ctype_digit($roleId) || !$this->isAdminRole((int)$roleId)) {
                $errors[] = __('The role with the "%1" ID is not an admin user role.', $roleId);
            }
        }

        if ($ruleCount && $this->getText($roleMapping[Settings::ATTRIBUTE] ?? null) === '') {
            $errors[] = __('Enter the attribute that lists the groups of the user, or remove the role rules.');
        }

        $normalized = $this->settingsShape->normalize($settings)[Settings::ROLE_MAPPING];
        if ($normalized[Settings::DENY_UNMATCHED] && !$ruleCount) {
            $errors[] = __('To deny the users that match no role rule, add at least one rule.');
        }

        // If there is no rule, each login gives the role for provisioned users to every user.
        if ($normalized[Settings::SYNC_ON_LOGIN] && !$ruleCount) {
            $errors[] = __('To update the role at each login, add at least one rule.');
        }

        return $errors;
    }

    /**
     * Get the rows of a list of dynamic rows.
     *
     * @param mixed $rows
     * @return array<int,array<string,mixed>>
     */
    private function getRows(mixed $rows): array
    {
        return array_filter(is_array($rows) ? $rows : [], 'is_array');
    }

    /**
     * Get a trimmed text.
     *
     * @param mixed $value
     * @return string An empty string when the value is not a scalar
     */
    private function getText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * Check the signing and encryption options of the provider.
     *
     * The provider must verify a signature. An active provider needs the key that its options need.
     *
     * An inactive provider may lack the key, so an admin can always deactivate a provider.
     *
     * @param ProviderInterface $provider
     * @return Phrase[]
     */
    private function validateSecurity(ProviderInterface $provider): array
    {
        $errors = [];
        $settings = $this->settingsShape->normalize($provider->getSettings());
        if (!$settings[Settings::WANT_ASSERTIONS_SIGNED] && !$settings[Settings::WANT_RESPONSE_SIGNED]) {
            $errors[] = __('Require a signed response, a signed assertion, or both.');
        }

        if (!$provider->isActive()) {
            return $errors;
        }

        // Only a key that has not expired signs. An expired key still decrypts.
        $signingKey = $settings[Settings::SIGN_AUTHN_REQUEST] ? $this->requestSigningKey->get() : null;
        if ($settings[Settings::SIGN_AUTHN_REQUEST] && $signingKey === null) {
            $errors[] = __(
                'To sign authentication requests, activate or generate a service provider key that has not expired.'
            );
        }

        // The module accepts only RSA keys now, but an older key can be an EC key.
        $keyType = $signingKey === null ? null : $this->requestSigningKey->getKeyType($signingKey);
        if ($keyType !== null && $keyType !== OPENSSL_KEYTYPE_RSA) {
            $errors[] = __(
                'The service provider key that signs requests is not an RSA key. The module does not support ECDSA. '
                . 'Generate a new key and deactivate the old key.'
            );
        }

        if ($settings[Settings::WANT_ASSERTIONS_ENCRYPTED] && !$this->keyRepository->getActiveList()) {
            $errors[] = __('To decrypt assertions, activate or generate a service provider key first.');
        }

        return $errors;
    }

    /**
     * Tell if a role ID is the ID of an admin user role, and not of a user.
     *
     * @param int $roleId
     */
    private function isAdminRole(int $roleId): bool
    {
        return in_array($roleId, array_column($this->adminRoles->toOptionArray(), 'value'), true);
    }

    /**
     * Tell if a value is an absolute HTTPS URL that fits the column.
     *
     * @param string $value
     */
    private function isHttpsUrl(string $value): bool
    {
        return strlen($value) <= self::MAX_URL_LENGTH
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            && strtolower((string)parse_url($value, PHP_URL_SCHEME)) === 'https'
            // phpcs:ignore Magento2.Functions.DiscouragedFunction
            && (string)parse_url($value, PHP_URL_HOST) !== '';
    }
}
