<?php

declare(strict_types=1);

namespace Drupal\marvin_incubator\Package;

use Consolidation\OutputFormatters\Options\FormatterOptions;
use Consolidation\OutputFormatters\StructuredData\ConversionInterface;
use Consolidation\OutputFormatters\StructuredData\RowsOfFields;

class Collection extends \ArrayObject implements \JsonSerializable, ConversionInterface {

  /**
   * {@inheritdoc}
   */
  public function jsonSerialize(): mixed {
    return $this->getArrayCopy();
  }

  /**
   * {@inheritdoc}
   */
  public function convert(FormatterOptions $options): mixed {
    $hasToBeRows = in_array($options->getFormat(), ['table', 'csv', 'tsv']);
    if ($hasToBeRows) {
      return $this->convertToRowsOfFields();
    }

    return $this->jsonSerialize();
  }

  public function convertToRowsOfFields(): RowsOfFields {
    $rows = $this->getArrayCopy();
    foreach ($rows as &$row) {
      $row['typeShort'] = preg_replace('/^drupal-/', '', $row['type']);

      $row['sourceType'] = $row['source']['type'] ?? NULL;
      $row['sourceUrl'] = $row['source']['url'] ?? NULL;
      $row['sourceReference'] = $row['source']['reference'] ?? NULL;

      unset(
        $row['source'],
        $row['require'],
        $row['require-dev'],
        $row['suggest'],
        $row['extra'],
        $row['autoload'],
        $row['autoload-dev'],
        $row['license'],
        $row['authors'],
        $row['keywords'],
        $row['support'],
      );
    }

    return new RowsOfFields($rows);
  }

  /**
   * {@inheritdoc}
   */
  public function __serialize(): array {
    return $this->getArrayCopy();
  }

  /**
   * {@inheritdoc}
   */
  public function __unserialize(array $data): void {
    $this->exchangeArray($data);
  }

  public function populateDefaultValues(): static {
    return $this;
  }

}
