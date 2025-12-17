<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator;

use Drupal\marvin\CommandEvent;
use Drupal\marvin_incubator\Robo\ManagedDrupalExtensionTaskLoader;
use Robo\Collection\CallableTask;
use Robo\Collection\CollectionBuilder;
use Robo\State\Data as RoboState;
use Sweetchuck\Robo\Composer\ComposerTaskLoader;
use Sweetchuck\Utils\Filter\EnabledFilter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @property \Drupal\marvin\Utils $utils
 * @property \Drupal\marvin_incubator\Package\Handler $packageHandler
 */
trait CommandsBaseTrait {

  use ComposerTaskLoader;
  use ManagedDrupalExtensionTaskLoader;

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

  protected function getTaskDefsInitStateDataBase(CommandEvent $event): array {
    $task = new CallableTask(
      function (RoboState $state) use ($event): int {
        $state['input'] = $event->input;
        $state['output'] = $event->output;
        $state['gitHookName'] = $event->gitHookName;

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

    $classFqnParts = explode('\\', get_class($this));
    $provider = $classFqnParts[2] ?? '__unknown__';

    return [
      "Init-StateDataBase.$provider" => [
        'weight' => -999,
        'description' => 'Initializes packages related base state variables.',
        'task' => $task,
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-incubator-managed-drupal-extension>
   *
   * @deprecated
   *
   * @see \Drupal\marvin_incubator\Utils::collectManagedDrupalExtensions
   */
  protected function getManagedDrupalExtensions(string $workingDirectory = ''): array {
    if ($this->managedDrupalExtensions === NULL) {
      $result = $this
        ->getTaskManagedDrupalExtensionList($workingDirectory)
        ->run()
        ->stopOnFail();

      $this->managedDrupalExtensions = $result['managedDrupalExtensions'];
    }

    return $this->managedDrupalExtensions;
  }

  /**
   * @deprecated
   *
   * @see \Drupal\marvin_incubator\Utils::collectManagedDrupalExtensions
   */
  protected function getTaskManagedDrupalExtensionList(string $workingDirectory = ''): CollectionBuilder {
    $packageDefinitions = (array) $this
      ->getConfig()
      ->get('marvin.managedDrupalExtension.package');

    $ignoredFilter = new EnabledFilter();
    $ignoredFilter->setKey('ignored');
    $ignoredPackages = array_filter($packageDefinitions, $ignoredFilter);

    if (!$workingDirectory) {
      $workingDirectory = $this->getProjectRootDir();
    }

    return $this
      ->collectionBuilder()
      ->setProgressIndicator(NULL)
      ->setVerbosityThreshold(OutputInterface::VERBOSITY_QUIET)
      ->addTask(
        $this
          ->taskComposerPackagePaths()
          ->setVerbosityThreshold(4)
          ->setWorkingDirectory($workingDirectory))
      ->addTask(
        $this
          ->taskMarvinManagedDrupalExtensionList()
          ->setVerbosityThreshold(4)
          ->setWorkingDirectory($workingDirectory)
          ->setComposerJsonFileName(getenv('COMPOSER') ?: 'composer.json')
          ->setIgnoredPackages(array_keys($ignoredPackages))
          ->deferTaskConfiguration('setPackagePaths', 'composer.packagePaths'));
  }

  /**
   * @todo This method could be part of the \Drupal\marvin_incubator\Utils.
   * @todo Rename this method to findManagedDrupalExtensionByUserInput().
   *
   * @phpstan-return marvin-incubator-managed-drupal-extension
   *
   * @deprecated
   *
   * @see \Drupal\marvin_incubator\Package\Handler::normalizePackageNames
   */
  protected function normalizeManagedDrupalExtensionName(string $extensionName): ?array {
    $managedDrupalExtensions = $this->getManagedDrupalExtensions();

    if (isset($managedDrupalExtensions[$extensionName])) {
      return $managedDrupalExtensions[$extensionName];
    }

    // Transform a Drupal extension machine-name to a fq composer package name.
    if (mb_strpos($extensionName, '/') === FALSE) {
      // @todo The vendor can be anything not just "drupal".
      $packageName = "drupal/$extensionName";
      if (isset($managedDrupalExtensions[$packageName])) {
        return $managedDrupalExtensions[$packageName];
      }
    }

    foreach ($managedDrupalExtensions as $extension) {
      if ($extension['path'] === $extensionName
        || $extension['pathRelative'] === $extensionName
        || $extension['pathInstalled'] === $extensionName
      ) {
        return $extension;
      }
    }

    return NULL;
  }

  protected function getProjectRootDir(): string {
    return '.';
  }
}
