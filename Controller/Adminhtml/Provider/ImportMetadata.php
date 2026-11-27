<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Controller\Adminhtml\Provider;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File;
use Visus\AdminSsoLogin\Saml\Metadata\Parser;
use Visus\AdminSsoLogin\Service\Provider\MetadataImporter;

/**
 * Read an uploaded IdP metadata file, and return the values of the provider form.
 *
 * The action saves nothing. The response has the shape that the file uploader of the form expects: an "error"
 * message, or the "providers" of the file.
 */
class ImportMetadata extends Action implements HttpPostActionInterface
{
    public const string ADMIN_RESOURCE = 'Visus_AdminSsoLogin::provider_save';

    public const string FILE_PARAM = 'metadata';

    /**
     * @param Context $context
     * @param MetadataImporter $importer
     * @param File $fileDriver
     */
    public function __construct(
        Context $context,
        private readonly MetadataImporter $importer,
        private readonly File $fileDriver
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function execute(): Json
    {
        $file = $this->getRequest()->getFiles(self::FILE_PARAM);
        $file = is_array($file) ? $file : [];
        $result = ['name' => (string)($file['name'] ?? '')];

        try {
            $result['providers'] = $this->importer->import($this->readFile($file));
        } catch (LocalizedException $exception) {
            $result['error'] = $exception->getMessage();
        }

        /** @var Json $resultJson */
        $resultJson = $this->resultFactory->create(ResultFactory::TYPE_JSON);

        return $resultJson->setData($result);
    }

    /**
     * Get the content of the uploaded file.
     *
     * @param array<string,mixed> $file The entry of the file in $_FILES
     * @throws LocalizedException When the upload failed or the file is too large
     */
    private function readFile(array $file): string
    {
        $path = (string)($file['tmp_name'] ?? '');
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $path === '') {
            throw new LocalizedException(__('Upload an IdP metadata file.'));
        }

        if ((int)($file['size'] ?? 0) > Parser::MAX_SIZE) {
            throw new LocalizedException(__('The metadata file is larger than %1 bytes.', Parser::MAX_SIZE));
        }

        try {
            return $this->fileDriver->fileGetContents($path);
        } catch (FileSystemException) {
            throw new LocalizedException(__('The module cannot read the metadata file.'));
        }
    }
}
