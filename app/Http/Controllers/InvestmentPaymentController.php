<?php

namespace App\Http\Controllers;

use App\Models\Investment;
use App\Models\InvestmentInstallment;
use App\Models\PaymentMethod;
use App\Services\Investment\InvestmentCollectionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use InvalidArgumentException;
use RuntimeException;

class InvestmentPaymentController extends Controller
{
    public function __construct(
        private readonly InvestmentCollectionService $collectionService
    ) {
    }

    /**
     * Payment Investment - Show all investments with pending installments
     */
    public function paymentInvestment(Request $request)
    {
        // Get investments with pending installments
        $query = Investment::with(['member', 'account', 'installments' => function($q) {
            $q->where('status', 'pending')->orderBy('installment_number');
        }])
        ->whereHas('installments', function($q) {
            $q->where('status', 'pending');
        });

        // Filter by member
        if ($request->filled('member_id')) {
            $query->where('member_id', $request->member_id);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $investments = $query->orderBy('created_at', 'desc')->paginate(15);

        // Get pending installments count for each investment
        foreach ($investments as $investment) {
            $investment->pending_count = $investment->installments->where('status', 'pending')->count();
            $investment->overdue_count = $investment->installments->where('status', 'pending')
                ->filter(function($installment) {
                    return $installment->isOverdue();
                })->count();
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => $investments
            ]);
        }

        $members = \App\Models\Member::select('id', 'name', 'member_unique_id')->get();

        return view('content.investments.payments.payment-investment', compact('investments', 'members'));
    }

    /**
     * Pay Investment - Show pending installments or redirect to payment form
     */
    public function payInvestment(Request $request, Investment $investment)
    {
        $investment->load(['member', 'account', 'installments']);
        
        // Get pending installments
        $pendingInstallments = $investment->installments()
            ->where('status', 'pending')
            ->orderBy('installment_number')
            ->get();
        
        // If no pending installments
        if ($pendingInstallments->isEmpty()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No pending installments found for this investment.'
                ], 404);
            }
            
            return redirect()->route('investments.payments.index', $investment)
                ->with('info', 'No pending installments found. All installments have been paid.');
        }
        
        // If only one pending installment, redirect directly to payment form
        if ($pendingInstallments->count() === 1) {
            $installment = $pendingInstallments->first();
            return redirect()->route('investments.payments.show', [$investment, $installment->id]);
        }
        
        // If multiple pending installments, show selection page
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'investment' => $investment,
                    'pending_installments' => $pendingInstallments
                ]
            ]);
        }
        
        return view('content.investments.payments.select-installment', compact('investment', 'pendingInstallments'));
    }

    /**
     * Display payment list for an investment
     */
    public function index(Request $request, Investment $investment)
    {
        $investment->load(['member', 'installments']);
        
        $query = $investment->installments()->orderBy('installment_number');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $installments = $query->get();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'data' => $installments
            ]);
        }

        return view('content.investments.payments.index', compact('investment', 'installments'));
    }

    /**
     * Show payment form for a specific installment
     */
    public function show(Request $request, Investment $investment, $installmentId)
    {
        $installment = InvestmentInstallment::findOrFail($installmentId);
        
        // Verify installment belongs to investment
        if ($installment->investment_id != $investment->id) {
            abort(404);
        }

        $installment->load('investment.member');

        // Calculate fine if payment is late
        $fine = $installment->calculateFine();
        $daysLate = $installment->getDaysLate();

        // Get payment methods for dropdown
        $paymentMethods = PaymentMethod::orderBy('payment_method_name')->get();

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'installment' => $installment,
                    'fine' => $fine,
                    'days_late' => $daysLate,
                    'total_with_fine' => $installment->total_amount + $fine,
                    'payment_methods' => $paymentMethods
                ]
            ]);
        }

        return view('content.investments.payments.show', compact('investment', 'installment', 'fine', 'daysLate', 'paymentMethods'));
    }

    /**
     * Process payment for an installment
     */
    public function store(Request $request, Investment $investment, $installmentId)
    {
        $installment = InvestmentInstallment::findOrFail($installmentId);
        
        // Verify installment belongs to investment
        if ($installment->investment_id != $investment->id) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Installment does not belong to this investment'
                ], 422);
            }
            abort(404);
        }

        // Check if already paid
        if ($installment->status === 'paid') {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This installment has already been paid'
                ], 422);
            }
            return redirect()->back()->with('error', 'This installment has already been paid.');
        }

        $validator = Validator::make($request->all(), [
            'paid_date' => 'required|date',
            'paid_amount' => 'required|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'transaction_reference' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'check_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:1000'
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors()
                ], 422);
            }
            return redirect()->back()->withErrors($validator)->withInput();
        }

        try {
            if (! $investment->account) {
                throw new RuntimeException('This investment has no account, so a payment cannot be recorded.');
            }

            // Same rules as the Investment Collection screen
            $result = $this->collectionService->collect($investment->account, $installment, $validator->validated());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment processed successfully',
                    'data' => [
                        'installment' => $result['installment'],
                        'fine' => $result['fine'],
                        'days_late' => $result['days_late'],
                        'receipt_number' => $result['receipt_number']
                    ]
                ]);
            }

            return redirect()->route('investments.payments.index', $investment)
                ->with('success', 'Payment processed successfully.');

        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage())->withInput();
        } catch (\Exception $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to process payment: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()
                ->with('error', 'Failed to process payment: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Calculate fine for an installment (AJAX endpoint)
     */
    public function calculateFine(Request $request, Investment $investment, $installmentId)
    {
        $installment = InvestmentInstallment::findOrFail($installmentId);
        
        // Verify installment belongs to investment
        if ($installment->investment_id != $investment->id) {
            return response()->json([
                'success' => false,
                'message' => 'Installment does not belong to this investment'
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'paid_date' => 'required|date'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $paidDate = Carbon::parse($request->paid_date);
        $fine = $installment->calculateFine($paidDate);
        $daysLate = $installment->getDaysLate($paidDate);
        $baseAmount = (float)$installment->principal_amount + (float)$installment->rent + (float)$fine;

        return response()->json([
            'success' => true,
            'data' => [
                'fine' => $fine,
                'days_late' => $daysLate,
                'base_amount' => $baseAmount,
                'total_with_fine' => $baseAmount,
                'principal_amount' => $installment->principal_amount,
                'rent' => $installment->rent,
                'original_total' => $installment->total_amount
            ]
        ]);
    }

}
