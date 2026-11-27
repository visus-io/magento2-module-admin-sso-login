<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Service\Provider;

use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison;
use Visus\AdminSsoLogin\Saml\Signature\DigestAlgorithm;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm;

/**
 * The shape of the provider settings: the attribute mapping, the custom attributes, the role mapping and the signing
 * options.
 *
 * The settings column stores JSON. Read it through normalize(). This method gives each known key its type and its
 * default, and removes the keys and the rows that it does not know.
 *
 * The module refuses SHA-1. An attacker can make SHA-1 collisions, so a SHA-1 signature proves nothing.
 */
readonly class Settings
{
    public const string ATTRIBUTE_MAPPING = 'attribute_mapping';
    public const string CUSTOM_ATTRIBUTES = 'custom_attributes';
    public const string ROLE_MAPPING = 'role_mapping';
    public const string SIGN_AUTHN_REQUEST = 'sign_authn_request';
    public const string WANT_ASSERTIONS_SIGNED = 'want_assertions_signed';
    public const string WANT_RESPONSE_SIGNED = 'want_response_signed';

    /**
     * Refuse an assertion that is not encrypted. AssertionDecryptor decrypts with the active service provider keys.
     */
    public const string WANT_ASSERTIONS_ENCRYPTED = 'want_assertions_encrypted';

    /**
     * The algorithm that signs the authentication requests. The responses of the IdP may use any allowed algorithm.
     */
    public const string SIGNATURE_ALGORITHM = 'signature_algorithm';

    /**
     * Stored and checked, but the module does not use it yet. The HTTP-Redirect binding signs requests without a
     * digest, and the responses of the IdP may use any allowed digest.
     */
    public const string DIGEST_ALGORITHM = 'digest_algorithm';
    public const string REQUESTED_AUTHN_CONTEXT = 'requested_authn_context';
    public const string AUTHN_CONTEXT_COMPARISON = 'authn_context_comparison';

    /**
     * Keys of a custom attribute row, and of a role mapping and its rules.
     */
    public const string CODE = 'code';
    public const string ATTRIBUTE = 'attribute';
    public const string RULES = 'rules';
    public const string VALUE = 'value';
    public const string ROLE_ID = 'role_id';
    public const string SYNC_ON_LOGIN = 'sync_on_login';
    public const string DENY_UNMATCHED = 'deny_unmatched';

    /**
     * The form posts the additional user fields as rows of a field and an attribute, under this key.
     */
    public const string ADDITIONAL_USER_FIELDS = 'additional_user_fields';
    public const string FIELD = 'field';

    /**
     * The admin user fields that an IdP attribute can always fill.
     *
     * Without an email value, from an empty email mapping or from a login without the mapped attribute, the NameID is
     * the email address when its format allows it: the email address format, or no or the unspecified format with a
     * value that is an email address. See UserResolver::getEmail().
     */
    public const array MAPPED_FIELDS = ['email', 'firstname', 'lastname'];

    /**
     * The admin user fields that no IdP attribute fills. The username of a user that SSO creates is its email address,
     * or SSO_ and a hash or a random value when the email address is too long or another user has it. See
     * UserResolver::getUsername().
     */
    public const array RESERVED_FIELDS = ['username'];

    public const string CUSTOM_CODE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    private const array FLAG_DEFAULTS = [
        self::SIGN_AUTHN_REQUEST => false,
        self::WANT_ASSERTIONS_SIGNED => true,
        self::WANT_RESPONSE_SIGNED => false,
        self::WANT_ASSERTIONS_ENCRYPTED => false,
    ];

    /**
     * @param array<string,string|\Stringable> $userFields Other admin user fields that an IdP attribute can fill, as
     *     field => label. Another module can add its fields through di.xml.
     */
    public function __construct(
        private array $userFields = []
    ) {
    }

    /**
     * Get the labels of the admin user fields that an IdP attribute can fill, besides MAPPED_FIELDS.
     *
     * This method leaves out a field of RESERVED_FIELDS, also when another module adds it.
     *
     * @return array<string,string>
     */
    public function getAdditionalUserFields(): array
    {
        $fields = [];
        foreach ($this->userFields as $field => $label) {
            if (is_string($field)
                && !in_array($field, self::MAPPED_FIELDS, true)
                && !in_array($field, self::RESERVED_FIELDS, true)
            ) {
                $fields[$field] = (string)$label;
            }
        }

        return $fields;
    }

    /**
     * Get every admin user field that an IdP attribute can fill.
     *
     * @return string[]
     */
    public function getUserFields(): array
    {
        return [...self::MAPPED_FIELDS, ...array_keys($this->getAdditionalUserFields())];
    }

    /**
     * Get the signature algorithms that a provider may use.
     *
     * @return SignatureAlgorithm[]
     */
    public function getSignatureAlgorithms(): array
    {
        return array_values(array_filter(
            SignatureAlgorithm::cases(),
            static fn (SignatureAlgorithm $algorithm): bool => $algorithm !== SignatureAlgorithm::RsaSha1
        ));
    }

    /**
     * Get the digest algorithms that a provider may use.
     *
     * @return DigestAlgorithm[]
     */
    public function getDigestAlgorithms(): array
    {
        return array_values(array_filter(
            DigestAlgorithm::cases(),
            static fn (DigestAlgorithm $algorithm): bool => $algorithm !== DigestAlgorithm::Sha1
        ));
    }

    /**
     * Tell if a provider may use a signature algorithm.
     *
     * @param mixed $value The algorithm URI
     */
    public function isSignatureAlgorithmAllowed(mixed $value): bool
    {
        return is_string($value)
            && in_array(SignatureAlgorithm::tryFrom($value), $this->getSignatureAlgorithms(), true);
    }

    /**
     * Tell if a provider may use a digest algorithm.
     *
     * @param mixed $value The algorithm URI
     */
    public function isDigestAlgorithmAllowed(mixed $value): bool
    {
        return is_string($value) && in_array(DigestAlgorithm::tryFrom($value), $this->getDigestAlgorithms(), true);
    }

    /**
     * Get the settings of a provider that has none.
     *
     * @return array<string,mixed>
     */
    public function getDefaults(): array
    {
        return $this->normalize([]);
    }

    /**
     * Give each known setting its type, fill in the missing settings, and drop the unknown ones.
     *
     * An unknown or prohibited algorithm, context class or comparison becomes the default. This method removes a custom
     * attribute or a role rule that is incomplete or invalid. Validator reports these rows before the save. The
     * additional user field rows that the form posts replace the additional fields of the mapping.
     *
     * @param array<string,mixed> $settings
     * @return array<string,mixed>
     */
    public function normalize(array $settings): array
    {
        $settings = $this->mergeUserFieldRows($settings);
        $mapping = is_array($settings[self::ATTRIBUTE_MAPPING] ?? null) ? $settings[self::ATTRIBUTE_MAPPING] : [];
        $normalized = [self::ATTRIBUTE_MAPPING => []];
        foreach ($this->getUserFields() as $field) {
            $normalized[self::ATTRIBUTE_MAPPING][$field] = $this->toNullableString($mapping[$field] ?? null);
        }

        $normalized[self::CUSTOM_ATTRIBUTES] = [];
        foreach ($this->getRows($settings[self::CUSTOM_ATTRIBUTES] ?? null) as $row) {
            $code = $this->toNullableString($row[self::CODE] ?? null);
            $attribute = $this->toNullableString($row[self::ATTRIBUTE] ?? null);
            if ($code === null || $attribute === null || !preg_match(self::CUSTOM_CODE_PATTERN, $code)
                || in_array($code, array_column($normalized[self::CUSTOM_ATTRIBUTES], self::CODE), true)
            ) {
                continue;
            }

            $normalized[self::CUSTOM_ATTRIBUTES][] = [self::CODE => $code, self::ATTRIBUTE => $attribute];
        }

        $normalized[self::ROLE_MAPPING] = $this->normalizeRoleMapping($settings[self::ROLE_MAPPING] ?? null);

        foreach (self::FLAG_DEFAULTS as $key => $default) {
            $normalized[$key] = $this->toBool($settings[$key] ?? null, $default);
        }

        $signatureAlgorithm = $settings[self::SIGNATURE_ALGORITHM] ?? null;
        $normalized[self::SIGNATURE_ALGORITHM] = $this->isSignatureAlgorithmAllowed($signatureAlgorithm)
            ? $signatureAlgorithm
            : SignatureAlgorithm::RsaSha256->value;
        $digestAlgorithm = $settings[self::DIGEST_ALGORITHM] ?? null;
        $normalized[self::DIGEST_ALGORITHM] = $this->isDigestAlgorithmAllowed($digestAlgorithm)
            ? $digestAlgorithm
            : DigestAlgorithm::Sha256->value;

        $classes = $settings[self::REQUESTED_AUTHN_CONTEXT] ?? [];
        $normalized[self::REQUESTED_AUTHN_CONTEXT] = [];
        foreach (is_array($classes) ? $classes : [] as $class) {
            $case = AuthnContextClass::tryFrom($this->toString($class));
            if ($case?->isSupported() && !in_array($case->value, $normalized[self::REQUESTED_AUTHN_CONTEXT], true)) {
                $normalized[self::REQUESTED_AUTHN_CONTEXT][] = $case->value;
            }
        }

        $comparison = AuthnContextComparison::tryFrom(
            $this->toString($settings[self::AUTHN_CONTEXT_COMPARISON] ?? null)
        );
        $normalized[self::AUTHN_CONTEXT_COMPARISON] = (
            $comparison?->isSupported() ? $comparison : AuthnContextComparison::Exact
        )->value;

        return $normalized;
    }

    /**
     * Move the additional user field rows that the form posts into the attribute mapping.
     *
     * The rows replace all additional fields that the mapping has. Validator reports a field that has two rows. This
     * method keeps the last of these rows.
     *
     * @param array<string,mixed> $settings The posted settings
     * @return array<string,mixed>
     */
    private function mergeUserFieldRows(array $settings): array
    {
        if (!array_key_exists(self::ADDITIONAL_USER_FIELDS, $settings)) {
            return $settings;
        }

        $mapping = is_array($settings[self::ATTRIBUTE_MAPPING] ?? null) ? $settings[self::ATTRIBUTE_MAPPING] : [];
        $mapping = array_intersect_key($mapping, array_flip(self::MAPPED_FIELDS));
        foreach ($this->getRows($settings[self::ADDITIONAL_USER_FIELDS]) as $row) {
            $field = $this->toNullableString($row[self::FIELD] ?? null);
            if ($field !== null && !in_array($field, self::MAPPED_FIELDS, true)) {
                $mapping[$field] = $row[self::ATTRIBUTE] ?? null;
            }
        }

        $settings[self::ATTRIBUTE_MAPPING] = $mapping;
        unset($settings[self::ADDITIONAL_USER_FIELDS]);

        return $settings;
    }

    /**
     * Get the additional user fields that a normalized mapping fills, as the rows of the form.
     *
     * The form edits these fields only through the rows, so a form mapping has only MAPPED_FIELDS.
     *
     * @param array<string,mixed> $settings Normalized settings
     * @return array<int,array<string,string>>
     */
    public function toFormRows(array $settings): array
    {
        $rows = [];
        foreach (array_keys($this->getAdditionalUserFields()) as $field) {
            $attribute = $settings[self::ATTRIBUTE_MAPPING][$field] ?? null;
            if (is_string($attribute)) {
                $rows[] = [self::FIELD => $field, self::ATTRIBUTE => $attribute];
            }
        }

        return $rows;
    }

    /**
     * Normalize the role mapping: the attribute that lists the groups, and the rules in their order.
     *
     * @param mixed $roleMapping
     * @return array<string,mixed>
     */
    private function normalizeRoleMapping(mixed $roleMapping): array
    {
        $roleMapping = is_array($roleMapping) ? $roleMapping : [];
        $rules = [];
        foreach ($this->getRows($roleMapping[self::RULES] ?? null) as $rule) {
            $value = $this->toNullableString($rule[self::VALUE] ?? null);
            $roleId = $rule[self::ROLE_ID] ?? null;
            $roleId = is_scalar($roleId)
                ? filter_var($roleId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($value !== null && $roleId !== false) {
                $rules[] = [self::VALUE => $value, self::ROLE_ID => $roleId];
            }
        }

        return [
            self::ATTRIBUTE => $this->toNullableString($roleMapping[self::ATTRIBUTE] ?? null),
            self::RULES => $rules,
            self::SYNC_ON_LOGIN => $this->toBool($roleMapping[self::SYNC_ON_LOGIN] ?? null, false),
            self::DENY_UNMATCHED => $this->toBool($roleMapping[self::DENY_UNMATCHED] ?? null, false),
        ];
    }

    /**
     * Get the rows of a list that comes from JSON or from dynamic rows, in their order.
     *
     * Dynamic rows that the admin can sort post a position. A row without a position stays after the rows with a
     * position.
     *
     * @param mixed $rows
     * @return array<int,array<string,mixed>>
     */
    private function getRows(mixed $rows): array
    {
        $rows = array_values(array_filter(is_array($rows) ? $rows : [], 'is_array'));

        // The sort is stable, so the rows without a position keep their order.
        usort(
            $rows,
            fn (array $a, array $b): int => $this->getPosition($a) <=> $this->getPosition($b)
        );

        return $rows;
    }

    /**
     * Get the position of a dynamic row.
     *
     * @param array<string,mixed> $row
     */
    private function getPosition(array $row): float
    {
        return is_numeric($row['position'] ?? null) ? (float)$row['position'] : (float)PHP_INT_MAX;
    }

    /**
     * Read a trimmed text.
     *
     * @param mixed $value
     * @return string|null Null when the value is empty or is not a scalar
     */
    private function toNullableString(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string)$value) : '';

        return $value === '' ? null : $value;
    }

    /**
     * Read a flag that comes from JSON or from a form post.
     *
     * @param mixed $value
     * @param bool $default The flag when the value is missing or is not a boolean
     */
    private function toBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (!is_scalar($value)) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * Read an enum value.
     *
     * @param mixed $value
     * @return string An empty string when the value is not a string
     */
    private function toString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
