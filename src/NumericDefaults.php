<?php

declare(strict_types=1);

namespace jeremylichtman;

class NumericDefaults {

  // Discrete questions have fewer points, Numeric will have 201 points
  public const DEFAULT_CDF_SIZE = 201;
  public const DEFAULT_INBOUND_OUTCOME_COUNT = self::DEFAULT_CDF_SIZE - 1;
  public const MAX_NUMERIC_PMF_VALUE = 0.2;

  public static function getMaxPmfValue(int $cdfSize, bool $includeWiggleRoom = true): float {
    // cap depends on inboundOutcomeCount (0.2 if it is the default 200)
    $inboundOutcomeCount = $cdfSize - 1;
    $normalCap = self::MAX_NUMERIC_PMF_VALUE
      * (self::DEFAULT_INBOUND_OUTCOME_COUNT / $inboundOutcomeCount);

    return $includeWiggleRoom ? $normalCap * 0.95 : $normalCap;
  }

}
