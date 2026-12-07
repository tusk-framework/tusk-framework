<?php

namespace Tusk\Cli\Commands;

use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Tusk\Cli\Attribute\AsCommand;
use Tusk\Contracts\Attributes\Service;
use Tusk\Contracts\Container\ContainerInterface;
use Tusk\Contracts\Runtime\Jobs\JobContext;
use Tusk\Contracts\Runtime\Jobs\JobHandlerInterface;
use Tusk\Events\Queue\QueueInterface;
use Tusk\Runtime\Jobs\JobHandlerRegistry;
use Tusk\Runtime\Observability\RuntimeObservability;

#[Service]
#[AsCommand('queue:work', 'Start the queue worker')]
class QueueWorkerCommand extends Command
{
    public function __construct(
        private ContainerInterface $container,
        private ?LoggerInterface $logger = null,
        private ?RuntimeObservability $observability = null,
        private ?JobHandlerRegistry $jobHandlers = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('queue:work')
            ->setDescription('Start processing jobs on the queue');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>Starting queue worker...</info>');
        $this->logger?->info('Starting queue worker...');

        $queue = $this->container->get(QueueInterface::class);

        /** @phpstan-ignore-next-line */
        while (true) {
            $job = $queue->pop();

            if ($job) {
                $jobClass = $job['job_class'];
                $output->writeln("Processing Job: {$jobClass} (ID: {$job['id']})");
                $this->logger?->info("Processing Job: {$jobClass}", ['id' => $job['id']]);

                $jobException = null;
                $jobSucceeded = false;
                $this->observability?->jobStarted($jobClass, (string) $job['id']);

                try {
                    $this->processJob($job);

                    $queue->complete($job['id']);
                    $jobSucceeded = true;
                    $output->writeln("<info>Completed Job: {$jobClass} (ID: {$job['id']})</info>");
                    $this->logger?->info("Completed Job: {$jobClass}", ['id' => $job['id']]);

                } catch (\Throwable $e) {
                    $jobException = $e;
                    $output->writeln("<error>Failed Job: {$jobClass} (ID: {$job['id']}) - {$e->getMessage()}</error>");
                    $this->logger?->error("Failed Job: {$jobClass}", ['id' => $job['id'], 'error' => $e]);
                    $queue->fail($job['id'], $e);
                } finally {
                    $this->observability?->jobFinished($jobSucceeded, $jobException);
                }
            } else {
                usleep(500_000); // 0.5s before next poll
            }
        }

        /** @phpstan-ignore-next-line */
        return self::SUCCESS;
    }

    /**
     * @param array<string, mixed> $job
     */
    public function processJob(array $job): void
    {
        $jobNameOrClass = (string) ($job['job_class'] ?? '');
        $handler = $this->resolveJobHandler($jobNameOrClass);

        $rawPayload = $job['payload'] ?? '{}';
        $payload = is_string($rawPayload)
            ? $rawPayload
            : json_encode($rawPayload, JSON_THROW_ON_ERROR);

        $context = new JobContext(
            (string) ($job['id'] ?? ''),
            (string) ($job['queue'] ?? 'default'),
            $jobNameOrClass,
            $payload,
            is_array($job['headers'] ?? null) ? $job['headers'] : [],
        );

        $handler->handle($context);
    }

    private function resolveJobHandler(string $jobNameOrClass): JobHandlerInterface
    {
        $registry = $this->jobHandlers;
        if ($registry === null && $this->container->has(JobHandlerRegistry::class)) {
            $resolved = $this->container->get(JobHandlerRegistry::class);
            if ($resolved instanceof JobHandlerRegistry) {
                $registry = $resolved;
            }
        }

        if ($registry === null) {
            throw new \RuntimeException('JobHandlerRegistry is required to execute queued jobs.');
        }

        $handlerClass = in_array($jobNameOrClass, $registry->handlers(), true)
            ? $jobNameOrClass
            : $registry->handlerClass($jobNameOrClass);

        $handler = $this->container->get($handlerClass);
        if (! $handler instanceof JobHandlerInterface) {
            throw new \UnexpectedValueException("Registered job handler '{$handlerClass}' must implement JobHandlerInterface.");
        }

        return $handler;
    }
}
