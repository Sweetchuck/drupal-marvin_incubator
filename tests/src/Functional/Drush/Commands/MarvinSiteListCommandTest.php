<?php

declare(strict_types=1);

namespace Drupal\Tests\marvin_incubator\Functional\Drush\Commands;

use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MarvinSiteListCommandTest extends TestCase {

  use DrushTestTrait;

  #[Test]
  public function testExecuteSuccess(): void {
    $arguments = [];
    $options = [
      'no-ansi' => TRUE,
      'format' => 'json',
    ];

    $this->drush(
      'marvin:site:list',
      $arguments,
      $options,
    );

    $actualStdOutput = $this->getOutputRaw();
    $actualList = json_decode($actualStdOutput, TRUE);
    static::assertIsArray($actualList);

    $actualStdError = $this->getErrorOutputRaw();
    static::assertSame('', $actualStdError);
  }

}
