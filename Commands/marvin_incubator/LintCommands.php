<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\Attributes\PreCommandInitLintReporters as PreCommandMarvinInitLintReporters;
use Drupal\marvin_incubator\Attributes\ValidatePackageNames;
use Drush\Attributes\Argument as CliArgument;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Attributes\Command as CliCommand;
use Drush\Attributes\Help as CliHelp;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\LintCommandsBase;
use Robo\Contract\TaskInterface;

class LintCommands extends LintCommandsBase {

  /**
   * @param string[] $packageNames
   *
   * @todo Provide "suggestedValues" callback for "packageNames" argument.
   */
  #[CliCommand(name: 'marvin:lint')]
  #[CliHelp(
    description: 'Runs all the static code analyzers.',
  )]
  #[CliBootstrap(level: DrupalBootLevels::NONE)]
  #[CliArgument(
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
  #[PreCommandMarvinInitLintReporters]
  public function cmdLintExecute(array $packageNames): TaskInterface {
    return $this->delegate('');
  }

}
