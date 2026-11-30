<?php

declare(strict_types=1);

namespace jeremylichtman;

use jeremylichtman\NumericDefaults;
use jeremylichtman\Percentile;
use jeremylichtman\NumericDistribution;

class CdfGenerator {

  /**
   * @param array<int|string, float|int> $percentile_values percentile (0-100) => value
   * @return float[] list of cdf_size floats (201 by default)
   */
  public static function generate_continuous_cdf(
    array $percentile_values,
    bool $open_upper_bound,
    bool $open_lower_bound,
    float $upper_bound,
    float $lower_bound,
    ?float $zero_point,
    ?int $cdf_size
  ): array {
    $percentiles = [];

    foreach ($percentile_values as $percentile => $value) {
        $percentiles[] = new Percentile((float)$percentile / 100, (float)$value);
    }

    $numeric_distribution = new NumericDistribution(
        declaredPercentiles: $percentiles,
        openUpperBound: $open_upper_bound,
        openLowerBound: $open_lower_bound,
        upperBound: $upper_bound,
        lowerBound: $lower_bound,
        zeroPoint: $zero_point,
        cdfSize: $cdf_size,
    );

    $cdf_as_objects = $numeric_distribution->getCdf();

    return array_map(fn(Percentile $p) => $p->percentile, $cdf_as_objects);
  }

}
