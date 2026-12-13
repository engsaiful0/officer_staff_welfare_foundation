<?php

namespace App\Services\Investment;

use App\DTO\Investment\InvestmentCalculationResult;
use App\Models\Investment;
use App\Models\InvestmentAccount;
use App\Models\InvestmentInstallment;
use App\Models\InvestmentType;
use App\Models\LedgerEntry;
use App\Models\RateHistory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orchestrates Islamic investment creation: calculate, persist, schedule, ledger, account.
 *
 * Controllers must not contain business logic — call this service instead.
 */
class InvestmentService
{
    public function __construct(
        private readonly InvestmentCalculatorFactory $calculatorFactory
    ) {
    }

    /**
     * Preview calculation for AJAX (does not persist).
     *
     * @param  array<string, mixed>  $input
     */
    public function calculate(array $input): InvestmentCalculationResult
    {
        $calculator = $this->calculatorFactory->make(
            $input['investment_type_id'] ?? null,
            $input['calculation_method'] ?? null,
            $input['product_code'] ?? null
        );

        return $calculator->calculate([
            'principal_amount' => $input['principal_amount'],
            'annual_rate' => $input['interest_rate'] ?? $input['annual_rate'] ?? 0,
            'investment_years' => $input['investment_years'],
            'start_date' => $input['start_date'],
            'payment_type' => $input['payment_type'] ?? 'monthly',
        ]);
    }

    /**
     * Create investment using server-side recalculation only (never trust browser totals).
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): Investment
    {
        return DB::transaction(function () use ($input) {
            $type = InvestmentType::query()->findOrFail($input['investment_type_id']);
            $code = strtolower((string) ($type->code ?? ''));

            if ($code === 'hpsm' && empty($input['calculation_method'])) {
                throw new InvalidArgumentException('Calculation method is required for HPSM.');
            }

            if ($code === 'bai_muajjal') {
                $input['calculation_method'] = null;
            }

            $result = $this->calculate($input);
            $summary = $result->summary;
            $schedule = $result->schedule;

            $annualPercent = (float) $summary['annual_rate_percent'];
            // Persist rate as fraction for backward compatibility with getRatePercentageAttribute
            $rateFraction = $annualPercent / 100;

            $investment = Investment::create([
                'member_id' => $input['member_id'],
                'investment_type_id' => $type->id,
                'principal_amount' => $summary['principal_amount'],
                'selling_price' => $summary['selling_price'],
                'profit_amount' => $summary['total_profit'],
                'emi_amount' => $summary['monthly_installment'],
                'remaining_principal' => $summary['remaining_principal'],
                'ownership_ratio' => $summary['ownership_ratio'],
                'product_name' => $type->investment_type_name,
                'calculation_method' => $summary['calculation_method'],
                'start_date' => $input['start_date'],
                'account_opening_date' => $input['account_opening_date'] ?? $input['start_date'],
                'gestation_date' => $input['gestation_date'] ?? $input['gestation_maturity_date'] ?? null,
                'term_months' => $summary['number_of_installments'],
                'expiry_date' => $summary['maturity_date'],
                'rate' => $rateFraction,
                'rate_period' => 'annual',
                'frequency' => 'monthly',
                'status' => 'active',
                'notes' => $input['notes'] ?? null,
            ]);

            $this->createPrincipalLedger($investment, $input);
            $this->createProfitLedger($investment, $summary);
            $this->persistSchedule($investment, $schedule);
            $this->createAccount($investment, $input, $summary);

            return $investment->load(['member', 'account', 'installments', 'investmentType']);
        });
    }

    /**
     * Update an investment. If the amount, rate, term, start date or product changes, the
     * schedule, opening ledger and account are rebuilt; that is refused once money is collected.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(Investment $investment, array $input): Investment
    {
        return DB::transaction(function () use ($investment, $input) {
            $investment = Investment::whereKey($investment->id)->lockForUpdate()->firstOrFail();
            $openingDate = $input['account_opening_date'] ?? $input['start_date'];
            $gestationDate = $input['gestation_maturity_date'] ?? null;

            $type = InvestmentType::find($input['investment_type_id'] ?? $investment->investment_type_id);
            $isHpsm = $type?->isHpsm() ?? false;
            $method = $isHpsm ? ($input['calculation_method'] ?? $investment->calculation_method) : null;

            $termsChanged = round((float) $investment->principal_amount, 2) !== round((float) $input['principal_amount'], 2)
                || round($investment->rate_fraction, 4) !== round(Investment::rateToFraction((float) $input['interest_rate']), 4)
                || (int) $investment->term_months !== (int) $input['investment_years'] * 12
                || ! $investment->start_date->isSameDay($input['start_date'])
                // Older investments have no product recorded; filling it in is not a change of terms
                || ($investment->investment_type_id && (int) $investment->investment_type_id !== (int) $type?->id)
                || ($investment->calculation_method && $investment->calculation_method !== $method);

            $details = [
                'member_id' => $input['member_id'],
                'investment_type_id' => $type?->id,
                'product_name' => $type?->investment_type_name ?? $investment->product_name,
                'calculation_method' => $method,
                'account_opening_date' => $openingDate,
                'gestation_date' => $gestationDate,
                'status' => $input['status'],
                'notes' => $input['notes'] ?? null,
            ];

            if (! $termsChanged) {
                $investment->update($details);
            } else {
                if ($investment->installments()->where('status', 'paid')->exists()) {
                    throw new InvalidArgumentException('Installments have already been collected, so the amount, rate, term, start date and product can no longer be changed.');
                }
                if (! $type) {
                    throw new InvalidArgumentException('Select an investment type before changing the amount, rate, term or start date.');
                }
                if ($isHpsm && ! $method) {
                    throw new InvalidArgumentException('Calculation method is required for HPSM.');
                }

                $this->rebuild($investment, $details, array_merge($input, [
                    'investment_type_id' => $type->id,
                    'calculation_method' => $method,
                ]));
            }

            $investment->account?->update([
                'account_opening_date' => $openingDate,
                'account_closing_date' => $gestationDate ?? $investment->expiry_date,
                'account_notes' => $input['notes'] ?? null,
                'updated_by' => Auth::id(),
            ]);

            return $investment->load(['member', 'account', 'installments']);
        });
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $input
     */
    private function rebuild(Investment $investment, array $details, array $input): void
    {
        $result = $this->calculate($input);
        $summary = $result->summary;
        $oldRate = $investment->rate_fraction;
        $newRate = (float) $summary['annual_rate_percent'] / 100;

        $investment->update(array_merge($details, [
            'principal_amount' => $summary['principal_amount'],
            'selling_price' => $summary['selling_price'],
            'profit_amount' => $summary['total_profit'],
            'emi_amount' => $summary['monthly_installment'],
            'remaining_principal' => $summary['remaining_principal'],
            'ownership_ratio' => $summary['ownership_ratio'],
            'start_date' => $input['start_date'],
            'term_months' => $summary['number_of_installments'],
            'expiry_date' => $summary['maturity_date'],
            'rate' => $newRate,
            'rate_period' => 'annual',
            'frequency' => 'monthly',
        ]));

        $investment->installments()->delete();
        $this->persistSchedule($investment, $result->schedule);

        $investment->ledgerEntries()->whereIn('type', ['principal', 'interest'])->delete();
        $this->createPrincipalLedger($investment, $input);
        $this->createProfitLedger($investment, $summary);

        $investment->account?->update([
            'opening_balance' => $summary['principal_amount'],
            'current_balance' => $summary['principal_amount'],
            'installments_pending_count' => $summary['number_of_installments'],
        ]);

        if (round($oldRate, 4) !== round($newRate, 4)) {
            RateHistory::create([
                'investment_id' => $investment->id,
                'old_rate' => $oldRate,
                'new_rate' => $newRate,
                'effective_date' => now()->toDateString(),
                'reason' => 'Rate updated via investment edit',
                'created_by' => Auth::id(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function createPrincipalLedger(Investment $investment, array $input): void
    {
        LedgerEntry::create([
            'entity_type' => 'investment',
            'entity_id' => $investment->id,
            'entry_date' => $input['start_date'],
            'type' => 'principal',
            'amount' => $investment->principal_amount,
            'principal_amount' => $investment->principal_amount,
            'interest_amount' => 0,
            'balance_after' => $investment->principal_amount,
            'description' => 'Initial investment principal ('.$investment->product_name.')',
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function createProfitLedger(Investment $investment, array $summary): void
    {
        LedgerEntry::create([
            'entity_type' => 'investment',
            'entity_id' => $investment->id,
            'entry_date' => $investment->start_date?->toDateString() ?? now()->toDateString(),
            'type' => 'interest',
            'amount' => $summary['total_profit'],
            'principal_amount' => 0,
            'interest_amount' => $summary['total_profit'],
            'balance_after' => $investment->principal_amount,
            'description' => 'Recognized profit/rent on investment opening ('.$investment->product_name.')',
            'created_by' => Auth::id(),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $schedule
     */
    private function persistSchedule(Investment $investment, array $schedule): void
    {
        $rows = [];
        $now = now();
        $userId = Auth::id();

        foreach ($schedule as $row) {
            $rows[] = [
                'investment_id' => $investment->id,
                'installment_number' => $row['installment_number'],
                'schedule_date' => $row['schedule_date'],
                'beginning_balance' => $row['beginning_balance'],
                'principal_amount' => $row['principal_amount'],
                'rent' => $row['rent'],
                'total_amount' => $row['total_amount'],
                'ending_balance' => $row['ending_balance'],
                'cumulative_rent' => $row['cumulative_rent'],
                'fine_amount' => 0,
                'discount_amount' => 0,
                'status' => 'pending',
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        InvestmentInstallment::insert($rows);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $summary
     */
    private function createAccount(Investment $investment, array $input, array $summary): void
    {
        $account = InvestmentAccount::create([
            'investment_id' => $investment->id,
            'account_opening_date' => $input['account_opening_date'] ?? $input['start_date'],
            'account_closing_date' => $input['gestation_date'] ?? $input['gestation_maturity_date'] ?? $summary['maturity_date'],
            'opening_balance' => $summary['principal_amount'],
            'current_balance' => $summary['principal_amount'],
            'total_principal_paid' => 0,
            'total_interest_received' => 0,
            'total_rent_received' => 0,
            'total_payments_made' => 0,
            'total_installments_paid' => 0,
            'installments_paid_count' => 0,
            'installments_pending_count' => $summary['number_of_installments'],
            'installments_overdue_count' => 0,
            'account_status' => 'active',
            'account_notes' => $input['notes'] ?? null,
            'created_by' => Auth::id(),
        ]);

        $account->generateAccountNumber();
    }
}
