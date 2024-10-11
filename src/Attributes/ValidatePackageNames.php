<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator\Attributes;

use Consolidation\AnnotatedCommand\Parser\CommandInfo;

/**
 * Drush command annotator.
 *
 * @code
 * use Drupal\marvin_incubator\Attributes\ValidatePackageNames as ValidateMarvinIncubatorPackageNames;
 *
 * #[ValidateMarvinIncubatorPackageNames(
 *   locators: [
 *     [
 *       'type' => 'argument',
 *       'name' => 'packageNames',
 *     ],
 *   ],
 * )]
 * @endcode
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
class ValidatePackageNames {

  /**
   * @see onHookValidateMarvinPackageNames
   */
  public const SELECTOR = 'validate-marvin-package-names';

  /**
   * @phpstan-param array<array{type: 'option'|'argument', name: string}> $locators
   */
  public function __construct(public array $locators = []) {
  }

  /**
   * @phpstan-param \ReflectionAttribute<\Robo\Tasks> $attribute
   */
  public static function handle(\ReflectionAttribute $attribute, CommandInfo $commandInfo): void {
    $args = $attribute->getArguments();
    $commandInfo->addAnnotation(
      static::SELECTOR,
      json_encode([
        'locators' => $args['locators'] ?? $args[0],
      ]),
    );
  }

}
