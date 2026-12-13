<?php

namespace Tests\Unit;

use App\Models\Investment;
use App\Models\InvestmentInstallment;
use App\Services\Investment\Calculators\BaiMuajjalCalculator;
use Tests\TestCase;

class InvestmentRulesTest extends TestCase
{
    private function installment(float $rate): InvestmentInstallment
    {
        $installment = new InvestmentInstallment(['principal_amount' => 1667, 'schedule_date' => '2025-11-24']);
        $installment->setRelation('investment', new Investment(['rate' => $rate]));

        return $installment;
    }

    public function test_late_payment_gives_a_positive_fine(): void
    {
        // 1667 x 24 days / 365 x 12%
        $this->assertSame(24, $this->installment(0.12)->getDaysLate('2025-12-18'));
        $this->assertSame(13.15, $this->installment(0.12)->calculateFine('2025-12-18'));
    }

    public function test_paying_early_or_on_the_due_date_has_no_fine(): void
    {
        foreach (['2025-11-01', '2025-11-24', '2025-11-24 18:30:00'] as $date) {
            $this->assertSame(0, $this->installment(0.12)->getDaysLate($date));
            $this->assertEquals(0, $this->installment(0.12)->calculateFine($date));
        }
    }

    public function test_rate_stored_as_a_percentage_gives_the_same_fine(): void
    {
        $this->assertSame(13.15, $this->installment(12)->calculateFine('2025-12-18'));
        $this->assertSame(12.0, (new Investment(['rate' => 12]))->rate_percentage);
    }

    public function test_one_percent_is_not_read_as_one_hundred_percent(): void
    {
        $this->assertSame(0.01, Investment::rateToFraction(1));
        $this->assertSame(0.12, Investment::rateToFraction(12));
        $this->assertSame(0.12, Investment::rateToFraction(0.12));
    }

    public function test_schedule_starting_on_the_31st_has_one_installment_every_month(): void
    {
        $result = (new BaiMuajjalCalculator)->calculate([
            'principal_amount' => 12000, 'annual_rate' => 10, 'investment_years' => 1, 'start_date' => '2026-01-31',
        ]);
        $dates = array_column($result->schedule, 'schedule_date');

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_slice($dates, 0, 3));
        $this->assertCount(12, array_unique(array_map(fn ($d) => substr($d, 0, 7), $dates)));
    }
}
