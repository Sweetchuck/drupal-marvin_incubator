<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drupal\marvin_incubator\Attributes\ValidatePackageNames;
use Drupal\marvin_incubator\CommandsBaseTrait;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\NpmCommandsBase;
use Robo\Contract\TaskInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @deprecated
 */
class BuildNpmCommands extends NpmCommandsBase {

  use CommandsBaseTrait;

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  #[CLI\Hook(
    type: HookManager::ON_EVENT,
    target: 'marvin:build',
  )]
  public function onEventMarvinBuild(
    InputInterface $input,
    OutputInterface $output,
    string $packageName,
    string $packagePath,
  ): array {
    return [
      'marvin.build.npm' => [
        'task' => $this->getTaskNpmInstallPackage($packageName, $packagePath),
        'weight' => 10,
      ],
    ];
  }

  /**
   * @param string[] $packageNames
   */
  #[CLI\Command(name: 'marvin:build:npm')]
  #[CLI\Help(
    description: 'Runs "yarn install".',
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
  public function cmdBuildNpmExecute(array $packageNames): TaskInterface {
    $extensions = array_intersect_key(
      $this->getManagedDrupalExtensions(),
      array_flip($packageNames),
    );

    $packages = [];
    foreach ($extensions as $name => $extension) {
      $packages[$name] = $extension['pathRelative'];
    }

    return $this->getTaskNpmInstallPackages($packages);
  }

}
