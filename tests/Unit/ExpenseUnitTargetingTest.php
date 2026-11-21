<?php

namespace Tests\Unit;

use App\Enums\ChargeMethod as M;
use App\Services\Charge\ChargeCalculator;
use App\Services\Charge\ChargeConfig;
use App\Services\Charge\ExpenseLine;
use App\Services\Charge\UnitInput;
use PHPUnit\Framework\TestCase;

class ExpenseUnitTargetingTest extends TestCase
{
    private function unit(int $id, float $area = 100): UnitInput
    {
        return new UnitInput($id, (int) ($area * 100), 2, 'vacant');
    }

    public function test_expense_is_divided_only_between_selected_units(): void
    {
        $config = new ChargeConfig(M::ActualCosts, expenses: [
            new ExpenseLine(1, 90000, 'equal', null, [1, 3]),
        ]);

        $result = (new ChargeCalculator())->calculate($config, [
            $this->unit(1), $this->unit(2), $this->unit(3),
        ]);

        $this->assertSame([1 => 45000, 2 => 0, 3 => 45000], $result->amounts);
        $this->assertSame(90000, array_sum($result->amounts));
    }

    public function test_area_ratio_expense_uses_only_selected_units(): void
    {
        $config = new ChargeConfig(M::Area, mode: 'ratio', expenses: [
            new ExpenseLine(1, 90000, 'equal', null, [1, 3]),
        ]);

        $result = (new ChargeCalculator())->calculate($config, [
            $this->unit(1, 100), $this->unit(2, 500), $this->unit(3, 300),
        ]);

        $this->assertSame([1 => 22500, 2 => 0, 3 => 67500], $result->amounts);
    }

    public function test_expense_exclusion_keeps_full_cost_with_remaining_units(): void
    {
        $config = new ChargeConfig(M::ActualCosts, expenses: [
            new ExpenseLine(1, 80000, 'equal', null, [2, 3]),
        ]);

        $result = (new ChargeCalculator())->calculate($config, [
            $this->unit(1), $this->unit(2), $this->unit(3),
        ]);

        $this->assertSame([1 => 0, 2 => 40000, 3 => 40000], $result->amounts);
    }

    public function test_fixed_person_area_ratio_respects_each_expense_target(): void
    {
        $config = new ChargeConfig(M::FixedPlusPersonAreaRatio, fixedAmount: 10000, expenses: [
            new ExpenseLine(1, 45000, 'equal', null, [1, 2]),
            new ExpenseLine(2, 45000, 'equal', null, [2, 3]),
        ]);

        $result = (new ChargeCalculator())->calculate($config, [
            $this->unit(1), $this->unit(2), $this->unit(3),
        ]);

        $this->assertSame(90000, array_sum($result->amounts));
        $this->assertSame([1 => 25000, 2 => 40000, 3 => 25000], $result->amounts);
    }

    public function test_targeted_area_expense_uses_only_selected_units_as_area_weights(): void
    {
        $config = new ChargeConfig(M::ActualCosts, expenses: [
            new ExpenseLine(1, 90000, 'area', null, [1, 2]),
        ]);

        $result = (new ChargeCalculator())->calculate($config, [
            $this->unit(1, 100), $this->unit(2, 200), $this->unit(3, 300),
        ]);

        $this->assertSame([1 => 30000, 2 => 60000, 3 => 0], $result->amounts);
    }
}
