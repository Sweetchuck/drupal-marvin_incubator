<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin_incubator\Attributes\ValidatePackageNames;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\LintCommandsBase;
use Robo\Contract\TaskInterface;

class LintCommands extends LintCommandsBase {

  /**
   * @param string[] $packageNames
   *
   * @todo Provide "suggestedValues" callback for "packageNames" argument.
   */
  #[CLI\Command(name: 'marvin:lint')]
  #[CLI\Help(
    description: 'Runs all the static code analyzers.',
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
  public function cmdLintExecute(array $packageNames): TaskInterface {
    return $this->delegate('');
  }

}
