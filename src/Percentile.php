<?php

declare(strict_types=1);

namespace jeremylichtman;

class Percentile {

  /**
   * @param float $percentile A number between 0 and 1 (e.g. '90% of people are age 60 or younger' => 0.9)
   * @param float $value      The number matching the percentile (e.g. 60)
   */
  public function __construct(
    public readonly float $percentile,
    public readonly float $value,
  ) {
    if ($this->percentile < 0 || $this->percentile > 1) {
      throw new InvalidArgumentException(
        "Percentile must be between 0 and 1, but was {$this->percentile}"
      );
    }
    if (is_nan($this->percentile)) {
      throw new InvalidArgumentException(
        "Percentile must be a number, but was {$this->percentile}"
      );
    }
  }

}
