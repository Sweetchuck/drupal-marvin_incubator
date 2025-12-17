<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator\Package;

use Drupal\marvin\ComposerInfo;
use Drupal\marvin\ProcessFactoryInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

class Handler {

  public function __construct(
    protected Filesystem $fs,
    protected ProcessFactoryInterface $processFactory,
  ) {}

  /**
   * @param string $projectRoot
   *   The path to the project root.
   *   Example: "."
   *   Example: "/path/to/my-project-01".
   * @param string $composerJsonFileName
   *   The path to the composer.json file.
   */
  public function collect(
    string $projectRoot,
    string $composerJsonFileName,
  ): array {
    $projectRootAbsolute = realpath($projectRoot);
    $collection = [];
    $briefPackages = $this->getComposerPackages($projectRoot, $composerJsonFileName);
    $rootComposerInfo = ComposerInfo::create($projectRoot, $composerJsonFileName);
    $rootComposerLock = $rootComposerInfo->getLock();
    $installDirPatterns = $rootComposerInfo->getDrupalExtensionInstallDirPatterns();

    foreach ($briefPackages as $briefPackage) {
      [$nameVendor, $nameProject] = explode('/', $briefPackage['name']);
      if ($nameVendor !== 'drupal'
        || !$this->fs->exists($briefPackage['path'] . '/.git')
      ) {
        continue;
      }

      $package = $rootComposerLock['packages'][$briefPackage['name']]
        ?? $rootComposerLock['packages-dev'][$briefPackage['name']]
        ?? NULL;
      if (!$package) {
        continue;
      }

      $package += $briefPackage;

      $collection[$package['name']] = $package;
      $collection[$package['name']] += [
        'nameVendor' => $nameVendor,
        'nameProject' => $nameProject,
        'pathRelative' => str_starts_with($package['path'], $projectRootAbsolute)
          ? substr($package['path'], strlen($projectRootAbsolute) + 1)
          : Path::makeRelative($package['path'], $projectRootAbsolute),
        'pathInstalled' => strtr(
          $installDirPatterns[$package['type']],
          [
            '{$vendor}' => $nameVendor,
            '{$name}' => $nameProject,
          ],
        ),
      ];
    }

    return $collection;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  public function getComposerPackages(
    string $projectRoot,
    string $composerJsonFileName,
  ): array {
    $process = $this->processFactory->createProcess(
      [
        'composer',
        'show',
        '--path',
        '--format=json',
      ],
      $projectRoot,
      [
        'COMPOSER' => $composerJsonFileName,
      ],
    );
    $process->run();

    if ($process->getExitCode() !== 0) {
      return [];
    }

    $data = json_decode($process->getOutput(), TRUE);

    return $data['installed'] ?? [];
  }

  /**
   * @param array<string> $packageNames
   *
   * @return array<string>
   */
  public function normalizePackageNames(array $packageNames): array {
    $normalized = [];
    foreach ($packageNames as $packageName) {
      $normalized[] = str_contains($packageName, '/')
        ? $packageName
        : "drupal/$packageName";
    }

    return $normalized;
  }

}
