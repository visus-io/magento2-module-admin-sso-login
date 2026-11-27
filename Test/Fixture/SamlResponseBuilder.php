<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Fixture;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use Visus\AdminSsoLogin\Saml\XmlNamespace;

/**
 * Builds the SAML responses of the tests: a valid response to a request, unsigned, that a test may change.
 */
class SamlResponseBuilder
{
    public const string IDP_ENTITY_ID = 'https://idp.example.com/';
    public const string REQUEST_ID = '_request1';
    public const string NAME_ID = 'ada@example.com';

    /**
     * @var array<string,mixed>
     */
    private array $values;

    /**
     * @param string $acsUrl
     * @param string $spEntityId
     * @param array<string,mixed> $values Values that replace the defaults, see build()
     */
    public function __construct(string $acsUrl, string $spEntityId, array $values = [])
    {
        $this->values = $values + [
            'acs_url' => $acsUrl,
            'sp_entity_id' => $spEntityId,
            'idp_entity_id' => self::IDP_ENTITY_ID,
            'request_id' => self::REQUEST_ID,
            'response_id' => '_response' . bin2hex(random_bytes(8)),
            'assertion_id' => '_assertion' . bin2hex(random_bytes(8)),
            'name_id' => self::NAME_ID,
            'name_id_format' => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            'status' => 'urn:oasis:names:tc:SAML:2.0:status:Success',
            'authn_context_class' => 'urn:oasis:names:tc:SAML:2.0:ac:classes:Password',
            'now' => new DateTimeImmutable(),
            'authn_instant' => '-10 seconds',
            'attributes' => [
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/emailaddress' => [self::NAME_ID],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/givenname' => ['Ada'],
                'http://schemas.xmlsoap.org/ws/2005/05/identity/claims/surname' => ['Lovelace'],
            ],
        ];
    }

    /**
     * Build the response document.
     */
    public function build(): DOMDocument
    {
        $v = array_map(
            static fn (mixed $value): mixed
                => is_string($value) ? htmlspecialchars($value, ENT_XML1 | ENT_QUOTES) : $value,
            $this->values
        );
        $now = $this->values['now'];
        $time = static fn (string $modifier): string => $now->modify($modifier)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s.v\Z');

        $attributes = '';
        foreach ($this->values['attributes'] as $name => $values) {
            $attributes .= '<saml:Attribute Name="' . htmlspecialchars($name, ENT_XML1 | ENT_QUOTES) . '">';
            foreach ($values as $value) {
                $attributes .= '<saml:AttributeValue>' . htmlspecialchars($value, ENT_XML1) . '</saml:AttributeValue>';
            }

            $attributes .= '</saml:Attribute>';
        }

        $xml = <<<XML
<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion"
    ID="{$v['response_id']}" Version="2.0" IssueInstant="{$time('+0 seconds')}"
    Destination="{$v['acs_url']}" InResponseTo="{$v['request_id']}">
  <saml:Issuer>{$v['idp_entity_id']}</saml:Issuer>
  <samlp:Status><samlp:StatusCode Value="{$v['status']}"/></samlp:Status>
  <saml:Assertion ID="{$v['assertion_id']}" Version="2.0" IssueInstant="{$time('+0 seconds')}">
    <saml:Issuer>{$v['idp_entity_id']}</saml:Issuer>
    <saml:Subject>
      <saml:NameID Format="{$v['name_id_format']}">{$v['name_id']}</saml:NameID>
      <saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer">
        <saml:SubjectConfirmationData InResponseTo="{$v['request_id']}" NotOnOrAfter="{$time('+5 minutes')}"
            Recipient="{$v['acs_url']}"/>
      </saml:SubjectConfirmation>
    </saml:Subject>
    <saml:Conditions NotBefore="{$time('-5 minutes')}" NotOnOrAfter="{$time('+1 hour')}">
      <saml:AudienceRestriction><saml:Audience>{$v['sp_entity_id']}</saml:Audience></saml:AudienceRestriction>
    </saml:Conditions>
    <saml:AuthnStatement AuthnInstant="{$time($this->values['authn_instant'])}" SessionIndex="{$v['assertion_id']}">
      <saml:AuthnContext>
        <saml:AuthnContextClassRef>{$v['authn_context_class']}</saml:AuthnContextClassRef>
      </saml:AuthnContext>
    </saml:AuthnStatement>
    <saml:AttributeStatement>{$attributes}</saml:AttributeStatement>
  </saml:Assertion>
</samlp:Response>
XML;

        $document = new DOMDocument();
        $document->loadXML($xml);

        return $document;
    }

    /**
     * Get the first assertion of a response document.
     *
     * @param DOMDocument $document
     */
    public static function getAssertion(DOMDocument $document): DOMElement
    {
        /** @var DOMElement $assertion */
        $assertion = $document->getElementsByTagNameNS(XmlNamespace::Assertion->value, 'Assertion')->item(0);

        return $assertion;
    }
}
