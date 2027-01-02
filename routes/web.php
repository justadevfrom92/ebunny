<?php

use App\Http\Controllers\Backend;
use App\Http\Controllers\Frontend\ArticleRatingController;
use App\Http\Controllers\Frontend\CallbackAnswerController;
use App\Http\Controllers\Frontend\CartController;
use App\Http\Controllers\Frontend\LandingController;
use App\Http\Controllers\Frontend\MyAccount;
use App\Http\Controllers\Frontend\PlanController;
use App\Http\Controllers\Frontend\ShopController;
use App\Http\Controllers\Frontend\SignupController;
use App\Http\Controllers\Frontend\SiteController;
use App\Http\Controllers\Frontend\SitePageController;
use App\Http\Controllers\Frontend\SurveyController;
use App\Http\Controllers\Frontend\TicketRatingController;
use App\Http\Controllers\PhoneHookController;
use App\Http\Middleware\CacheAdminTables;
use App\Http\Middleware\EnforceAccountSecurity;
use App\Http\Middleware\EnforceUserBlocks;
use App\Http\Middleware\LogExports;
use App\Http\Middleware\PauseForMaintenance;
use App\Http\Middleware\TrackCustomerSignIn;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Website
|--------------------------------------------------------------------------
| The website's pages are static files in public/. Laravel only supplies the
| data they load and handles the contact form.
*/
Route::get('/', [SiteController::class, 'home']);
// The built-in website pages live in public/frontend/ and keep their addresses (/plans.html …)
Route::get('{page}.html', [SiteController::class, 'file'])->whereIn('page', ['index', 'plans', 'build-your-own-plan', 'business', 'contact-us']);
Route::get('/shared/config/brand.js', [SiteController::class, 'brand']);
Route::get('/shared/config/catalog.js', [SiteController::class, 'catalog']);
Route::get('/site/session', [SiteController::class, 'session'])->middleware('throttle:120,1');
Route::post('/site/ping', [SiteController::class, 'ping'])->middleware('throttle:30,1');
Route::post('/site/consent', [SiteController::class, 'consent'])->middleware('throttle:20,1');
Route::post('/contact', [SiteController::class, 'contact'])->middleware('throttle:10,1');
Route::get('/site/components', [SitePageController::class, 'components']);
Route::post('article-rating/{page}', [ArticleRatingController::class, 'store'])->whereNumber('page')->middleware('throttle:20,1')->name('article.rate');
Route::get('/outages', [SiteController::class, 'outages'])->middleware('throttle:60,1')->name('outages');

// My Account: the customer portal (guard "customer", separate from admin sign-in)
Route::prefix('myaccount')->name('myaccount.')->middleware(PauseForMaintenance::class)->group(function () {
    Route::get('quickpay', [MyAccount\PortalController::class, 'quickpay'])->middleware('throttle:30,1')->name('quickpay');
    // Testing: sign in as a sample customer in one click (404 unless admin.test_logins is on)
    Route::post('login/test/{customer}', [MyAccount\AuthController::class, 'testLogin'])->middleware('throttle:30,1')->name('login.test');
    Route::middleware('guest:customer')->group(function () {
        Route::get('login', [MyAccount\AuthController::class, 'show'])->name('login');
        Route::post('login', [MyAccount\AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
        Route::get('create-account', [MyAccount\AuthController::class, 'registerForm'])->name('register');
        Route::post('create-account', [MyAccount\AuthController::class, 'register'])->middleware('throttle:10,1')->name('register.store');
        Route::get('forgot-{what}', [MyAccount\AuthController::class, 'forgotForm'])->whereIn('what', ['password', 'username'])->name('forgot');
        Route::post('forgot-{what}', [MyAccount\AuthController::class, 'forgot'])->whereIn('what', ['password', 'username'])->middleware('throttle:5,1')->name('forgot.send');
        Route::get('reset-password/{token}', [MyAccount\AuthController::class, 'resetForm'])->name('reset');
        Route::post('reset-password', [MyAccount\AuthController::class, 'reset'])->middleware('throttle:10,1')->name('reset.store');
    });
    Route::middleware(['auth:customer', TrackCustomerSignIn::class])->group(function () {
        Route::get('/', fn () => redirect()->route('myaccount.dashboard'));
        Route::post('logout', [MyAccount\AuthController::class, 'logout'])->name('logout');
        Route::get('dashboard', [MyAccount\PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('bill-and-payments/view-bills', [MyAccount\PortalController::class, 'bills'])->name('bills');
        Route::post('bill-and-payments/credit-refund', [MyAccount\PortalController::class, 'creditRefund'])->middleware('throttle:5,1')->name('credit-refund');
        Route::put('bill-and-payments/due-date', [MyAccount\PortalController::class, 'dueDay'])->name('due-day');
        Route::put('bill-and-payments/due-reminder', [MyAccount\PortalController::class, 'dueReminder'])->name('due-reminder');
        Route::post('bill-and-payments/more-time', [MyAccount\PortalController::class, 'moreTime'])->name('more-time');
        Route::put('bill-and-payments/prepaid-alert', [MyAccount\PortalController::class, 'prepaidAlert'])->name('prepaid-alert');
        Route::get('bill-and-payments/pay-bill', [MyAccount\PortalController::class, 'payForm'])->name('pay');
        Route::post('bill-and-payments/pay-bill', [MyAccount\PortalController::class, 'pay'])->middleware('throttle:10,1')->name('pay.store');
        Route::delete('bill-and-payments/scheduled/{scheduled}', [MyAccount\PortalController::class, 'cancelScheduled'])->name('scheduled.cancel');
        Route::post('property/{account}', [MyAccount\PortalController::class, 'switchProperty'])->name('property');
        Route::get('products', [MyAccount\PortalController::class, 'products'])->name('products');
        Route::get('bill-and-payments/payment-methods', [MyAccount\PortalController::class, 'methods'])->name('methods');
        Route::put('bill-and-payments/autopay-day', [MyAccount\PortalController::class, 'autopayDays'])->name('autopay-days');
        Route::post('bill-and-payments/skip-autopay', [MyAccount\PortalController::class, 'skipAutopay'])->middleware('throttle:10,1')->name('autopay-skip');
        Route::delete('bill-and-payments/skip-autopay', [MyAccount\PortalController::class, 'unskipAutopay'])->name('autopay-unskip');
        Route::put('dashboard/move-date', [MyAccount\PortalController::class, 'moveDate'])->name('move-date');
        Route::delete('payment-methods/{method}', [MyAccount\PortalController::class, 'removeMethod'])->name('methods.remove');
        Route::post('payment-methods/{method}/default', [MyAccount\PortalController::class, 'defaultMethod'])->name('methods.default');
        Route::get('energy-insights', [MyAccount\PortalController::class, 'insights'])->name('insights');
        Route::get('enroll/{product}', [MyAccount\PortalController::class, 'product'])->name('product');
        Route::post('enroll/{product}', [MyAccount\PortalController::class, 'toggleProduct'])->name('product.toggle');
        Route::get('profile-and-preferences', [MyAccount\PortalController::class, 'profile'])->name('profile');
        Route::put('profile-and-preferences', [MyAccount\PortalController::class, 'updateProfile'])->name('profile.update');
        Route::put('profile-and-preferences/budget', [MyAccount\PortalController::class, 'budget'])->name('budget');
        Route::put('profile-and-preferences/contact', [MyAccount\PortalController::class, 'contactPrefs'])->name('contact-prefs');
        Route::get('bill-and-payments/payment-history', [MyAccount\PortalController::class, 'paymentHistory'])->name('payment-history');
        Route::get('bill-and-payments/combined-statement', [MyAccount\PortalController::class, 'statement'])->name('statement');
        Route::put('profile-and-preferences/usage-alerts', [MyAccount\PortalController::class, 'usageAlerts'])->name('usage-alerts');
        Route::put('profile-and-preferences/text-hours', [MyAccount\PortalController::class, 'textHours'])->name('text-hours');
        Route::put('change-password', [MyAccount\PortalController::class, 'password'])->name('password');
        Route::post('authorized-users', [MyAccount\PortalController::class, 'authorizedUser'])->name('authorized.store');
        Route::delete('authorized-users/{index}', [MyAccount\PortalController::class, 'removeAuthorizedUser'])->whereNumber('index')->name('authorized.remove');
        Route::post('link-accounts', [MyAccount\PortalController::class, 'linkAccount'])->name('link');
        Route::get('plan-and-services/current-plan', [MyAccount\PortalController::class, 'plan'])->name('plan');
        Route::post('plan-and-services/renew-plan', [MyAccount\PortalController::class, 'renew'])->name('renew');
        Route::get('plan-and-services/transfer-service', [MyAccount\PortalController::class, 'transferForm'])->name('transfer');
        Route::post('plan-and-services/transfer-service', [MyAccount\PortalController::class, 'transfer'])->name('transfer.store');
        Route::get('rewards', [MyAccount\PortalController::class, 'rewards'])->name('rewards');
        Route::post('rewards', [MyAccount\PortalController::class, 'redeem'])->name('rewards.redeem');
        Route::get('refer-a-friend', [MyAccount\PortalController::class, 'refer'])->name('refer');
        Route::get('message-center', [MyAccount\PortalController::class, 'messages'])->name('messages');
        Route::get('support', [MyAccount\SupportController::class, 'index'])->name('support');
        Route::get('support/new', [MyAccount\SupportController::class, 'create'])->name('support.create');
        Route::post('support/call-back', [MyAccount\SupportController::class, 'callback'])->middleware('throttle:10,1')->name('callback');
        Route::delete('support/call-back/{callback}', [MyAccount\SupportController::class, 'cancelCallback'])->name('callback.cancel');
        Route::post('support', [MyAccount\SupportController::class, 'store'])->middleware('throttle:10,1')->name('support.store');
        Route::get('support/{ticket}', [MyAccount\SupportController::class, 'show'])->whereNumber('ticket')->name('support.show');
        Route::post('support/{ticket}/reply', [MyAccount\SupportController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:20,1')->name('support.reply');
        Route::get('support/{ticket}/files/{attachment}', [MyAccount\SupportController::class, 'file'])->whereNumber(['ticket', 'attachment'])->name('support.file');
        Route::post('support/{ticket}/rate', [MyAccount\SupportController::class, 'rate'])->whereNumber('ticket')->name('support.rate');
        // Shop: checkout (the cart itself is /shop/cart) and orders
        Route::get('checkout', [MyAccount\CheckoutController::class, 'form'])->name('checkout');
        Route::post('checkout', [MyAccount\CheckoutController::class, 'place'])->middleware('throttle:10,1')->name('checkout.place');
        Route::post('checkout/promo', [MyAccount\CheckoutController::class, 'applyPromo'])->middleware('throttle:10,1')->name('checkout.promo');
        Route::post('checkout/promo/remove', [MyAccount\CheckoutController::class, 'removePromo'])->name('checkout.promo.remove');
        Route::get('orders', [MyAccount\CheckoutController::class, 'orders'])->name('orders');
        Route::get('orders/{order}', [MyAccount\CheckoutController::class, 'order'])->name('order');
        Route::get('orders/{order}/invoice', [MyAccount\CheckoutController::class, 'invoice'])->name('order.invoice');
        Route::get('message-center/{message}', [MyAccount\PortalController::class, 'message'])->whereNumber('message')->name('message');
        Route::get('bill-and-payments/bills/{bill}/pdf', [MyAccount\PortalController::class, 'billPdf'])->whereNumber('bill')->name('bill.pdf');
        Route::post('profile-and-preferences/sign-out-others', [MyAccount\SecurityController::class, 'signOutOthers'])->middleware('throttle:10,1')->name('sign-out-others');
        Route::get('profile-and-preferences/my-data', [MyAccount\SecurityController::class, 'download'])->middleware('throttle:5,1')->name('data-download');
        Route::get('bill-and-payments/payment-arrangement', [MyAccount\ArrangementController::class, 'show'])->name('arrangement');
        Route::post('bill-and-payments/payment-arrangement', [MyAccount\ArrangementController::class, 'store'])->middleware('throttle:10,1')->name('arrangement.store');
        Route::get('documents', [MyAccount\DocumentController::class, 'index'])->name('documents');
        Route::post('documents', [MyAccount\DocumentController::class, 'store'])->middleware('throttle:10,1')->name('documents.store');
        Route::post('energy-insights/meter-photo', [MyAccount\DocumentController::class, 'meterPhoto'])->middleware('throttle:10,1')->name('meter-photo');
        Route::get('documents/{file}', [MyAccount\DocumentController::class, 'file'])->whereNumber('file')->name('documents.file');
        Route::post('plan-and-services/sign/{term}', [MyAccount\DocumentController::class, 'sign'])->whereNumber('term')->middleware('throttle:10,1')->name('contract.sign');
        Route::get('bill-and-payments/bills/{bill}/why', [MyAccount\PortalController::class, 'billWhy'])->whereNumber('bill')->name('bill.why');
        // The chat bubble (bottom right): the bot answers until a person takes over
        Route::get('chat', [MyAccount\ChatController::class, 'show'])->middleware('throttle:120,1')->name('chat');
        Route::post('chat', [MyAccount\ChatController::class, 'send'])->middleware('throttle:20,1')->name('chat.send');
        Route::post('chat/person', [MyAccount\ChatController::class, 'person'])->middleware('throttle:10,1')->name('chat.person');
    });
});

// Shop: a sample product catalog with filters and sorts
// A page for each plan
Route::get('plans/{page}', [PlanController::class, 'show'])->where('page', '[a-z0-9-]+')->name('plans.show');
Route::get('shop', [ShopController::class, 'index'])->name('shop');
Route::get('shop/cart', [CartController::class, 'show'])->name('shop.cart');
Route::post('shop/cart', [CartController::class, 'add'])->middleware('throttle:60,1')->name('shop.cart.add');
Route::patch('shop/cart/{sku}', [CartController::class, 'update'])->name('shop.cart.update');
Route::delete('shop/cart/{sku}', [CartController::class, 'remove'])->name('shop.cart.remove');
Route::post('shop/cart/{sku}/save', [CartController::class, 'saveForLater'])->name('shop.cart.save');
Route::post('shop/saved/{sku}/move', [CartController::class, 'moveToCart'])->name('shop.saved.move');
Route::delete('shop/saved/{sku}', [CartController::class, 'removeSaved'])->name('shop.saved.remove');
// One-click answers from emails and texts (the token is the key; no sign-in)
Route::get('shop/order-arrived/{token}/{answer}', [CartController::class, 'arrived'])->where('answer', 'yes|no')->middleware('throttle:20,1')->name('shop.arrived');
Route::get('call-back/fixed/{token}/{answer}', [CallbackAnswerController::class, 'answer'])->where('answer', 'yes|no')->middleware('throttle:20,1')->name('callback.fixed');
Route::get('shop/{slug}', [ShopController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('shop.show');

// Website sign-up (the original /checkout flow)
// "How did we do?" link texted or emailed after a ticket is solved (signed, no sign-in)
Route::get('rate-ticket/{ticket}', [TicketRatingController::class, 'show'])->middleware('signed')->name('ticket.rate');
Route::post('rate-ticket/{ticket}', [TicketRatingController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('ticket.rate.store');

// Customer surveys (built in Rodeo → Surveys)
Route::get('survey/{survey:slug}', [SurveyController::class, 'show'])->name('survey.show');
Route::post('survey/{survey:slug}', [SurveyController::class, 'store'])->middleware('throttle:10,1')->name('survey.store');

// Campaign landing pages (Rodeo → Landing Pages)
Route::get('go/{slug}', [LandingController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('landing.show');

// The link in the "confirm your email for paperless billing" email (signed, no sign-in)
Route::get('paperless/confirm/{customer}', [MyAccount\PortalController::class, 'confirmPaperless'])->middleware(['signed', 'throttle:10,1'])->name('paperless.confirm');

Route::prefix('checkout')->name('checkout')->middleware(PauseForMaintenance::class)->group(function () {
    Route::get('/', [SignupController::class, 'start']);
    Route::post('address', [SignupController::class, 'address'])->name('.address');
    Route::get('plan', [SignupController::class, 'plans'])->name('.plan');
    Route::post('plan', [SignupController::class, 'plan'])->name('.plan.store');
    Route::get('about', [SignupController::class, 'aboutForm'])->name('.about');
    Route::post('about', [SignupController::class, 'about'])->name('.about.store');
    Route::get('review', [SignupController::class, 'review'])->name('.review');
    Route::post('review', [SignupController::class, 'submit'])->middleware('throttle:10,1')->name('.submit');
    Route::get('accepted', [SignupController::class, 'accepted'])->name('.accepted');
    Route::post('save', [SignupController::class, 'save'])->middleware('throttle:10,1')->name('.save');
    Route::get('saved', [SignupController::class, 'saved'])->name('.saved');
    Route::get('resume/{token}', [SignupController::class, 'resume'])->name('.resume');
    Route::get('deposit', [SignupController::class, 'deposit'])->middleware('throttle:30,1')->name('.deposit');
    Route::post('cancel', [SignupController::class, 'cancel'])->middleware('throttle:10,1')->name('.cancel');
    Route::get('{page}', [SignupController::class, 'page'])->whereIn('page', ['alternatives', 'frozen', 'start-call', 'cancel', 'error'])->name('.page');
});

/*
|--------------------------------------------------------------------------
| Admin tools
|--------------------------------------------------------------------------
| Menus for each app are in config/admin.php. Each app group checks that the
| user's role includes that app (middleware 'app:<key>').
*/
Route::prefix('admin')->group(function () {
    // Admin sign-in is the employee login (guard "web"); a My Account customer login never opens these pages
    Route::middleware('guest:web')->group(function () {
        Route::get('login', [Backend\AuthController::class, 'show'])->name('admin.login');
        // Two-step sign-in: the code from their authenticator app, after a correct password
        Route::get('login/two-step', [Backend\AuthController::class, 'twoStepForm'])->name('admin.login.two-step');
        Route::post('login/two-step', [Backend\AuthController::class, 'twoStep'])->middleware('throttle:6,1')->name('admin.login.two-step.check');
        Route::post('login', [Backend\AuthController::class, 'login'])->middleware('throttle:10,1')->name('admin.login.attempt');
    });

    // Testing: sign in as a sample admin in one click (404 unless admin.test_logins is on)
    Route::post('login/test/{user}', [Backend\AuthController::class, 'testLogin'])->middleware('throttle:30,1')->name('admin.login.test');

    // Every admin page keeps a cached copy of its table (Sheriff → Cached Tables)
    Route::middleware(['auth:web', EnforceUserBlocks::class, EnforceAccountSecurity::class, LogExports::class, CacheAdminTables::class])->group(function () {
        Route::post('logout', [Backend\AuthController::class, 'logout'])->name('admin.logout');
        Route::post('log-in-as/return', [Backend\AuthController::class, 'returnToSelf'])->name('admin.login-as.return');

        // My Files (user menu): your report runs from every app, and the "report ready" notices
        Route::controller(Backend\FilesController::class)->group(function () {
            Route::get('files', 'index')->name('admin.files');
            Route::post('files/seen', 'seen')->name('admin.files.seen');
            Route::get('files/{run}', 'show')->name('admin.files.show');
            Route::get('files/{run}/download', 'download')->name('admin.files.download');
            Route::post('files/{run}/rerun', 'rerun')->name('admin.files.rerun');
            Route::get('notifications', 'notifications')->name('admin.notifications');
        });
        // Your notifications and Settings (user menu)
        Route::controller(Backend\NotificationController::class)->group(function () {
            Route::get('my/notifications', 'index')->name('admin.notifications.index');
            Route::get('my/notifications/{notification}', 'open')->whereNumber('notification')->name('admin.notifications.open');
            Route::post('my/notifications/read-all', 'readAll')->name('admin.notifications.read-all');
            Route::get('my/settings', 'settings')->name('admin.settings');
            Route::put('my/settings', 'saveSettings')->name('admin.settings.save');
        });
        // Staff Guide: how-tos written by staff
        Route::controller(Backend\GuideController::class)->prefix('guide')->name('admin.guide')->group(function () {
            Route::get('/', 'index');
            Route::get('new', 'create')->name('.create');
            Route::post('/', 'store')->name('.store');
            Route::get('{article}', 'show')->whereNumber('article')->name('.show');
            Route::get('{article}/edit', 'edit')->whereNumber('article')->name('.edit');
            Route::put('{article}', 'update')->whereNumber('article')->name('.update');
            Route::delete('{article}', 'destroy')->whereNumber('article')->name('.destroy');
        });
        // Training: the new-hire checklist
        Route::controller(Backend\TrainingController::class)->prefix('training')->name('admin.training')->group(function () {
            Route::get('/', 'index');
            Route::post('steps', 'store')->name('.store');
            Route::delete('steps/{item}', 'destroy')->name('.destroy');
            Route::post('steps/{item}/done', 'toggle')->name('.toggle');
            Route::post('steps/{item}/sign-off/{user}', 'signOff')->name('.sign-off');
        });
        // Schedule: shifts and shift swaps
        Route::controller(Backend\ScheduleController::class)->prefix('schedule')->name('admin.schedule')->group(function () {
            Route::get('/', 'index');
            Route::post('shifts', 'store')->name('.store');
            Route::delete('shifts/{shift}', 'destroy')->name('.destroy');
            Route::post('shifts/{shift}/swap', 'ask')->name('.ask');
            Route::post('swaps/{swap}/answer', 'answer')->name('.answer');
            Route::post('swaps/{swap}/decide', 'decide')->name('.decide');
            Route::post('swaps/{swap}/cancel', 'cancel')->name('.cancel');
            Route::post('time-off', 'askTimeOff')->name('.time-off');
            Route::post('time-off/{request_}/decide', 'decideTimeOff')->name('.time-off.decide');
            Route::post('time-off/{request_}/cancel', 'cancelTimeOff')->name('.time-off.cancel');
        });
        // Staff Guide quizzes
        Route::controller(Backend\QuizController::class)->prefix('guide/{article}/quiz')->whereNumber('article')->name('admin.quiz')->group(function () {
            Route::get('/', 'show');
            Route::post('/', 'submit')->name('.submit');
            Route::post('questions', 'store')->name('.store');
            Route::delete('questions/{question}', 'destroy')->name('.destroy');
        });
        // Your quiet hours and scheduled exports
        Route::controller(Backend\StaffToolsController::class)->prefix('my')->group(function () {
            Route::put('settings/quiet', 'saveQuiet')->name('admin.settings.quiet');
            Route::get('scheduled-exports', 'exports')->name('admin.scheduled-exports');
            Route::post('scheduled-exports', 'storeExport')->name('admin.scheduled-exports.store');
            Route::put('scheduled-exports/{schedule}', 'updateExport')->name('admin.scheduled-exports.update');
            Route::post('scheduled-exports/{schedule}/send', 'sendExport')->middleware('throttle:10,1')->name('admin.scheduled-exports.send');
            Route::delete('scheduled-exports/{schedule}', 'destroyExport')->name('admin.scheduled-exports.destroy');
        });
        // Your Account area: My Profile (the dashboard: details, access, sign-ins, activity) and Change Password
        Route::controller(Backend\AccountController::class)->prefix('my')->name('admin.account.')->group(function () {
            Route::get('profile', 'profile')->name('profile');
            Route::put('profile', 'saveProfile')->name('profile.save');
            Route::get('password', 'password')->name('password');
            Route::put('password', 'savePassword')->name('password.save');
            Route::post('access/sign-out-others', 'signOutOthers')->name('sign-out-others');
            // One place you're signed in (Signed In On): see it, sign it out, block it, report it, end someone's Log in as
            Route::get('signed-in/{signIn}', 'device')->whereNumber('signIn')->name('device');
            Route::post('signed-in/{signIn}/sign-out', 'deviceSignOut')->whereNumber('signIn')->name('device.sign-out');
            Route::post('signed-in/{signIn}/block', 'deviceBlock')->whereNumber('signIn')->name('device.block');
            Route::post('signed-in/{signIn}/report', 'deviceReport')->whereNumber('signIn')->name('device.report');
            Route::delete('blocked/{block}', 'unblock')->name('unblock');
            Route::get('two-step', 'twoStep')->name('two-step');
            Route::post('two-step/start', 'twoStepStart')->name('two-step.start');
            Route::post('two-step/confirm', 'twoStepConfirm')->name('two-step.confirm');
            Route::post('two-step/backup-codes', 'twoStepNewCodes')->name('two-step.codes');
            Route::delete('two-step', 'twoStepOff')->name('two-step.off');
            Route::get('work', 'work')->name('work');
            Route::post('work/handoff', 'handoff')->name('handoff');
            Route::post('work/handoff/{note}/read', 'handoffRead')->name('handoff.read');
            Route::get('bookmarks', 'bookmarks')->name('bookmarks');
            Route::delete('bookmarks/{customer}', 'removeBookmark')->name('bookmarks.remove');
            Route::get('team', 'team')->name('team');
            Route::get('availability', 'availability')->name('availability');
            Route::put('availability', 'saveAvailability')->name('availability.save');
            Route::put('start-page', 'saveStartPage')->name('start-page.save');
            Route::put('signature', 'saveSignature')->name('signature.save');
            // Administrators: change your own access to one app or right (What You Can Open)
            Route::get('access/{perm}', 'accessEdit')->where('perm', '[a-z0-9_-]+')->name('access.edit');
            Route::put('access/{perm}', 'accessSave')->where('perm', '[a-z0-9_-]+')->name('access.save');
            Route::get('activity/{item}', 'activityShow')->whereNumber('item')->name('activity.show');
        });
        Route::prefix('my/coaching')->name('admin.coaching')->controller(Backend\CoachingController::class)->group(function () {
            Route::get('/', 'index');
            Route::get('{user}', 'show')->whereNumber('user')->name('.show');
            Route::post('{user}/notes', 'storeNote')->whereNumber('user')->name('.notes');
            Route::delete('notes/{note}', 'destroyNote')->name('.notes.destroy');
            Route::post('{user}/steps/{step}', 'step')->whereNumber('user')->where('step', '[a-z_]+')->name('.step');
        });
        Route::get('/', Backend\LauncherController::class)->name('admin.launcher');
        Route::get('policy-updates/{policy}', [Backend\Sheriff\StaffNoticeController::class, 'read'])->name('admin.policies.show');
        Route::post('policy-updates/{policy}/read', [Backend\Sheriff\StaffNoticeController::class, 'confirm'])->name('admin.policies.confirm');

        // Admin apps created from the launcher's "New Admin App" button
        Route::get('apps/create', [Backend\AppController::class, 'create'])->name('apps.create');
        Route::post('apps', [Backend\AppController::class, 'store'])->name('apps.store');
        Route::get('apps/{app}/edit', [Backend\AppController::class, 'edit'])->name('apps.edit');
        Route::put('apps/{app}', [Backend\AppController::class, 'update'])->name('apps.update');
        Route::delete('apps/{app}', [Backend\AppController::class, 'destroy'])->name('apps.destroy');

        // Corral — customer service
        Route::prefix('corral')->name('corral.')->middleware('app:corral')->group(function () {
            Route::get('/', [Backend\Corral\CustomerController::class, 'index'])->name('customers.index');
            Route::get('customers/{customer}', [Backend\Corral\CustomerController::class, 'show'])->name('customers.show');
            Route::patch('customers/{customer}/status', [Backend\Corral\CustomerController::class, 'updateStatus'])->name('customers.status');
            Route::post('customers/{customer}/bookmark', [Backend\Corral\CustomerController::class, 'bookmark'])->name('customers.bookmark');
            Route::post('customers/{customer}/notes', [Backend\Corral\CustomerController::class, 'addNote'])->name('customers.notes');
            Route::post('customers/{customer}/watch', [Backend\Corral\CustomerController::class, 'watch'])->name('customers.watch');
            Route::post('customers/{customer}/here', [Backend\Corral\CustomerController::class, 'here'])->name('customers.here');
            Route::post('notes/{note}/pin', [Backend\Corral\CustomerToolsController::class, 'pin'])->name('notes.pin');
            Route::get('notes', [Backend\Corral\CorralToolsController::class, 'notes'])->name('notes.search');
            Route::get('plan-expiry', [Backend\Corral\CorralToolsController::class, 'expiry'])->name('plan-expiry');
            Route::get('call-reasons', [Backend\Corral\DeskToolsController::class, 'callReasons'])->name('call-reasons');
            Route::controller(Backend\Corral\EnrollmentToolsController::class)->group(function () {
                Route::get('esiid-conflicts', 'conflicts')->name('esiid-conflicts');
                Route::post('esiid-holds', 'storeHold')->name('esiid-holds.store');
                Route::post('esiid-holds/{hold}/release', 'releaseHold')->name('esiid-holds.release');
                Route::get('meter-photos', 'photos')->name('meter-photos');
                Route::get('meter-photos/{photo}', 'photo')->name('meter-photos.show');
                Route::get('meter-photos/{photo}/image', 'image')->name('meter-photos.image');
                Route::post('meter-photos/{photo}', 'review')->name('meter-photos.review');
            });
            Route::get('signup-review', [Backend\Corral\SignupReviewController::class, 'index'])->name('signup-reviews');
            Route::post('signup-review/{review}', [Backend\Corral\SignupReviewController::class, 'decide'])->name('signup-reviews.decide');
            Route::get('bill-disputes', [Backend\Corral\DisputeController::class, 'index'])->name('disputes');
            Route::get('bill-disputes/{dispute}', [Backend\Corral\DisputeController::class, 'show'])->name('disputes.show');
            Route::post('bill-disputes/{dispute}', [Backend\Corral\DisputeController::class, 'resolve'])->name('disputes.resolve');
            Route::controller(Backend\Corral\ProgramsController::class)->group(function () {
                Route::get('closing-accounts', 'closing')->name('closing');
                Route::post('customers/{customer}/closing', 'closingMark')->name('customers.closing');
                Route::get('contract-letters', 'letters')->name('contract-letters');
                Route::post('contract-letters/print', 'printLetters')->name('contract-letters.print');
                Route::post('contract-letters/mailed', 'mailLetters')->name('contract-letters.mailed');
                Route::get('critical-care', 'criticalCare')->name('critical-care');
                Route::post('critical-care/{flag}', 'renewCriticalCare')->name('critical-care.renew');
                Route::get('crm/commissions', 'commissions')->name('crm.commissions');
                Route::post('crm/commissions/{partner}/paid', 'payCommission')->name('crm.commissions.pay');
            });
            Route::controller(Backend\Corral\DeskToolsController::class)->prefix('saved-notes')->name('saved-notes')->group(function () {
                Route::get('/', 'notes');
                Route::get('new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('{note}/edit', 'edit')->name('.edit');
                Route::put('{note}', 'update')->name('.update');
                Route::delete('{note}', 'destroy')->name('.destroy');
                Route::get('{note}/fill/{customer}', 'fill')->name('.fill');
            });
            Route::get('scorecards', [Backend\StaffToolsController::class, 'scorecards'])->name('scorecards');
            Route::get('scorecards/{user}', [Backend\StaffToolsController::class, 'scorecard'])->name('scorecards.show');
            Route::get('customers/{customer}/timeline', [Backend\Corral\CorralToolsController::class, 'timeline'])->name('customers.timeline');
            Route::get('customers/{customer}/combined-statement', [Backend\Corral\OpsToolsController::class, 'statement'])->name('customers.statement');
            Route::post('customers/bulk', [Backend\Corral\CorralToolsController::class, 'bulk'])->name('customers.bulk');
            Route::get('duplicates', [Backend\Corral\CorralToolsController::class, 'duplicates'])->name('duplicates');
            Route::get('do-not-call', [Backend\Corral\CorralToolsController::class, 'dnc'])->name('dnc');
            Route::post('do-not-call', [Backend\Corral\CorralToolsController::class, 'dncStore'])->name('dnc.store');
            Route::delete('do-not-call/{number}', [Backend\Corral\CorralToolsController::class, 'dncDestroy'])->name('dnc.destroy');
            Route::post('work-items/{item}/assign', [Backend\Corral\CorralToolsController::class, 'assign'])->name('queues.assign');
            Route::post('customers/{customer}/tags', [Backend\Corral\CustomerToolsController::class, 'addTag'])->name('customers.tags.add');
            Route::get('customers/{customer}/open-reason', [Backend\Corral\PrivacyController::class, 'reasonForm'])->name('customers.open-reason');
            Route::post('customers/{customer}/open-reason', [Backend\Corral\PrivacyController::class, 'giveReason'])->name('customers.open-reason.save');
            Route::post('customers/{customer}/records-hold', [Backend\Corral\PrivacyController::class, 'recordsHold'])->name('customers.records-hold');
            Route::post('customers/{customer}/caller-check', [Backend\Corral\PrivacyController::class, 'check'])->name('customers.caller-check');
            Route::post('customers/{customer}/attempts', [Backend\Corral\CustomerToolsController::class, 'attempt'])->name('customers.attempts');
            Route::delete('tags/{tag}', [Backend\Corral\CustomerToolsController::class, 'removeTag'])->name('tags.remove');
            Route::post('saved-searches', [Backend\Corral\CustomerToolsController::class, 'saveSearch'])->name('searches.store');
            Route::delete('saved-searches/{search}', [Backend\Corral\CustomerToolsController::class, 'deleteSearch'])->name('searches.destroy');
            Route::post('payments/{payment}/reverse', [Backend\Corral\CustomerController::class, 'reversePayment'])->name('payments.reverse');
            Route::get('history/{item}', [Backend\HistoryController::class, 'show'])->name('history.show');
            // The original data item pages: corral/data/item/{id}/{Model} (config/items.php)
            Route::controller(Backend\Corral\ItemController::class)->where(['id' => '[0-9]+', 'model' => '\w+_model'])->group(function () {
                Route::get('data/item/{id}/{model}', 'show')->name('items.show');
                Route::get('data/edit/{id}/{model}', 'edit')->name('items.edit');
                Route::put('data/edit/{id}/{model}', 'update')->name('items.update');
                Route::delete('data/delete/{id}/{model}', 'destroy')->name('items.destroy');
                Route::post('data/act/{id}/{model}/{action}', 'act')->middleware('throttle:30,1')->name('items.act');
            });
            Route::get('customers/{customer}/ticket', [Backend\HistoryController::class, 'ticket'])->name('customers.ticket');
            Route::get('customers/{customer}/logs/{log}', [Backend\HistoryController::class, 'log'])->name('customers.log');
            Route::get('customers/{customer}/bills/{bill}/ticket', [Backend\HistoryController::class, 'billTicket'])->name('customers.bill-ticket');
            Route::get('customers/{customer}/bills/{bill}/why', [Backend\Corral\CustomerController::class, 'billWhy'])->name('customers.bill-why');

            // Account page sections
            Route::get('customers/{customer}/actions/{action}', [Backend\Corral\AccountController::class, 'actionForm'])->name('customers.action');
            Route::post('customers/{customer}/actions/{action}', [Backend\Corral\AccountController::class, 'runAction'])->name('customers.action.run');
            // Lead Approvals: Friends & Family changes asked for by someone who isn't a Lead
            Route::post('customers/{customer}/actions/{action}/request', [Backend\Corral\ApprovalController::class, 'requestAction'])->name('customers.action.request');
            Route::post('ledger/{entry}/request-delete', [Backend\Corral\ApprovalController::class, 'requestLedgerDelete'])->name('ledger.request-delete');
            Route::get('lead-approvals', [Backend\Corral\ApprovalController::class, 'index'])->name('approvals');
            Route::get('lead-approvals/{approval}', [Backend\Corral\ApprovalController::class, 'show'])->name('approvals.show');
            Route::post('lead-approvals/{approval}/approve', [Backend\Corral\ApprovalController::class, 'approve'])->name('approvals.approve');
            Route::post('lead-approvals/{approval}/deny', [Backend\Corral\ApprovalController::class, 'deny'])->name('approvals.deny');
            Route::get('customers/{customer}/panel-log/{panel}', [Backend\Corral\PanelLogController::class, 'show'])->name('customers.panel-log');
            Route::post('customers/{customer}/flags', [Backend\Corral\AccountController::class, 'addFlag'])->name('customers.flags.add');
            Route::delete('flags/{flag}', [Backend\Corral\AccountController::class, 'removeFlag'])->name('flags.remove');
            Route::post('customers/{customer}/products', [Backend\Corral\AccountController::class, 'addProduct'])->name('customers.products.add');
            Route::delete('products/{product}', [Backend\Corral\AccountController::class, 'removeProduct'])->name('products.remove');
            Route::delete('ledger/{entry}', [Backend\Corral\AccountController::class, 'deleteLedger'])->name('ledger.delete');
            Route::post('payment-methods/{method}/autopay', [Backend\Corral\AccountController::class, 'setAutopay'])->name('methods.autopay');
            Route::delete('payment-methods/{method}', [Backend\Corral\AccountController::class, 'removeMethod'])->name('methods.remove');
            Route::post('customers/{customer}/files', [Backend\Corral\AccountController::class, 'uploadFile'])->name('customers.files.upload');
            Route::get('missed-calls', [Backend\Corral\CallFloorController::class, 'missed'])->name('missed-calls');
            Route::get('wrap-up-time', [Backend\Corral\CallFloorController::class, 'wrapUp'])->name('wrap-up');
            Route::post('customers/{customer}/unlock-login', [Backend\Corral\AccountController::class, 'unlockLogin'])->name('customers.unlock-login');
            Route::patch('customers/{customer}/preferred-name', [Backend\Corral\AccountController::class, 'preferredName'])->name('customers.preferred-name');
            Route::post('customers/{customer}/text-pay-link', [Backend\Corral\AccountController::class, 'textPayLink'])->name('customers.text-pay-link');
            Route::get('customers/{customer}/summary', [Backend\Corral\AccountController::class, 'summary'])->name('customers.summary');
            Route::get('files/{file}', [Backend\Corral\AccountController::class, 'downloadFile'])->name('files.download');
            Route::get('files/{file}/page', [Backend\Corral\CustomerFileController::class, 'show'])->name('files.show');
            Route::get('files/{file}/pdf', [Backend\Corral\CustomerFileController::class, 'pdf'])->name('files.pdf');
            Route::post('files/{file}/regenerate', [Backend\Corral\CustomerFileController::class, 'regenerate'])->middleware('throttle:30,1')->name('files.regenerate');
            Route::get('files/{file}/print', [Backend\Corral\CustomerFileController::class, 'print'])->name('files.print');
            Route::post('files/{file}/send', [Backend\Corral\CustomerFileController::class, 'send'])->middleware('throttle:20,1')->name('files.send');
            Route::patch('customers/{customer}/marketing', [Backend\Corral\AccountController::class, 'updateMarketing'])->name('customers.marketing');
            Route::get('customers/{customer}/stars', [Backend\Corral\AccountController::class, 'stars'])->name('customers.stars');
            Route::post('customers/{customer}/stars', [Backend\Corral\AccountController::class, 'redeem'])->name('customers.stars.redeem');
            Route::post('customers/{customer}/stars/recalculate', [Backend\Corral\AccountController::class, 'recalculateStars'])->name('customers.stars.recalculate');
            Route::post('customers/{customer}/queues', [Backend\Corral\AccountController::class, 'addQueue'])->name('customers.queues.add');
            Route::patch('queue-logs/{log}', [Backend\Corral\AccountController::class, 'moveQueue'])->name('queues.move');
            Route::post('plan-terms/{term}', [Backend\Corral\AccountController::class, 'planTermAction'])->name('plan-terms.action');
            Route::patch('addresses/{address}', [Backend\Corral\AccountController::class, 'updateAddress'])->name('addresses.update');
            Route::post('ercot/{tx}', [Backend\Corral\AccountController::class, 'ercotAction'])->name('ercot.action');
            Route::get('customers/{customer}/contact-log', [Backend\Corral\AccountController::class, 'contactLog'])->name('customers.contact-log');
            Route::post('customers/{customer}/contact-log/marketing', [Backend\Corral\AccountController::class, 'toggleMarketing'])->name('customers.marketing-toggle');
            Route::get('customers/{customer}/view-log', [Backend\Corral\AccountController::class, 'viewLog'])->name('customers.view-log');
            Route::get('customers/{customer}/api-log', [Backend\Corral\AccountController::class, 'apiLog'])->name('customers.api-log');
            // Products: the website Shop's products, its orders, and ordering for a customer by phone
            Route::controller(Backend\Corral\ShopController::class)->group(function () {
                Route::get('products', 'index')->name('shop.index');
                Route::get('products/new', 'form')->name('shop.create');
                Route::post('products', 'save')->name('shop.store');
                Route::get('products/orders', 'orders')->name('shop.orders');
                Route::get('products/sales', 'sales')->name('shop.sales');
                Route::get('products/bundles', 'bundles')->name('shop.bundles');
                Route::get('products/bundles/new', 'bundleForm')->name('shop.bundles.create');
                Route::post('products/bundles', 'saveBundle')->name('shop.bundles.store');
                Route::get('products/bundles/{bundle}/edit', 'bundleForm')->whereNumber('bundle')->name('shop.bundles.edit');
                Route::put('products/bundles/{bundle}', 'saveBundle')->whereNumber('bundle')->name('shop.bundles.update');
                Route::get('products/orders/{order}', 'order')->name('shop.orders.show');
                Route::patch('products/orders/{order}', 'updateOrder')->name('shop.orders.update');
                Route::get('products/orders/{order}/invoice', 'invoice')->name('shop.orders.invoice');
                Route::get('products/{product}', 'show')->whereNumber('product')->name('shop.show');
                Route::get('products/{product}/edit', 'form')->whereNumber('product')->name('shop.edit');
                Route::put('products/{product}', 'save')->whereNumber('product')->name('shop.update');
                Route::get('customers/{customer}/order-products', 'orderForm')->name('customers.shop');
                Route::post('customers/{customer}/order-products', 'placeOrder')->middleware('throttle:20,1')->name('customers.shop.place');
                Route::post('customers/{customer}/order-products/cart-link', 'cartLink')->middleware('throttle:20,1')->name('customers.shop.cart-link');
            });
            Route::get('api-calls/{call}', [Backend\ApiCallController::class, 'show'])->name('api-calls.show');
            // CRM: pipeline, leads, follow-ups, brokers and partners
            Route::controller(Backend\Corral\CrmController::class)->prefix('crm')->name('crm.')->group(function () {
                Route::get('/', 'pipeline')->name('pipeline');
                Route::get('leads', 'leads')->name('leads');
                Route::get('leads/new', 'createLead')->name('leads.create');
                Route::post('leads', 'saveLead')->name('leads.store');
                Route::get('leads/{lead}', 'showLead')->name('leads.show');
                Route::get('leads/{lead}/edit', 'editLead')->name('leads.edit');
                Route::put('leads/{lead}', 'saveLead')->name('leads.update');
                Route::post('leads/{lead}/stage', 'moveStage')->name('leads.stage');
                Route::post('leads/{lead}/activities', 'logActivity')->name('leads.activity');
                Route::get('follow-ups', 'tasks')->name('tasks');
                Route::post('follow-ups/{activity}', 'completeTask')->name('tasks.complete');
                Route::get('partners', 'partners')->name('partners');
                Route::get('partners/new', 'createPartner')->name('partners.create');
                Route::post('partners', 'savePartner')->name('partners.store');
                Route::get('partners/{partner}', 'showPartner')->name('partners.show');
                Route::get('partners/{partner}/edit', 'editPartner')->name('partners.edit');
                Route::put('partners/{partner}', 'savePartner')->name('partners.update');
                Route::post('partners/{partner}/activities', 'logPartnerActivity')->name('partners.activity');
            });
            Route::get('esiid', [Backend\Corral\EsiidController::class, 'index'])->name('esiid');
            Route::get('orders/create', [Backend\Corral\OrderController::class, 'create'])->name('orders.create');
            Route::get('orders/create-biz', [Backend\Corral\OrderController::class, 'createBiz'])->name('orders.create-biz');
            Route::post('orders', [Backend\Corral\OrderController::class, 'store'])->name('orders.store');
            Route::get('sms', [Backend\Corral\SmsController::class, 'index'])->name('sms');
            Route::get('sms/new', [Backend\Corral\SmsController::class, 'create'])->name('sms.create');
            Route::get('sms/{message}', [Backend\Corral\SmsController::class, 'show'])->whereNumber('message')->name('sms.show');
            Route::get('calls', [Backend\Corral\CallController::class, 'index'])->name('calls');
            Route::get('bounced-bills', [Backend\Corral\OpsToolsController::class, 'bouncedBills'])->name('bounced-bills');
            Route::get('wrong-utility-area', [Backend\Corral\OpsToolsController::class, 'areaMismatches'])->name('area-mismatches');
            Route::post('customers/{customer}/bills/{bill}/resend', [Backend\Corral\OpsToolsController::class, 'resendBill'])->name('customers.bill-resend');
            Route::get('service-orders', [Backend\Corral\OpsToolsController::class, 'serviceOrders'])->name('service-orders');
            Route::get('rising-bills', [Backend\Corral\OpsToolsController::class, 'risingBills'])->name('rising-bills');
            Route::get('fee-answers', [Backend\Corral\BillingDeskController::class, 'feeAnswers'])->name('fee-answers');
            Route::post('fee-answers', [Backend\Corral\BillingDeskController::class, 'storeFeeAnswer'])->name('fee-answers.store');
            Route::put('fee-answers/{answer}', [Backend\Corral\BillingDeskController::class, 'storeFeeAnswer'])->name('fee-answers.update');
            Route::delete('fee-answers/{answer}', [Backend\Corral\BillingDeskController::class, 'destroyFeeAnswer'])->name('fee-answers.destroy');
            Route::get('failed-payments', [Backend\Corral\BillingDeskController::class, 'failedPayments'])->name('failed-payments');
            Route::get('coworker-accounts', [Backend\Corral\BillingDeskController::class, 'coworkerViews'])->name('coworker-views');
            Route::post('failed-payments/{payment}', [Backend\Corral\BillingDeskController::class, 'followUp'])->name('failed-payments.follow-up');
            Route::post('customers/{customer}/hardship/end', [Backend\Corral\BillingDeskController::class, 'endHardship'])->name('customers.hardship-end');
            Route::get('bulk-notes', [Backend\Corral\FloorToolsController::class, 'bulkNotes'])->name('bulk-notes');
            Route::post('bulk-notes', [Backend\Corral\FloorToolsController::class, 'storeBulkNotes'])->name('bulk-notes.store');
            Route::get('live-board', [Backend\Corral\FloorToolsController::class, 'liveBoard'])->name('live-board');
            Route::get('queue-forecast', [Backend\Corral\QueueForecastController::class, 'index'])->name('queue-forecast');
            Route::get('save-offers', [Backend\Corral\FloorToolsController::class, 'saveOffers'])->name('save-offers');
            Route::post('save-offers', [Backend\Corral\FloorToolsController::class, 'storeSaveOffer'])->name('save-offers.store');
            Route::put('save-offers/{offer}', [Backend\Corral\FloorToolsController::class, 'storeSaveOffer'])->name('save-offers.update');
            Route::post('customers/{customer}/save-attempt', [Backend\Corral\FloorToolsController::class, 'attempt'])->name('customers.save-attempt');
            Route::get('call-reviews', [Backend\Corral\CallReviewController::class, 'index'])->name('call-reviews');
            Route::get('scoring-checks', [Backend\Corral\CalibrationController::class, 'index'])->name('calibrations');
            Route::post('scoring-checks', [Backend\Corral\CalibrationController::class, 'store'])->name('calibrations.store');
            Route::get('scoring-checks/{calibration}', [Backend\Corral\CalibrationController::class, 'show'])->name('calibrations.show');
            Route::post('scoring-checks/{calibration}/score', [Backend\Corral\CalibrationController::class, 'score'])->name('calibrations.score');
            Route::post('scoring-checks/{calibration}/close', [Backend\Corral\CalibrationController::class, 'close'])->name('calibrations.close');
            Route::get('export-approvals', [Backend\Corral\ExportApprovalController::class, 'index'])->name('export-approvals');
            Route::post('export-approvals/{run}', [Backend\Corral\ExportApprovalController::class, 'decide'])->name('export-approvals.decide');
            Route::get('rejected-orders', [Backend\Corral\RejectionController::class, 'index'])->name('rejections');
            Route::post('customers/{customer}/rejections', [Backend\Corral\RejectionController::class, 'store'])->name('rejections.store');
            Route::post('rejected-orders/{rejection}', [Backend\Corral\RejectionController::class, 'resolve'])->name('rejections.resolve');
            Route::get('estate-accounts', [Backend\Corral\EstateController::class, 'index'])->name('estates');
            Route::put('customers/{customer}/estate', [Backend\Corral\EstateController::class, 'save'])->name('estates.save');
            Route::delete('customers/{customer}/estate', [Backend\Corral\EstateController::class, 'destroy'])->name('estates.destroy');
            Route::get('weekly-kpis', [Backend\Corral\CallReviewController::class, 'kpis'])->name('kpis');
            Route::post('calls/{call}/review', [Backend\Corral\CallReviewController::class, 'store'])->name('calls.review');
            Route::get('payment-plans', [Backend\Corral\PaymentPlanController::class, 'index'])->name('payment-plans');
            Route::get('payment-plans/{plan}', [Backend\Corral\PaymentPlanController::class, 'show'])->name('payment-plans.show');
            Route::post('payment-plan-installments/{installment}/paid', [Backend\Corral\PaymentPlanController::class, 'markPaid'])->name('payment-plans.paid');
            Route::get('sms-replies', [Backend\Corral\SmsReplyController::class, 'index'])->name('sms-replies');
            Route::post('sms-replies', [Backend\Corral\SmsReplyController::class, 'store'])->name('sms-replies.store');
            Route::put('sms-replies/{reply}', [Backend\Corral\SmsReplyController::class, 'update'])->name('sms-replies.update');
            Route::delete('sms-replies/{reply}', [Backend\Corral\SmsReplyController::class, 'destroy'])->name('sms-replies.destroy');
            Route::get('call-backs', [Backend\Corral\CallbackController::class, 'index'])->name('callbacks');
            Route::put('call-backs/{callback}', [Backend\Corral\CallbackController::class, 'update'])->name('callbacks.update');
            Route::post('call-backs/{callback}/claim', [Backend\Corral\CallbackController::class, 'claim'])->name('callbacks.claim');
            Route::get('contacts/new', [Backend\Corral\ContactController::class, 'create'])->name('contacts.create');
            Route::post('contacts', [Backend\Corral\ContactController::class, 'store'])->name('contacts.store');
            Route::post('contacts/{type}/{id}/resolution', [Backend\Corral\ContactController::class, 'resolution'])->whereIn('type', ['call', 'contact', 'message'])->whereNumber('id')->name('contacts.resolution');
            Route::get('calls/{call}/transcript', [Backend\Corral\CallController::class, 'transcript'])->name('calls.transcript');
            Route::post('sms', [Backend\Corral\SmsController::class, 'send'])->middleware('throttle:30,1')->name('sms.send');
            Route::get('ercot', [Backend\Corral\ErcotController::class, 'index'])->name('ercot');
            Route::get('queues', [Backend\Corral\QueueController::class, 'index'])->name('queues.index');
            Route::get('queues/{queue}', [Backend\Corral\QueueController::class, 'show'])->name('queues.show');
            Route::post('work-items/{item}/resolve', [Backend\Corral\QueueController::class, 'resolve'])->name('queues.resolve');
        });

        // Website pages, plan groups and plans: Lando's screens, which Astro's menu also has.
        // Registered under each app's own URL and route names so neither links into the other.
        $websiteScreens = function () {
            Route::resource('plans', Backend\Lando\PlanController::class)->except(['show', 'destroy']);
            Route::resource('groups', Backend\Lando\PlanGroupController::class)->except(['show', 'destroy']);
            Route::post('groups/{group}/plans', [Backend\Lando\PlanGroupController::class, 'attach'])->name('groups.attach');
            Route::delete('groups/{group}/plans/{plan}', [Backend\Lando\PlanGroupController::class, 'detach'])->name('groups.detach');
        };

        // Reference data tables, each listed in the app that owns it (config admin.reference_tables)
        $dataTables = function () {
            Route::get('data/{table}', [Backend\Sheriff\SystemController::class, 'table'])->name('data.show');
            Route::put('data/{table}', [Backend\Sheriff\SystemController::class, 'updateTable'])->name('data.update');
        };

        // Lando — website: dashboard, pages, page templates, content blocks
        Route::prefix('lando')->name('lando.')->middleware('app:lando')->group(function () use ($dataTables) {
            Route::get('website-checks', [Backend\Lando\WebsiteCheckController::class, 'index'])->name('website-checks');
            Route::post('website-checks', [Backend\Lando\WebsiteCheckController::class, 'run'])->name('website-checks.run');
            Route::get('help-articles', [Backend\Lando\HelpArticleController::class, 'index'])->name('help-articles');
            Route::post('help-articles/run', [Backend\Lando\HelpArticleController::class, 'run'])->name('help-articles.run');
            Route::get('help-articles/runs/{run}/download', [Backend\Lando\HelpArticleController::class, 'download'])->name('help-articles.download');
            Route::post('help-articles/issues/{item}/draft', [Backend\Lando\HelpArticleController::class, 'draft'])->name('help-articles.draft');
            Route::post('help-articles/issues/{item}/dismiss', [Backend\Lando\HelpArticleController::class, 'dismiss'])->name('help-articles.dismiss');
            Route::post('help-articles/pages/{page}/reviewed', [Backend\Lando\HelpArticleController::class, 'reviewed'])->name('help-articles.reviewed');
            Route::get('styles', [Backend\Lando\StyleController::class, 'index'])->name('styles');
            // Site: dashboard (Lando's home), health, visitors, blocked IPs and areas
            Route::get('/', [Backend\Lando\DashboardController::class, 'dashboard'])->name('dashboard');
            Route::get('health', [Backend\Lando\DashboardController::class, 'health'])->name('health');
            Route::get('visitors', [Backend\Lando\DashboardController::class, 'visitors'])->name('visitors');
            Route::get('maintenance', [Backend\Lando\SiteNoticeController::class, 'maintenance'])->name('maintenance');
            Route::post('maintenance', [Backend\Lando\SiteNoticeController::class, 'maintenanceOn'])->name('maintenance.on');
            Route::post('maintenance/{window}/off', [Backend\Lando\SiteNoticeController::class, 'maintenanceOff'])->name('maintenance.off');
            Route::get('article-ratings', [Backend\Lando\SiteNoticeController::class, 'ratings'])->name('ratings');
            Route::get('outage-banner', [Backend\Lando\SiteNoticeController::class, 'index'])->name('notice');
            Route::get('outage-history', [Backend\Lando\SiteNoticeController::class, 'history'])->name('outages');
            Route::post('outage-banner', [Backend\Lando\SiteNoticeController::class, 'store'])->name('notice.store');
            Route::post('outage-banner/{notice}/off', [Backend\Lando\SiteNoticeController::class, 'end'])->name('notice.end');
            Route::get('cookie-consents', [Backend\Lando\ConsentController::class, 'index'])->name('consents');
            Route::get('cookie-consents/{consent}', [Backend\Lando\ConsentController::class, 'show'])->whereNumber('consent')->name('consents.show');
            foreach (['ips', 'areas'] as $kind) {
                Route::controller(Backend\Lando\BlockedController::class)->prefix('blocked-'.$kind)->name('blocked.'.$kind)->group(function () {
                    Route::get('/', 'index');
                    Route::get('new', 'create')->name('.create');
                    Route::post('/', 'store')->name('.store');
                    Route::get('{block}/edit', 'edit')->name('.edit');
                    Route::put('{block}', 'update')->name('.update');
                    Route::post('{block}/toggle', 'toggle')->name('.toggle');
                    Route::delete('{block}', 'destroy')->name('.destroy');
                });
            }
            Route::get('pages/{page}/activity', [Backend\Lando\PageController::class, 'activity'])->name('pages.activity');
            Route::resource('pages', Backend\Lando\PageController::class)->except('show');
            Route::post('pages/{page}/components', [Backend\Lando\PageController::class, 'addComponent'])->name('pages.components.store');
            Route::post('page-components/{component}/move', [Backend\Lando\PageController::class, 'moveComponent'])->name('pages.components.move');
            Route::patch('page-components/{component}', [Backend\Lando\PageController::class, 'updateComponent'])->name('pages.components.update');
            Route::delete('page-components/{component}', [Backend\Lando\PageController::class, 'removeComponent'])->name('pages.components.destroy');
            Route::post('sitemap', [Backend\Lando\PageController::class, 'sitemap'])->name('pages.sitemap');
            Route::resource('templates', Backend\Lando\TemplateController::class)->except(['show', 'destroy']);
            Route::resource('blocks', Backend\Lando\BlockController::class)->except(['show']);
            Route::get('block-categories/new', [Backend\Lando\BlockController::class, 'categoryForm'])->name('blocks.categories.create');
            Route::post('block-categories', [Backend\Lando\BlockController::class, 'addCategory'])->name('blocks.categories.store');
            $dataTables();
        });

        // Astro — pricing modifiers
        Route::prefix('astro')->name('astro.')->middleware('app:astro')->group(function () use ($websiteScreens, $dataTables) {
            Route::get('/', fn () => redirect()->route('astro.plans.index'));
            Route::get('rates', [Backend\Lando\RateController::class, 'index'])->name('rates.index');
            Route::get('rates/edit', [Backend\Lando\RateController::class, 'edit'])->name('rates.edit');
            Route::put('rates', [Backend\Lando\RateController::class, 'update'])->name('rates.update');
            Route::post('rates/imports', [Backend\Astro\RateImportController::class, 'store'])->middleware('throttle:20,1')->name('rates.imports.store');
            Route::get('rates/imports/template', [Backend\Astro\RateImportController::class, 'template'])->name('rates.imports.template');
            Route::get('rates/imports/{import}', [Backend\Astro\RateImportController::class, 'show'])->name('rates.imports.show');
            Route::post('rates/imports/{import}/confirm', [Backend\Astro\RateImportController::class, 'confirm'])->name('rates.imports.confirm');
            Route::post('rates/imports/{import}/discard', [Backend\Astro\RateImportController::class, 'discard'])->name('rates.imports.discard');
            Route::get('fees', [Backend\Lando\FeeController::class, 'index'])->name('fees.index');
            Route::get('efl-check', [Backend\Lando\EflPriceController::class, 'index'])->name('efl.index');
            Route::get('rate-change-notices', [Backend\Lando\RateNoticeController::class, 'index'])->name('rate-notices');
            Route::post('rate-change-notices/delivery', [Backend\Lando\RateNoticeController::class, 'sendDelivery'])->middleware('throttle:5,1')->name('rate-notices.delivery');
            Route::get('efl-check/{plan}/{market}', [Backend\Lando\EflPriceController::class, 'edit'])->name('efl.edit');
            Route::put('efl-check/{plan}/{market}', [Backend\Lando\EflPriceController::class, 'update'])->name('efl.update');
            Route::put('fees', [Backend\Lando\FeeController::class, 'update'])->name('fees.update');
            $dataTables();
            Route::get('terms', [Backend\Astro\PricingController::class, 'terms'])->name('terms.edit');
            Route::put('terms', [Backend\Astro\PricingController::class, 'updateTerms'])->name('terms.update');
            Route::get('etfs', [Backend\Astro\PricingController::class, 'etfs'])->name('etfs.edit');
            Route::put('etfs', [Backend\Astro\PricingController::class, 'updateEtfs'])->name('etfs.update');
            Route::get('products', [Backend\Astro\PricingController::class, 'products'])->name('products.index');
            Route::put('products', [Backend\Astro\PricingController::class, 'updateProducts'])->name('products.update');
            Route::get('products/new', [Backend\Astro\PricingController::class, 'productForm'])->name('products.create');
            Route::post('products', [Backend\Astro\PricingController::class, 'saveProduct'])->name('products.store');
            Route::get('products/{product}/edit', [Backend\Astro\PricingController::class, 'productForm'])->name('products.edit');
            Route::put('products/{product}', [Backend\Astro\PricingController::class, 'saveProduct'])->name('products.save');
            Route::get('modifiers/products', [Backend\Astro\PricingController::class, 'modifierProducts'])->name('modifiers.products');
            Route::put('modifiers/products', [Backend\Astro\PricingController::class, 'updateModifierProducts'])->name('modifiers.products.update');
            $websiteScreens(); // Website → Pages, Groups and Plans → Plans, New Plan, at /admin/astro/…
            Route::get('uploads/byop', [Backend\Astro\PricingController::class, 'byopUpload'])->name('byop.upload');
            Route::post('uploads/byop', [Backend\Astro\PricingController::class, 'byopImport'])->name('byop.import');
        });

        // Ranger — support tickets customers open from My Account; team; approval ratings
        Route::prefix('ranger')->name('ranger.')->middleware('app:ranger')->group(function () {
            Route::get('/', [Backend\Ranger\TicketController::class, 'dashboard'])->name('dashboard');
            Route::get('tickets', [Backend\Ranger\TicketController::class, 'index'])->name('tickets');
            Route::get('tickets/{ticket}', [Backend\Ranger\TicketController::class, 'show'])->name('tickets.show');
            Route::post('tickets/{ticket}/reply', [Backend\Ranger\TicketController::class, 'reply'])->middleware('throttle:60,1')->name('tickets.reply');
            Route::post('tickets/{ticket}/lock', [Backend\Ranger\TicketController::class, 'lock'])->name('tickets.lock');
            Route::patch('tickets/{ticket}', [Backend\Ranger\TicketController::class, 'update'])->name('tickets.update');
            Route::get('auto-tags', [Backend\Ranger\AutoTagController::class, 'index'])->name('auto-tags');
            Route::post('auto-tags', [Backend\Ranger\AutoTagController::class, 'store'])->name('auto-tags.store');
            Route::put('auto-tags/{rule}', [Backend\Ranger\AutoTagController::class, 'update'])->name('auto-tags.update');
            Route::delete('auto-tags/{rule}', [Backend\Ranger\AutoTagController::class, 'destroy'])->name('auto-tags.destroy');
            Route::get('bad-ratings', [Backend\Ranger\BadRatingController::class, 'index'])->name('bad-ratings');
            Route::post('bad-ratings/{followup}', [Backend\Ranger\BadRatingController::class, 'resolve'])->name('bad-ratings.resolve');
            Route::get('article-suggestions', [Backend\Ranger\TicketController::class, 'suggest'])->name('tickets.suggest');
            Route::post('tickets/{ticket}/take-over', [Backend\Ranger\TicketController::class, 'takeOver'])->name('tickets.take-over');
            Route::post('tickets/{ticket}/join', [Backend\Ranger\TicketController::class, 'join'])->name('tickets.join');
            Route::post('tickets/{ticket}/leave', [Backend\Ranger\TicketController::class, 'leave'])->name('tickets.leave');
            Route::post('tickets/{ticket}/notes', [Backend\Ranger\TicketController::class, 'addNote'])->name('tickets.notes');
            Route::post('tickets/{ticket}/ask-manager', [Backend\Ranger\TicketController::class, 'askManager'])->name('tickets.ask-manager');
            Route::get('tickets/{ticket}/files/{attachment}', [Backend\Ranger\TicketController::class, 'attachment'])->whereNumber('attachment')->name('tickets.attachment');
            Route::patch('tickets/{ticket}/files/{attachment}/description', [Backend\Ranger\TicketController::class, 'describeAttachment'])->whereNumber('attachment')->name('tickets.attachment.describe');
            Route::get('tickets/{ticket}/files/{attachment}/file', [Backend\Ranger\TicketController::class, 'attachmentFile'])->whereNumber('attachment')->name('tickets.attachment.file');
            Route::post('tickets/{ticket}/cancel-manager', [Backend\Ranger\TicketController::class, 'cancelManager'])->name('tickets.cancel-manager');
            Route::get('macros', [Backend\Ranger\MacroController::class, 'index'])->name('macros');
            Route::post('macros', [Backend\Ranger\MacroController::class, 'store'])->name('macros.store');
            Route::put('macros/{macro}', [Backend\Ranger\MacroController::class, 'store'])->name('macros.update');
            Route::delete('macros/{macro}', [Backend\Ranger\MacroController::class, 'destroy'])->name('macros.destroy');
            Route::get('team', [Backend\Ranger\TeamController::class, 'index'])->name('team');
            Route::get('team/add', [Backend\Ranger\TeamController::class, 'create'])->name('team.create');
            Route::get('team/{agent}', [Backend\Ranger\TeamController::class, 'show'])->whereNumber('agent')->name('team.show');
            Route::post('team', [Backend\Ranger\TeamController::class, 'store'])->name('team.store');
            Route::patch('team/{agent}', [Backend\Ranger\TeamController::class, 'update'])->name('team.update');
            Route::get('satisfaction', [Backend\Ranger\TeamController::class, 'satisfaction'])->name('satisfaction');
            // Website contact-form messages (moved here from Corral)
            Route::get('messages', [Backend\Corral\MessageController::class, 'index'])->name('messages.index');
            Route::post('messages/{message}/handled', [Backend\Corral\MessageController::class, 'handled'])->name('messages.handled');
            Route::get('messages/{message}', [Backend\Corral\MessageController::class, 'show'])->name('messages.show');
            Route::post('messages/{message}/reply', [Backend\Corral\MessageController::class, 'reply'])->name('messages.reply');
            Route::get('employees', [Backend\Ranger\TeamController::class, 'people'])->name('people');
            Route::get('employees/{user}', [Backend\Ranger\TeamController::class, 'person'])->whereNumber('user')->name('people.show');
        });

        // Walker — files & reporting: report runs by status, report library, file folders, ETL feeds
        Route::prefix('walker')->name('walker.')->middleware('app:walker')->group(function () {
            Route::get('/', [Backend\Walker\ReportController::class, 'home'])->name('home');
            Route::get('runs/{run}', [Backend\Walker\ReportController::class, 'show'])->name('runs.show');
            Route::post('runs/{run}/rerun', [Backend\Walker\ReportController::class, 'rerun'])->name('runs.rerun');
            Route::get('runs/{run}/download', [Backend\Walker\ReportController::class, 'download'])->name('runs.download');
            // Customer service reports (Orders, Notes, Phonecalls), moved here from Corral
            Route::get('activity/orders', [Backend\Corral\ReportController::class, 'orders'])->name('activity.orders');
            Route::get('activity/download/{run}', [Backend\Corral\ReportController::class, 'download'])->name('activity.download');
            Route::get('activity/notes', [Backend\Corral\ReportController::class, 'notes'])->name('activity.notes');
            Route::get('activity/phonecalls', [Backend\Corral\ReportController::class, 'phonecalls'])->name('activity.phonecalls');
            Route::get('reports', [Backend\Walker\ReportController::class, 'index'])->name('reports.index');
            Route::get('saved-reports', [Backend\Walker\ReportController::class, 'saved'])->name('saved');
            Route::post('saved-reports', [Backend\Walker\ReportController::class, 'saveReport'])->name('saved.store');
            Route::get('saved-reports/{saved}', [Backend\Walker\ReportController::class, 'savedShow'])->whereNumber('saved')->name('saved.show');
            Route::post('saved-reports/{saved}/run', [Backend\Walker\ReportController::class, 'runSaved'])->whereNumber('saved')->name('saved.run');
            Route::delete('saved-reports/{saved}', [Backend\Walker\ReportController::class, 'deleteSaved'])->whereNumber('saved')->name('saved.destroy');
            Route::post('saved-reports/{saved}/subscribe', [Backend\Walker\ReportController::class, 'subscribe'])->whereNumber('saved')->name('saved.subscribe');
            Route::get('reports/{key}', [Backend\Walker\ReportController::class, 'report'])->name('reports.show');
            Route::post('reports/{key}', [Backend\Walker\ReportController::class, 'run'])->name('reports.run');
            Route::get('uploads', [Backend\Walker\UploadController::class, 'index'])->name('uploads.index');
            Route::get('files/{folder}', [Backend\Walker\UploadController::class, 'index'])->name('folder');
            Route::get('etl', [Backend\Walker\EtlController::class, 'index'])->name('etl');
            Route::get('etl/{feed}', [Backend\Walker\EtlController::class, 'show'])->name('etl.show');
            Route::post('reports/{key}/columns', [Backend\Walker\ReportController::class, 'saveColumns'])->name('reports.columns');
            Route::get('uploads/new', [Backend\Walker\UploadController::class, 'create'])->name('uploads.create');
            Route::post('uploads', [Backend\Walker\UploadController::class, 'store'])->name('uploads.store');
            Route::get('uploads/{upload}', [Backend\Walker\UploadController::class, 'show'])->name('uploads.show');
            Route::get('uploads/{upload}/download', [Backend\Walker\UploadController::class, 'download'])->name('uploads.download');
            Route::get('uploads/{upload}/view', [Backend\Walker\UploadController::class, 'view'])->name('uploads.view');
            Route::patch('uploads/{upload}', [Backend\Walker\UploadController::class, 'update'])->name('uploads.update');
            Route::delete('uploads/{upload}', [Backend\Walker\UploadController::class, 'destroy'])->name('uploads.destroy');
        });

        // Caboose — MSIDs (sales channels) and promo codes, moved here from Rodeo
        Route::prefix('caboose')->name('caboose.')->middleware('app:caboose')->controller(Backend\Rodeo\MarketingController::class)->group(function () {
            Route::get('channels', 'channels')->name('channels');
            Route::post('channels', 'saveChannel')->name('channels.save');
            Route::get('channels/new', 'channelForm')->name('channels.create');
            Route::get('channels/{channel}/edit', 'channelForm')->name('channels.edit');
            Route::get('promos/new', 'promoForm')->name('promos.create');
            Route::get('promos/{promo}/edit', 'promoForm')->name('promos.edit');
            Route::post('promos', 'savePromo')->name('promos.save');
        });

        // Caboose — finance
        Route::prefix('caboose')->name('caboose.')->middleware('app:caboose')->controller(Backend\Caboose\FinanceController::class)->group(function () use ($dataTables) {
            $dataTables();
            Route::get('/', 'dashboard')->name('dashboard');
            Route::get('payments', 'payments')->name('payments');
            Route::get('payments/new', 'paymentForm')->name('payments.create');
            Route::post('payments', 'recordPayment')->name('payments.record');
            Route::post('payments/{payment}/reverse', 'reverse')->name('payments.reverse');
            Route::get('credits-debits', 'ledger')->name('ledger');
            Route::get('credits-debits/{entry}', 'ledgerShow')->name('ledger.show');
            Route::post('credits-debits/{entry}', 'decideLedger')->name('ledger.decide');
            Route::get('refunds', 'refunds')->name('refunds');
            Route::get('refunds/new', 'refundForm')->name('refunds.create');
            Route::post('refunds', 'requestRefund')->name('refunds.request');
            Route::get('refunds/{refund}', 'refundShow')->name('refunds.show');
            Route::post('refunds/{refund}', 'decideRefund')->name('refunds.decide');
            Route::get('deposits', 'deposits')->name('deposits');
            Route::post('deposits/{customer}/refund', [Backend\Caboose\BadDebtController::class, 'depositRefund'])->name('deposits.refund');
            Route::get('bad-debt', [Backend\Caboose\BadDebtController::class, 'index'])->name('bad-debt');
            Route::get('low-income', [Backend\Caboose\LowIncomeController::class, 'index'])->name('low-income');
            Route::get('paperless', [Backend\Caboose\DisconnectHoldController::class, 'paperless'])->name('paperless');
            Route::get('money-audit', [Backend\Caboose\MoneyAuditController::class, 'index'])->name('money-audit');
            Route::get('daily-cash', [Backend\Caboose\CashReportController::class, 'index'])->name('cash');
            Route::get('unmatched-payments', [Backend\Caboose\UnmatchedPaymentController::class, 'index'])->name('unmatched');
            Route::post('unmatched-payments', [Backend\Caboose\UnmatchedPaymentController::class, 'store'])->name('unmatched.store');
            Route::post('unmatched-payments/{payment}', [Backend\Caboose\UnmatchedPaymentController::class, 'resolve'])->name('unmatched.resolve');
            Route::get('bill-check', [Backend\Caboose\BillCheckController::class, 'index'])->name('bill-check');
            Route::post('bill-check', [Backend\Caboose\BillCheckController::class, 'start'])->name('bill-check.start');
            Route::post('bill-check/{check}/bills/{bill}', [Backend\Caboose\BillCheckController::class, 'mark'])->name('bill-check.mark');
            Route::post('bill-check/{check}/decide', [Backend\Caboose\BillCheckController::class, 'decide'])->name('bill-check.decide');
            Route::get('deposit-interest', [Backend\Caboose\DepositInterestController::class, 'index'])->name('deposit-interest');
            Route::get('deposit-interest/export', [Backend\Caboose\DepositInterestController::class, 'export'])->name('deposit-interest.export');
            Route::post('deposit-interest/credited', [Backend\Caboose\DepositInterestController::class, 'credited'])->name('deposit-interest.credited');
            Route::get('late-fees', [Backend\Caboose\LateFeeController::class, 'index'])->name('late-fees');
            Route::get('late-fees/skips.csv', [Backend\Caboose\LateFeeController::class, 'export'])->name('late-fees.export');
            Route::post('late-fees/{customer}/skip', [Backend\Caboose\LateFeeController::class, 'skip'])->name('late-fees.skip');
            Route::post('daily-cash/email', [Backend\Caboose\CashReportController::class, 'subscribe'])->name('cash.subscribe');
            Route::get('early-cancels', [Backend\Caboose\SourceRoiController::class, 'earlyCancels'])->name('early-cancels');
            Route::get('source-roi', [Backend\Caboose\SourceRoiController::class, 'index'])->name('source-roi');
            Route::post('source-roi/spend', [Backend\Caboose\SourceRoiController::class, 'saveSpend'])->name('source-roi.spend');
            Route::controller(Backend\Caboose\DisconnectHoldController::class)->prefix('disconnect-holds')->name('holds')->group(function () {
                Route::get('/', 'index');
                Route::get('new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('{hold}/edit', 'edit')->name('.edit');
                Route::put('{hold}', 'update')->name('.update');
                Route::delete('{hold}', 'destroy')->name('.destroy');
            });
            Route::post('bad-debt', [Backend\Caboose\BadDebtController::class, 'decide'])->name('bad-debt.decide');
            Route::get('bad-debt/collections-file', [Backend\Caboose\BadDebtController::class, 'file'])->name('bad-debt.file');
            Route::get('aging', 'aging')->name('aging');
            Route::get('journal', 'journal')->name('journal');
        });

        // Bounty — rewards
        Route::prefix('bounty')->name('bounty.')->middleware('app:bounty')->controller(Backend\Bounty\RewardsController::class)->group(function () use ($dataTables) {
            $dataTables();
            Route::get('/', 'dashboard')->name('dashboard');
            Route::get('offers', 'offers')->name('offers');
            Route::put('offers', 'saveOffers')->name('offers.save');
            Route::get('rules', 'rules')->name('rules');
            Route::put('rules', 'saveRules')->name('rules.save');
            Route::post('award', 'award')->name('award');
            Route::get('redemptions', 'redemptions')->name('redemptions');
            Route::post('redemptions/{entry}', 'fulfil')->name('fulfil');
            Route::get('members', 'members')->name('members');
            Route::post('members/{customer}', 'adjust')->name('adjust');
            Route::get('drawing', 'drawing')->name('drawing');
            Route::get('drawing/draw', 'drawForm')->name('drawing.draw');
            Route::post('drawing', 'draw')->name('draw');
            Route::get('winners', 'winners')->name('winners');
            Route::get('winners/{winner}', 'winner')->whereNumber('winner')->name('winners.show');
            Route::delete('winners/{winner}', 'removeWinner')->whereNumber('winner')->name('winners.destroy');
        });

        // Rodeo — marketing
        Route::prefix('rodeo')->name('rodeo.')->middleware('app:rodeo')->controller(Backend\Rodeo\MarketingController::class)->group(function () {
            Route::get('/', 'dashboard')->name('dashboard');
            Route::get('campaigns', 'campaigns')->name('campaigns');
            Route::get('campaigns/new', 'campaignForm')->name('campaigns.create');
            Route::get('campaigns/count', 'campaignCount')->name('campaigns.count');
            Route::post('campaigns', 'saveCampaign')->name('campaigns.store');
            Route::get('campaigns/{campaign}', 'campaignForm')->name('campaigns.edit');
            Route::put('campaigns/{campaign}', 'saveCampaign')->name('campaigns.update');
            Route::post('campaigns/{campaign}/send', 'sendCampaign')->name('campaigns.send');
            Route::post('campaigns/{campaign}/schedule', 'scheduleCampaign')->name('campaigns.schedule');
            Route::post('campaigns/{campaign}/unschedule', 'unscheduleCampaign')->name('campaigns.unschedule');
            Route::post('campaigns/{campaign}/duplicate', 'duplicateCampaign')->name('campaigns.duplicate');
            Route::get('campaigns/{campaign}/heatmap', [Backend\Rodeo\HeatmapController::class, 'campaign'])->name('campaigns.heatmap');
            Route::get('templates/{template}/heatmap', [Backend\Rodeo\HeatmapController::class, 'template'])->name('templates.heatmap');
            Route::get('headers-footers', [Backend\Rodeo\EmailPartController::class, 'index'])->name('parts');
            Route::get('headers-footers/new', [Backend\Rodeo\EmailPartController::class, 'form'])->name('parts.create');
            Route::post('headers-footers', [Backend\Rodeo\EmailPartController::class, 'save'])->name('parts.store');
            Route::get('headers-footers/{part}', [Backend\Rodeo\EmailPartController::class, 'form'])->name('parts.edit');
            Route::put('headers-footers/{part}', [Backend\Rodeo\EmailPartController::class, 'save'])->name('parts.update');
            Route::delete('headers-footers/{part}', [Backend\Rodeo\EmailPartController::class, 'destroy'])->name('parts.destroy');
            // PDFs: letter and notice templates, made into PDFs for an account
            Route::controller(Backend\Rodeo\PdfTemplateController::class)->prefix('pdfs')->group(function () {
                Route::get('/', 'index')->name('pdfs');
                Route::get('new', 'form')->name('pdfs.create');
                Route::post('/', 'save')->name('pdfs.store');
                Route::get('made', 'generated')->name('pdfs.generated');
                Route::get('made/{generation}', 'generatedShow')->name('pdfs.generated.show');
                Route::get('made/{generation}/pdf', 'generatedPdf')->name('pdfs.generated.pdf');
                Route::get('{template}', 'form')->whereNumber('template')->name('pdfs.edit');
                Route::put('{template}', 'save')->whereNumber('template')->name('pdfs.update');
                Route::delete('{template}', 'destroy')->whereNumber('template')->name('pdfs.destroy');
                Route::post('{template}/make', 'generate')->whereNumber('template')->middleware('throttle:30,1')->name('pdfs.generate');
            });
            Route::post('pdfs/{template}/test', [Backend\Rodeo\PdfTemplateController::class, 'sendTest'])->whereNumber('template')->middleware('throttle:20,1')->name('pdfs.test');
            Route::get('pdf-headers-footers', [Backend\Rodeo\PdfPartController::class, 'index'])->name('pdf-parts');
            Route::get('pdf-headers-footers/new', [Backend\Rodeo\PdfPartController::class, 'form'])->name('pdf-parts.create');
            Route::post('pdf-headers-footers', [Backend\Rodeo\PdfPartController::class, 'save'])->name('pdf-parts.store');
            Route::get('pdf-headers-footers/{part}', [Backend\Rodeo\PdfPartController::class, 'form'])->whereNumber('part')->name('pdf-parts.edit');
            Route::put('pdf-headers-footers/{part}', [Backend\Rodeo\PdfPartController::class, 'save'])->whereNumber('part')->name('pdf-parts.update');
            Route::delete('pdf-headers-footers/{part}', [Backend\Rodeo\PdfPartController::class, 'destroy'])->whereNumber('part')->name('pdf-parts.destroy');
            Route::get('templates', 'templates')->name('templates');
            Route::get('templates/new', 'templateForm')->name('templates.create');
            Route::post('templates', 'saveTemplate')->name('templates.store');
            Route::get('templates/{template}', 'templateForm')->name('templates.edit');
            Route::put('templates/{template}', 'saveTemplate')->name('templates.update');
            Route::controller(Backend\Rodeo\TemplateTestController::class)->prefix('templates/{template}/test')->name('templates.test')->group(function () {
                Route::get('/', 'show');
                Route::post('/', 'send')->middleware('throttle:20,1')->name('.send');
                Route::get('recipients', 'recipientsPreview')->name('.recipients');
                Route::get('preview', 'preview')->name('.preview');
                Route::post('{send}/again', 'again')->middleware('throttle:20,1')->name('.again');
            });
            Route::controller(Backend\Rodeo\EmailController::class)->prefix('emails')->name('emails')->group(function () {
                Route::get('/', 'overview');
                Route::get('sent', 'sent')->name('.sent');
                Route::get('sent/{email}', 'show')->name('.sent.show');
                Route::get('categories', 'categories')->name('.categories');
                Route::get('categories/new', 'categoryForm')->name('.categories.create');
                Route::get('categories/{category}/edit', 'categoryForm')->name('.categories.edit');
                Route::post('categories', 'saveCategory')->name('.categories.store');
                Route::put('categories/{category}', 'saveCategory')->name('.categories.update');
                Route::delete('categories/{category}', 'deleteCategory')->name('.categories.destroy');
                Route::get('suppressions', 'suppressions')->name('.suppressions');
                Route::get('unsubscribe-reasons', 'optOuts')->name('.opt-outs');
                Route::get('suppressions/new', 'suppressionForm')->name('.suppressions.create');
                Route::post('suppressions', 'saveSuppression')->name('.suppressions.store');
                Route::delete('suppressions/{suppression}', 'deleteSuppression')->name('.suppressions.destroy');
            });
            Route::get('survey-emails', [Backend\Rodeo\SurveyEmailController::class, 'index'])->name('survey-emails');
            Route::get('leaving-reasons', [Backend\Rodeo\CustomerController::class, 'leaveReasons'])->name('leave-reasons');
            Route::get('weather-notices', [Backend\Rodeo\CustomerController::class, 'weather'])->name('weather');
            Route::post('weather-notices', [Backend\Rodeo\CustomerController::class, 'sendWeather'])->middleware('throttle:5,1')->name('weather.send');
            Route::get('bill-messages', [Backend\Rodeo\BillMessageController::class, 'index'])->name('bill-messages');
            Route::post('bill-messages', [Backend\Rodeo\BillMessageController::class, 'store'])->name('bill-messages.store');
            Route::put('bill-messages/{message}', [Backend\Rodeo\BillMessageController::class, 'store'])->name('bill-messages.update');
            Route::delete('bill-messages/{message}', [Backend\Rodeo\BillMessageController::class, 'destroy'])->name('bill-messages.destroy');
            Route::get('peak-days', [Backend\Rodeo\PeakDayController::class, 'index'])->name('peak-days');
            Route::post('peak-days', [Backend\Rodeo\PeakDayController::class, 'store'])->name('peak-days.store');
            Route::post('peak-days/{peakDay}/send', [Backend\Rodeo\PeakDayController::class, 'send'])->middleware('throttle:5,1')->name('peak-days.send');
            Route::delete('peak-days/{peakDay}', [Backend\Rodeo\PeakDayController::class, 'destroy'])->name('peak-days.destroy');
            Route::get('referrals', [Backend\Rodeo\CustomerController::class, 'referrals'])->name('referrals');
            Route::get('unfinished-sign-ups', [Backend\Rodeo\CustomerController::class, 'signups'])->name('signups');
            Route::get('sign-up-drop-off', [Backend\Rodeo\LandingController::class, 'dropoff'])->name('dropoff');
            Route::get('landing-pages', [Backend\Rodeo\LandingController::class, 'index'])->name('landings');
            Route::post('landing-pages', [Backend\Rodeo\LandingController::class, 'store'])->name('landings.store');
            Route::put('landing-pages/{landing}', [Backend\Rodeo\LandingController::class, 'update'])->name('landings.update');
            Route::get('win-back-emails', [Backend\Rodeo\CustomerController::class, 'winBack'])->name('win-back');
            Route::put('win-back-emails/{offer}', [Backend\Rodeo\CustomerController::class, 'saveWinBack'])->name('win-back.save');
            Route::post('survey-emails/send', [Backend\Rodeo\SurveyEmailController::class, 'send'])->middleware('throttle:5,1')->name('survey-emails.send');
            Route::controller(Backend\Rodeo\SurveyController::class)->prefix('surveys')->name('surveys')->group(function () {
                Route::get('/', 'index');
                Route::get('new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('responses', 'responses')->name('.responses');
                Route::get('trends', 'trends')->name('.trends');
                Route::get('responses/{response}', 'response')->name('.responses.show');
                Route::get('bank', 'bank')->name('.bank');
                Route::get('bank/new', 'bankForm')->name('.bank.create');
                Route::get('bank/{question}/edit', 'bankForm')->name('.bank.edit');
                Route::post('bank', 'saveBank')->name('.bank.store');
                Route::put('bank/{question}', 'saveBank')->name('.bank.update');
                Route::delete('bank/{question}', 'deleteBank')->name('.bank.destroy');
                Route::get('answer-sets', 'answers')->name('.answers');
                Route::get('answer-sets/new', 'answerForm')->name('.answers.create');
                Route::get('answer-sets/{set}/edit', 'answerForm')->name('.answers.edit');
                Route::post('answer-sets', 'saveAnswerSet')->name('.answers.store');
                Route::put('answer-sets/{set}', 'saveAnswerSet')->name('.answers.update');
                Route::delete('answer-sets/{set}', 'deleteAnswerSet')->name('.answers.destroy');
                Route::get('categories', 'categories')->name('.categories');
                Route::get('categories/new', 'categoryForm')->name('.categories.create');
                Route::get('categories/{category}/edit', 'categoryForm')->name('.categories.edit');
                Route::post('categories', 'saveCategory')->name('.categories.store');
                Route::put('categories/{category}', 'saveCategory')->name('.categories.update');
                Route::delete('categories/{category}', 'deleteCategory')->name('.categories.destroy');
                Route::get('{survey}', 'edit')->name('.edit');
                Route::put('{survey}', 'update')->name('.update');
                Route::delete('{survey}', 'destroy')->name('.destroy');
                Route::post('{survey}/copy', 'copy')->name('.copy');
                Route::get('{survey}/results', 'results')->name('.results');
                Route::get('{survey}/export', 'export')->name('.export');
            });
        });

        // Deputy — AI agents
        Route::prefix('deputy')->name('deputy.')->middleware('app:deputy')->controller(Backend\Deputy\DeputyController::class)->group(function () {
            Route::get('/', 'dashboard')->name('dashboard');
            Route::get('conversations', 'conversations')->name('conversations');
            Route::get('conversations/{conversation}', 'conversation')->name('conversations.show');
            Route::post('conversations/{conversation}/take-over', 'takeOver')->name('conversations.take');
            Route::post('conversations/{conversation}/reply', 'reply')->middleware('throttle:60,1')->name('conversations.reply');
            Route::post('conversations/{conversation}/hand-back', 'handBack')->name('conversations.handback');
            Route::post('conversations/{conversation}/close', 'close')->name('conversations.close');
            Route::post('conversations/{id}/resolution', 'resolution')->whereNumber('id')->name('conversations.resolution');
            Route::post('conversations/{conversation}/call', 'call')->middleware('throttle:20,1')->name('conversations.call');
            Route::get('agents', 'agents')->name('agents');
            Route::get('agents/new', 'agentForm')->name('agents.create');
            Route::post('agents', 'saveAgent')->name('agents.store');
            Route::get('agents/{agent}/edit', 'agentForm')->name('agents.edit');
            Route::put('agents/{agent}', 'saveAgent')->name('agents.update');
            Route::get('agents/{agent}/test', 'testForm')->name('agents.test');
            Route::post('agents/{agent}/test', 'runTest')->middleware('throttle:10,1')->name('agents.test.run');
            Route::get('models', 'models')->name('models');
            Route::get('models/new', 'modelForm')->name('models.create');
            Route::post('models', 'saveModel')->name('models.store');
            Route::get('models/{model}/edit', 'modelForm')->name('models.edit');
            Route::put('models/{model}', 'saveModel')->name('models.update');
            Route::post('models/{model}/check', 'checkModel')->middleware('throttle:20,1')->name('models.check');
        });

        // Sheriff — users, roles, integrations, jobs, reference data
        Route::prefix('sheriff')->name('sheriff.')->middleware('app:sheriff')->group(function () {
            Route::get('/', fn () => redirect()->route('sheriff.users.index'));
            Route::get('heartbeat', [Backend\Sheriff\HeartbeatController::class, 'index'])->name('heartbeat');
            Route::post('heartbeat/check', [Backend\Sheriff\HeartbeatController::class, 'check'])->middleware('throttle:10,1')->name('heartbeat.check');
            Route::get('heartbeat/checks', [Backend\Sheriff\HeartbeatController::class, 'checks'])->name('heartbeat.checks');
            Route::get('heartbeat/log', [Backend\Sheriff\HeartbeatController::class, 'log'])->name('heartbeat.log');
            Route::get('heartbeat/checks/{key}', [Backend\Sheriff\HeartbeatController::class, 'show'])->where('key', '[a-z_]+')->name('heartbeat.show');
            Route::post('heartbeat/checks/{key}/{action}', [Backend\Sheriff\HeartbeatController::class, 'control'])->where(['key' => '[a-z_]+', 'action' => '[a-z_]+'])->middleware('throttle:30,1')->name('heartbeat.control');
            Route::get('users', [Backend\Sheriff\UserController::class, 'index'])->name('users.index');
            Route::post('users', [Backend\Sheriff\UserController::class, 'store'])->name('users.store');
            Route::get('users/new', [Backend\Sheriff\UserController::class, 'create'])->name('users.create');
            Route::get('users/{user}', [Backend\Sheriff\UserController::class, 'show'])->name('users.show');
            Route::post('users/{user}/log-in-as', [Backend\Sheriff\UserController::class, 'logInAs'])->name('users.login-as');
            Route::delete('users/{user}/two-step', [Backend\Sheriff\UserController::class, 'twoStepOff'])->name('users.two-step-off');
            Route::put('users/{user}/ip-anywhere', [Backend\Sheriff\AllowedIpController::class, 'anywhere'])->name('users.ip-anywhere');
            Route::get('allowed-ips', [Backend\Sheriff\AllowedIpController::class, 'index'])->name('allowed-ips');
            Route::get('feature-switches', [Backend\Sheriff\FeatureSwitchController::class, 'index'])->name('features');
            Route::get('on-call', [Backend\Sheriff\StaffNoticeController::class, 'onCall'])->name('on-call');
            Route::post('on-call', [Backend\Sheriff\StaffNoticeController::class, 'storeShift'])->name('on-call.store');
            Route::delete('on-call/{shift}', [Backend\Sheriff\StaffNoticeController::class, 'destroyShift'])->name('on-call.destroy');
            Route::get('policy-updates', [Backend\Sheriff\StaffNoticeController::class, 'policies'])->name('policies');
            Route::post('policy-updates', [Backend\Sheriff\StaffNoticeController::class, 'storePolicy'])->name('policies.store');
            Route::get('policy-updates/{policy}', [Backend\Sheriff\StaffNoticeController::class, 'policy'])->name('policies.show');
            Route::put('feature-switches/{key}', [Backend\Sheriff\FeatureSwitchController::class, 'update'])->where('key', '[a-z_]+')->name('features.update');
            Route::get('settings-history', [Backend\Sheriff\FeatureSwitchController::class, 'history'])->name('settings-history');
            Route::get('export-log', [Backend\Sheriff\AllowedIpController::class, 'exports'])->name('export-log');
            Route::get('shared-sign-ins', [Backend\StaffToolsController::class, 'sharedLogins'])->name('shared-logins');
            Route::get('unused-accounts', [Backend\StaffToolsController::class, 'unusedStaff'])->name('unused-staff');
            Route::post('unused-accounts/turn-off', [Backend\StaffToolsController::class, 'turnOffUnused'])->name('unused-staff.off');
            Route::get('holidays', [Backend\Sheriff\HolidayController::class, 'index'])->name('holidays');
            Route::post('holidays', [Backend\Sheriff\HolidayController::class, 'store'])->name('holidays.store');
            Route::put('holidays/{holiday}', [Backend\Sheriff\HolidayController::class, 'update'])->name('holidays.update');
            Route::delete('holidays/{holiday}', [Backend\Sheriff\HolidayController::class, 'destroy'])->name('holidays.destroy');
            Route::post('allowed-ips', [Backend\Sheriff\AllowedIpController::class, 'store'])->name('allowed-ips.store');
            Route::delete('allowed-ips/{allowedIp}', [Backend\Sheriff\AllowedIpController::class, 'destroy'])->name('allowed-ips.destroy');
            Route::get('users/{user}/edit', [Backend\Sheriff\UserController::class, 'edit'])->name('users.edit');
            Route::patch('users/{user}', [Backend\Sheriff\UserController::class, 'update'])->name('users.update');
            Route::get('users/{user}/history', [Backend\HistoryController::class, 'user'])->name('users.history');
            Route::get('history/{item}', [Backend\HistoryController::class, 'show'])->name('history.show');
            Route::get('roles', [Backend\Sheriff\RoleController::class, 'index'])->name('roles.index');
            Route::get('timeline', [Backend\Sheriff\TimelineController::class, 'index'])->name('timeline');
            Route::controller(Backend\Sheriff\AutomationController::class)->prefix('automations')->name('automations')->group(function () {
                Route::get('/', 'index');
                Route::get('new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('{agent}', 'show')->name('.show');
                Route::get('{agent}/edit', 'edit')->name('.edit');
                Route::put('{agent}', 'update')->name('.update');
                Route::post('{agent}/toggle', 'toggle')->name('.toggle');
            });
            Route::put('roles', [Backend\Sheriff\RoleController::class, 'update'])->name('roles.update');
            Route::get('integrations', [Backend\Sheriff\SystemController::class, 'integrations'])->name('integrations.index');
            Route::get('integrations/{integration}', [Backend\Sheriff\SystemController::class, 'integration'])->name('integrations.show');
            Route::get('slow-pages', [Backend\Sheriff\SlowPageController::class, 'index'])->name('slow-pages');
            Route::get('cached-tables', [Backend\Sheriff\CacheController::class, 'index'])->name('cache');
            Route::get('cached-tables/{snapshot}', [Backend\Sheriff\CacheController::class, 'show'])->name('cache.show');
            Route::get('integrations/{integration}/configure', [Backend\Sheriff\IntegrationConfigController::class, 'show'])->name('integrations.configure');
            Route::post('integrations/{integration}/configure', [Backend\Sheriff\IntegrationConfigController::class, 'upload'])->middleware('throttle:20,1')->name('integrations.upload');
            Route::post('integrations/test-all', [Backend\Sheriff\IntegrationConfigController::class, 'testAll'])->middleware('throttle:6,1')->name('integrations.test-all');
            Route::post('integrations/{integration}/test', [Backend\Sheriff\IntegrationConfigController::class, 'test'])->middleware('throttle:20,1')->name('integrations.test');
            Route::get('sitemap', [Backend\Sheriff\SystemController::class, 'sitemap'])->name('sitemap');
            Route::post('sitemap', [Backend\Lando\PageController::class, 'sitemap'])->name('sitemap.run');
            Route::resource('markets', Backend\Lando\MarketController::class)->except(['show', 'destroy']);
            Route::get('jobs', [Backend\Sheriff\SystemController::class, 'jobs'])->name('jobs.index');
            Route::post('jobs/run', [Backend\Sheriff\SystemController::class, 'runJob'])->name('jobs.run');
            Route::get('jobs/runs/{run}', [Backend\Sheriff\SystemController::class, 'jobRun'])->name('jobs.show');
            Route::get('api-calls/{call}', [Backend\ApiCallController::class, 'show'])->name('api-calls.show');
        });

        // A custom app's home page, e.g. /admin/marketing (built-in app routes above take priority)
        Route::get('{appKey}', [Backend\AppController::class, 'show'])->where('appKey', '[a-z0-9][a-z0-9-]*')->name('custom.show');
    });
});

// Record pages for table rows without a page of their own (config/records.php), inside each app
Route::prefix('admin')->middleware(['auth:web', EnforceUserBlocks::class, EnforceAccountSecurity::class, LogExports::class, CacheAdminTables::class])->group(function () {
    foreach (array_keys(config('admin.apps')) as $app) {
        Route::prefix($app)->name($app.'.')->middleware('app:'.$app)->group(function () {
            Route::get('records/{type}/{id}', [Backend\RecordController::class, 'show'])->where(['type' => '[a-z_]+', 'id' => '[0-9]+'])->name('records.show');
        });
    }
});

/*
|--------------------------------------------------------------------------
| Website pages built in Lando
|--------------------------------------------------------------------------
| Anything not matched above (and not a file in public/) is looked up as a
| page on the site for this host name. Kept last so it never shadows a route.
*/
Route::get('amp/{path}', [SitePageController::class, 'amp'])->where('path', '.*')->name('site.amp');
Route::get('{path}', [SitePageController::class, 'show'])->where('path', '.*')->name('site.page');

// The phone system: calls nobody answered (token in PHONE_HOOK_TOKEN)
Route::post('hooks/phone/missed', [PhoneHookController::class, 'missed'])->middleware('throttle:120,1')->name('hooks.phone.missed');
