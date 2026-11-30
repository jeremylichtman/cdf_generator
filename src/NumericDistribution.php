<?php

declare(strict_types=1);

namespace jeremylichtman;

class NumericDistribution {

  /** @var Percentile[] */
  public array $declaredPercentiles;

  /**
   * @param Percentile[] $declaredPercentiles
   * @param int|null $cdfSize Normal numeric questions have 201 points, discrete questions have fewer
   */
  public function __construct(
    array $declaredPercentiles,
    public bool $openUpperBound,
    public bool $openLowerBound,
    public float $upperBound,
    public float $lowerBound,
    public ?float $zeroPoint,
    public ?int $cdfSize = null,
    public bool $standardizeCdf = true,
    public bool $strictValidation = true,
    public bool $isDate = false,
  ) {
    $this->declaredPercentiles = array_values($declaredPercentiles);
    $this->validatePercentiles();
  }

  private function validatePercentiles(): void {
    $percentiles = $this->declaredPercentiles;
    $this->checkPercentilesIncreasing();
    $this->checkLogScaledFields();

    if (!$this->strictValidation) {
      return;
    }

    $this->checkPercentileSpacing();

    if ($this->standardizeCdf) {
      $this->checkTooFarFromBounds($percentiles);
    }
    if ($this->standardizeCdf && count($percentiles) === $this->cdfSize) {
      $this->checkDistributionTooTall($percentiles);
    }

    $this->declaredPercentiles = $this->checkAndUpdateRepeatingValues($percentiles);
  }

  private function checkPercentilesIncreasing(): void {
    $p = $this->declaredPercentiles;
    $n = count($p);
    for ($i = 0; $i < $n - 1; $i++) {
      if ($p[$i]->percentile >= $p[$i + 1]->percentile) {
        throw new \InvalidArgumentException('Percentiles must be in strictly increasing order');
      }
      if ($p[$i]->value > $p[$i + 1]->value) {
        throw new \InvalidArgumentException('Values must be in strictly increasing order');
      }
    }
    if ($n < 2) {
      throw new \InvalidArgumentException('NumericDistribution must have at least 2 percentiles');
    }
  }

  private function checkPercentileSpacing(): void {
    $p = $this->declaredPercentiles;
    $n = count($p);
    for ($i = 0; $i < $n - 1; $i++) {
      if (abs($p[$i + 1]->percentile - $p[$i]->percentile) < 5e-05) {
        throw new \InvalidArgumentException(
          "Percentiles at indices {$i} and " . ($i + 1) . " are too close. "
          . "CDF must be increasing by at least 5e-05 at every step. "
          . "{$p[$i]->percentile} and {$p[$i + 1]->percentile} "
          . "at values {$p[$i]->value} and {$p[$i + 1]->value}. "
          . "One possible reason is that your prediction is mostly or completely out of the upper/lower "
          . "bound range thus assigning very little probability to any one x-axis value."
        );
      }
    }
  }

  private function checkLogScaledFields(): void {
    if ($this->zeroPoint !== null && $this->lowerBound <= $this->zeroPoint) {
      throw new \InvalidArgumentException(
        "Lower bound {$this->lowerBound} is less than or equal to the zero point {$this->zeroPoint}. "
        . "Lower bound must be greater than the zero point."
      );
    }

    foreach ($this->declaredPercentiles as $percentile) {
      if ($this->zeroPoint !== null && $percentile->value < $this->zeroPoint) {
        throw new \InvalidArgumentException(
          "Percentile value {$percentile->value} is less than the zero point {$this->zeroPoint}. "
          . "Determining probability less than zero point is currently not supported."
        );
      }
    }
  }

  /**
   * @param Percentile[] $percentiles
   * @return Percentile[]
   */
  private function checkAndUpdateRepeatingValues(array $percentiles): array {
    $final = [];
    foreach ($percentiles as $percentile) {
      $value = $percentile->value;

      // Count occurrences (avoid float array keys, which PHP truncates)
      $count = 0;
      foreach ($percentiles as $other) {
        if ($other->value == $value) {
          $count++;
        }
      }

      $repeated = $count > 1;
      $inBounds = $this->lowerBound < $value && $value < $this->upperBound;
      $aboveBound = $value >= $this->upperBound;
      $belowBound = $value <= $this->lowerBound;
      $epsilon = pow(1, -10); // 1e-10;

      if (!$repeated) {
        $final[] = $percentile;
      } elseif ($inBounds) {
        $greaterEpsilon = pow(1, -6); // 1e-6;
        $modification = (1 - $percentile->percentile) * $greaterEpsilon;
        $final[] = new Percentile($percentile->percentile, $value - $modification);
      } elseif ($aboveBound) {
        $modification = $epsilon * $percentile->percentile;
        $final[] = new Percentile($percentile->percentile, $this->upperBound + $modification);
      } elseif ($belowBound) {
        $modification = $epsilon * (1 - $percentile->percentile);
        $final[] = new Percentile($percentile->percentile, $this->lowerBound - $modification);
      } else {
        throw new \InvalidArgumentException(
          "Unexpected state: value {$value} is repeated {$count} times. "
          . "Bound is {$this->lowerBound} and {$this->upperBound}"
        );
      }
    }

    return $final;
  }

  /** @param Percentile[] $percentiles */
  private function checkTooFarFromBounds(array $percentiles): void {
    $maxToMinRange = $this->upperBound - $this->lowerBound;

    $wigglePercent = 0.25;
    $wiggleRoom = $maxToMinRange * $wigglePercent;
    $upperPlus = $this->upperBound + $wiggleRoom;
    $lowerMinus = $this->lowerBound - $wiggleRoom;

    $within = array_filter(
      $percentiles,
      fn(Percentile $p) => $lowerMinus <= $p->value && $p->value <= $upperPlus
    );

    if (count($within) === 0) {
      throw new \InvalidArgumentException(
        "No declared percentiles are within the range of the question +/- " . ($wigglePercent * 100) . "%. "
        . "Lower bound: {$this->lowerBound}, upper bound: {$this->upperBound}. "
        . "Percentiles: " . json_encode($percentiles)
      );
    }

    $buffer = $maxToMinRange * 2;

    $far = array_filter(
      $percentiles,
      fn(Percentile $p) => $p->value < $this->lowerBound - $buffer
        || $p->value > $this->upperBound + $buffer
    );

    if (count($far) > 0) {
      throw new \InvalidArgumentException(
        "Some declared percentiles are far exceeding the bounds of the question. "
        . "Lower bound: {$this->lowerBound}, upper bound: {$this->upperBound}. "
        . "Percentiles: " . json_encode(array_values($far))
      );
    }
  }

  /** @param Percentile[] $cdf */
  private function checkDistributionTooTall(array $cdf): void {
    if (count($cdf) !== $this->cdfSize) {
      throw new \InvalidArgumentException(
        "CDF size is not the same as the declared percentiles. CDF size: "
        . count($cdf) . ", declared percentiles: {$this->cdfSize}"
      );
    }
    $cap = NumericDefaults::getMaxPmfValue(count($cdf), false);

    for ($i = 0; $i < count($cdf) - 1; $i++) {
      $pmfValue = $cdf[$i + 1]->percentile - $cdf[$i]->percentile;
      if ($pmfValue > $cap) {
        throw new \InvalidArgumentException(
          sprintf(
            "Distribution is too concentrated. The probability mass between "
            . "values %s and %s is %.4f, which exceeds the maximum allowed of %.4f.",
            $cdf[$i]->value,
            $cdf[$i + 1]->value,
            $pmfValue,
            $cap
          )
        );
      }
    }
  }

  /**
   * Turns a list of percentiles into a full distribution (201 points for numeric, otherwise
   * based on discrete values) between upper and lower bound, compatible with Metaculus questions.
   *
   * @return Percentile[]
   */
  public function getCdf(): array {
    $cdfSize = $this->cdfSize ?: NumericDefaults::DEFAULT_CDF_SIZE;
    $continuousCdf = [];
    $cdfXaxis = [];
    for ($i = 0; $i < $cdfSize; $i++) {
      $l = $i / ($cdfSize - 1);
      $continuousCdf[] = $this->getCdfAt($l);
      $cdfXaxis[] = $this->cdfLocationToNominalLocation($l);
    }

    if ($this->standardizeCdf) {
      $continuousCdf = $this->standardizeCdfValues($continuousCdf);
    }

    $percentiles = [];
    foreach ($cdfXaxis as $i => $value) {
      $percentiles[] = new Percentile($continuousCdf[$i], $value);
    }

    assert(count($percentiles) === $cdfSize);

    // Validation pass (constructor runs all validators)
    new NumericDistribution(
      declaredPercentiles: $percentiles,
      openUpperBound: $this->openUpperBound,
      openLowerBound: $this->openLowerBound,
      upperBound: $this->upperBound,
      lowerBound: $this->lowerBound,
      zeroPoint: $this->zeroPoint,
      standardizeCdf: $this->standardizeCdf,
    );

    return $percentiles;
  }

  /**
   * Pairs are [percentile(0-100 scale), value]. Mimics Python dict assignment
   * (replace on equal key) without using float array keys.
   *
   * @param array<int, array{0: float, 1: float}> $pairs
   */
  private static function setPair(array &$pairs, float $key, float $value): void {
    foreach ($pairs as $idx => $pair) {
      if ($pair[0] == $key) {
        $pairs[$idx][1] = $value;
        return;
      }
    }

    $pairs[] = [$key, $value];
  }

  /**
   * @param Percentile[] $inputPercentiles
   * @return Percentile[]
   */
  private function addExplicitUpperLowerBoundPercentiles(array $inputPercentiles): array {
    $openUpper = $this->openUpperBound;
    $openLower = $this->openLowerBound;
    $rangeMax = $this->upperBound;
    $rangeMin = $this->lowerBound;

    $pairs = [];
    foreach ($inputPercentiles as $p) {
      self::setPair($pairs, $p->percentile * 100, $p->value);
    }

    $keys = array_column($pairs, 0);
    $percentileMax = max($keys);
    $percentileMin = min($keys);
    $rangeSize = abs($rangeMax - $rangeMin);
    $buffer = $rangeSize > 100 ? 1.0 : 0.01 * $rangeSize;

    // Adjust any values that are exactly at the bounds
    foreach ($pairs as $idx => $pair) {
      $value = $pair[1];

      if (!$openLower && $value <= $rangeMin + $buffer) {
        $pairs[$idx][1] = $rangeMin + $buffer;
      }

      if (!$openUpper && $value >= $rangeMax - $buffer) {
        $pairs[$idx][1] = $rangeMax - $buffer;
      }
    }

    $valueAt = function (float $key) use (&$pairs): float {
      foreach ($pairs as $pair) {
        if ($pair[0] == $key) {
          return $pair[1];
        }
      }

      throw new \LogicException("Key {$key} not found");
    };

    // Set cdf values outside range
    if ($openUpper) {
      if ($rangeMax > $valueAt($percentileMax)) {
        $halfway = 100 - (0.5 * (100 - $percentileMax));
        self::setPair($pairs, $halfway, $rangeMax);
      }
    } else {
      self::setPair($pairs, 100.0, $rangeMax);
    }

    if ($openLower) {
      if ($rangeMin < $valueAt($percentileMin)) {
        $halfway = 0.5 * $percentileMin;
        self::setPair($pairs, $halfway, $rangeMin);
      }
    } else {
      self::setPair($pairs, 0.0, $rangeMin);
    }

    usort($pairs, fn($a, $b) => $a[0] <=> $b[0]);

    return array_map(
      fn($pair) => new Percentile($pair[0] / 100, $pair[1]),
      $pairs
    );
  }

  /**
   * Takes the real world value and converts it to a cdf location between 0 and 1
   * (can go over 1 or below 0 if beyond the bounds).
   */
  private function nominalLocationToCdfLocation(float $nominalValue): float {
    $rangeMax = $this->upperBound;
    $rangeMin = $this->lowerBound;
    $zeroPoint = $this->zeroPoint;

    if ($zeroPoint !== null) {
      // logarithmically scaled question
      $derivRatio = ($rangeMax - $zeroPoint) / ($rangeMin - $zeroPoint);

      if ($nominalValue == $zeroPoint) {
        $nominalValue += pow(1, -10); // 1e-10;
      }

      $unscaled = fdiv(
        log(($nominalValue - $rangeMin) * ($derivRatio - 1) + ($rangeMax - $rangeMin))
        - log($rangeMax - $rangeMin),
        log($derivRatio)
      );
    } else {
      // linearly scaled question
      $unscaled = ($nominalValue - $rangeMin) / ($rangeMax - $rangeMin);
    }

    return (float)$unscaled;
  }

  /**
   * Returns the height (percentile) of the cdf at a cdf location,
   * linearly interpolating between values.
   */
  private function getCdfAt(float $cdfLocation): float {
    $bounded = $this->addExplicitUpperLowerBoundPercentiles($this->declaredPercentiles);
    $mapping = [];

    foreach ($bounded as $percentile) {
      $mapping[] = [
        $this->nominalLocationToCdfLocation($percentile->value),
        $percentile->percentile,
      ];
    }

    $previous = $mapping[0];
    $count = count($mapping);

    for ($i = 1; $i < $count; $i++) {
      $current = $mapping[$i];
      $epsilon = pow(1, -10); // 1e-10;

      if ($previous[0] - $epsilon <= $cdfLocation && $cdfLocation <= $current[0] + $epsilon) {
        $result = $previous[1] + ($current[1] - $previous[1])
          * ($cdfLocation - $previous[0]) / ($current[0] - $previous[0]);

        if (is_nan($result)) {
          throw new \InvalidArgumentException("Result is NaN for cdf location {$cdfLocation}");
        }

        return $result;
      }

      $previous = $current;
    }

    throw new \InvalidArgumentException("CDF location Input {$cdfLocation} cannot be found");
  }

  /**
   * Takes a cdf and returns a standardized version of it:
   * - assigns no mass outside of closed bounds (scales accordingly)
   * - assigns at least a minimum amount of mass outside of open bounds
   * - increasing by at least the minimum amount (0.01 / 200 = 0.0005)
   * - caps the maximum growth to 0.2
   *
   * @param float[] $cdf
   * @return float[]
   */
  private function standardizeCdfValues(array $cdf): array {
    $cdf = array_values($cdf);
    $n = count($cdf);
    $lowerOpen = $this->openLowerBound;
    $upperOpen = $this->openUpperBound;

    // apply lower bound & enforce boundary values
    $scaleLowerTo = $lowerOpen ? 0.0 : $cdf[0];
    $scaleUpperTo = $upperOpen ? 1.0 : $cdf[$n - 1];
    $rescaledInboundMass = $scaleUpperTo - $scaleLowerTo;

    $applyMinimum = function (float $F, float $location) use (
      $scaleLowerTo, $rescaledInboundMass, $lowerOpen, $upperOpen
    ): float {
      $rescaledF = ($F - $scaleLowerTo) / $rescaledInboundMass;
      if ($lowerOpen && $upperOpen) {
        return 0.988 * $rescaledF + 0.01 * $location + 0.001;
      } elseif ($lowerOpen) {
        return 0.989 * $rescaledF + 0.01 * $location + 0.001;
      } elseif ($upperOpen) {
        return 0.989 * $rescaledF + 0.01 * $location;
      }
      return 0.99 * $rescaledF + 0.01 * $location;
    };

    foreach ($cdf as $i => $value) {
      $cdf[$i] = $applyMinimum($value, $i / ($n - 1));
    }

    // apply upper bound; operate in PMF space (np.diff with prepend=0, append=1)
    $pmf = [$cdf[0]];
    for ($i = 1; $i < $n; $i++) {
      $pmf[] = $cdf[$i] - $cdf[$i - 1];
    }
    $pmf[] = 1 - $cdf[$n - 1];
    $last = count($pmf) - 1; // == $n

    $cap = NumericDefaults::getMaxPmfValue($n);

    $capPmf = function (float $scale) use ($pmf, $cap, $last): array {
      $out = $pmf;
      for ($i = 1; $i < $last; $i++) {
        $out[$i] = min($cap, $scale * $pmf[$i]);
      }
      return $out;
    };
    $cappedSum = fn(float $scale): float => array_sum($capPmf($scale));

    // find the appropriate scale search space
    $lo = $hi = $scale = 1.0;
    while ($cappedSum($hi) < 1.0) {
      $hi *= 1.2;
    }

    // hone in on scale value that makes capped sum 1
    for ($iter = 0; $iter < 100; $iter++) {
      $scale = 0.5 * ($lo + $hi);
      $s = $cappedSum($scale);
      if ($s < 1.0) {
        $lo = $scale;
      } else {
        $hi = $scale;
      }
      if ($s == 1.0 || ($hi - $lo) < 2e-5) {
        break;
      }
    }

    // apply scale and renormalize
    $pmf = $capPmf($scale);
    $middleSum = 0.0;
    for ($i = 1; $i < $last; $i++) {
      $middleSum += $pmf[$i];
    }
    $factor = ($cdf[$n - 1] - $cdf[0]) / $middleSum;
    for ($i = 1; $i < $last; $i++) {
      $pmf[$i] *= $factor;
    }

    // back to CDF space (cumsum, dropping the final element)
    $result = [];
    $running = 0.0;
    for ($i = 0; $i < $last; $i++) {
      $running += $pmf[$i];
      $result[] = round($running, 10);
    }

    return $result;
  }

  private function cdfLocationToNominalLocation(float $cdfLocation): float {
    $rangeMax = $this->upperBound;
    $rangeMin = $this->lowerBound;
    $zeroPoint = $this->zeroPoint;

    if ($zeroPoint === null) {
      $scaled = $rangeMin + ($rangeMax - $rangeMin) * $cdfLocation;
    } else {
      $derivRatio = ($rangeMax - $zeroPoint) / ($rangeMin - $zeroPoint);
      $scaled = $rangeMin + ($rangeMax - $rangeMin)
        * (($derivRatio ** $cdfLocation) - 1) / ($derivRatio - 1);
    }
    if (is_nan($scaled)) {
      throw new \InvalidArgumentException("Scaled location is NaN for cdf location {$cdfLocation}");
    }

    return $scaled;
  }

}
