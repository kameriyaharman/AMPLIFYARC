<?php

namespace App\Support;

class Permissions
{
    public const GROUPS = [
        'Dashboard' => [
            'dashboard.view' => 'See the dashboard',
            'dashboard.finance' => 'See company financial figures on the dashboard',
        ],
        'Listing approvals' => [
            'approvals.view' => 'See submitted properties',
            'approvals.manage' => 'Approve, reject and request changes',
        ],
        'Listings' => [
            'listings.view' => 'See properties linked to own work',
            'listings.all' => 'See every property',
            'listings.create' => 'Add properties',
            'listings.edit' => 'Edit properties, media and availability',
            'listings.publish' => 'Publish, unpublish and feature',
            'listings.archive' => 'Archive properties',
            'listings.owner' => 'See owner contact details and lowest price',
            'listings.export' => 'Export property data',
        ],
        'CRM' => [
            'leads.view' => 'See own leads',
            'leads.all' => 'See leads of every executive',
            'leads.manage' => 'Add and update leads',
            'leads.assign' => 'Assign and reassign leads',
            'leads.receive' => 'Can be given leads automatically',
            'customers.view' => 'See customers linked to own work',
            'customers.all' => 'See every customer',
            'customers.manage' => 'Add, edit and merge customers',
            'followups.view' => 'See and manage own follow-ups',
            'followups.all' => 'See follow-ups of every executive',
            'visits.view' => 'See and manage own site visits',
            'visits.all' => 'See site visits of every executive',
        ],
        'Deals' => [
            'deals.view' => 'See own deals',
            'deals.all' => 'See every deal',
            'deals.manage' => 'Record and submit deals',
            'deals.approve' => 'Confirm, send back or cancel deals',
        ],
        'Rentals' => [
            'rentals.view' => 'See tenancies',
            'rentals.manage' => 'Edit, renew and close tenancies',
            'reminders.view' => 'See and send rent reminders',
            'collections.view' => 'See rent collection',
            'collections.record' => 'Record rent payments',
            'payouts.view' => 'See owner payouts',
            'payouts.record' => 'Record owner payouts',
        ],
        'Brokerage' => [
            'brokerage.view' => 'See brokerage records',
            'brokerage.record' => 'Record brokerage payments',
            'commissions.own' => 'See own commission statement',
            'commissions.all' => 'See every commission statement',
            'commissions.record' => 'Record commission payments',
            'payments.void' => 'Reverse a recorded payment',
        ],
        'Expenses and advances' => [
            'expenses.view' => 'See company expenses',
            'expenses.record' => 'Record and edit expenses',
            'advances.view' => 'See advance payments',
            'advances.record' => 'Record and settle advance payments',
        ],
        'Reports' => [
            'reports.own' => 'See own performance reports',
            'reports.all' => 'See property, CRM and employee reports',
            'reports.finance' => 'See financial reports',
        ],
        'Administration' => [
            'team.view' => 'See employees and their activity',
            'team.manage' => 'Manage employees, roles and commission rules',
            'settings.manage' => 'Change system settings',
        ],
    ];

    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::GROUPS)));
    }

    public static function defaults(): array
    {
        return [
            'super_admin' => ['Super Admin', self::keys()],
            'sales_executive' => ['Sales Executive', [
                'dashboard.view', 'listings.view', 'listings.all', 'listings.create', 'listings.owner', 'leads.view', 'leads.manage', 'leads.receive',
                'customers.view', 'customers.manage', 'followups.view', 'visits.view', 'deals.view', 'deals.manage', 'commissions.own', 'reports.own',
            ]],
            'accounts_executive' => ['Accounts Executive', [
                'dashboard.view', 'dashboard.finance', 'listings.view', 'listings.all', 'customers.view', 'customers.all', 'deals.view', 'deals.all', 'rentals.view', 'rentals.manage', 'reminders.view',
                'collections.view', 'collections.record', 'payouts.view', 'payouts.record', 'brokerage.view', 'brokerage.record',
                'commissions.all', 'commissions.record', 'expenses.view', 'expenses.record', 'advances.view', 'advances.record', 'reports.finance',
            ]],
            'listing_manager' => ['Property Listing Manager', [
                'dashboard.view', 'approvals.view', 'approvals.manage', 'listings.view', 'listings.all', 'listings.create', 'listings.edit', 'listings.publish',
                'listings.archive', 'listings.owner', 'listings.export',
            ]],
            // Sees only the leads given to them and the properties that go with those leads.
            'agent' => ['Agent', [
                'dashboard.view', 'listings.view', 'leads.view', 'leads.manage', 'leads.receive', 'customers.view', 'followups.view', 'visits.view',
            ]],
        ];
    }
}
