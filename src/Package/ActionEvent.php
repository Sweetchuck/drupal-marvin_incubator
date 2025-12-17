<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator\Package;

use Robo\Collection\CollectionBuilder;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\EventDispatcher\Event;

class ActionEvent extends Event {

  public const string EVENT_ADD_TASKS_COLLECT = 'marvin.mde.add.tasks_collect';

  public const string EVENT_ADD_TASKS_ALTER = 'marvin.mde.add.tasks_alter';

  public function __construct(
    public readonly InputInterface $input,
    public readonly OutputInterface $output,
    public readonly CollectionBuilder $collectionBuilder,
    public array $taskDefinitions,
  ) {
  }

}
