<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Saml\Protocol;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Visus\AdminSsoLogin\Saml\Protocol\ParsedResponse;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseException;
use Visus\AdminSsoLogin\Saml\Protocol\ResponseParser;
use Visus\AdminSsoLogin\Saml\XmlLoader;
use Visus\AdminSsoLogin\Test\Fixture\SamlResponseBuilder;

class ResponseParserTest extends TestCase
{
    private const string ACS_URL = 'https://sp.test/acs';
    private const string ENTITY_ID = 'https://sp.test/entity';

    public function testParseReadsResponseAndAssertion(): void
    {
        $parsed = $this->parse($this->createXml(['assertion_id' => '_a1', 'response_id' => '_r1']));

        $response = $parsed->response;
        $this->assertSame('_r1', $response->id);
        $this->assertSame('2.0', $response->version);
        $this->assertSame(SamlResponseBuilder::REQUEST_ID, $response->inResponseTo);
        $this->assertSame(self::ACS_URL, $response->destination);
        $this->assertSame(SamlResponseBuilder::IDP_ENTITY_ID, $response->issuer?->value);
        $this->assertSame('urn:oasis:names:tc:SAML:2.0:status:Success', $response->status->statusCode->value);
        $this->assertSame(0, $parsed->encryptedAssertionCount);
        $this->assertCount(1, $response->assertions);
        $this->assertSame('_a1', $parsed->assertionElements[0]->getAttribute('ID'));

        $assertion = $response->assertions[0];
        $this->assertSame('_a1', $assertion->id);
        $this->assertSame(SamlResponseBuilder::IDP_ENTITY_ID, $assertion->issuer->value);
        $this->assertSame(SamlResponseBuilder::NAME_ID, $assertion->subject?->nameId?->value);
        $this->assertSame(
            'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
            $assertion->subject->nameId->format
        );
        $confirmation = $assertion->subject->subjectConfirmations[0];
        $this->assertSame('urn:oasis:names:tc:SAML:2.0:cm:bearer', $confirmation->method);
        $this->assertSame(self::ACS_URL, $confirmation->data?->recipient);
        $this->assertSame(SamlResponseBuilder::REQUEST_ID, $confirmation->data->inResponseTo);
        $this->assertNotNull($confirmation->data->notOnOrAfter);
        $this->assertSame([self::ENTITY_ID], $assertion->conditions?->audienceRestrictions[0]->audiences);
        $this->assertSame('_a1', $assertion->authnStatements[0]->sessionIndex);
        $this->assertSame(
            'urn:oasis:names:tc:SAML:2.0:ac:classes:Password',
            $assertion->authnStatements[0]->authnContext->classRef
        );
        $this->assertSame(
            ['Ada'],
            $assertion->attributeStatements[0]->attributes[1]->values
        );
    }

    public function testParseReadsSevenFractionDigits(): void
    {
        $xml = (string)preg_replace(
            '/IssueInstant="[^"]+"/',
            'IssueInstant="2026-10-18T14:40:00.1234567Z"',
            $this->createXml(),
            1
        );

        $response = $this->parse($xml)->response;

        $this->assertSame('2026-10-18 14:40:00.123456', $response->issueInstant->format('Y-m-d H:i:s.u'));
    }

    public function testParseReadsWholeNameIdAroundComment(): void
    {
        $xml = str_replace(
            '>' . SamlResponseBuilder::NAME_ID . '<',
            '>ada@example.com<!-- cut -->.evil.test<',
            $this->createXml()
        );

        $assertion = $this->parse($xml)->response->assertions[0];

        $this->assertSame('ada@example.com.evil.test', $assertion->subject?->nameId?->value);
    }

    public function testParseIgnoresAssertionThatIsNotChildOfResponse(): void
    {
        $xml = str_replace(
            '<samlp:Status>',
            '<samlp:Extensions><saml:Assertion ID="_hidden" Version="2.0" IssueInstant="2026-01-01T00:00:00Z">'
            . '<saml:Issuer>x</saml:Issuer></saml:Assertion></samlp:Extensions><samlp:Status>',
            $this->createXml()
        );

        $parsed = $this->parse($xml);

        $this->assertCount(1, $parsed->response->assertions);
        $this->assertNotSame('_hidden', $parsed->response->assertions[0]->id);
    }

    public function testParseCountsEncryptedAssertions(): void
    {
        $xml = str_replace(
            '<saml:Assertion ',
            '<saml:EncryptedAssertion><xenc:EncryptedData xmlns:xenc="http://www.w3.org/2001/04/xmlenc#"/>'
            . '</saml:EncryptedAssertion><saml:Assertion ',
            $this->createXml()
        );

        $this->assertSame(1, $this->parse($xml)->encryptedAssertionCount);
    }

    /**
     * @param string $xml
     * @param string $message
     */
    #[DataProvider('invalidProvider')]
    public function testParseRefusesInvalidDocument(string $xml, string $message): void
    {
        $this->expectException(ResponseException::class);
        $this->expectExceptionMessage($message);

        $this->parse($xml);
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function invalidProvider(): array
    {
        $valid = (string)new SamlResponseBuilder(self::ACS_URL, self::ENTITY_ID, [
            'response_id' => '_r1',
            'assertion_id' => '_a1',
        ])->build()->saveXML();

        return [
            'not XML' => ['not xml', 'not a valid XML document'],
            'document type' => [
                '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e "x">]>' . substr($valid, (int)strpos($valid, '<samlp')),
                'not a valid XML document',
            ],
            'other root' => [
                '<samlp:AuthnRequest xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol"/>',
                'not a SAML 2.0 Response',
            ],
            'duplicate ID' => [str_replace('ID="_a1"', 'ID="_r1"', $valid), 'more than once'],
            'missing status' => [
                (string)preg_replace('#<samlp:Status>.*?</samlp:Status>#s', '', $valid),
                'no Status',
            ],
            'impossible date' => [
                (string)preg_replace('/IssueInstant="[^"]+"/', 'IssueInstant="2026-02-30T10:00:00Z"', $valid, 1),
                'not a valid time',
            ],
            'invalid time' => [
                (string)preg_replace('/IssueInstant="[^"]+"/', 'IssueInstant="yesterday"', $valid, 1),
                'not a valid time',
            ],
            'two issuers' => [
                str_replace('<samlp:Status>', '<saml:Issuer>x</saml:Issuer><samlp:Status>', $valid),
                'more than one Issuer',
            ],
            'too large' => [str_repeat(' ', ResponseParser::MAX_SIZE + 1), 'larger than'],
        ];
    }

    /**
     * @param array<string,mixed> $values
     */
    private function createXml(array $values = []): string
    {
        return (string)new SamlResponseBuilder(self::ACS_URL, self::ENTITY_ID, $values)->build()->saveXML();
    }

    /**
     * @param string $xml
     */
    private function parse(string $xml): ParsedResponse
    {
        return new ResponseParser(new XmlLoader())->parse($xml);
    }
}
