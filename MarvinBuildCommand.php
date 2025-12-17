<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\Build\CommandEvent as BuildCommandEvent;
use Drupal\marvin\MarvinTaskDefinitionCommandTrait;
use Drupal\marvin\Utils;
use Drupal\marvin_incubator\ContainerInitializer;
use Drupal\marvin_incubator\Package\Handler as PackageHandler;
use Drush\Boot\DrupalBootLevels;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Commands\AutowireTrait;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Robo\Collection\CallableTask;
use Robo\Contract\BuilderAwareInterface;
use Robo\State\Data as RoboState;
use Robo\TaskAccessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
  name: self::NAME,
  description: 'Generates a working code base from the Git repo.',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
final class MarvinBuildCommand extends Command implements BuilderAwareInterface {

  use AutowireTrait {
    create as protected autowireCreate;
  }
  use TaskAccessor;
  use MarvinTaskDefinitionCommandTrait;

  public const string NAME = 'marvin:build';

  protected ?array $packages = NULL;

  protected function getPackages(): array {
    if (!$this->packages) {
      $this->packages = $this->packageHandler->collect(
        '.',
        $this->utils->getComposerJsonFileName(),
      );
    }

    return $this->packages;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    ContainerInitializer::initialize($container);

    return self::autowireCreate($container);
  }

  public function __construct(
    #[Autowire('eventDispatcher')]
    protected EventDispatcherInterface $eventDispatcher,
    #[Autowire(Utils::class)]
    protected Utils $utils,
    #[Autowire(PackageHandler::class)]
    protected PackageHandler $packageHandler,
    #[Autowire(LoggerInterface::class)]
    protected LoggerInterface $logger,
  ) {
    parent::__construct();
    $this->eventDispatcher->addListener(
      BuildCommandEvent::EVENT_BUILD_TASKS_COLLECT,
      $this->onEventMarvinBuildTasksCollect(...),
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function configure(): void {
    parent::configure();
    $this
      ->addArgument(
        'packageNames',
        InputArgument::IS_ARRAY,
        'Package names to lint.',
      )
      ->addUsage('First ::addUsage() goes into /dev/null')
      ->addUsage('my_module_01 drupal/my_module_02');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(InputInterface $input, OutputInterface $output): int {
    try {
      $this->validate($input, $output);
    }
    catch (\Throwable $exception) {
      $this->logger->error($exception->getMessage());

      return self::FAILURE;
    }

    $event = $this->eventDispatcher->dispatch(
      new BuildCommandEvent(
        $input,
        $output,
        NULL,
        $this->collectionBuilder(),
        [],
      ),
      BuildCommandEvent::EVENT_BUILD_TASKS_COLLECT,
    );
    $event = $this->eventDispatcher->dispatch(
      new BuildCommandEvent(
        $event->input,
        $event->output,
        NULL,
        $event->collectionBuilder,
        $event->taskDefinitions,
      ),
      BuildCommandEvent::EVENT_BUILD_TASKS_ALTER,
    );

    return $this->mtdRun(
      self::NAME,
      $event->collectionBuilder,
      $event->taskDefinitions,
    );
  }

  protected function validate(InputInterface $input, OutputInterface $output): void {
    $packageNames = $this
      ->packageHandler
      ->normalizePackageNames($input->getArgument('packageNames'));

    $packages = $this->getPackages();
    $unknownPackageNames = array_diff(
      $packageNames,
      array_keys($packages),
    );

    if ($unknownPackageNames) {
      throw new \InvalidArgumentException(sprintf(
        'Unknown packages: %s',
        implode(', ', $unknownPackageNames),
      ));
    }
  }

  public function onEventMarvinBuildTasksCollect(BuildCommandEvent $event): void {
    $event->taskDefinitions += $this->getTaskDefsBuildInitStateData($event);
  }

  protected function getTaskDefsBuildInitStateData(BuildCommandEvent $event): array {
    $task = new CallableTask(
      function(RoboState $state) use ($event): int {
        $state['input'] = $event->input;
        $state['output'] = $event->output;

        $packages = $this->getPackages();
        $packageNames = $event->input->getArgument('packageNames');
        $packageNames = $this->packageHandler->normalizePackageNames($packageNames);
        $state['packages'] = $packageNames
          ? array_intersect_key($packages, array_flip($packageNames))
          : $packages;

        return 0;
      },
      $event->collectionBuilder,
    );

    return [
      'Init-StateData.marvin_incubator' => [
        'weight' => -999,
        'description' => 'Initialize state data.',
        'task' => $task,
      ],
    ];
  }

}
