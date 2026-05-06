<?php

use App\Http\Controllers\Api\V1\AccountDealerController;
use App\Http\Controllers\Api\V1\AccountNotificationController;
use App\Http\Controllers\Api\V1\AccountPreferencesController;
use App\Http\Controllers\Api\V1\AdminBrandNewsController;
use App\Http\Controllers\Api\V1\AdminDashboardController;
use App\Http\Controllers\Api\V1\AdminFinanceChartOfAccountController;
use App\Http\Controllers\Api\V1\AdminFinanceDashboardController;
use App\Http\Controllers\Api\V1\AdminFinanceExpenseController;
use App\Http\Controllers\Api\V1\AdminFinanceJournalEntryController;
use App\Http\Controllers\Api\V1\AdminFinanceRecordController;
use App\Http\Controllers\Api\V1\AdminHrAccessController;
use App\Http\Controllers\Api\V1\AdminHrAttendanceController;
use App\Http\Controllers\Api\V1\AdminHrDepartmentController;
use App\Http\Controllers\Api\V1\AdminHrEmployeeController;
use App\Http\Controllers\Api\V1\AdminHrLeaveRequestController;
use App\Http\Controllers\Api\V1\AdminHrOperationsController;
use App\Http\Controllers\Api\V1\AdminHrPayrollController;
use App\Http\Controllers\Api\V1\AdminListingModerationController;
use App\Http\Controllers\Api\V1\AdminReportController;
use App\Http\Controllers\Api\V1\AdminReviewModerationController;
use App\Http\Controllers\Api\V1\AdminSubscriptionPlanController;
use App\Http\Controllers\Api\V1\AuctionBidController;
use App\Http\Controllers\Api\V1\AuctionCatalogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DealerAuctionController;
use App\Http\Controllers\Api\V1\DealerBranchController;
use App\Http\Controllers\Api\V1\DealerDirectoryController;
use App\Http\Controllers\Api\V1\DealerInventoryController;
use App\Http\Controllers\Api\V1\DealerProfileController;
use App\Http\Controllers\Api\V1\DealerStaffController;
use App\Http\Controllers\Api\V1\DealerWarehouseController;
use App\Http\Controllers\Api\V1\EditorialController;
use App\Http\Controllers\Api\V1\FeaturedBoostPackageCatalogController;
use App\Http\Controllers\Api\V1\ListingController;
use App\Http\Controllers\Api\V1\ListingFeaturedController;
use App\Http\Controllers\Api\V1\ListingInquiryController;
use App\Http\Controllers\Api\V1\ListingMediaController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\ModerationQueueController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OtpController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PaymentCompletionController;
use App\Http\Controllers\Api\V1\PaymentIntentController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SubscriptionPlanController;
use App\Http\Controllers\Api\V1\WishlistController;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:api-v1'])->prefix('v1')->group(function (): void {
    // More specific path first (avoids any ambiguity with /auth/register).
    Route::post('/auth/register/verify-otp', [AuthController::class, 'registerVerify'])
        ->middleware('throttle:auth-register-verify');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:auth-google');
    Route::post('/auth/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:15,1');
    Route::post('/auth/otp/send', [OtpController::class, 'send'])->middleware('throttle:10,1');

    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/brands', [CatalogController::class, 'brands']);
    Route::get('/brands/{brand}/vehicle-models', [CatalogController::class, 'vehicleModels']);

    Route::get('/subscription-plans', [SubscriptionPlanController::class, 'index']);
    Route::get('/featured-boost-packages', [FeaturedBoostPackageCatalogController::class, 'index']);

    Route::get('/editorial/brand-news', [EditorialController::class, 'brandNews']);
    Route::get('/editorial/brand-news/{slug}', [EditorialController::class, 'brandNewsShow']);
    Route::get('/editorial/testimonials', [EditorialController::class, 'testimonials']);
    Route::get('/editorial/new-cars-pulse', [EditorialController::class, 'newCarsPulse']);
    Route::get('/editorial/new-cars-landing', [EditorialController::class, 'newCarsLanding']);

    Route::get('/dealers', [DealerDirectoryController::class, 'index']);
    Route::get('/dealers/{slug}/reviews', [ReviewController::class, 'indexDealer']);
    Route::get('/dealers/{slug}', [DealerProfileController::class, 'show']);

    Route::get('/listings/filter-facets', [ListingController::class, 'filterFacets']);
    Route::get('/listings', [ListingController::class, 'index']);
    Route::get('/listings/{listing}', [ListingController::class, 'show']);
    Route::get('/listings/{listing}/reviews', [ReviewController::class, 'indexListing']);

    Route::get('/auctions', [AuctionCatalogController::class, 'index']);
    Route::get('/auctions/{auction}', [AuctionCatalogController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/registration/dealer/select-plan', [AuthController::class, 'selectDealerPlan'])
            ->middleware('throttle:auth-register-verify');

        Route::post('/payments/intents', [PaymentIntentController::class, 'store']);
        Route::post('/payments/{payment}/complete-stub', [PaymentCompletionController::class, 'completeStub']);

        Route::post('/listings', [ListingController::class, 'store'])->middleware('throttle:45,1');
        Route::get('/listings/{listing}/featured-options', [ListingFeaturedController::class, 'options']);
        Route::post('/listings/{listing}/featured-from-plan', [ListingFeaturedController::class, 'fromPlan']);
        Route::patch('/listings/{listing}', [ListingController::class, 'update']);
        Route::delete('/listings/{listing}', [ListingController::class, 'destroy']);
        Route::post('/listings/{listing}/media', [ListingMediaController::class, 'store']);
        Route::delete('/listings/{listing}/media/{media}', [ListingMediaController::class, 'destroy']);
        Route::post('/listings/{listing}/inquiries', [ListingInquiryController::class, 'store']);

        Route::get('/account/dealer', [AccountDealerController::class, 'show']);
        Route::post('/account/dealer', [AccountDealerController::class, 'store']);
        Route::patch('/account/dealer', [AccountDealerController::class, 'update']);

        Route::patch('/account/preferences', [AccountPreferencesController::class, 'update']);

        Route::get('/account/notifications', [AccountNotificationController::class, 'index']);
        Route::get('/account/notifications/unread-count', [AccountNotificationController::class, 'unreadCount']);
        Route::post('/account/notifications/read-all', [AccountNotificationController::class, 'markAllRead']);
        Route::post('/account/notifications/{id}/read', [AccountNotificationController::class, 'markRead']);

        Route::get('/account/dealer/auctions', [DealerAuctionController::class, 'index']);
        Route::post('/account/dealer/auctions', [DealerAuctionController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/account/dealer/auctions/{auction}/cancel', [DealerAuctionController::class, 'cancel']);

        Route::post('/auctions/{auction}/bids', [AuctionBidController::class, 'store'])->middleware('throttle:45,1');

        Route::get('/account/dealer/branches', [DealerBranchController::class, 'index']);
        Route::post('/account/dealer/branches', [DealerBranchController::class, 'store']);
        Route::patch('/account/dealer/branches/{branch}', [DealerBranchController::class, 'update']);
        Route::delete('/account/dealer/branches/{branch}', [DealerBranchController::class, 'destroy']);

        Route::get('/account/dealer/staff', [DealerStaffController::class, 'index']);
        Route::post('/account/dealer/staff', [DealerStaffController::class, 'store']);
        Route::delete('/account/dealer/staff/{userId}', [DealerStaffController::class, 'destroy']);

        Route::get('/account/dealer/warehouses', [DealerWarehouseController::class, 'index']);
        Route::post('/account/dealer/warehouses', [DealerWarehouseController::class, 'store']);
        Route::patch('/account/dealer/warehouses/{warehouse}', [DealerWarehouseController::class, 'update']);
        Route::delete('/account/dealer/warehouses/{warehouse}', [DealerWarehouseController::class, 'destroy']);

        Route::get('/account/dealer/inventories', [DealerInventoryController::class, 'index']);
        Route::post('/account/dealer/inventories', [DealerInventoryController::class, 'store']);
        Route::patch('/account/dealer/inventories/{inventory}', [DealerInventoryController::class, 'update']);

        Route::get('/orders', [OrderController::class, 'index']);
        Route::post('/orders', [OrderController::class, 'store']);
        Route::get('/orders/{order}', [OrderController::class, 'show']);
        Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);

        Route::get('/wishlists', [WishlistController::class, 'index']);
        Route::post('/wishlists', [WishlistController::class, 'store']);
        Route::delete('/wishlists/{listing}', [WishlistController::class, 'destroy']);

        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:30,1');
        Route::post('/reviews/{review}/replies', [ReviewController::class, 'reply']);

        Route::get('/inquiries/incoming', [ListingInquiryController::class, 'indexSeller']);

        Route::get('/conversations', [ConversationController::class, 'index']);
        Route::post('/conversations', [ConversationController::class, 'store']);
        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index']);
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store']);

        Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:30,1');

        Route::middleware('role:super_admin|admin|moderator')->prefix('admin')->group(function (): void {
            Route::get('/dashboard/stats', [AdminDashboardController::class, 'stats']);
            Route::get('/listings/pending', [AdminListingModerationController::class, 'pending']);
            Route::get('/listings', [AdminListingModerationController::class, 'index']);
            Route::post('/listings/{listing}/approve', [AdminListingModerationController::class, 'approve']);
            Route::post('/listings/{listing}/reject', [AdminListingModerationController::class, 'reject']);
            Route::post('/listings/{listing}/disable', [AdminListingModerationController::class, 'disable']);
            Route::post('/listings/{listing}/enable', [AdminListingModerationController::class, 'enable']);

            Route::get('/moderation-queue', [ModerationQueueController::class, 'index']);
            Route::patch('/moderation-queue/{item}', [ModerationQueueController::class, 'assign']);

            Route::post('/reviews/{review}/approve', [AdminReviewModerationController::class, 'approve']);
            Route::post('/reviews/{review}/reject', [AdminReviewModerationController::class, 'reject']);
            Route::get('/reviews/pending', [AdminReviewModerationController::class, 'pending']);
            Route::get('/reports', [AdminReportController::class, 'index']);
            Route::patch('/reports/{report}', [AdminReportController::class, 'update']);

            Route::get('/brand-news', [AdminBrandNewsController::class, 'index']);
            Route::post('/brand-news', [AdminBrandNewsController::class, 'store']);
            Route::get('/brand-news/{id}', [AdminBrandNewsController::class, 'show'])->whereNumber('id');
            Route::patch('/brand-news/{id}', [AdminBrandNewsController::class, 'update'])->whereNumber('id');
            Route::delete('/brand-news/{id}', [AdminBrandNewsController::class, 'destroy'])->whereNumber('id');

            Route::middleware('role:super_admin|admin')->group(function (): void {
                Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index']);
                Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store']);
                Route::patch('/subscription-plans/{subscriptionPlan}', [AdminSubscriptionPlanController::class, 'update']);
                Route::delete('/subscription-plans/{subscriptionPlan}', [AdminSubscriptionPlanController::class, 'destroy']);
            });
        });

        Route::middleware('role:super_admin|admin|hr_manager|dealer|employee')->prefix('admin/hr')->group(function (): void {
            Route::get('/departments', [AdminHrDepartmentController::class, 'index']);
            Route::post('/departments', [AdminHrDepartmentController::class, 'store']);
            Route::patch('/departments/{department}', [AdminHrDepartmentController::class, 'update']);
            Route::delete('/departments/{department}', [AdminHrDepartmentController::class, 'destroy']);

            Route::get('/employees', [AdminHrEmployeeController::class, 'index']);
            Route::post('/employees', [AdminHrEmployeeController::class, 'store']);
            Route::patch('/employees/{employee}', [AdminHrEmployeeController::class, 'update']);
            Route::patch('/employees/{employee}/roles', [AdminHrEmployeeController::class, 'syncRoles']);
            Route::patch('/employees/{employee}/permissions', [AdminHrEmployeeController::class, 'syncPermissions']);
            Route::delete('/employees/{employee}', [AdminHrEmployeeController::class, 'destroy']);

            Route::get('/access/roles', [AdminHrAccessController::class, 'roles']);
            Route::get('/access/permissions', [AdminHrAccessController::class, 'permissions']);
            Route::get('/access/permissions-assignable', [AdminHrAccessController::class, 'assignablePermissions']);

            Route::get('/attendance', [AdminHrAttendanceController::class, 'index']);
            Route::post('/attendance', [AdminHrAttendanceController::class, 'store']);
            Route::patch('/attendance/{attendanceLog}', [AdminHrAttendanceController::class, 'update']);

            Route::get('/leave-requests', [AdminHrLeaveRequestController::class, 'index']);
            Route::post('/leave-requests', [AdminHrLeaveRequestController::class, 'store']);
            Route::patch('/leave-requests/{leaveRequest}', [AdminHrLeaveRequestController::class, 'update']);

            Route::get('/payroll-runs', [AdminHrPayrollController::class, 'indexRuns']);
            Route::post('/payroll-runs', [AdminHrPayrollController::class, 'storeRun']);
            Route::patch('/payroll-runs/{payrollRun}', [AdminHrPayrollController::class, 'updateRun']);
            Route::get('/payroll-runs/{payrollRun}/payslips', [AdminHrPayrollController::class, 'payslips']);
            Route::post('/payroll-runs/{payrollRun}/payslips/generate', [AdminHrPayrollController::class, 'generatePayslips']);
            Route::get('/payroll-runs/{payrollRun}/payslips/{payslip}/download', [AdminHrPayrollController::class, 'downloadPayslip']);

            Route::get('/designations', [AdminHrOperationsController::class, 'indexDesignations']);
            Route::post('/designations', [AdminHrOperationsController::class, 'storeDesignation']);
            Route::patch('/designations/{designationId}', [AdminHrOperationsController::class, 'updateDesignation']);
            Route::delete('/designations/{designationId}', [AdminHrOperationsController::class, 'deleteDesignation']);

            Route::get('/salary-advances', [AdminHrOperationsController::class, 'indexSalaryAdvances']);
            Route::post('/salary-advances', [AdminHrOperationsController::class, 'storeSalaryAdvance']);
            Route::patch('/salary-advances/{advanceId}', [AdminHrOperationsController::class, 'updateSalaryAdvance']);

            Route::get('/announcements', [AdminHrOperationsController::class, 'indexAnnouncements']);
            Route::post('/announcements', [AdminHrOperationsController::class, 'storeAnnouncement']);
            Route::patch('/announcements/{announcementId}', [AdminHrOperationsController::class, 'updateAnnouncement']);
            Route::delete('/announcements/{announcementId}', [AdminHrOperationsController::class, 'deleteAnnouncement']);

            Route::get('/recruitment-openings', [AdminHrOperationsController::class, 'indexRecruitmentOpenings']);
            Route::post('/recruitment-openings', [AdminHrOperationsController::class, 'storeRecruitmentOpening']);
            Route::patch('/recruitment-openings/{openingId}', [AdminHrOperationsController::class, 'updateRecruitmentOpening']);
            Route::delete('/recruitment-openings/{openingId}', [AdminHrOperationsController::class, 'deleteRecruitmentOpening']);

            Route::get('/interview-schedules', [AdminHrOperationsController::class, 'indexInterviewSchedules']);
            Route::post('/interview-schedules', [AdminHrOperationsController::class, 'storeInterviewSchedule']);
            Route::post('/interview-schedules/{interviewId}/hire', [AdminHrOperationsController::class, 'hireFromInterview']);
            Route::post('/interview-schedules/{interviewId}/send-invite', [AdminHrOperationsController::class, 'sendInterviewInvite']);
            Route::patch('/interview-schedules/{interviewId}', [AdminHrOperationsController::class, 'updateInterviewSchedule']);
            Route::delete('/interview-schedules/{interviewId}', [AdminHrOperationsController::class, 'deleteInterviewSchedule']);

            Route::get('/lifecycle-events', [AdminHrOperationsController::class, 'indexLifecycleEvents']);
            Route::post('/lifecycle-events', [AdminHrOperationsController::class, 'storeLifecycleEvent']);
            Route::delete('/lifecycle-events/{eventId}', [AdminHrOperationsController::class, 'deleteLifecycleEvent']);

            Route::get('/performance-reviews', [AdminHrOperationsController::class, 'indexPerformanceReviews']);
            Route::post('/performance-reviews', [AdminHrOperationsController::class, 'storePerformanceReview']);
            Route::delete('/performance-reviews/{reviewId}', [AdminHrOperationsController::class, 'deletePerformanceReview']);

            Route::get('/training-records', [AdminHrOperationsController::class, 'indexTrainingRecords']);
            Route::post('/training-records', [AdminHrOperationsController::class, 'storeTrainingRecord']);
            Route::delete('/training-records/{trainingId}', [AdminHrOperationsController::class, 'deleteTrainingRecord']);

            Route::get('/benefits', [AdminHrOperationsController::class, 'indexBenefits']);
            Route::post('/benefits', [AdminHrOperationsController::class, 'storeBenefit']);
            Route::delete('/benefits/{benefitId}', [AdminHrOperationsController::class, 'deleteBenefit']);
        });

        Route::middleware('role:super_admin|admin|finance_officer|account_manager|dealer|employee')->prefix('admin/finance')->group(function (): void {
            Route::get('/dashboard', [AdminFinanceDashboardController::class, 'summary']);
            Route::get('/reports', [AdminFinanceDashboardController::class, 'reports']);
            Route::get('/reports/export.csv', [AdminFinanceDashboardController::class, 'reportsCsv']);
            Route::get('/general-ledger', [AdminFinanceDashboardController::class, 'generalLedger']);
            Route::get('/general-ledger/export.csv', [AdminFinanceDashboardController::class, 'generalLedgerCsv']);
            Route::get('/reconciliation/auto-match', [AdminFinanceDashboardController::class, 'reconciliationAutoMatch']);
            Route::post('/reconciliation/apply-match', [AdminFinanceDashboardController::class, 'reconciliationApplyMatch']);
            Route::post('/reconciliation/undo-match', [AdminFinanceDashboardController::class, 'reconciliationUndoMatch']);
            Route::get('/reconciliation/history', [AdminFinanceDashboardController::class, 'reconciliationHistory']);

            Route::get('/chart-of-accounts', [AdminFinanceChartOfAccountController::class, 'index']);
            Route::post('/chart-of-accounts', [AdminFinanceChartOfAccountController::class, 'store']);
            Route::patch('/chart-of-accounts/{chartOfAccount}', [AdminFinanceChartOfAccountController::class, 'update']);
            Route::delete('/chart-of-accounts/{chartOfAccount}', [AdminFinanceChartOfAccountController::class, 'destroy']);

            Route::get('/journal-entries', [AdminFinanceJournalEntryController::class, 'index']);
            Route::get('/journal-entries/{journalEntry}', [AdminFinanceJournalEntryController::class, 'show']);
            Route::post('/journal-entries', [AdminFinanceJournalEntryController::class, 'store']);
            Route::delete('/journal-entries/{journalEntry}', [AdminFinanceJournalEntryController::class, 'destroy']);

            Route::get('/expenses', [AdminFinanceExpenseController::class, 'index']);
            Route::post('/expenses', [AdminFinanceExpenseController::class, 'store']);
            Route::patch('/expenses/{expense}', [AdminFinanceExpenseController::class, 'update']);
            Route::delete('/expenses/{expense}', [AdminFinanceExpenseController::class, 'destroy']);

            Route::get('/records', [AdminFinanceRecordController::class, 'index']);
            Route::post('/records', [AdminFinanceRecordController::class, 'store']);
            Route::patch('/records/{id}', [AdminFinanceRecordController::class, 'update']);
            Route::delete('/records/{id}', [AdminFinanceRecordController::class, 'destroy']);
            Route::get('/records/{id}/invoice-preview', [AdminFinanceRecordController::class, 'invoicePreview']);
        });
    });
});
