<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use DOMDocument;
use DOMXPath;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Saml\XmlNamespace;
use Visus\AdminSsoLogin\Test\Fixture\DeactivateServiceProviderKeys;
use Visus\AdminSsoLogin\Test\Fixture\Provider;
use Visus\AdminSsoLogin\Test\Fixture\ServiceProviderKey;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class DownloadMetadataTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/downloadmetadata';

    /**
     * @var string
     */
    protected $httpMethod = 'GET';

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(ServiceProviderKey::class, ['is_active' => false]),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]], 'provider'),
    ]
    public function testDownloadReturnsMetadataOfProvider(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $key = $fixtures->get('key');
        $provider = $fixtures->get('provider');

        $this->dispatch($this->uri . '/provider_id/' . $provider->getProviderId());

        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $this->assertStringStartsWith(
            'application/samlmetadata+xml',
            $response->getHeader('Content-Type')->getFieldValue()
        );
        $this->assertSame(
            'attachment; filename="sp-metadata-okta.xml"',
            $response->getHeader('Content-Disposition')->getFieldValue()
        );

        $document = new DOMDocument();
        $this->assertTrue($document->loadXML($response->getBody()));

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('md', XmlNamespace::Metadata->value);
        $xpath->registerNamespace('ds', XmlNamespace::Signature->value);
        $entityId = $xpath->evaluate('string(/md:EntityDescriptor/@entityID)');
        $this->assertStringContainsString('/visus_sso/saml/metadata/code/okta/', $entityId);
        $this->assertStringNotContainsString('/key/', $entityId);
        $this->assertStringContainsString(
            '/visus_sso/saml/acs/code/okta/',
            $xpath->evaluate('string(//md:AssertionConsumerService/@Location)')
        );
        $this->assertSame('true', $xpath->evaluate('string(//md:SPSSODescriptor/@AuthnRequestsSigned)'));
        $this->assertSame(
            [(string)preg_replace('/-----[A-Z ]+-----|\s+/', '', (string)$key->getX509Cert())],
            array_map(
                static fn ($node): string => $node->textContent,
                iterator_to_array($xpath->query('//md:KeyDescriptor[@use="signing"]//ds:X509Certificate'))
            )
        );
    }

    #[DataFixture(
        Provider::class,
        [
            'code' => 'entra',
            'is_active' => false,
            'idp_entity_id' => null,
            'idp_sso_url' => null,
            'idp_x509_cert' => null,
        ],
        'draft'
    )]
    public function testDownloadWorksForDraftWithoutIdpDetails(): void
    {
        $providerId = DataFixtureStorageManager::getStorage()->get('draft')->getProviderId();

        $this->dispatch($this->uri . '/provider_id/' . $providerId);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('/visus_sso/saml/acs/code/entra/', $this->getResponse()->getBody());
    }

    #[
        DataFixture(DeactivateServiceProviderKeys::class),
        DataFixture(ServiceProviderKey::class, as: 'key'),
        DataFixture(Provider::class, ['code' => 'okta', 'settings' => ['sign_authn_request' => true]], 'provider'),
    ]
    public function testDownloadRedirectsToFormWhenNoKeyCanSign(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $provider = $fixtures->get('provider');

        // The key expires after the provider save, because the save refuses a provider that only an expired key signs
        // for.
        $connection = $this->_objectManager->get(ResourceConnection::class)->getConnection();
        $connection->update(
            $connection->getTableName('visus_admin_sso_sp_key'),
            ['expires_at' => '2000-01-01 00:00:00'],
            ['key_id = ?' => (int)$fixtures->get('key')->getKeyId()]
        );

        $this->dispatch($this->uri . '/provider_id/' . $provider->getProviderId());

        $this->assertRedirect(
            $this->stringContains('visus_sso/provider/edit/provider_id/' . $provider->getProviderId())
        );
        $this->assertSessionMessages(
            $this->containsEqual(
                'This identity provider signs authentication requests or encrypts assertions. There is no active '
                . 'service provider key that has not expired. Generate a service provider key first.'
            ),
            MessageInterface::TYPE_ERROR
        );
    }

    public function testDownloadRedirectsToGridForUnknownProvider(): void
    {
        $this->dispatch($this->uri . '/provider_id/999999');

        $this->assertRedirect($this->stringContains('visus_sso/provider/index'));
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);
    }
}
