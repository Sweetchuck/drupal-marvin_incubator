<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator\Site;

use Robo\Collection\CollectionBuilder;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\EventDispatcher\Event;

class ActionEvent extends Event {

  public const string EVENT_CREATE_TASKS_COLLECT = 'marvin.site.create.tasks_collect';

  public const string EVENT_CREATE_TASKS_ALTER = 'marvin.site.create.tasks_alter';

  public const string EVENT_DELETE_TASKS_COLLECT = 'marvin.site.delete.tasks_collect';

  public const string EVENT_DELETE_TASKS_ALTER = 'marvin.site.delete.tasks_alter';

  public function __construct(
    public readonly InputInterface $input,
    public readonly OutputInterface $output,
    public readonly CollectionBuilder $collectionBuilder,
    public array $taskDefinitions,
  ) {
  }

}
