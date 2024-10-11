<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Consolidation\AnnotatedCommand\AnnotationData;
use Consolidation\AnnotatedCommand\CommandData;
use Consolidation\AnnotatedCommand\CommandResult;
use Consolidation\AnnotatedCommand\Hooks\HookManager;
use Drupal\marvin\DatabaseVariantTrait;
use Drupal\marvin\PhpVariantTrait;
use Drupal\marvin\Utils as MarvinUtils;
use Drupal\marvin_incubator\Attributes as MarvinIncubatorCLI;
use Drupal\marvin_incubator\Robo\CollectSiteNamesTaskLoader;
use Drupal\marvin_incubator\Robo\SiteTaskLoader;
use Drupal\marvin_incubator\Utils as MarvinIncubatorUtils;
use Drush\Attributes\Argument as CliArgument;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Attributes\Command as CliCommand;
use Drush\Attributes\FieldLabels as CliFieldLabels;
use Drush\Attributes\DefaultTableFields as CliDefaultTableFields;
use Drush\Attributes\FilterDefaultField as CliFilterDefaultField;
use Drush\Attributes\Help as CliHelp;
use Drush\Attributes\Hook as CliHook;
use Drush\Attributes\Option as CliOption;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\marvin\CommandsBase;
use Robo\Collection\CollectionBuilder;
use Robo\State\Data as RoboState;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Yaml\Yaml;

class SiteCommands extends CommandsBase {

  use DatabaseVariantTrait;
  use PhpVariantTrait;
  use SiteTaskLoader;
  use CollectSiteNamesTaskLoader;

  protected Filesystem $fs;

  /**
   * @phpstan-var array<string, string[]>
   */
  protected array $protectedSiteNames = [
    'list' => ['simpletest'],
    'create' => ['default', 'simpletest'],
    'delete' => ['default'],
  ];

  public function __construct() {
    parent::__construct();

    $this->fs = new Filesystem();
  }

  protected function getCustomEventNamePrefix(): string {
    return parent::getCustomEventNamePrefix() . ':site';
  }

  /**
   * @phpstan-param array{format: string} $options
   */
  #[CliCommand(name: 'marvin:site:list')]
  #[CliHelp(
    description: 'Lists all sites.',
  )]
  #[CliBootstrap(level: DrupalBootLevels::ROOT)]
  #[CliOption(
    name: 'format',
    description: 'Output format.',
  )]
  public function cmdListExecute(
    array $options = [
      'format' => 'yaml',
    ],
  ): CommandResult {
    return CommandResult::data(MarvinIncubatorUtils::getSiteDirs('sites'));
  }

  /**
   * @phpstan-param array{format: string} $options
   */
  #[CliCommand(name: 'marvin:site:info')]
  #[CliHelp(
    description: 'Shows information about one specific site.',
  )]
  #[CliBootstrap(level: DrupalBootLevels::ROOT)]
  #[CliArgument(
    name: 'siteDir',
    description: 'Site directory',
  )]
  #[CliFieldLabels(
    labels: [
      'id' => 'ID',
      'label' => 'Label',
    ],
  )]
  #[CliDefaultTableFields(
    fields: [
      'id',
      'label',
    ],
  )]
  #[CliFilterDefaultField(field: 'id')]
  public function cmdInfoExecute(
    string $siteDir,
    array $options = [
      'format' => 'yaml',
    ],
  ): CommandResult {
    // @todo Implement.
    return CommandResult::dataWithExitCode(
      'Not implemented yet',
      1,
    );
  }

  /**
   * @phpstan-param \Consolidation\AnnotatedCommand\AnnotationData<string, mixed> $annotationData
   */
  #[CliHook(
    type: HookManager::INTERACT,
    target: 'marvin:site:create',
  )]
  public function cmdCreateInteract(
    InputInterface $input,
    OutputInterface $output,
    AnnotationData $annotationData,
  ): void {
    $databaseId = $input->getArgument('databaseId');
    if (empty($databaseId)) {
      $io = new SymfonyStyle($input, $output);
      $databaseVariants = $this->getConfigDatabaseVariants();
      $databaseId = $io->choice(
        'Database ID',
        array_combine(array_keys($databaseVariants), array_keys($databaseVariants)),
      );
      $input->setArgument('databaseId', $databaseId);
    }
  }

  /**
   * @throws \Exception
   */
  #[CliHook(
    type: HookManager::ARGUMENT_VALIDATOR,
    target: 'marvin:site:create',
  )]
  public function cmdCreateValidate(CommandData $commandData): void {
    $siteName = $commandData->input()->getArgument('siteName');
    if (in_array($siteName, $this->protectedSiteNames['create'])) {
      throw new \Exception("Site name '$siteName' is protected", 1);
    }
  }

  /**
   * @todo Provide a "suggestedValues" callback for "databaseId" argument.
   */
  #[CliCommand(name: 'marvin:site:create')]
  #[CliHelp(
    description: 'Creates a new site under the DRUPAL_ROOT/sites/.'
  )]
  #[CliBootstrap(level: DrupalBootLevels::NONE)]
  #[CliArgument(
    name: 'siteName',
    description: 'Machine name of the new site. For example: "sandbox01".',
  )]
  #[CliArgument(
    name: 'databaseId',
    description: <<< 'TEXT'
      Database ID.
      Available values are depends on the following config:
      ```
      ./vendor/bin/drush --config='drush' marvin:drush-config | yq '.marvin.database.variant'
      ```
      Related items:
        - HTTP server config
        - DRUPAL_ROOT/sites/sites.php
        - DRUPAL_ROOT/sites/settings.php
      TEXT,
  )]
  #[MarvinIncubatorCLI\ValidateRegexp(
    locators: [
      'argument:siteName',
    ],
    pattern: 'machineNameStrict',
  )]
  #[MarvinIncubatorCLI\ValidateDatabaseId(
    locators: [
      'argument:databaseId',
    ],
  )]
  public function cmdCreateExecute(
    string $siteName,
    string $databaseId,
  ): CollectionBuilder {
    return $this->delegate('create', $siteName, $databaseId);
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  #[CliHook(
    type: HookManager::ON_EVENT,
    target: 'marvin:site:create',
  )]
  public function onEventMarvinSiteCreate(
    InputInterface $input,
    OutputInterface $output,
    string $site,
    string $databaseId,
  ): array {
    $phpId = '0803';

    $tasks = $this->getTaskDefsSiteCreateInit($site, $databaseId, $phpId);
    $tasks += $this->getTaskDefsSiteCreateValidate();
    $tasks += $this->getTaskDefsSiteCreateDirectories();
    $tasks += $this->getTaskDefsSiteCreateHashSalt();
    $tasks += $this->getTaskDefsSiteCreateSettingsPhp();
    $tasks += $this->getTaskDefsSiteCreateDrush();
    $tasks += $this->getTaskDefsSiteCreateInstall();
    $tasks += $this->getTaskDefsSiteCreateFavicon();
    $tasks += $this->getTaskDefsSiteCreateResultInfo();

    return $tasks;
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateInit(
    string $site,
    string $databaseId,
    string $phpId,
  ): array {
    return [
      'marvin_incubator.init' => [
        'weight' => -999,
        'task' => function (RoboState $state) use ($site, $databaseId, $phpId): int {
          $composerInfo = $this->getComposerInfo();

          $state['site'] = $site;
          $state['databaseId'] = $databaseId;
          $state['phpId'] = $phpId;
          $state['database'] = $this->getConfigDatabaseVariants()[$databaseId];
          try {
            $state['projectVendor'] = $composerInfo->packageVendor;
          }
          catch (\Throwable $exception) {
            $this->getLogger()->error($exception->getMessage());

            return 1;
          }

          foreach (MarvinUtils::stringVariants($state['projectVendor'], 'projectVendor') as $key => $value) {
            $state[$key] = $value;
          }

          $state['projectName'] = $composerInfo->packageName;
          foreach (MarvinUtils::stringVariants($state['projectName'], 'projectName') as $key => $value) {
            $state[$key] = $value;
          }

          $state['drupalRootDir'] = $composerInfo->getDrupalRootDir();
          $state['primaryColor'] = '#' . $this->rgb2hex($this->randomRgbByBrightness(22, 46));

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateValidate(): array {
    return [
      'marvin_incubator.validate' => [
        'weight' => -900,
        'task' => function (RoboState $state): int {
          $replacements = [
            '{{ siteName }}' => $state['site'],
            '{{ dbId }}' => $state['databaseId'],
          ];

          $siteDir = strtr(
            $this->getSiteDirPattern(),
            $replacements,
          );

          $dir = Path::join(
            $state['drupalRootDir'],
            'sites',
            $siteDir,
          );

          if ($this->fs->exists($dir)) {
            $this->getLogger()->error(
              'directory {dir} already exists',
              [
                'dir' => $dir,
              ],
            );

            return 1;
          }

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateDirectories(): array {
    return [
      'marvin_incubator.directories.create' => [
        'weight' => 10,
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $outerSitesDir = 'sites';
          $siteFull = "{$state['site']}.{$state['databaseId']}";
          $result = $this
            ->taskFilesystemStack()
            ->mkdir([
              "$docroot/sites/$siteFull/files",
              "$outerSitesDir/$siteFull/backup",
              "$outerSitesDir/$siteFull/config/prod",
              "$outerSitesDir/$siteFull/php_storage/twig",
              "$outerSitesDir/$siteFull/private",
              "$outerSitesDir/$siteFull/temporary",
            ])
            ->run();

          if ($result->wasSuccessful()) {
            return 0;
          }

          $this->getLogger()->error($result->getMessage());

          return 1;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateHashSalt(): array {
    return [
      'marvin_incubator.hash_salt_txt.create' => [
        'weight' => 20,
        'task' => function (RoboState $state): int {
          $outerSitesDir = 'sites';
          $siteFull = "{$state['site']}.{$state['databaseId']}";

          $dst = "$outerSitesDir/$siteFull/hash_salt.txt";
          if ($this->fs->exists($dst)) {
            // @todo Log entry - dst already exists.
            return 0;
          }

          $result = $this
            ->taskWriteToFile($dst)
            ->text('todo-generate-a-hash')
            ->run();

          if ($result->wasSuccessful()) {
            return 0;
          }

          $this->getLogger()->error($result->getMessage());

          return 1;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateSettingsPhp(): array {
    return [
      'marvin_incubator.settings_php.create' => [
        'weight' => 30,
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['site']}.{$state['databaseId']}";

          $src = "$docroot/sites/settings.example.php";
          if (!$this->fs->exists($src)) {
            // @todo Log entry - src not exists.
            return 0;
          }

          $dst = "$docroot/sites/$siteFull/settings.php";
          if ($this->fs->exists($dst)) {
            // @todo Log entry - dst already exists.
            return 0;
          }

          $result = $this
            ->taskFilesystemStack()
            ->copy($src, $dst)
            ->run();

          return $result->wasSuccessful() ? 0 : 1;
        },
      ],
      'marvin_incubator.settings_php.primary_color' => [
        'weight' => 31,
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['site']}.{$state['databaseId']}";
          $filePath = "$docroot/sites/$siteFull/settings.php";
          $fileContent = file_get_contents($filePath) ?: '';

          $prefix = "\$config['olivero.settings']['base_primary_color']";
          $fileContent = preg_replace(
            '/^' . preg_quote($prefix) . " = '#000000';$/um",
            "$prefix = '{$state['primaryColor']}';",
            $fileContent,
          );

          $this->fs->dumpFile($filePath, $fileContent);

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateDrush(): array {
    return [
      'marvin_incubator.drush_site.create' => [
        'weight' => 40,
        'task' => function (RoboState $state): int {
          $dst = "drush/sites/{$state['site']}.site.yml";
          $aliasDefinitions = $this->fs->exists($dst) ?
            Yaml::parseFile($dst)
            : [];

          $phpIds = [
            $state['phpId'],
          ];

          $composerInfo = $this->getComposerInfo();

          $replacements = [
            '{{ dbId }}' => $state['databaseId'],
            '{{ siteName }}' => $state['site'],
            '{{ projectName }}' => $composerInfo->packageName,
            '{{ projectVendor }}' => $composerInfo->packageVendor,
          ];
          $uriPattern = $this->getConfig()->get('marvin.urlPattern');
          $siteNamePattern = '{{ siteName }} {{ dbId }}';
          $siteDirPattern = $this->getSiteDirPattern();

          foreach ($phpIds as $phpId) {
            $replacements['{{ phpId }}'] = $phpId;

            $aliasId = "{$state['databaseId']}-$phpId";
            $aliasDefinitions += [$aliasId => []];

            $aliasDefinitions[$aliasId] = array_replace_recursive(
              [
                'root' => '${drush.vendor-dir}/../docroot',
                'uri' => strtr($uriPattern, $replacements),
                'command' => [
                  'site' => [
                    'install' => [
                      'options' => [
                        'site-name' => strtr($siteNamePattern, $replacements),
                        'sites-subdir' => strtr($siteDirPattern, $replacements),
                      ],
                    ],
                  ],
                ],
              ],
              $aliasDefinitions[$aliasId],
            );
          }

          $this->fs->mkdir(Path::getDirectory($dst));
          $this->fs->dumpFile($dst, Yaml::dump($aliasDefinitions, 99, 2));

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateInstall(): array {
    return [
      'marvin_incubator.install' => [
        'weight' => 50,
        'task' => function (RoboState $state): int {
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['site'],
            $state['databaseId'],
            $state['phpId'],
          );
          // @todo Get vendor-dir from $this->>composerInfo.
          $drush = "vendor/bin/drush --config='drush' $drushAlias";

          $modulesToEnable = [
            'devel',
            'module_filter',
            'environment_indicator',
            'admin_toolbar',
            'admin_toolbar_tools',
          ];
          $result = $this
            ->taskExecStack()
            ->exec("$drush --yes site:install")
            ->exec("$drush --yes entity:delete shortcut")
            ->exec("$drush --yes pm:uninstall shortcut")
            ->exec("$drush --yes pm:uninstall update")
            ->exec("$drush --yes pm:enable " . implode(' ', $modulesToEnable))
            ->exec("$drush --yes config:export")
            ->run();

          if (!$result->wasSuccessful()) {
            $this->getLogger()->error($result->getMessage());

            return 2;
          }

          $siteFull = "{$state['site']}.{$state['databaseId']}";
          $filePath = "sites/$siteFull/config/prod/core.extension.yml";
          $fileData = Yaml::parseFile($filePath);
          unset($fileData['module']['standard']);
          $fileData['module']['minimal'] = 1000;
          $fileData['profile'] = 'minimal';
          $this->fs->dumpFile($filePath, Yaml::dump($fileData, 99, 2));

          // @todo Update system.site#/name based on a pattern.
          $result = $this
            ->taskExecStack()
            ->exec("$drush --yes site:install minimal --existing-config")
            ->run();

          if (!$result->wasSuccessful()) {
            $this->getLogger()->error($result->getMessage());

            return 3;
          }

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateFavicon(): array {
    return [
      'marvin_incubator.favicon.create' => [
        'weight' => 60,
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['site']}.{$state['databaseId']}";
          $src = "$docroot/sites/favicon.svg";
          if (!$this->fs->exists($src)) {
            // @todo Log entry.
            return 0;
          }

          $dst = "$docroot/sites/$siteFull/files/favicon.svg";
          if ($this->fs->exists($dst)) {
            // @todo Log entry.
            return 0;
          }

          $content = strtr(
            file_get_contents($src) ?: '',
            [
              '#009cde' => $state['primaryColor'],
            ],
          );

          $this->fs->dumpFile($dst, $content);

          return 0;
        },
      ],
      'marvin_incubator.favicon.theme_settings' => [
        'weight' => 61,
        'task' => function (RoboState $state): int {
          $siteFull = "{$state['site']}.{$state['databaseId']}";
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['site'],
            $state['databaseId'],
            $state['phpId'],
          );
          $drush = "vendor/bin/drush --config='drush' $drushAlias";

          foreach (['olivero', 'claro'] as $theme) {
            $cmdPattern = "$drush --yes config:set --input-format='yaml' $theme.settings favicon %s";
            $value = [
              'mimetype' => 'image/svg+xml',
              'path' => "sites/$siteFull/files/favicon.svg",
              'use_default' => FALSE,
            ];
            $this
              ->taskExecStack()
              ->exec(sprintf($cmdPattern, escapeshellarg(Yaml::dump($value, 0))))
              ->run();
          }

          return 0;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateResultInfo(): array {
    return [
      'marvin_incubator.result.info' => [
        'weight' => 999,
        'task' => function (RoboState $state): int {
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['site'],
            $state['databaseId'],
            $state['phpId'],
          );
          $logger = $this->getLogger();
          $logger->info(
            "For more information about the newly created site run the following command:\n{command}",
            [
              'command' => "./vendor/bin/drush --config='drush' $drushAlias core:status",
            ],
          );

          return 0;
        },
      ],
    ];
  }

  /**
   * @param \Consolidation\AnnotatedCommand\CommandData<string, mixed> $commandData
   *
   * @throws \Exception
   */
  #[CliHook(
    type: HookManager::ARGUMENT_VALIDATOR,
    target: 'marvin:site:delete',
  )]
  public function cmdDeleteValidate(CommandData $commandData): void {
    $siteName = $commandData->input()->getArgument('siteName');
    if (in_array($siteName, $this->protectedSiteNames['delete'])) {
      throw new \Exception("Site name '$siteName' is protected", 1);
    }
  }

  /**
   * @todo Confirmation question.
   * @todo Delete only one specific database variant.
   */
  #[CliCommand(name: 'marvin:site:delete')]
  #[CliHelp(
    description: 'Deletes one specific site.',
    synopsis: <<< 'TEXT'
      To list the available sites run the following command:
      drush --config='drush' marvin:site:list
      TEXT,
  )]
  #[CliBootstrap(level: DrupalBootLevels::ROOT)]
  #[CliArgument(
    name: 'siteName',
    description: 'Machine-name of the site to delete.',
  )]
  public function cmdDeleteExecute(string $siteName): CollectionBuilder {
    // @todo Delete other resources as well. MySQL, Redis, Solr, ElasticSearch.
    return $this
      ->collectionBuilder()
      ->addTask(
        $this
          ->taskMarvinSiteDelete()
          ->setDrupalRoot('.')
          ->setSiteName($siteName)
      );
  }

  protected function getSiteDirPattern(): string {
    return '{{ siteName }}.{{ dbId }}';
  }

  /**
   * @phpstan-param array{r: int|float, g: int|float, b: int|float} $color
   *
   * @todo Move this method into some utility class.
   */
  protected function rgb2hex(array $color): string {
    return sprintf(
      '%02x%02x%02x',
      $color['r'],
      $color['g'],
      $color['b'],
    );
  }

  /**
   * @phpstan-return array{r: int|float, g: int|float, b: int|float}
   *
   * @todo Move this method into some utility class.
   */
  protected function randomRgbByBrightness(int $brightnessMin, int $brightnessMax): array {
    assert($brightnessMin >= 0 && $brightnessMax <= 100);

    return $this->hsl2rgb(
      rand(0, 359),
      rand(0, 100),
      rand($brightnessMin, $brightnessMax),
    );
  }

  /**
   * @todo Move this method into some utility class.
   *
   * @phpstan-return array{r: int|float, g: int|float, b: int|float}
   */
  protected function hsl2rgb(int $h, int $s, int $l): array {
    assert(0 <= $h && $h <= 359);
    assert(0 <= $s && $s <= 100);
    assert(0 <= $l && $l <= 100);

    $s /= 100;
    $l /= 100;

    if ($s === 0) {
      $gray = floor(($l / 100) * 255);

      return [
        'r' => $gray,
        'g' => $gray,
        'b' => $gray,
      ];
    }

    $hue = (float) $h / 360;

    $v2 = ($l < 0.5) ? ($l * (1 + $s)) : (($l + $s) - ($l * $s));
    $v1 = 2 * $l - $v2;

    return [
      'r' => floor(255 * $this->hue2rgb($v1, $v2, $hue + (1.0 / 3))),
      'g' => floor(255 * $this->hue2rgb($v1, $v2, $hue)),
      'b' => floor(255 * $this->hue2rgb($v1, $v2, $hue - (1.0 / 3))),
    ];
  }

  /**
   * @todo Move this method into some utility class.
   */
  protected function hue2rgb(int|float $v1, int|float $v2, int|float $vH): int|float {
    if ($vH < 0) {
      $vH += 1;
    }

    if ($vH > 1) {
      $vH -= 1;
    }

    if ((6 * $vH) < 1) {
      return ($v1 + ($v2 - $v1) * 6 * $vH);
    }

    if ((2 * $vH) < 1) {
      return $v2;
    }

    if ((3 * $vH) < 2) {
      return ($v1 + ($v2 - $v1) * ((2.0 / 3) - $vH) * 6);
    }

    return $v1;
  }

}
