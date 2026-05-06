<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;

final class AppPermissions
{
    public const GUARD = 'web';

    /** @var list<string> */
    public const NAMES = [
        'admin.dashboard.view',
        'admin.listings.moderate',
        'admin.reviews.moderate',
        'admin.reports.manage',
        'admin.brand_news.manage',
        'admin.queue.manage',
        'hr.suite.access',
        'finance.suite.access',
        'dealer.workspace.access',
        'marketplace.participate.buyer',
        'marketplace.participate.seller',
    ];

    public static function syncDefinitions(): void
    {
        foreach (self::NAMES as $name) {
            Permission::query()->firstOrCreate(
                ['name' => $name, 'guard_name' => self::GUARD],
            );
        }
    }

    /**
     * Default permissions attached to each role (Spatie sync).
     *
     * @return array<string, list<string>>
     */
    public static function roleDefaultPermissions(): array
    {
        $adminModeration = [
            'admin.dashboard.view',
            'admin.listings.moderate',
            'admin.reviews.moderate',
            'admin.reports.manage',
            'admin.brand_news.manage',
            'admin.queue.manage',
        ];

        return [
            'super_admin' => self::NAMES,
            'admin' => self::NAMES,
            'moderator' => $adminModeration,
            'hr_manager' => ['admin.dashboard.view', 'hr.suite.access'],
            'finance_officer' => ['admin.dashboard.view', 'finance.suite.access'],
            'account_manager' => ['admin.dashboard.view', 'finance.suite.access'],
            'dealer' => [
                'dealer.workspace.access',
                'hr.suite.access',
                'finance.suite.access',
                'marketplace.participate.buyer',
                'marketplace.participate.seller',
            ],
            'employee' => [
                'dealer.workspace.access',
                'hr.suite.access',
                'finance.suite.access',
                'marketplace.participate.buyer',
                'marketplace.participate.seller',
            ],
            'seller' => ['marketplace.participate.seller'],
            'buyer' => ['marketplace.participate.buyer'],
            'guest' => [],
        ];
    }
}
