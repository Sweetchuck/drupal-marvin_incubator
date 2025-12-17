<?php

declare(strict_types=1);

namespace Drupal\Tests\marvin_incubator\Functional\Drush\Commands;

use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MarvinMdeListCommandTest extends TestCase {

  use DrushTestTrait;

  #[Test]
  public function testExecuteSuccess(): void {
    $arguments = [];
    $options = [
      'no-ansi' => TRUE,
      'format' => 'json',
    ];

    $this->drush(
      'marvin:mde:list',
      $arguments,
      $options,
    );

    $actualStdOutput = $this->getOutputRaw();
    $actualList = json_decode($actualStdOutput, TRUE);
    static::assertArrayHasKey('drupal/marvin', $actualList);
    static::assertArrayHasKey('drupal/marvin_incubator', $actualList);

    $actualStdError = $this->getErrorOutputRaw();
    static::assertSame('', $actualStdError);
  }

}
