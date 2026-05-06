<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\Dealer;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Listing;
use App\Models\ModerationQueueItem;
use App\Models\Order;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminDashboardController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'data' => [
                'users_total' => User::query()->count(),
                'dealers_total' => Dealer::query()->count(),
                'listings_total' => Listing::query()->count(),
                'listings_pending' => Listing::query()->where('status', 'pending_review')->count(),
                'reviews_pending' => Review::query()->whereNull('approved_at')->count(),
                'reports_pending' => Report::query()->where('status', 'pending')->count(),
                'moderation_queue_pending' => ModerationQueueItem::query()->where('status', 'pending')->count(),
                'orders_total' => Order::query()->count(),
                'chart_accounts_total' => ChartOfAccount::query()->count(),
                'journal_entries_total' => JournalEntry::query()->count(),
                'expenses_total' => Expense::query()->count(),
            ],
        ]);
    }
}
