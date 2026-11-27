<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Saml;

use DOMDocument;

/**
 * Loads an XML document that comes from outside the store.
 *
 * The loader refuses a document type declaration, so the document cannot declare entities. The loader never loads a
 * network resource. It keeps the white space, because a signature covers it.
 */
readonly class XmlLoader
{
    /**
     * Load an XML document.
     *
     * @param string $xml
     * @return DOMDocument|null Null when the document is not well-formed, is empty or has a document type declaration
     */
    public function load(string $xml): ?DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false) {
            return null;
        }

        $options = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? LIBXML_NO_XXE : 0);
        $document = new DOMDocument();
        $useErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xml, $options);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useErrors);
        }

        return $loaded && $document->doctype === null && $document->documentElement ? $document : null;
    }
}
