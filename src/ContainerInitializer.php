<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator;

use Drupal\marvin\ContainerInitializer as ContainerInitializerMarvin;
use Drupal\marvin\ContainerInitializerBase;
use Drupal\marvin\ProcessFactoryInterface;
use Drupal\marvin_incubator\Package\Handler;
use Drupal\marvin\Utils as MarvinUtils;
use Symfony\Component\Filesystem\Filesystem;

class ContainerInitializer extends ContainerInitializerBase {

  /**
   * {@inheritdoc}
   */
  #[\Override]
  public static function getDependencies(): array {
    return [
      ContainerInitializerMarvin::class,
    ];
  }

  #[\Override]
  public static function getServiceInfoList(): array {
    return [
      Utils::class => [
        'class' => Utils::class,
        'shared' => TRUE,
        'arguments' => [
          '@' . MarvinUtils::class,
        ],
      ],
      Handler::class => [
        'class' => Handler::class,
        'shared' => TRUE,
        'arguments' => [
          '@' . Filesystem::class,
          '@' . ProcessFactoryInterface::class,
        ],
      ],
    ];
  }

}
