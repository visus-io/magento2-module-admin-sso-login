<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\Source;

use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Model\Source\AuthnContextClass;
use Visus\AdminSsoLogin\Model\Source\AuthnContextComparison;
use Visus\AdminSsoLogin\Model\Source\DigestAlgorithm;
use Visus\AdminSsoLogin\Model\Source\NameIdFormat;
use Visus\AdminSsoLogin\Model\Source\SignatureAlgorithm;
use Visus\AdminSsoLogin\Saml\Assertion\AuthnContextClass as AuthnContextClassEnum;
use Visus\AdminSsoLogin\Saml\Assertion\NameIdFormat as NameIdFormatEnum;
use Visus\AdminSsoLogin\Saml\Protocol\AuthnContextComparison as AuthnContextComparisonEnum;
use Visus\AdminSsoLogin\Saml\Signature\DigestAlgorithm as DigestAlgorithmEnum;
use Visus\AdminSsoLogin\Saml\Signature\SignatureAlgorithm as SignatureAlgorithmEnum;
use Visus\AdminSsoLogin\Service\Provider\Settings;

/**
 * Unit tests of the option sources that list the supported cases of a SAML enum.
 */
class EnumOptionsTest extends TestCase
{
    public function testAuthnContextOptionsListOnlySupportedCases(): void
    {
        $classes = new AuthnContextClass()->toOptionArray();
        $comparisons = new AuthnContextComparison()->toOptionArray();

        $this->assertSame(
            [
                AuthnContextClassEnum::PasswordProtectedTransport->value,
                AuthnContextClassEnum::Kerberos->value,
                AuthnContextClassEnum::MobileTwoFactorContract->value,
                AuthnContextClassEnum::SmartcardPki->value,
                AuthnContextClassEnum::SoftwarePki->value,
                AuthnContextClassEnum::TimeSyncToken->value,
                AuthnContextClassEnum::TlsClient->value,
                AuthnContextClassEnum::X509->value,
            ],
            array_column($classes, 'value')
        );
        $this->assertSame(
            [
                AuthnContextComparisonEnum::Exact->value,
                AuthnContextComparisonEnum::Minimum->value,
                AuthnContextComparisonEnum::Better->value,
            ],
            array_column($comparisons, 'value')
        );
        foreach ([...$classes, ...$comparisons] as $option) {
            $this->assertNotSame('', (string)$option['label']);
        }
    }

    public function testNameIdFormatOptionsListOnlySupportedFormats(): void
    {
        $options = new NameIdFormat()->toOptionArray();

        $this->assertSame(
            [
                NameIdFormatEnum::Unspecified->value,
                NameIdFormatEnum::EmailAddress->value,
                NameIdFormatEnum::Persistent->value,
            ],
            array_column($options, 'value')
        );
        foreach ($options as $option) {
            $this->assertNotSame('', (string)$option['label']);
        }
    }

    public function testAlgorithmOptionsListEachCaseExceptSha1(): void
    {
        $signature = new SignatureAlgorithm(new Settings())->toOptionArray();
        $digest = new DigestAlgorithm(new Settings())->toOptionArray();

        $this->assertSame(
            array_values(array_diff(
                array_column(SignatureAlgorithmEnum::cases(), 'value'),
                [SignatureAlgorithmEnum::RsaSha1->value]
            )),
            array_column($signature, 'value')
        );
        $this->assertSame(
            array_values(array_diff(
                array_column(DigestAlgorithmEnum::cases(), 'value'),
                [DigestAlgorithmEnum::Sha1->value]
            )),
            array_column($digest, 'value')
        );
        foreach ([...$signature, ...$digest] as $option) {
            $this->assertNotSame('', (string)$option['label']);
        }
    }
}
