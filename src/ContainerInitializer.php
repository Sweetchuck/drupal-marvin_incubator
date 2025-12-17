<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator;

use Drupal\marvin\ContainerInitializerBase;
use Drupal\marvin\ProcessFactoryInterface;
use Drupal\marvin_incubator\Package\Handler;
use Psr\Container\ContainerInterface;
use Drupal\marvin\Utils as MarvinUtils;
use Symfony\Component\Filesystem\Filesystem;

class ContainerInitializer extends ContainerInitializerBase {

  #[\Override]
  public static function isInitialized(ContainerInterface $container): bool {
    return $container->has(Utils::class);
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
