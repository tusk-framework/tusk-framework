<?php

namespace Tusk\Cli\Tests\Commands;

use PHPUnit\Framework\TestCase;
use Tusk\Cli\Commands\QueueWorkerCommand;
use Tusk\Contracts\Runtime\Jobs\JobContext;
use Tusk\Contracts\Runtime\Jobs\JobHandlerInterface;
use Tusk\Core\Container\Container;
use Tusk\Runtime\Jobs\JobHandlerRegistry;
use Tusk\Runtime\Jobs\UnknownJobException;

class QueueWorkerCommandTest extends TestCase
{
    public function test_processes_registered_job_handler_via_registry(): void
    {
        RecordedQueueJobHandler::$handled = [];

        $container = new Container();
        $container->register(RecordedQueueJobHandler::class, 'job');
        $registry = new JobHandlerRegistry([
            'emails.send' => RecordedQueueJobHandler::class,
        ]);

        $command = new QueueWorkerCommand($container, jobHandlers: $registry);
        $command->processJob([
            'id' => 'job-1',
            'job_class' => RecordedQueueJobHandler::class,
            'payload' => ['to' => 'user@example.test'],
        ]);

        $this->assertCount(1, RecordedQueueJobHandler::$handled);
        $this->assertSame('job-1', RecordedQueueJobHandler::$handled[0]->id());
        $this->assertSame(['to' => 'user@example.test'], RecordedQueueJobHandler::$handled[0]->jsonPayload());
    }

    public function test_rejects_unregistered_arbitrary_class_instantiation(): void
    {
        ArbitraryGadgetClass::$instantiated = false;

        $container = new Container();
        $container->register(RecordedQueueJobHandler::class, 'job');
        $registry = new JobHandlerRegistry([
            'emails.send' => RecordedQueueJobHandler::class,
        ]);

        $command = new QueueWorkerCommand($container, jobHandlers: $registry);

        try {
            $command->processJob([
                'id' => 'job-evil',
                'job_class' => ArbitraryGadgetClass::class,
                'payload' => ['cmd' => 'id'],
            ]);
            $this->fail('Expected UnknownJobException for unregistered job class.');
        } catch (UnknownJobException) {
            $this->assertFalse(ArbitraryGadgetClass::$instantiated, 'Arbitrary unregistered class must never be instantiated.');
        }
    }
}

final class RecordedQueueJobHandler implements JobHandlerInterface
{
    /** @var list<JobContext> */
    public static array $handled = [];

    public function handle(JobContext $job): void
    {
        self::$handled[] = $job;
    }
}

final class ArbitraryGadgetClass
{
    public static bool $instantiated = false;

    public function __construct(mixed $payload = null)
    {
        self::$instantiated = true;
    }

    public function handle(mixed $payload = null): void
    {
        self::$instantiated = true;
    }
}
