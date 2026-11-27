<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Controller\Adminhtml\Provider;

use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Visus\AdminSsoLogin\Test\Fixture\KeyPair;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class ImportMetadataTest extends AbstractBackendController
{
    /**
     * @var string
     */
    protected $resource = 'Visus_AdminSsoLogin::provider_save';

    /**
     * @var string
     */
    protected $uri = 'backend/visus_sso/provider/importmetadata';

    /**
     * @var string
     */
    protected $httpMethod = Http::METHOD_POST;

    /**
     * @var string[]
     */
    private array $files = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_file($file)) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function testImportReturnsFormValues(): void
    {
        $certificate = KeyPair::create()[0];
        $base64 = preg_replace('/-----[A-Z ]+-----|\s+/', '', $certificate);

        $result = $this->upload(
            '<md:EntityDescriptor xmlns:md="urn:oasis:names:tc:SAML:2.0:metadata"'
            . ' xmlns:ds="http://www.w3.org/2000/09/xmldsig#" entityID="https://idp.example.com">'
            . '<md:IDPSSODescriptor protocolSupportEnumeration="urn:oasis:names:tc:SAML:2.0:protocol">'
            . '<md:KeyDescriptor use="signing"><ds:KeyInfo><ds:X509Data>'
            . "<ds:X509Certificate>$base64</ds:X509Certificate></ds:X509Data></ds:KeyInfo></md:KeyDescriptor>"
            . '<md:SingleSignOnService Binding="urn:oasis:names:tc:SAML:2.0:bindings:HTTP-Redirect"'
            . ' Location="https://idp.example.com/sso"/>'
            . '</md:IDPSSODescriptor></md:EntityDescriptor>'
        );

        $this->assertSame('idp.xml', $result['name']);
        $this->assertArrayNotHasKey('error', $result);
        $this->assertCount(1, $result['providers']);

        $values = $result['providers'][0]['values'];
        $this->assertSame('https://idp.example.com', $values['idp_entity_id']);
        $this->assertSame('https://idp.example.com/sso', $values['idp_sso_url']);
        $this->assertSame(trim($certificate), $values['idp_x509_cert']);
        $this->assertStringContainsString('CN=idp.example.com', $values['idp_x509_cert_summary']);
    }

    public function testImportReturnsErrorForInvalidFile(): void
    {
        $result = $this->upload('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><x>&e;</x>');

        $this->assertSame(
            ['name' => 'idp.xml', 'error' => 'The metadata file must not contain a document type declaration.'],
            $result
        );
    }

    public function testImportReturnsErrorWithoutFile(): void
    {
        $this->getRequest()->setMethod(Http::METHOD_POST);
        $this->dispatch($this->uri);

        $this->assertSame(
            ['name' => '', 'error' => 'Upload an IdP metadata file.'],
            $this->decodeResponse()
        );
    }

    public function testGetRequestIsRejected(): void
    {
        $this->getRequest()->setMethod(Http::METHOD_GET);

        $this->dispatch($this->uri);

        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * Post a metadata file, and get the decoded response.
     *
     * @param string $content
     * @return array<string,mixed>
     */
    private function upload(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'idp');
        $this->files[] = $path;

        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        file_put_contents($path, $content);

        $this->getRequest()->setMethod(Http::METHOD_POST)->setFiles(new Parameters([
            'metadata' => [
                'name' => 'idp.xml',
                'type' => 'text/xml',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => strlen($content),
            ],
        ]));
        $this->dispatch($this->uri);

        return $this->decodeResponse();
    }

    /**
     * Get the decoded JSON response.
     *
     * @return array<string,mixed>
     */
    private function decodeResponse(): array
    {
        return $this->_objectManager->get(Json::class)->unserialize($this->getResponse()->getBody());
    }
}
