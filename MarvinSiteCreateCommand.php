<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\ComposerInfo;
use Drupal\marvin\MarvinTaskDefinitionCommandTrait;
use Drupal\marvin\Utils as MarvinUtils;
use Drupal\marvin_incubator\Site\ActionEvent;
use Drush\Boot\DrupalBootLevels;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Commands\AutowireTrait;
use Drush\Config\DrushConfig;
use Psr\Log\LoggerInterface;
use Robo\Collection\CallableTask;
use Robo\Contract\BuilderAwareInterface;
use Robo\State\Data as RoboState;
use Robo\TaskAccessor;
use Robo\Task\Base\Tasks as BaseTaskLoader;
use Robo\Task\Filesystem\Tasks as FilesystemTaskLoader;
use Robo\Task\File\Tasks as FileTaskLoader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
  name: self::NAME,
  description: 'Creates a new site under the DRUPAL_ROOT/sites/.',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
final class MarvinSiteCreateCommand extends Command implements BuilderAwareInterface {

  use AutowireTrait;
  use TaskAccessor;
  use MarvinTaskDefinitionCommandTrait;
  use BaseTaskLoader;
  use FilesystemTaskLoader;
  use FileTaskLoader;

  public const string NAME = 'marvin:site:create';

  /**
   * @phpstan-var array<string, string[]>
   *
   * @todo Move this into a central place.
   */
  protected array $protectedSiteNames = [
    'list' => ['simpletest'],
    'create' => ['default', 'simpletest'],
    'delete' => ['default'],
  ];

  public function __construct(
    #[Autowire('eventDispatcher')]
    protected EventDispatcherInterface $eventDispatcher,
    #[Autowire(MarvinUtils::class)]
    protected MarvinUtils $utils,
    #[Autowire(Filesystem::class)]
    protected Filesystem $fs,
    #[Autowire('config')]
    protected DrushConfig $drushConfig,
    #[Autowire(LoggerInterface::class)]
    protected LoggerInterface $logger,
  ) {
    parent::__construct();
    $this->eventDispatcher->addListener(
      ActionEvent::EVENT_CREATE_TASKS_COLLECT,
      $this->onEventMarvinSiteCreateTasksCollect(...),
    );
  }

  #[\Override]
  protected function configure() {
    parent::configure();
    $this
      ->addArgument(
        'siteName',
        InputArgument::REQUIRED,
        'Machine name of the new site. For example: "sandbox01".',
      )
      ->addArgument(
        'databaseId',
        InputArgument::REQUIRED,
        <<< 'TEXT'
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
      );
  }

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public function execute(InputInterface $input, OutputInterface $output): int {
    try {
      $this->validate($input, $output);
    } catch (\Throwable $exception) {
      $this->logger->error($exception->getMessage());

      return self::FAILURE;
    }

    $event = $this->eventDispatcher->dispatch(
      new ActionEvent(
        $input,
        $output,
        $this->collectionBuilder(),
        [],
      ),
      ActionEvent::EVENT_CREATE_TASKS_COLLECT,
    );

    $event = $this->eventDispatcher->dispatch(
      new ActionEvent(
        $event->input,
        $event->output,
        $event->collectionBuilder,
        $event->taskDefinitions,
      ),
      ActionEvent::EVENT_CREATE_TASKS_ALTER,
    );

    return $this->mtdRun(
      self::NAME,
      $event->collectionBuilder,
      $event->taskDefinitions,
    );
  }

  protected function validate(InputInterface $input, OutputInterface $output): static {
    $siteName = $input->getArgument('siteName');
    if (in_array($siteName, $this->protectedSiteNames['create'])) {
      throw new \Exception("Site name '$siteName' is protected", 1);
    }

    return $this;
  }

  public function onEventMarvinSiteCreateTasksCollect(ActionEvent $event): void {
    $event->taskDefinitions += $this->getTaskDefsSiteCreateInit($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateValidate($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateDirectories($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateHashSalt($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateSettingsPhp($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateDrush($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateInstall($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateFavicon($event);
    $event->taskDefinitions += $this->getTaskDefsSiteCreateResultInfo($event);
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateInit(ActionEvent $event): array {
    $task = new CallableTask(
      function (RoboState $state) use ($event): int {
        $composerFileName = $this->utils->getComposerJsonFileName();
        $state['siteName'] = $event->input->getArgument('siteName');
        $state['databaseId'] = $event->input->getArgument('databaseId');
        $state['database'] = $this->drushConfig->get("marvin.database.variant.{$state['databaseId']}");
        $state['phpId'] = '0803';
        $state['composerInfo'] =  ComposerInfo::create('.', $composerFileName);
        $state['drupalRootDir'] = $state['composerInfo']->getDrupalRootDir();
        try {
          $state['projectVendor'] = $state['composerInfo']->packageVendor;
        }
        catch (\Throwable $exception) {
          $this->logger->error($exception->getMessage());

          return self::FAILURE;
        }

        foreach ($this->utils->stringVariants($state['projectVendor'], 'projectVendor') as $key => $value) {
          $state[$key] = $value;
        }

        $state['projectName'] = $state['composerInfo']->packageName;
        foreach ($this->utils->stringVariants($state['projectName'], 'projectName') as $key => $value) {
          $state[$key] = $value;
        }

        $state['primaryColor'] = '#' . $this->rgb2hex($this->randomRgbByBrightness(22, 46));

        return self::SUCCESS;
      },
      $event->collectionBuilder,
    );

    return [
      'Init-StateData.marvin_incubator' => [
        'weight' => -999,
        'description' => 'Initialize state data.',
        'task' => $task,
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateValidate(ActionEvent $event): array {
    $task = new CallableTask(
      function (RoboState $state) use ($event): int {
        $replacements = [
          '{{ siteName }}' => $state['siteName'],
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
          $this->logger->error(
            'directory {dir} already exists',
            [
              'dir' => $dir,
            ],
          );

          return self::FAILURE;
        }

        return self::SUCCESS;
      },
      $event->collectionBuilder,
    );

    return [
      'Validate-UserInput.marvin_incubator' => [
        'weight' => -900,
        'description' => 'Validates $input.',
        'task' => $task,
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateDirectories(ActionEvent $event): array {
    $task = new CallableTask(
      function (RoboState $state) use ($event): int {
        $docroot = $state['drupalRootDir'];
        $outerSitesDir = 'sites';
        $siteFull = "{$state['siteName']}.{$state['databaseId']}";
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

        if (!$result->wasSuccessful()) {
          $this->logger->error($result->getMessage());

          return self::FAILURE;
        }

        return self::SUCCESS;
      },
      $event->collectionBuilder,
    );

    return [
      'Create-Directories.marvin_incubator' => [
        'weight' => 10,
        'description' => 'Creates directories.',
        'task' => $task,
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateHashSalt(ActionEvent $event): array {
    $task = new CallableTask(
      function (RoboState $state) use ($event): int {
        $outerSitesDir = 'sites';
        $siteFull = "{$state['siteName']}.{$state['databaseId']}";

        $dst = "$outerSitesDir/$siteFull/hash_salt.txt";
        if ($this->fs->exists($dst)) {
          $this->logger->notice(
            'File already exists: {filePath}',
            [
              'filePath' => $dst,
            ],
          );

          return self::SUCCESS;
        }

        $result = $this
          ->taskWriteToFile($dst)
          ->text('todo-generate-a-hash')
          ->run();

        if (!$result->wasSuccessful()) {
          $this->logger->error($result->getMessage());

          return self::FAILURE;
        }

        return self::SUCCESS;
      },
      $event->collectionBuilder,
    );

    return [
      'Create-HashSaltTxt.marvin_incubator' => [
        'weight' => 20,
        'description' => 'Creates hash_salt.txt.',
        'task' => $task,
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateSettingsPhp(ActionEvent $event): array {
    return [
      'Create-SettingsPhp.marvin_incubator' => [
        'weight' => 30,
        'description' => 'Creates settings.php.',
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['siteName']}.{$state['databaseId']}";

          $src = "$docroot/sites/settings.example.php";
          if (!$this->fs->exists($src)) {
            $this->logger->error(
              'File not exists: {filePath}',
              [
                'filePath' => $src,
              ],
            );

            return 1;
          }

          $dst = "$docroot/sites/$siteFull/settings.php";
          if ($this->fs->exists($dst)) {
            $this->logger->notice(
              'File already exists: {filePath}',
              [
                'filePath' => $dst,
              ],
            );

            return 0;
          }

          $this->logger->notice(
            'Copying {src} to {dst}',
            [
              'src' => $src,
              'dst' => $dst,
            ],
          );
          $result = $this
            ->taskFilesystemStack()
            ->copy($src, $dst)
            ->run();

          return $result->wasSuccessful()
            ? 0
            : 1;
        },
      ],
      'Update-SettingsPhpPrimaryColor.marvin_incubator' => [
        'weight' => 31,
        'description' => 'Updates primary color in settings.php.',
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['siteName']}.{$state['databaseId']}";
          $filePath = "$docroot/sites/$siteFull/settings.php";
          $fileContent = $this->fs->readFile($filePath);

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
  protected function getTaskDefsSiteCreateDrush(ActionEvent $event): array {
    return [
      'Create-DrushSite.marvin_incubator' => [
        'weight' => 40,
        'description' => 'Creates Drush site alias.',
        'task' => function (RoboState $state): int {
          $dst = "drush/sites/{$state['siteName']}.site.yml";
          $aliasDefinitions = $this->fs->exists($dst)
            ? Yaml::parseFile($dst)
            : [];

          $phpIds = [
            $state['phpId'],
          ];

          /** @var \Drupal\marvin\ComposerInfo $composerInfo */
          $composerInfo = $state['composerInfo'];

          $replacements = [
            '{{ dbId }}' => $state['databaseId'],
            '{{ siteName }}' => $state['siteName'],
            '{{ projectName }}' => $composerInfo->packageName,
            '{{ projectVendor }}' => $composerInfo->packageVendor,
          ];
          $uriPattern = $this->drushConfig->get('marvin.urlPattern');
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

          return self::SUCCESS;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateInstall(ActionEvent $event): array {
    return [
      'Execute-DrushSiteInstall.marvin_incubator' => [
        'weight' => 50,
        'description' => 'Installs Drupal.',
        'task' => function (RoboState $state): int {
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['siteName'],
            $state['databaseId'],
            $state['phpId'],
          );
          // @todo Get vendor-dir from $this->>composerInfo.
          $drush = "vendor/bin/drush --config='drush' $drushAlias";

          // @todo List of modules to enable should be configurable or autodetect.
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
            $this->logger->error($result->getMessage());

            return 2;
          }

          $siteFull = "{$state['siteName']}.{$state['databaseId']}";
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
            $this->logger->error($result->getMessage());

            return 3;
          }

          return self::SUCCESS;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateFavicon(ActionEvent $event): array {
    return [
      'Create-Favicon.marvin_incubator' => [
        'weight' => 60,
        'description' => 'Creates favicon.svg.',
        'task' => function (RoboState $state): int {
          $docroot = $state['drupalRootDir'];
          $siteFull = "{$state['siteName']}.{$state['databaseId']}";
          $src = "$docroot/sites/favicon.svg";
          if (!$this->fs->exists($src)) {
            // @todo Log entry.
            return self::SUCCESS;
          }

          $dst = "$docroot/sites/$siteFull/files/favicon.svg";
          if ($this->fs->exists($dst)) {
            // @todo Log entry.
            return self::SUCCESS;
          }

          $content = strtr(
            file_get_contents($src) ?: '',
            [
              '#009cde' => $state['primaryColor'],
            ],
          );

          $this->fs->dumpFile($dst, $content);

          return self::SUCCESS;
        },
      ],
      'Update-ThemeFaviconSettings.marvin_incubator' => [
        'weight' => 61,
        'description' => 'Updates favicon settings in themes.',
        'task' => function (RoboState $state): int {
          $siteFull = "{$state['siteName']}.{$state['databaseId']}";
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['siteName'],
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

          return self::SUCCESS;
        },
      ],
    ];
  }

  /**
   * @phpstan-return array<string, marvin-task-definition>
   */
  protected function getTaskDefsSiteCreateResultInfo(ActionEvent $event): array {
    return [
      'Emit-SummaryMessages.marvin_incubator' => [
        'weight' => 999,
        'description' => 'Prints information about the newly created site.',
        'task' => function (RoboState $state): int {
          $drushAlias = sprintf(
            '@%s.%s-%s',
            $state['siteName'],
            $state['databaseId'],
            $state['phpId'],
          );
          $this->logger->info(
            "For more information about the newly created site run the following command:\n{command}",
            [
              'command' => "./vendor/bin/drush --config='drush' $drushAlias core:status",
            ],
          );

          return self::SUCCESS;
        },
      ],
    ];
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
