<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HookController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

// ----- Website
Route::controller(SiteController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('/properties', 'listings')->name('listings');
    Route::get('/property/{slug}/{code}', 'property')->name('property');
    Route::get('/saved', 'saved')->name('saved');
    Route::get('/about', 'about')->name('about');
    Route::get('/services', 'services')->name('services');
    Route::get('/contact', 'contact')->name('contact');
    Route::get('/privacy', 'privacy')->name('privacy');
    Route::get('/terms', 'terms')->name('terms');
    Route::get('/sitemap.xml', 'sitemap')->name('sitemap');
    Route::get('/robots.txt', 'robots');
    Route::post('/saved/{property:code}', 'toggleSaved')->name('saved.toggle')->middleware('throttle:60,1');
    Route::post('/searches', 'saveSearch')->name('searches.store')->middleware('throttle:20,1');
    Route::delete('/searches/{id}', 'deleteSearch')->name('searches.destroy');
    Route::middleware('throttle:public-forms')->group(function () {
        Route::post('/enquire', 'enquire')->name('enquire');
        Route::post('/visit', 'visit')->name('visit');
    });
    Route::post('/otp', 'otp')->name('otp')->middleware('throttle:otp');
});
Route::controller(SubmissionController::class)->group(function () {
    Route::get('/post-property', 'create')->name('submit');
    Route::post('/post-property', 'store')->name('submit.store')->middleware('throttle:public-forms');
    Route::get('/my-property/{token}', 'show')->name('submission');
    Route::get('/my-property/{token}/edit', 'edit')->name('submission.edit');
    Route::put('/my-property/{token}', 'update')->name('submission.update')->middleware('throttle:public-forms');
    Route::delete('/my-property/{token}/media/{media}', 'deleteMedia')->name('submission.media.destroy');
});
Route::get('/media/{path}', [FileController::class, 'media'])->where('path', 'properties/.*|company/.*')->name('media');
Route::get('/calendar/{token}.ics', [FileController::class, 'calendar'])->name('calendar.feed')->middleware('throttle:60,1');
Route::post('/hooks/deploy', [HookController::class, 'deploy'])->name('hooks.deploy')->middleware('throttle:20,1');
Route::post('/hooks/leads/{token}', [HookController::class, 'lead'])->name('hooks.leads')->middleware('throttle:120,1');

// ----- Login
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// ----- Admin portal
Route::prefix('admin')->name('admin.')->middleware(['auth', 'employee'])->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search', [Admin\DashboardController::class, 'search'])->name('search');

    Route::controller(Admin\ProfileController::class)->group(function () {
        Route::get('/profile', 'show')->name('profile');
        Route::put('/profile', 'update')->name('profile.update');
        Route::put('/profile/password', 'password')->name('profile.password');
        Route::post('/profile/calendar', 'resetCalendar')->name('profile.calendar');
        Route::get('/notifications', 'notifications')->name('notifications');
        Route::get('/notifications/{id}', 'open')->name('notifications.open');
        Route::post('/notifications/read', 'readAll')->name('notifications.read');
    });

    Route::controller(Admin\ApprovalController::class)->prefix('approvals')->name('approvals')->middleware('can:approvals.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/{property}', 'show')->name('.show');
        Route::put('/{property}', 'decide')->name('.decide')->middleware('can:approvals.manage');
    });

    Route::controller(Admin\ListingController::class)->prefix('listings')->name('listings')->middleware('can:listings.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/export', 'export')->name('.export')->middleware('can:listings.export');
        Route::get('/create', 'create')->name('.create')->middleware('can:listings.create');
        Route::post('/', 'store')->name('.store')->middleware('can:listings.create');
        Route::get('/{property}', 'show')->name('.show');
        Route::post('/{property}/duplicate', 'duplicate')->name('.duplicate')->middleware('can:listings.create');
        Route::post('/{property}/publish', 'publish')->name('.publish')->middleware('can:listings.publish');
        Route::post('/{property}/feature', 'feature')->name('.feature')->middleware('can:listings.publish');
        Route::post('/{property}/archive', 'archive')->name('.archive')->middleware('can:listings.archive');
        Route::middleware('can:listings.edit')->group(function () {
            Route::get('/{property}/edit', 'edit')->name('.edit');
            Route::put('/{property}', 'update')->name('.update');
            Route::put('/{property}/status', 'status')->name('.status');
            Route::delete('/{property}/media/{media}', 'deleteMedia')->name('.media.destroy');
            Route::post('/{property}/media/{media}/cover', 'cover')->name('.media.cover');
        });
    });

    Route::controller(Admin\LeadController::class)->prefix('leads')->name('leads')->middleware('can:leads.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/export', 'export')->name('.export');
        Route::get('/match', 'match')->name('.match');
        Route::middleware('can:leads.manage')->group(function () {
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('/{lead}/edit', 'edit')->name('.edit');
            Route::put('/{lead}', 'update')->name('.update');
            Route::put('/{lead}/status', 'status')->name('.status');
            Route::post('/{lead}/activity', 'activity')->name('.activity');
            Route::post('/{lead}/shortlist/{property}', 'shortlist')->name('.shortlist');
            Route::put('/{lead}/shortlist/{property}', 'feedback')->name('.feedback');
            Route::delete('/{lead}/shortlist/{property}', 'unshortlist')->name('.unshortlist');
            Route::get('/{lead}/share/{property}', 'share')->name('.share');
        });
        Route::post('/assign', 'assign')->name('.assign')->middleware('can:leads.assign');
        Route::get('/{lead}', 'show')->name('.show');
    });

    Route::controller(Admin\CustomerController::class)->prefix('customers')->name('customers')->middleware('can:customers.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/lookup', 'lookup')->name('.lookup');
        Route::get('/export', 'export')->name('.export')->middleware('can:customers.all');
        Route::middleware('can:customers.manage')->group(function () {
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('/{customer}/edit', 'edit')->name('.edit');
            Route::put('/{customer}', 'update')->name('.update');
            Route::post('/{customer}/merge', 'merge')->name('.merge')->middleware('can:customers.all');
        });
        Route::get('/{customer}', 'show')->name('.show');
    });

    Route::controller(Admin\FollowUpController::class)->prefix('follow-ups')->name('followups')->middleware('can:followups.view')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::put('/{followUp}', 'update')->name('.update');
    });

    Route::controller(Admin\VisitController::class)->prefix('site-visits')->name('visits')->middleware('can:visits.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/create', 'create')->name('.create');
        Route::post('/', 'store')->name('.store');
        Route::get('/{visit}', 'show')->name('.show');
        Route::put('/{visit}', 'update')->name('.update');
        Route::put('/{visit}/complete', 'complete')->name('.complete');
    });

    Route::controller(Admin\DealController::class)->prefix('deals')->name('deals')->middleware('can:deals.view')->group(function () {
        Route::get('/', 'index');
        Route::middleware('can:deals.manage')->group(function () {
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::post('/calculate', 'calculate')->name('.calculate');
            Route::get('/{deal}/edit', 'edit')->name('.edit');
            Route::put('/{deal}', 'update')->name('.update');
            Route::post('/{deal}/submit', 'submit')->name('.submit');
            Route::put('/{deal}/stage', 'stage')->name('.stage');
        });
        Route::middleware('can:deals.approve')->group(function () {
            Route::post('/{deal}/confirm', 'confirm')->name('.confirm');
            Route::post('/{deal}/send-back', 'sendBack')->name('.sendback');
            Route::post('/{deal}/cancel', 'cancel')->name('.cancel');
        });
        Route::get('/{deal}', 'show')->name('.show');
    });

    Route::controller(Admin\RentalController::class)->prefix('rentals')->name('rentals')->middleware('can:rentals.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/{tenancy}', 'show')->name('.show');
        Route::middleware('can:rentals.manage')->group(function () {
            Route::put('/{tenancy}', 'update')->name('.update');
            Route::post('/{tenancy}/deposit', 'deposit')->name('.deposit');
            Route::get('/{tenancy}/renew', 'renewForm')->name('.renew');
            Route::post('/{tenancy}/renew', 'renew')->name('.renew.store');
            Route::get('/{tenancy}/vacate', 'vacateForm')->name('.vacate');
            Route::post('/{tenancy}/vacate', 'vacate')->name('.vacate.store');
            Route::post('/{tenancy}/release', 'release')->name('.release');
        });
    });

    Route::controller(Admin\ReminderController::class)->prefix('rent-reminders')->name('reminders')->middleware('can:reminders.view')->group(function () {
        Route::get('/', 'index');
        Route::get('/{due}/whatsapp', 'whatsapp')->name('.whatsapp');
        Route::post('/{due}/send', 'send')->name('.send');
        Route::put('/preferences', 'preferences')->name('.preferences');
    });

    Route::controller(Admin\CollectionController::class)->group(function () {
        Route::get('/rent-collection', 'index')->name('collections')->middleware('can:collections.view');
        Route::post('/rent-collection/{tenancy}/payments', 'pay')->name('collections.pay')->middleware('can:collections.record');
        Route::get('/receipts/{payment}', 'receipt')->name('receipts.show')->middleware('can:collections.view');
        Route::get('/owner-payouts', 'payouts')->name('payouts')->middleware('can:payouts.view');
        Route::put('/owner-payouts/{payout}', 'deductions')->name('payouts.deductions')->middleware('can:payouts.record');
        Route::post('/owner-payouts/{payout}/payments', 'payOwner')->name('payouts.pay')->middleware('can:payouts.record');
    });

    Route::controller(Admin\BrokerageController::class)->group(function () {
        Route::get('/brokerage', 'index')->name('brokerage')->middleware('can:brokerage.view');
        Route::post('/brokerage/{brokerage}/payments', 'receive')->name('brokerage.receive')->middleware('can:brokerage.record');
        Route::get('/commissions', 'commissions')->name('commissions')->middleware('can:commissions.all');
        Route::get('/commissions/{user}', 'statement')->name('commissions.statement');
        Route::post('/commissions/{commission}/payments', 'pay')->name('commissions.pay')->middleware('can:commissions.record');
        Route::post('/payments/{kind}/{id}/reverse', 'void')->name('payments.void')->middleware('can:payments.void');
    });

    Route::controller(Admin\ExpenseController::class)->group(function () {
        Route::get('/expenses', 'index')->name('expenses')->middleware('can:expenses.view');
        Route::post('/expenses', 'store')->name('expenses.store')->middleware('can:expenses.record');
        Route::put('/expenses/{expense}', 'update')->name('expenses.update')->middleware('can:expenses.record');
        Route::get('/advances', 'advances')->name('advances')->middleware('can:advances.view');
        Route::post('/advances', 'storeAdvance')->name('advances.store')->middleware('can:advances.record');
        Route::put('/advances/{advance}', 'settle')->name('advances.settle')->middleware('can:advances.record');
    });

    Route::controller(Admin\ReportController::class)->prefix('reports')->name('reports')->group(function () {
        Route::get('/', 'index');
        Route::get('/{report}', 'show')->name('.show');
    });

    Route::controller(Admin\TeamController::class)->prefix('team')->name('team')->middleware('can:team.view')->group(function () {
        Route::get('/', 'index');
        Route::middleware('can:team.manage')->group(function () {
            Route::get('/create', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('/{user}/edit', 'edit')->name('.edit');
            Route::put('/{user}', 'update')->name('.update');
            Route::post('/{user}/active', 'active')->name('.active');
            Route::post('/{user}/password', 'password')->name('.password');
            Route::post('/{user}/reassign', 'reassign')->name('.reassign');
            Route::post('/roles', 'storeRole')->name('.roles.store');
            Route::put('/roles/{role}', 'updateRole')->name('.roles.update');
            Route::delete('/roles/{role}', 'destroyRole')->name('.roles.destroy');
        });
        Route::get('/{user}', 'show')->name('.show');
    });

    Route::controller(Admin\SettingController::class)->prefix('settings')->name('settings')->middleware('can:settings.manage')->group(function () {
        Route::get('/', 'index');
        Route::put('/{section}', 'update')->name('.update')->whereIn('section', ['company', 'business', 'integrations']);
        Route::post('/lists/{list}', 'storeItem')->name('.items.store');
        Route::put('/lists/{list}/{id}', 'updateItem')->name('.items.update');
        Route::post('/test-email', 'testEmail')->name('.test-email');
        Route::post('/backups', 'backup')->name('.backup');
        Route::get('/backups/{name}', 'downloadBackup')->name('.backup.download');
        Route::get('/cleanup', 'cleanup')->name('.cleanup');
        Route::delete('/cleanup', 'runCleanup')->name('.cleanup.run');
    });

    Route::post('/documents/{type}/{id}', [FileController::class, 'upload'])->name('documents.store');
    Route::get('/documents/{document}', [FileController::class, 'document'])->name('documents.show');
    Route::delete('/documents/{document}', [FileController::class, 'destroy'])->name('documents.destroy');
});
