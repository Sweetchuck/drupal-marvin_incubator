<?php

declare(strict_types=1);

namespace Drush\Commands\marvin_incubator;

use Drupal\marvin\Utils;
use Drupal\marvin_incubator\ContainerInitializer;
use Drupal\marvin_incubator\Package\Collection as PackageCollection;
use Drupal\marvin_incubator\Package\Handler as PackageHandler;
use Drush\Attributes\Bootstrap as CliBootstrap;
use Drush\Attributes\DefaultFields as CliDefaultFields;
use Drush\Attributes\FieldLabels as CliFieldLabels;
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

#[AsCommand(
  name: self::NAME,
  description: 'Lists managed Drupal extensions.',
)]
#[CliBootstrap(level: DrupalBootLevels::NONE)]
#[CliFormatter(
  returnType: 'array',
  defaultFormatter: 'table',
)]
#[CliDefaultFields(
  fields: [
    'typeShort',
    'nameVendor',
    'nameProject',
    'version',
    'sourceType',
    'sourceUrl',
  ],
)]
#[CliFieldLabels(
  labels: [
    'type' => 'Type',
    'typeShort' => 'Type',
    'name' => 'Name',
    'nameVendor' => 'Vendor',
    'nameProject' => 'Project',
    'version' => 'Version',
    'description' => 'Description',
    'sourceType' => 'Source Type',
    'sourceUrl' => 'Source URL',
    'sourceReference' => 'Source Reference',
  ],
)]
final class MarvinMdeListCommand extends Command {

  use AutowireTrait {
    create as protected autowireCreate;
  }
  use FormatterTrait;

  public const string NAME = 'marvin:mde:list';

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
    #[Autowire(PackageHandler::class)]
    protected PackageHandler $packageHandler,
    #[Autowire('formatterManager')]
    protected DrushFormatterManager $formatterManager,
  ) {
    parent::__construct();
  }

  public function execute(InputInterface $input, OutputInterface $output): int {
    $packages = $this->packageHandler->collect('.', $this->utils->getComposerJsonFileName());

    $this->writeFormattedOutput(
      $input,
      $output,
      new PackageCollection($packages),
    );

    return self::SUCCESS;
  }

}
