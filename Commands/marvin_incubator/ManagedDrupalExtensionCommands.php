<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Consolidation\AnnotatedCommand\CommandData;
use Consolidation\AnnotatedCommand\CommandResult;
use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Consolidation\OutputFormatters\StructuredData\RowsOfFields;
use Drupal\marvin\Utils as MarvinUtils;
use Drupal\marvin_incubator\CommandsBaseTrait;
use Drush\Attributes as CLI;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\CommandsBase;
use Robo\Collection\CollectionBuilder;
use Robo\State\Data as RoboState;
use Symfony\Component\Console\Output\OutputInterface;

class ManagedDrupalExtensionCommands extends CommandsBase {

  use CommandsBaseTrait;

  /**
   * @noinspection PhpUnusedParameterInspection
   *
   * @phpstan-param array{format: string} $options
   */
  #[CLI\Command(name: 'marvin:managed-drupal-extension:list')]
  #[CLI\Help(
    description: 'Lists the managed Drupal extensions.',
  )]
  #[CLI\Bootstrap(level: DrupalBootLevels::NONE)]
  #[CLI\FieldLabels(
    labels: [
      'type' => 'Type',
      'name' => 'ID',
      'projectVendor' => 'Vendor',
      'projectName' => 'Name',
      'path' => 'Absolute path',
      'pathRelative' => 'Relative path',
      'pathInstalled' => 'Installed path',
    ],
  )]
  #[CLI\DefaultTableFields(
    fields: [
      'type',
      'name',
      'projectVendor',
      'projectName',
      'path',
      'pathRelative',
      'pathInstalled',
    ],
  )]
  #[CLI\FilterDefaultField(field: 'name')]
  public function cmdListExecute(
    array $options = [
      'format' => 'table',
    ],
  ): CommandResult {
    return CommandResult::data($this->getManagedDrupalExtensions());
  }

  #[CLI\Hook(
    type: HookManager::PROCESS_RESULT,
    target: 'marvin:managed-drupal-extension:list',
  )]
  public function cmdListProcess(mixed $result, CommandData $commandData): void {
    if (!($result instanceof CommandResult)) {
      return;
    }

    $extensions = $result->getOutputData();
    foreach ($extensions as $key => $extension) {
      unset($extensions[$key]['composer']);
    }

    $format = $commandData->input()->getOption('format');
    if ($format === 'table') {
      $rows = [];
      foreach ($extensions as $id => $extension) {
        unset(
          $extension['path'],
          $extension['projectVendor'],
          $extension['projectName'],
        );

        $rows[$id] = $extension;
      }

      $result->setOutputData(new RowsOfFields($rows));

      return;
    }
    $result->setOutputData($extensions);
  }

  #[CLI\Command(name: 'marvin:managed-drupal-extension:add')]
  #[CLI\Help(
    description: 'Add a new Drupal extension.',
  )]
  #[CLI\Argument(
    name: 'path',
    description: 'Relative path to the extension.',
  )]
  #[CLI\Bootstrap(level: DrupalBootLevels::NONE)]
  #[CLI\Usage(
    name: "drush marvin:managed-drupal-extension:add '../../drupal/foo-1.x'",
    description: 'Adds "drupal/foo:1.x-dev" to the project.',
  )]
  public function cmdAddExecute(
    string $path,
  ): CollectionBuilder {
    // @todo If not exists then download (git clone) it automatically.
    // @todo Trigger an event.
    $cb = $this->collectionBuilder();
    $cb->setProgressIndicator(NULL);

    return $cb
      ->addCode(function (RoboState $state) use ($path): int {
        $extComposer = json_decode(MarvinUtils::fileGetContents("$path/composer.json"), TRUE);
        $extName = $extComposer['name'];

        $composer = json_decode(MarvinUtils::fileGetContents('composer.json'), TRUE);
        $composer['repositories'] = [
          $extName => [
            'type' => 'path',
            'url' => $path,
          ],
        ] + ($composer['repositories'] ?? []);

        $jsonEncodeFlags = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES;
        file_put_contents(
          'composer.json',
          json_encode($composer, $jsonEncodeFlags),
        );

        $extGitBranch = $this->getGitBranch($path);

        $this
          ->stderr()
          ->writeln(
            sprintf(
              <<< 'TEXT'
                <info>Run the following command:</info>
                <fg=black;bg=cyan>```
                composer require %s
                ```</>
                TEXT,
              escapeshellarg("$extName:$extGitBranch-dev"),
            ),
            OutputInterface::VERBOSITY_NORMAL,
          );

        return 0;
      });
  }

  protected function getGitBranch(string $path): ?string {
    $output = [];
    $exitCode = 0;
    $command = sprintf(
      'cd %s ; git branch --show-current',
      escapeshellarg($path),
    );
    exec($command, $output, $exitCode);
    if ($exitCode) {
      return NULL;
    }

    return trim((string) array_pop($output));
  }

}
