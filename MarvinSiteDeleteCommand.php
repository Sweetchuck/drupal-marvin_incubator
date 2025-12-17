<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\ComposerInfo;
use Drupal\marvin\MarvinTaskDefinitionCommandTrait;
use Drupal\marvin\Utils as MarvinUtils;
use Drupal\marvin_incubator\Robo\SiteTaskLoader;
use Drupal\marvin_incubator\Site\ActionEvent;
use Drush\Boot\DrupalBootLevels;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Commands\AutowireTrait;
use Drush\Config\DrushConfig;
use Psr\Log\LoggerInterface;
use Robo\Collection\CallableTask;
use Robo\Contract\BuilderAwareInterface;
use Robo\TaskAccessor;
use Robo\State\Data as RoboState;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
  name: self::NAME,
  description: 'Deletes a site from the DRUPAL_ROOT/sites/.',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
class MarvinSiteDeleteCommand extends Command implements BuilderAwareInterface {

  use AutowireTrait;
  use TaskAccessor;
  use MarvinTaskDefinitionCommandTrait;
  use SiteTaskLoader;

  public const string NAME = 'marvin:site:delete';

  /**
   * @phpstan-var array<string, string[]>
   */
  protected array $protectedSiteNames = [
    'list' => ['simpletest'],
    'create' => ['default', 'simpletest'],
    'delete' => ['default'],
  ];

  public function __construct(
    #[Autowire('eventDispatcher')]
    protected EventDispatcherInterface $eventDispatcher,
    #[Autowire(MarvinUtils::class)]
    protected MarvinUtils $utils,
    #[Autowire('config')]
    protected DrushConfig $drushConfig,
    #[Autowire(LoggerInterface::class)]
    protected LoggerInterface $logger,
  ) {
    parent::__construct();
    $this->eventDispatcher->addListener(
      ActionEvent::EVENT_DELETE_TASKS_COLLECT,
      $this->onEventMarvinSiteDeleteTasksCollect(...),
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  protected function configure(): void {
    parent::configure();
    $this->addArgument(
      'siteName',
      InputArgument::REQUIRED,
      'Machine name of the site to delete. Example: "common.ma1108".',
    );
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function execute(InputInterface $input, OutputInterface $output): int {
    try {
      $this->validate($input, $output);
    } catch (\Throwable $exception) {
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
      ActionEvent::EVENT_DELETE_TASKS_COLLECT,
    );

    $event = $this->eventDispatcher->dispatch(
      new ActionEvent(
        $event->input,
        $event->output,
        $event->collectionBuilder,
        $event->taskDefinitions,
      ),
      ActionEvent::EVENT_DELETE_TASKS_ALTER,
    );

    return $this->mtdRun(
      self::NAME,
      $event->collectionBuilder,
      $event->taskDefinitions,
    );
  }

  protected function validate(InputInterface $input, OutputInterface $output): static {
    $siteName = $input->getArgument('siteName');
    if (in_array($siteName, $this->protectedSiteNames['delete'])) {
      throw new \Exception("Site name '$siteName' is protected", 1);
    }

    return $this;
  }

  public function onEventMarvinSiteDeleteTasksCollect(ActionEvent $event): void {
    $event->taskDefinitions += $this->getTaskDefsSiteDeleteInit($event);
    $event->taskDefinitions += $this->getTaskDefsSiteDeleteMain($event);
  }

  protected function getTaskDefsSiteDeleteInit(ActionEvent $event): array {
    $task = new CallableTask(
      function(RoboState $state) use ($event): int {
        $composerFileName = $this->utils->getComposerJsonFileName();
        $state['siteName'] = $event->input->getArgument('siteName');
        $state['composerInfo'] =  ComposerInfo::create('.', $composerFileName);
        $state['drupalRootDir'] = $state['composerInfo']->getDrupalRootDir();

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

  protected function getTaskDefsSiteDeleteMain(ActionEvent $event): array {
    return [
      'Delete-SiteDirs.marvin_incubator' => [
        'weight' => 500,
        'description' => 'Deletes site directories.',
        'task' => $this
          ->taskMarvinSiteDelete()
          ->deferTaskConfiguration('setSiteName', 'siteName')
          ->deferTaskConfiguration('setDrupalRoot', 'drupalRootDir')
      ],
    ];
  }

}
