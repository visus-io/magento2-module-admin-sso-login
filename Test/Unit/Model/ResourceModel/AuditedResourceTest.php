<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Visus\AdminSsoLogin\Model\Domain;
use Visus\AdminSsoLogin\Model\Provider;
use Visus\AdminSsoLogin\Model\ResourceModel\Domain as DomainResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider as ProviderResource;
use Visus\AdminSsoLogin\Model\ResourceModel\Provider\AuditActor;
use Visus\AdminSsoLogin\Model\ResourceModel\ServiceProviderKey as KeyResource;
use Visus\AdminSsoLogin\Model\ServiceProviderKey;
use Visus\AdminSsoLogin\Service\Domain\DomainNormalizer;

/**
 * Unit tests of the resource models whose writes the audit triggers log.
 */
class AuditedResourceTest extends TestCase
{
    /**
     * @var string[]
     */
    private array $calls = [];

    /**
     * @return array<string,array{class-string,class-string,string,list<object|class-string>}>
     */
    public static function writeProvider(): array
    {
        $resources = [
            'provider' => [ProviderResource::class, Provider::class, []],
            'domain' => [DomainResource::class, Domain::class, [new DomainNormalizer(), EncryptorInterface::class]],
            'SP key' => [KeyResource::class, ServiceProviderKey::class, []],
        ];

        $cases = [];
        foreach ($resources as $name => [$resourceClass, $modelClass, $extraArguments]) {
            foreach (['save', 'delete'] as $method) {
                $cases["$name $method"] = [$resourceClass, $modelClass, $method, $extraArguments];
            }
        }

        return $cases;
    }

    /**
     * @param class-string $resourceClass
     * @param class-string $modelClass
     * @param string $method
     * @param list<object|class-string> $extraArguments The constructor arguments after the audit actor. The test
     *     replaces a class name with a stub of the class.
     */
    #[DataProvider('writeProvider')]
    public function testWriteNamesTheActorBeforeWritingAndClearsItEvenWhenTheWriteFails(
        string $resourceClass,
        string $modelClass,
        string $method,
        array $extraArguments
    ): void {
        $connection = $this->createStub(AdapterInterface::class);
        $resources = $this->createStub(ResourceConnection::class);
        $resources->method('getConnection')->willReturn($connection);

        $transactionManager = $this->createStub(TransactionManagerInterface::class);
        $context = $this->createStub(Context::class);
        $context->method('getResources')->willReturn($resources);
        $context->method('getTransactionManager')->willReturn($transactionManager);

        $auditActor = $this->createMock(AuditActor::class);
        $auditActor->method('apply')->with($connection)->willReturnCallback(function (): void {
            $this->calls[] = 'apply';
        });
        $auditActor->method('clear')->with($connection)->willReturnCallback(function (): void {
            $this->calls[] = 'clear';
        });

        // A save starts its transaction on the connection. A delete starts it through the transaction manager.
        $write = $method === 'save'
            ? $connection->method('beginTransaction')
            : $transactionManager->method('start');
        $write->willReturnCallback(function (): never {
            $this->calls[] = 'write';

            throw new RuntimeException('db down');
        });

        try {
            $arguments = array_map(
                fn (object|string $argument): object => is_string($argument) ? $this->createStub($argument) : $argument,
                $extraArguments
            );
            (new $resourceClass($context, $auditActor, ...$arguments))->$method($this->createStub($modelClass));
            $this->fail('The write failure should propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('db down', $exception->getMessage());
        }

        $this->assertSame(['apply', 'write', 'clear'], $this->calls);
    }
}
