<?php

namespace Tests\Unit;

use App\Services\CalorieEstimator;
use PHPUnit\Framework\TestCase;

class CalorieEstimatorTest extends TestCase
{
    private CalorieEstimator $estimator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->estimator = new CalorieEstimator();
    }

    public function test_it_infers_met_from_activity_name_keywords(): void
    {
        $this->assertSame(9.8, $this->estimator->metForActivity('Morning Run'));
        $this->assertSame(5.0, $this->estimator->metForActivity('Brisk Walking')); // "brisk" wins over "walk"
        $this->assertSame(3.5, $this->estimator->metForActivity('Evening Walk'));   // plain walk
        $this->assertSame(3.0, $this->estimator->metForActivity('Evening Yoga'));
        $this->assertSame(7.5, $this->estimator->metForActivity('Cycling to work'));
    }

    public function test_unknown_activity_falls_back_to_default_met(): void
    {
        $this->assertSame(CalorieEstimator::DEFAULT_MET, $this->estimator->metForActivity('Underwater basket weaving'));
    }

    public function test_estimate_uses_standard_met_formula(): void
    {
        // kcal = MET * 3.5 * weight / 200 * minutes
        // Running (MET 9.8), 70kg, 30 min => 9.8 * 3.5 * 70 / 200 * 30 = 360.15 => 360
        $this->assertSame(360, $this->estimator->estimate('Run', 30, 70.0));
    }

    public function test_explicit_met_overrides_name_inference(): void
    {
        // With MET 6.0, 80kg, 60 min => 6 * 3.5 * 80 / 200 * 60 = 504
        $this->assertSame(504, $this->estimator->estimate('Anything', 60, 80.0, 6.0));
    }

    public function test_missing_weight_falls_back_to_default(): void
    {
        $expected = (int) round(CalorieEstimator::DEFAULT_MET * 3.5 * CalorieEstimator::DEFAULT_WEIGHT_KG / 200 * 20);
        $this->assertSame($expected, $this->estimator->estimate('Mystery activity', 20, null));
    }
}
