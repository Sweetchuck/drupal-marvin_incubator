<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin_incubator\Attributes\ValidatePackageNames;
use Drupal\marvin_incubator\CommandsBaseTrait;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\CommandsBase;
use Robo\Contract\TaskInterface;

class BuildCommands extends CommandsBase {

  use CommandsBaseTrait;

  protected string $customEventNamePrefix = 'marvin:build';

  /**
   * @param string[] $packageNames
   */
  #[CLI\Command(name: 'marvin:build')]
  #[CLI\Help(
    description: 'Builds the code base from the source code.',
    synopsis: <<< 'TEXT'
      Usually it runs "yarn install", "tsc" and things like that.
      TEXT,
  )]
  #[CLI\Bootstrap(level: DrupalBootLevels::NONE)]
  #[CLI\Argument(
    name: 'packageNames',
    description: 'Package names',
  )]
  #[ValidatePackageNames(
    locators: [
      [
        'type' => 'argument',
        'name' => 'packageNames',
      ],
    ],
  )]
  public function cmdBuildExecute(array $packageNames): TaskInterface {
    $packageNames = array_intersect_key(
      $this->getManagedDrupalExtensions(),
      array_flip($packageNames)
    );

    $cb = $this->collectionBuilder();
    foreach ($packageNames as $packageName => $packagePath) {
      $cb->addTask($this->delegate('', $packageName, $packagePath));
    }

    return $cb;
  }

}
