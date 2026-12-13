<?php

use App\Http\Controllers as C;
use App\Http\Controllers\authentications as Auth;
use App\Http\Controllers\settings as S;

/*
|--------------------------------------------------------------------------
| Who may open which page
|--------------------------------------------------------------------------
|
| Enforced by App\Http\Middleware\AuthorizeRoute on every web route.
|
| - public:        no sign-in needed
| - authenticated: any signed-in user
| - permissions:   the user's role needs the permission (an array means any one of them)
|
| A route that is not listed here is open to Super Admin only, so a newly
| added route stays closed until it is listed. Keys are controller classes;
| '*' covers every method that has no entry of its own.
|
| Users, roles and permission names are deliberately not listed: whoever can
| edit those can give themselves any access.
|
*/
return [

    'super_admin_rule_id' => 1,

    'public' => [
        Auth\LoginBasic::class => ['index', 'login'],
        C\language\LanguageController::class => ['swap'],
    ],

    'authenticated' => [
        Auth\LoginBasic::class => ['logout'],
        C\dashboard\Analytics::class => ['index'],
        C\layouts\Vertical::class => ['index'],
    ],

    'permissions' => [
        C\MemberController::class => [
            'index' => 'member-view',
            'show' => 'member-view',
            'exportExcel' => 'member-view',
            'exportPdf' => 'member-view',
            'create' => 'member-add',
            'store' => 'member-add',
            'memberFormPrint' => 'member-add',
            'edit' => 'member-edit',
            'update' => 'member-edit',
            'destroy' => 'member-delete',
            'getMembers' => ['member-view', 'member-add', 'member-edit'],
            'checkEmailUnique' => ['member-add', 'member-edit'],
            'checkMobileUnique' => ['member-add', 'member-edit'],
            'checkNidUnique' => ['member-add', 'member-edit'],
        ],

        C\DepositInstallmentAmountController::class => [
            'create' => 'monthly-deposit-installment-settings-add',
            'store' => 'monthly-deposit-installment-settings-add',
            'update' => 'monthly-deposit-installment-settings-edit',
            'destroy' => 'monthly-deposit-installment-settings-edit',
            // Also read by the Add Deposit form
            'getLastAmount' => [
                'monthly-deposit-installment-settings-view',
                'monthly-deposit-installment-settings-add',
                'deposit-add',
            ],
            '*' => 'monthly-deposit-installment-settings-view',
        ],

        C\EmployeeController::class => [
            'index' => 'employee-view',
            'show' => 'employee-view',
            'create' => 'employee-add',
            // Saves both new and edited employees; the controller checks which one
            'store' => ['employee-add', 'employee-edit'],
            'edit' => 'employee-edit',
            'update' => 'employee-edit',
            'destroy' => 'employee-delete',
        ],

        C\ExpenseController::class => [
            'store' => 'expense-add',
            'update' => 'expense-edit',
            'destroy' => 'expense-delete',
            '*' => 'expense-view',
        ],

        C\ReportController::class => [
            'expenseReport' => 'expense-view',
            'expenseReportPdf' => 'expense-view',
            'expenseReportExcel' => 'expense-view',
            'employeeListReport' => 'employee-view',
            'teacherListReport' => 'employee-view',
            'headWiseFeeReport' => 'fee-summary-view',
            'headWiseFeeReportExcel' => 'fee-summary-view',
        ],

        C\InvestmentController::class => [
            'index' => 'investment-view',
            'show' => 'investment-view',
            'getByMember' => 'investment-view',
            'create' => 'investment-add',
            'store' => 'investment-add',
            'calculate' => ['investment-add', 'investment-edit'],
            'edit' => 'investment-edit',
            'update' => 'investment-edit',
            'destroy' => 'investment-delete',
        ],

        // Changing or reversing a receipt needs the stronger edit/delete permissions
        C\InvestmentCollectionController::class => [
            'index' => 'investment-collection-add',
            'store' => 'investment-collection-add',
            'getInstallments' => ['investment-collection-add', 'investment-edit'],
            'calculateFine' => ['investment-collection-add', 'investment-edit'],
            'viewCollection' => 'investment-collection-view',
            'show' => ['investment-collection-view', 'investment-collection-add'],
            'export' => ['investment-collection-view', 'investment-collection-add'],
            'edit' => 'investment-edit',
            'update' => 'investment-edit',
            'destroy' => 'investment-delete',
        ],

        C\InvestmentPaymentController::class => [
            'index' => ['investment-collection-view', 'investment-collection-add'],
            '*' => 'investment-collection-add',
        ],

        C\InvestmentLedgerController::class => ['*' => 'investment-ledger-view'],

        C\LedgerEntryController::class => [
            'create' => 'investment-ledger-add',
            'store' => 'investment-ledger-add',
            'createAccrual' => 'investment-ledger-add',
            'edit' => 'investment-ledger-edit',
            'update' => 'investment-ledger-edit',
            'destroy' => 'investment-ledger-delete',
            '*' => 'investment-ledger-view',
        ],

        C\InvestmentImportController::class => ['*' => 'investment-import'],
        C\InvestmentReportController::class => ['*' => 'investment-reports'],

        C\DepositController::class => [
            'index' => 'deposit-view',
            'show' => 'deposit-view',
            'getByMember' => 'deposit-view',
            'create' => 'deposit-add',
            'store' => 'deposit-add',
            'edit' => 'deposit-edit',
            'update' => 'deposit-edit',
            'close' => 'deposit-edit',
            'destroy' => 'deposit-delete',
        ],

        C\MonthlyDepositCollectionController::class => [
            'create' => 'deposit-add',
            'store' => 'deposit-add',
            'edit' => 'deposit-edit',
            'update' => 'deposit-edit',
            'destroy' => 'deposit-delete',
            '*' => 'deposit-view',
        ],

        C\DepositLedgerController::class => [
            'deposit' => 'deposit-ledger-add',
            'withdrawal' => 'deposit-ledger-add',
            'accrue' => 'deposit-ledger-add',
            'adjustment' => 'deposit-ledger-add',
            'update' => 'deposit-ledger-edit',
            'destroy' => 'deposit-ledger-delete',
            '*' => 'deposit-ledger-view',
        ],

        C\DepositImportController::class => ['*' => 'deposit-import'],
        C\DepositReportController::class => ['*' => 'deposit-reports'],

        C\QuardController::class => [
            'index' => 'quard-view',
            'show' => 'quard-view',
            'create' => 'quard-add',
            'store' => 'quard-add',
            'edit' => 'quard-edit',
            'update' => 'quard-edit',
            'destroy' => 'quard-delete',
            'getMemberTotalDeposits' => ['quard-view', 'quard-add', 'quard-edit', 'quard-payment-edit'],
        ],

        C\QuardPaymentController::class => [
            'index' => 'quard-payment-view',
            'create' => 'quard-payment-add',
            'store' => 'quard-payment-add',
            'getQuardAmountForMember' => ['quard-payment-add', 'quard-payment-edit'],
            'edit' => 'quard-payment-edit',
            'update' => 'quard-payment-edit',
            'destroy' => 'quard-payment-delete',
        ],

        C\HpsmOpeningAccountController::class => [
            'create' => 'anuity-to-hpsm-add',
            'store' => 'anuity-to-hpsm-add',
            'edit' => 'anuity-to-hpsm-edit',
            'update' => 'anuity-to-hpsm-edit',
            'destroy' => 'anuity-to-hpsm-delete',
            '*' => 'anuity-to-hpsm-view',
        ],

        C\HpsmCollectionController::class => [
            'create' => 'anuity-to-hpsm-add',
            'store' => 'anuity-to-hpsm-add',
            '*' => 'anuity-to-hpsm-view',
        ],

        C\HpsmReportController::class => ['*' => 'anuity-to-hpsm-report'],

        // These routes also carry their own permission: middleware in routes/web.php
        C\MemberDeductionController::class => [
            'index' => ['add-deduction', 'view-deduction'],
            'exportExcel' => ['add-deduction', 'view-deduction'],
            'exportPrint' => ['add-deduction', 'view-deduction'],
            '*' => 'add-deduction',
        ],

        // Settings
        C\CacheController::class => ['*' => 'settings-view'],
        S\AppSettings::class => ['*' => 'settings-view'],
        S\Branch::class => ['*' => 'settings-view'],
        S\DepositType::class => ['*' => 'settings-view'],
        S\Designation::class => ['*' => 'settings-view'],
        S\ExpenseHead::class => ['*' => 'settings-view'],
        S\IncomeHead::class => ['*' => 'settings-view'],
        S\InvestmentType::class => ['*' => 'settings-view'],
        S\Month::class => ['*' => 'settings-view'],
        S\Nationality::class => ['*' => 'settings-view'],
        S\PaymentMethod::class => ['*' => 'settings-view'],
        S\Relation::class => ['*' => 'settings-view'],
        S\Religion::class => ['*' => 'settings-view'],
        S\Semester::class => ['*' => 'settings-view'],
        S\Zone::class => ['*' => 'settings-view'],
    ],
];
