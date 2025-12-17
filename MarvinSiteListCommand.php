<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\ComposerInfo;
use Drupal\marvin_incubator\ContainerInitializer;
use Drupal\marvin_incubator\Utils;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Attributes\Formatter as CliFormatter;
use Drush\Boot\DrupalBootLevels;
use Drush\Commands\AutowireTrait;
use Drush\Formatters\DrushFormatterManager;
use Drush\Formatters\FormatterTrait;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Path;

#[AsCommand(
  name: self::NAME,
  description: '@todo Drush command marvin:site:list description.',
)]
#[CliFormatter(
  returnType: 'array',
  defaultFormatter: 'yaml',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
final class MarvinSiteListCommand extends Command {

  use AutowireTrait {
    create as protected autowireCreate;
  }
  use FormatterTrait;

  public const string NAME = 'marvin:site:list';

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    ContainerInitializer::initialize($container);

    return self::autowireCreate($container);
  }

  public function __construct(
    #[Autowire(Utils::class)]
    protected Utils $utils,
    #[Autowire('formatterManager')]
    protected DrushFormatterManager $formatterManager,
  ) {
    parent::__construct();
  }

  public function execute(InputInterface $input, OutputInterface $output): int {
    $composerFileName = getenv('COMPOSER') ?: 'composer.json';
    $composerInfo = ComposerInfo::create('.', $composerFileName);
    $pathToSitesDir = Path::join(
      $composerInfo->getDrupalRootDir(),
      'sites',
    );

    $this->writeFormattedOutput(
      $input,
      $output,
      $this->utils->getSiteDirs($pathToSitesDir),
    );

    return self::SUCCESS;
  }

}
