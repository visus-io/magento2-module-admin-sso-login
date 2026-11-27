<?php
declare(strict_types=1);

namespace Visus\AdminSsoLogin\Test\Integration\Double;

use Magento\Framework\Event\ManagerInterface;

/**
 * Records the events that a service dispatches, and passes them on to the event manager of Magento.
 *
 * A test creates the service with this recorder as its eventManager argument, and adds the service as a shared
 * instance, so the controller under test receives it.
 */
class EventRecorder implements ManagerInterface
{
    /**
     * @var array<int,array{name:string,data:array<string,mixed>}> The dispatched events, in order
     */
    public array $events = [];

    /**
     * @param ManagerInterface $eventManager
     */
    public function __construct(private readonly ManagerInterface $eventManager)
    {
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function dispatch($eventName, array $data = [])
    {
        $this->events[] = ['name' => $eventName, 'data' => $data];
        $this->eventManager->dispatch($eventName, $data);
    }

    /**
     * Get the data of each dispatch of an event.
     *
     * @param string $eventName
     * @return array<int,array<string,mixed>>
     */
    public function get(string $eventName): array
    {
        return array_values(array_map(
            static fn (array $event): array => $event['data'],
            array_filter($this->events, static fn (array $event): bool => $event['name'] === $eventName)
        ));
    }

    /**
     * Get the data of the one dispatch of an event.
     *
     * @param string $eventName
     * @return array<string,mixed>
     */
    public function getOne(string $eventName): array
    {
        $dispatches = $this->get($eventName);
        if (count($dispatches) !== 1) {
            throw new \LogicException(sprintf('%s was dispatched %d times.', $eventName, count($dispatches)));
        }

        return $dispatches[0];
    }
}
