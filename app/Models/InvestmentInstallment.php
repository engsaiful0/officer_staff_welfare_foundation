<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class InvestmentInstallment extends Model
{
    use HasFactory;

    protected $fillable = [
        'investment_id',
        'installment_number',
        'schedule_date',
        'beginning_balance',
        'principal_amount',
        'rent',
        'fine_amount',
        'discount_amount',
        'total_amount',
        'ending_balance',
        'cumulative_rent',
        'status',
        'paid_date',
        'notes',
        'created_by',
        'paid_by',
        'updated_by',
        'payment_method_id',
        'transaction_reference',
        'receipt_number',
        'bank_name',
        'check_number'
    ];

    protected $casts = [
        'schedule_date' => 'date',
        'paid_date' => 'date',
        'beginning_balance' => 'decimal:2',
        'principal_amount' => 'decimal:2',
        'rent' => 'decimal:2',
        'fine_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'ending_balance' => 'decimal:2',
        'cumulative_rent' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relationships
    public function investment()
    {
        return $this->belongsTo(Investment::class);
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue')
            ->where('schedule_date', '<', Carbon::now()->toDateString());
    }

    public function scopeByInvestment($query, $investmentId)
    {
        return $query->where('investment_id', $investmentId);
    }

    public function isOverdue()
    {
        return $this->status === 'pending' && $this->schedule_date < Carbon::now()->toDateString();
    }

    /**
     * Calculate fine amount for late payment
     * Formula: ((capital_amount_of_month * days_late) / 365) * interest_rate
     * 
     * @param Carbon|null $paidDate The date when payment is made (defaults to today)
     * @return float
     */
    public function calculateFine($paidDate = null)
    {
        $daysLate = $this->getDaysLate($paidDate);

        if ($daysLate === 0 || ! $this->investment) {
            return 0;
        }

        $fine = (((float) $this->principal_amount * $daysLate) / 365) * $this->investment->rate_fraction;

        return round($fine, 2);
    }

    /**
     * Get days late for this installment
     * 
     * @param Carbon|null $paidDate The date when payment is made (defaults to today)
     * @return int
     */
    public function getDaysLate($paidDate = null)
    {
        $paidDate = Carbon::parse($paidDate ?? Carbon::now())->startOfDay();
        $dueDate = $this->schedule_date->copy()->startOfDay();

        // diffInDays() is signed in Carbon 3: due date first gives a positive number when late
        return max(0, (int) $dueDate->diffInDays($paidDate));
    }

    /**
     * Update fine amount based on paid date
     * 
     * @param Carbon|string|null $paidDate
     * @return self
     */
    public function updateFine($paidDate = null)
    {
        $fine = $this->calculateFine($paidDate);
        $this->fine_amount = round((float)$fine, 2);
        
        // Update total amount to include fine
        $this->total_amount = round((float)$this->principal_amount + (float)$this->rent + (float)$fine, 2);
        
        return $this;
    }
}
