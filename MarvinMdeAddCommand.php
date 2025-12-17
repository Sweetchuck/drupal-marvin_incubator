<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\MarvinTaskDefinitionCommandTrait;
use Drupal\marvin\ProcessFactoryInterface;
use Drupal\marvin\Utils;
use Drupal\marvin_incubator\Package\ActionEvent;
use Drush\Boot\DrupalBootLevels;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Commands\AutowireTrait;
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
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
  name: self::NAME,
  description: 'Adds a new managed Drupal extension to the project.',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
class MarvinMdeAddCommand extends Command implements BuilderAwareInterface {

  use AutowireTrait;
  use TaskAccessor;
  use MarvinTaskDefinitionCommandTrait;

  public const string NAME = 'marvin:mde:add';

  public function __construct(
    #[Autowire(Filesystem::class)]
    protected Filesystem $fs,
    #[Autowire(ProcessFactoryInterface::class)]
    protected ProcessFactoryInterface $processFactory,
    #[Autowire('eventDispatcher')]
    protected EventDispatcherInterface $eventDispatcher,
    #[Autowire(Utils::class)]
    protected Utils $utils,
    #[Autowire(LoggerInterface::class)]
    protected LoggerInterface $logger,
  ) {
    parent::__construct();
    $this->eventDispatcher->addListener(
      ActionEvent::EVENT_ADD_TASKS_COLLECT,
      $this->onEventMarvinMdeAddTasksCollect(...),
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
        'path',
        InputArgument::REQUIRED,
        'Relative path to the Drupal extension.',
      )
      ->addArgument(
        'branch',
        InputArgument::OPTIONAL,
        'In case of a bare Git repository this argument is required.',
      )
      ->addUsage('First ::addUsage() goes into /dev/null')
      ->addUsage('../../drupal/my-module-1.x')
      ->addUsage('../../drupal/my-drush.git 2.x');
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function execute(InputInterface $input, OutputInterface $output): int {
    try {
      $this->validate($input, $output);
    }
    catch (\Throwable $exception) {
      $this->logger->error($exception->getMessage());

      return self::FAILURE;
    }

    $event = $this->eventDispatcher->dispatch(
      new ActionEvent(
        $input,
        $output,
        $this->collectionBuilder(),
        [],
      ),
      ActionEvent::EVENT_ADD_TASKS_COLLECT,
    );
    $event = $this->eventDispatcher->dispatch(
      new ActionEvent(
        $event->input,
        $event->output,
        $event->collectionBuilder,
        $event->taskDefinitions,
      ),
      ActionEvent::EVENT_ADD_TASKS_ALTER,
    );

    return $this->mtdRun(
      self::NAME,
      $event->collectionBuilder,
      $event->taskDefinitions,
    );
  }

  protected function validate(InputInterface $input, OutputInterface $output): void {
    // @todo Path exists.
    // @todo Package already exists in composer.json
    // @todo Git repository. Bare or working copy.
    // @todo Composer.json exists with valid name and ...
    // @todo ... type is drupal-VALID.
  }

  public function onEventMarvinMdeAddTasksCollect(ActionEvent $event): void {
    $event->taskDefinitions += $this->getTaskDefsMdeAddInitStateData($event);
    $event->taskDefinitions += $this->getTaskDefsMdeAddAddComposerRepository($event);
    $event->taskDefinitions += $this->getTaskDefsMdeAddEmitSummaryMessages($event);
  }

  protected function getTaskDefsMdeAddInitStateData(ActionEvent $event): array {
    $task = new CallableTask(
      function(RoboState $state) use ($event): int {
        $path = $event->input->getArgument('path');
        $branch = $event->input->getArgument('branch');

        $state['input'] = $event->input;
        $state['output'] = $event->output;
        $state['path'] = $path;
        $state['branch'] = $branch;
        $state['rootComposer'] = json_decode($this->fs->readFile('composer.json'), TRUE);
        $state['isGitWorkingCopy'] = $this->fs->exists("$path/.git");
        $state['isGitBareRepo'] = $this->fs->exists("$path/HEAD");
        $state['extComposer'] = NULL;

        if ($state['isGitWorkingCopy']
          && $this->fs->exists("$path/composer.json")
        ) {
          $state['extComposer'] = json_decode($this->fs->readFile("$path/composer.json"), TRUE);
        }

        if ($state['isGitBareRepo']) {
          $state['extComposer'] = json_decode(
            $this->gitReadFile($path, $branch, 'composer.json') ?: 'null',
            TRUE,
          );
        }

        $state['summaryMessages'] = [];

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

  protected function getTaskDefsMdeAddAddComposerRepository(ActionEvent $event): array {
    $task = new CallableTask(
      function(RoboState $state) use ($event): int {
        if (!$state['extComposer']) {
          // @todo Move to ::validate().
          $this->logger->error('Could not determine extension composer.json.');

          return 1;
        }

        $extName = $state['extComposer']['name'];
        $repo = [
          'type' => $state['isGitBareRepo'] ? 'git' : 'path',
          'url' => $state['path'],
        ];
        if (isset($state['rootComposer']['repositories'][$extName])) {
          $state['rootComposer']['repositories'][$extName] = $repo;
        }
        else {
          $state['rootComposer']['repositories'] = [$extName => $repo] + ($state['rootComposer']['repositories'] ?? []);
        }

        $this->fs->dumpFile(
          'composer.json',
          json_encode(
            $state['rootComposer'],
            $this->utils->getJsonEncodeFlags(),
          ) . "\n",
        );

        $packageNameWithVersionConstraint = $extName;
        if ($state['branch']) {
          $packageNameWithVersionConstraint .= ":{$state['branch']}-dev";
        }

        $state['summaryMessages']['composer require'] = sprintf(
          <<< 'TEXT'
            <info>Run the following command:</info>
            <fg=black;bg=cyan>```
            composer require %s
            ```</>
            TEXT,
          escapeshellarg($packageNameWithVersionConstraint),
        );

        return 0;
      },
      $event->collectionBuilder,
    );

    return [
      'Add-ComposerRepository.marvin_incubator' => [
        'weight' => 0,
        'description' => 'Add Composer repository.',
        'task' => $task,
      ],
    ];
  }

  protected function getTaskDefsMdeAddEmitSummaryMessages(ActionEvent $event): array {
    $task = new CallableTask(
      function(RoboState $state) use ($event): int {
        foreach ($state['summaryMessages'] as $message) {
          $state['output']->writeln($message);
        }

        return 0;
      },
      $event->collectionBuilder,
    );

    return [
      'Emit-SummaryMessages.marvin_incubator' => [
        'weight' => 1000,
        'description' => 'Emit summary messages.',
        'task' => $task,
      ],
    ];
  }

  protected function gitReadFile(
    string $gitDir,
    string $refName,
    string $fileName,
  ): ?string {
    $command = [
      'git',
      "--git-dir=$gitDir",
      'show',
      "$refName:$fileName",
    ];

    $process = $this->processFactory->createProcess($command);
    $process->run();

    return $process->getExitCode() === 0
      ? $process->getOutput()
      : NULL;
  }

}
