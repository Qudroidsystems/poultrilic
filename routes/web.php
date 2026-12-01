<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\FlockController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SalePaymentController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\BiodataController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\WeekEntryController;
use App\Http\Controllers\DailyEntryController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PoultryController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\LivestockTypeController;
use App\Http\Controllers\LivestockController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\LandController;
use App\Http\Controllers\CropSetupController;
use App\Http\Controllers\CropSeasonController;
use App\Http\Controllers\DiaryController;
use App\Http\Controllers\HarvestController;
use App\Http\Controllers\ProduceController;
use App\Http\Controllers\CropMoneyController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\GoodsReceiptController;
use App\Http\Controllers\SupplierBillController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\AccountsController;
use App\Http\Controllers\SprayController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\FeedMillController;
use App\Http\Controllers\StandingOrderController;
use App\Http\Controllers\ProducePriceController;

// The farm's public website (switch it off in Website › Settings and "/" opens the sign-in page).
Route::get('/', [\App\Http\Controllers\Website\SiteController::class, 'home'])->name('site.home');
Route::redirect('/website', '/', 301)->name('websiteHome');
// Public lot page reached from the QR code on a crate or tray label
Route::get('/t/{token}', [\App\Http\Controllers\TraceController::class, 'show'])->where('token', '[a-z0-9]{6,16}')->name('trace.show');
require __DIR__ . '/website.php';


Auth::routes(['register' => config('poultrilic.allow_registration', true), 'verify' => true]);
Route::get('/home', fn () => redirect(\App\Support\Landing::for(auth()->user())))->middleware('auth')->name('home');
Route::view('/welcome', 'auth.pending')->middleware('auth')->name('account.pending');

Route::group(['middleware' => ['auth']], function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    //Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
    Route::get('/dashboard/export', [DashboardController::class, 'export'])->name('dashboard.export');

    Route::post('roles/bulk-remove-users', [RoleController::class, 'bulkRemoveUsers'])->name('roles.bulkremoveusers');
    Route::get('roles/{role}/users', [RoleController::class, 'getRoleUsers'])->name('roles.users');
    Route::resource('roles', RoleController::class);
    Route::post('users/{user}/reset-link', [UserController::class, 'sendResetLink'])->name('users.reset-link');
    Route::resource('users', UserController::class);
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::get('/users/{user}/overview', [UserController::class, 'overview'])->name('users.overview');
    Route::get('/users/roles', [UserController::class, 'roles']);
    Route::resource('permissions', PermissionController::class);


    Route::resource('biodata', BiodataController::class);
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::post('/update-info', [BiodataController::class, 'updateProfile'])->name('update-info');
        Route::post('/update-avatar', [BiodataController::class, 'updateAvatar'])->name('update-avatar');
        Route::post('/update-email', [BiodataController::class, 'ajaxemailupdate'])->name('update-email');
        Route::post('/update-password', [BiodataController::class, 'ajaxpasswordupdate'])->name('update-password');
    });
    Route::get('/overview/{id}', [OverviewController::class, 'show'])->name('user.overview');
    Route::get('/settings/{id}', [BiodataController::class, 'show'])->name('user.settings');

    Route::get('/adduser/{id}', [RoleController::class, 'adduser'])->name('roles.adduser');
    Route::post('/updateuserrole', [RoleController::class, 'updateuserrole'])->name('roles.updateuserrole');
    Route::delete('roles/removeuserrole/{userid}/{roleid}', [RoleController::class, 'removeuserrole'])->name('roles.removeuserrole');

    Route::resource('flocks', FlockController::class)->except(['create', 'show', 'edit']);

    Route::resource('expenses', ExpenseController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::resource('customers', CustomerController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::get('customers/{customer}/statement', [CustomerController::class, 'statement'])->name('customers.statement');

    // Suppliers and purchasing
    Route::get('purchases', [PurchaseOrderController::class, 'index'])->name('purchases.index');
    Route::get('purchases/orders/create', [PurchaseOrderController::class, 'create'])->name('purchases.orders.create');
    Route::post('purchases/orders', [PurchaseOrderController::class, 'store'])->name('purchases.orders.store');
    Route::get('purchases/orders/{order}', [PurchaseOrderController::class, 'show'])->name('purchases.orders.show');
    Route::get('purchases/orders/{order}/edit', [PurchaseOrderController::class, 'edit'])->name('purchases.orders.edit');
    Route::put('purchases/orders/{order}', [PurchaseOrderController::class, 'update'])->name('purchases.orders.update');
    Route::post('purchases/orders/{order}/place', [PurchaseOrderController::class, 'place'])->name('purchases.orders.place');
    Route::post('purchases/orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchases.orders.cancel');
    Route::post('purchases/orders/{order}/close', [PurchaseOrderController::class, 'close'])->name('purchases.orders.close');
    Route::get('purchases/orders/{order}/pdf', [PurchaseOrderController::class, 'pdf'])->name('purchases.orders.pdf');
    Route::get('purchases/receipts', [GoodsReceiptController::class, 'index'])->name('purchases.receipts.index');
    Route::get('purchases/receipts/create', [GoodsReceiptController::class, 'create'])->name('purchases.receipts.create');
    Route::post('purchases/receipts', [GoodsReceiptController::class, 'store'])->name('purchases.receipts.store');
    Route::get('purchases/receipts/{receipt}', [GoodsReceiptController::class, 'show'])->name('purchases.receipts.show');
    Route::get('purchases/bills', [SupplierBillController::class, 'index'])->name('purchases.bills.index');
    Route::get('purchases/bills/create', [SupplierBillController::class, 'create'])->name('purchases.bills.create');
    Route::post('purchases/bills', [SupplierBillController::class, 'store'])->name('purchases.bills.store');
    Route::get('purchases/bills/{bill}', [SupplierBillController::class, 'show'])->name('purchases.bills.show');
    Route::get('purchases/bills/{bill}/edit', [SupplierBillController::class, 'edit'])->name('purchases.bills.edit');
    Route::put('purchases/bills/{bill}', [SupplierBillController::class, 'update'])->name('purchases.bills.update');
    Route::post('purchases/bills/{bill}/post', [SupplierBillController::class, 'post'])->name('purchases.bills.post');
    Route::post('purchases/bills/{bill}/void', [SupplierBillController::class, 'void'])->name('purchases.bills.void');
    Route::post('purchases/bills/{bill}/advance', [SupplierBillController::class, 'applyAdvance'])->name('purchases.bills.advance');
    Route::post('suppliers/{supplier}/payments', [SupplierBillController::class, 'pay'])->name('suppliers.payments.store');
    Route::delete('supplier-payments/{payment}', [SupplierBillController::class, 'destroyPayment'])->name('suppliers.payments.destroy');
    Route::resource('suppliers', SupplierController::class)->only(['index', 'store', 'show', 'update', 'destroy']);

    // Accounts (double-entry books)
    Route::get('accounts', [AccountsController::class, 'index'])->name('accounts.index');
    Route::get('accounts/chart', [AccountsController::class, 'chart'])->name('accounts.chart');
    Route::post('accounts/chart', [AccountsController::class, 'storeAccount'])->name('accounts.chart.store');
    Route::put('accounts/chart/{account}', [AccountsController::class, 'updateAccount'])->name('accounts.chart.update');
    Route::get('accounts/ledger/{account}', [AccountsController::class, 'ledger'])->name('accounts.ledger');
    Route::get('accounts/journals', [AccountsController::class, 'journals'])->name('accounts.journals');
    Route::get('accounts/journals/create', [AccountsController::class, 'createJournal'])->name('accounts.journals.create');
    Route::post('accounts/journals', [AccountsController::class, 'storeJournal'])->name('accounts.journals.store');
    Route::get('accounts/journals/{entry}', [AccountsController::class, 'journal'])->name('accounts.journal');
    Route::post('accounts/journals/{entry}/reverse', [AccountsController::class, 'reverse'])->name('accounts.journals.reverse');
    Route::get('accounts/trial-balance', [AccountsController::class, 'trialBalance'])->name('accounts.trial-balance');
    Route::get('accounts/profit-and-loss', [AccountsController::class, 'profitLoss'])->name('accounts.profit-loss');
    Route::get('accounts/balance-sheet', [AccountsController::class, 'balanceSheet'])->name('accounts.balance-sheet');
    Route::post('accounts/lock', [AccountsController::class, 'lock'])->name('accounts.lock');
    Route::post('accounts/resync', [AccountsController::class, 'resync'])->name('accounts.resync');

    // Input store
    Route::get('store', [StoreController::class, 'index'])->name('store.index');
    Route::post('store/items', [StoreController::class, 'storeItem'])->name('store.items.store');
    Route::put('store/items/{item}', [StoreController::class, 'updateItem'])->name('store.items.update');
    Route::get('store/items/{item}', [StoreController::class, 'show'])->name('store.show');
    Route::post('store/issue', [StoreController::class, 'issue'])->name('store.issue');
    Route::post('store/items/{item}/count', [StoreController::class, 'count'])->name('store.count');
    Route::post('store/batches/{batch}/write-off', [StoreController::class, 'writeOff'])->name('store.write-off');

    // Customer orders for farm produce (wholesale and retail)
    Route::get('orders/standing', [StandingOrderController::class, 'index'])->name('orders.standing.index');
    Route::post('orders/standing', [StandingOrderController::class, 'store'])->name('orders.standing.store');
    Route::post('orders/standing/run', [StandingOrderController::class, 'run'])->name('orders.standing.run');
    Route::put('orders/standing/{standing}', [StandingOrderController::class, 'update'])->name('orders.standing.update');
    Route::delete('orders/standing/{standing}', [StandingOrderController::class, 'destroy'])->name('orders.standing.destroy');
    Route::get('orders/prices', [ProducePriceController::class, 'index'])->name('orders.prices.index');
    Route::post('orders/prices', [ProducePriceController::class, 'store'])->name('orders.prices.store');
    Route::put('orders/prices/{price}', [ProducePriceController::class, 'update'])->name('orders.prices.update');
    Route::delete('orders/prices/{price}', [ProducePriceController::class, 'destroy'])->name('orders.prices.destroy');
    Route::resource('orders', OrderController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::post('orders/{order}/confirm', [OrderController::class, 'confirm'])->name('orders.confirm');
    Route::post('orders/{order}/reserve', [OrderController::class, 'reserve'])->name('orders.reserve');
    Route::post('orders/{order}/reopen', [OrderController::class, 'reopen'])->name('orders.reopen');
    Route::post('orders/{order}/pack', [OrderController::class, 'pack'])->name('orders.pack');
    Route::post('orders/{order}/dispatch', [OrderController::class, 'dispatchOrder'])->name('orders.dispatch');
    Route::post('orders/{order}/deliver', [OrderController::class, 'deliver'])->name('orders.deliver');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('orders/{order}/payments', [OrderController::class, 'storePayment'])->name('orders.payments.store');
    Route::delete('orders/{order}/payments/{payment}', [OrderController::class, 'destroyPayment'])->name('orders.payments.destroy');
    Route::get('orders/{order}/pick-list', [OrderController::class, 'pickList'])->name('orders.pick-list');
    Route::get('orders/{order}/{type}', [OrderController::class, 'document'])->whereIn('type', ['quote', 'delivery-note', 'invoice', 'receipt'])->name('orders.document');
    Route::resource('sales', SaleController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
    Route::get('sales/{sale}/invoice', [SaleController::class, 'invoice'])->name('sales.invoice');
    Route::get('sales/{sale}/payments/{payment}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
    Route::post('sales/{sale}/payments', [SalePaymentController::class, 'store'])->name('sales.payments.store');
    Route::delete('sales/{sale}/payments/{payment}', [SalePaymentController::class, 'destroy'])->name('sales.payments.destroy');
    Route::resource('feed', FeedController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

    // Spotlight (⌘K) search
    Route::get('search', \App\Http\Controllers\SearchController::class)->name('search');

    // Poultry: farm overview, flock pages, merge, recalculation and record export
    Route::get('feed/setup', [FeedMillController::class, 'setup'])->name('feed.setup');
    Route::post('feed/setup/starter', [FeedMillController::class, 'starter'])->name('feed.starter');
    Route::post('feed/types', [FeedMillController::class, 'storeType'])->name('feed.types.store');
    Route::put('feed/types/{type}', [FeedMillController::class, 'updateType'])->name('feed.types.update');
    Route::post('feed/ingredients', [FeedMillController::class, 'storeIngredient'])->name('feed.ingredients.store');
    Route::put('feed/ingredients/{ingredient}', [FeedMillController::class, 'updateIngredient'])->name('feed.ingredients.update');
    Route::post('feed/formulas', [FeedMillController::class, 'storeFormula'])->name('feed.formulas.store');
    Route::get('feed/formulas/{formula}', [FeedMillController::class, 'formula'])->name('feed.formula');
    Route::put('feed/formulas/{formula}', [FeedMillController::class, 'updateFormula'])->name('feed.formulas.update');
    Route::post('feed/formulas/{formula}/mix', [FeedMillController::class, 'mix'])->name('feed.mix');
    Route::get('feed/mixings/{mixing}', [FeedMillController::class, 'mixing'])->name('feed.mixing');
    Route::post('feed/flocks/{flock}/ration', [FeedMillController::class, 'setRation'])->name('feed.ration');
    Route::get('feed/flocks/{flock}', [FeedMillController::class, 'efficiency'])->name('feed.efficiency');
    Route::get('settings/app-wording', [\App\Http\Controllers\MobileAdminController::class, 'strings'])->name('mobile.strings');
    Route::post('settings/app-wording', [\App\Http\Controllers\MobileAdminController::class, 'saveStrings'])->name('mobile.strings.save');
    Route::get('settings/sms', [\App\Http\Controllers\MobileAdminController::class, 'sms'])->name('mobile.sms');
    Route::post('settings/sms/codes', [\App\Http\Controllers\MobileAdminController::class, 'saveCodes'])->name('mobile.sms.codes');
    Route::post('settings/sms/test', [\App\Http\Controllers\MobileAdminController::class, 'testSms'])->name('mobile.sms.test');
    Route::post('diary/voice/{note}/checked', [\App\Http\Controllers\MobileAdminController::class, 'checkVoice'])->name('diary.voice.check');
    Route::get('weather', [\App\Http\Controllers\WeatherController::class, 'index'])->name('weather.index');
    Route::post('weather/refresh', [\App\Http\Controllers\WeatherController::class, 'refresh'])->name('weather.refresh');
    Route::post('weather/observe', [\App\Http\Controllers\WeatherController::class, 'observe'])->name('weather.observe');
    Route::get('risk', [\App\Http\Controllers\RiskController::class, 'index'])->name('risk.index');
    Route::post('risk', [\App\Http\Controllers\RiskController::class, 'storeRisk'])->name('risk.store');
    Route::post('risk/starter', [\App\Http\Controllers\RiskController::class, 'starter'])->name('risk.starter');
    Route::put('risk/{risk}', [\App\Http\Controllers\RiskController::class, 'updateRisk'])->name('risk.update');
    Route::post('insurance/policies', [\App\Http\Controllers\RiskController::class, 'storePolicy'])->name('risk.policies.store');
    Route::put('insurance/policies/{policy}', [\App\Http\Controllers\RiskController::class, 'updatePolicy'])->name('risk.policies.update');
    Route::get('insurance/policies/{policy}/document', [\App\Http\Controllers\RiskController::class, 'policyDocument'])->name('risk.policies.document');
    Route::post('insurance/claims', [\App\Http\Controllers\RiskController::class, 'storeClaim'])->name('risk.claims.store');
    Route::get('insurance/claims/{claim}', [\App\Http\Controllers\RiskController::class, 'claim'])->name('risk.claim');
    Route::put('insurance/claims/{claim}', [\App\Http\Controllers\RiskController::class, 'updateClaim'])->name('risk.claims.update');
    Route::get('insurance/claims/{claim}/evidence', [\App\Http\Controllers\RiskController::class, 'evidence'])->name('risk.evidence');
    Route::get('documents', [\App\Http\Controllers\RiskController::class, 'documents'])->name('risk.documents');
    Route::post('documents', [\App\Http\Controllers\RiskController::class, 'storeDocument'])->name('risk.documents.store');
    Route::put('documents/{document}', [\App\Http\Controllers\RiskController::class, 'updateDocument'])->name('risk.documents.update');
    Route::get('documents/{document}/file', [\App\Http\Controllers\RiskController::class, 'download'])->name('risk.documents.file');
    Route::get('budgets', [\App\Http\Controllers\BudgetController::class, 'index'])->name('budgets.index');
    Route::post('budgets', [\App\Http\Controllers\BudgetController::class, 'store'])->name('budgets.store');
    Route::get('budgets/cash-flow', [\App\Http\Controllers\BudgetController::class, 'cash'])->name('budgets.cash');
    Route::post('budgets/cash-flow/items', [\App\Http\Controllers\BudgetController::class, 'storeItem'])->name('budgets.items.store');
    Route::post('budgets/cash-flow/items/{item}/done', [\App\Http\Controllers\BudgetController::class, 'doneItem'])->name('budgets.items.done');
    Route::delete('budgets/cash-flow/items/{item}', [\App\Http\Controllers\BudgetController::class, 'destroyItem'])->name('budgets.items.destroy');
    Route::get('budgets/{budget}', [\App\Http\Controllers\BudgetController::class, 'show'])->name('budgets.show');
    Route::put('budgets/{budget}', [\App\Http\Controllers\BudgetController::class, 'update'])->name('budgets.update');
    Route::post('budgets/{budget}/lines', [\App\Http\Controllers\BudgetController::class, 'storeLine'])->name('budgets.lines.store');
    Route::post('budgets/{budget}/from-last-year', [\App\Http\Controllers\BudgetController::class, 'fromLastYear'])->name('budgets.last-year');
    Route::put('budget-lines/{line}', [\App\Http\Controllers\BudgetController::class, 'updateLine'])->name('budgets.lines.update');
    Route::delete('budget-lines/{line}', [\App\Http\Controllers\BudgetController::class, 'destroyLine'])->name('budgets.lines.destroy');
    Route::get('market-prices', [\App\Http\Controllers\MarketController::class, 'index'])->name('market.index');
    Route::post('market-prices', [\App\Http\Controllers\MarketController::class, 'store'])->name('market.store');
    Route::delete('market-prices/{price}', [\App\Http\Controllers\MarketController::class, 'destroy'])->name('market.destroy');
    Route::post('market-prices/starter', [\App\Http\Controllers\MarketController::class, 'starter'])->name('market.starter');
    Route::post('market-prices/markets', [\App\Http\Controllers\MarketController::class, 'storeMarket'])->name('market.markets.store');
    Route::post('market-prices/items', [\App\Http\Controllers\MarketController::class, 'storeItem'])->name('market.items.store');
    Route::get('market-prices/items/{item}', [\App\Http\Controllers\MarketController::class, 'item'])->name('market.item');
    Route::put('market-prices/items/{item}', [\App\Http\Controllers\MarketController::class, 'updateItem'])->name('market.items.update');
    Route::get('labour', [\App\Http\Controllers\LabourController::class, 'index'])->name('labour.index');
    Route::get('labour/attendance', [\App\Http\Controllers\LabourController::class, 'attendance'])->name('labour.attendance');
    Route::post('labour/attendance', [\App\Http\Controllers\LabourController::class, 'saveRollCall'])->name('labour.attendance.save');
    Route::get('labour/scan/{token}', [\App\Http\Controllers\LabourController::class, 'scan'])->name('labour.scan');
    Route::get('labour/cards', [\App\Http\Controllers\LabourController::class, 'cards'])->name('labour.cards');
    Route::get('labour/tickets', [\App\Http\Controllers\LabourController::class, 'tickets'])->name('labour.tickets');
    Route::post('labour/tickets', [\App\Http\Controllers\LabourController::class, 'storeTicket'])->name('labour.tickets.store');
    Route::post('labour/tickets/make', [\App\Http\Controllers\LabourController::class, 'makeTickets'])->name('labour.tickets.make');
    Route::post('labour/tickets/decide', [\App\Http\Controllers\LabourController::class, 'decideTickets'])->name('labour.tickets.decide');
    Route::get('labour/rates', [\App\Http\Controllers\LabourController::class, 'rates'])->name('labour.rates');
    Route::post('labour/rates', [\App\Http\Controllers\LabourController::class, 'storeRate'])->name('labour.rates.store');
    Route::put('labour/rates/{rate}', [\App\Http\Controllers\LabourController::class, 'updateRate'])->name('labour.rates.update');
    Route::get('labour/advances', [\App\Http\Controllers\LabourController::class, 'advances'])->name('labour.advances');
    Route::post('labour/advances', [\App\Http\Controllers\LabourController::class, 'storeAdvance'])->name('labour.advances.store');
    Route::get('labour/pay-runs', [\App\Http\Controllers\LabourController::class, 'runs'])->name('labour.runs');
    Route::post('labour/pay-runs', [\App\Http\Controllers\LabourController::class, 'storeRun'])->name('labour.runs.store');
    Route::get('labour/pay-runs/{run}', [\App\Http\Controllers\LabourController::class, 'run'])->name('labour.run');
    Route::post('labour/pay-runs/{run}/refresh', [\App\Http\Controllers\LabourController::class, 'refreshRun'])->name('labour.run.refresh');
    Route::post('labour/pay-runs/{run}/approve', [\App\Http\Controllers\LabourController::class, 'approveRun'])->name('labour.run.approve');
    Route::delete('labour/pay-runs/{run}', [\App\Http\Controllers\LabourController::class, 'destroyRun'])->name('labour.run.destroy');
    Route::post('labour/pay-runs/{run}/remit', [\App\Http\Controllers\LabourController::class, 'remit'])->name('labour.run.remit');
    Route::get('labour/pay-runs/{run}/sheet', [\App\Http\Controllers\LabourController::class, 'paySheet'])->name('labour.run.sheet');
    Route::put('labour/pay-lines/{line}', [\App\Http\Controllers\LabourController::class, 'updateLine'])->name('labour.line.update');
    Route::post('labour/pay-lines/{line}/pay', [\App\Http\Controllers\LabourController::class, 'payLine'])->name('labour.line.pay');
    Route::get('labour/pay-lines/{line}/payslip', [\App\Http\Controllers\LabourController::class, 'payslip'])->name('labour.payslip');
    Route::get('alerts', [\App\Http\Controllers\AlertController::class, 'index'])->name('alerts.index');
    Route::get('alerts/count', [\App\Http\Controllers\AlertController::class, 'count'])->name('alerts.count');
    Route::post('alerts/dismiss', [\App\Http\Controllers\AlertController::class, 'dismiss'])->name('alerts.dismiss');
    Route::post('alerts/restore', [\App\Http\Controllers\AlertController::class, 'restore'])->name('alerts.restore');
    Route::post('alerts/refresh', [\App\Http\Controllers\AlertController::class, 'refresh'])->name('alerts.refresh');
    Route::post('alerts/digest', [\App\Http\Controllers\AlertController::class, 'digest'])->name('alerts.digest');
    Route::get('sops', [\App\Http\Controllers\SopController::class, 'index'])->name('sops.index');
    Route::post('sops', [\App\Http\Controllers\SopController::class, 'store'])->name('sops.store');
    Route::post('sops/starter', [\App\Http\Controllers\SopController::class, 'starter'])->name('sops.starter');
    Route::get('sops/matrix', [\App\Http\Controllers\SopController::class, 'matrix'])->name('sops.matrix');
    Route::post('sops/training', [\App\Http\Controllers\SopController::class, 'train'])->name('sops.train');
    Route::get('staff', [\App\Http\Controllers\SopController::class, 'staff'])->name('staff.index');
    Route::post('staff', [\App\Http\Controllers\SopController::class, 'storeWorker'])->name('staff.store');
    Route::put('staff/{worker}', [\App\Http\Controllers\SopController::class, 'updateWorker'])->name('staff.update');
    Route::post('sops/versions/{version}/approve', [\App\Http\Controllers\SopController::class, 'approve'])->name('sops.approve');
    Route::post('sops/versions/{version}/translate', [\App\Http\Controllers\SopController::class, 'translate'])->name('sops.translate');
    Route::get('sops/{sop}', [\App\Http\Controllers\SopController::class, 'show'])->name('sops.show');
    Route::put('sops/{sop}', [\App\Http\Controllers\SopController::class, 'update'])->name('sops.update');
    Route::post('sops/{sop}/versions', [\App\Http\Controllers\SopController::class, 'newVersion'])->name('sops.versions.store');
    Route::get('lab', [\App\Http\Controllers\LabController::class, 'index'])->name('lab.index');
    Route::post('lab', [\App\Http\Controllers\LabController::class, 'store'])->name('lab.store');
    Route::get('lab/setup', [\App\Http\Controllers\LabController::class, 'setup'])->name('lab.setup');
    Route::post('lab/setup/starter', [\App\Http\Controllers\LabController::class, 'starter'])->name('lab.starter');
    Route::post('lab/types', [\App\Http\Controllers\LabController::class, 'storeType'])->name('lab.types.store');
    Route::put('lab/types/{type}', [\App\Http\Controllers\LabController::class, 'updateType'])->name('lab.types.update');
    Route::post('lab/types/{type}/parameters', [\App\Http\Controllers\LabController::class, 'storeParameter'])->name('lab.parameters.store');
    Route::put('lab/parameters/{parameter}', [\App\Http\Controllers\LabController::class, 'updateParameter'])->name('lab.parameters.update');
    Route::get('lab/{sample}', [\App\Http\Controllers\LabController::class, 'show'])->name('lab.show');
    Route::put('lab/{sample}', [\App\Http\Controllers\LabController::class, 'update'])->name('lab.update');
    Route::post('lab/{sample}/results', [\App\Http\Controllers\LabController::class, 'results'])->name('lab.results');
    Route::get('lab/{sample}/report', [\App\Http\Controllers\LabController::class, 'report'])->name('lab.report');
    Route::get('energy', [\App\Http\Controllers\EnergyController::class, 'index'])->name('energy.index');
    Route::post('energy/fuel', [\App\Http\Controllers\EnergyController::class, 'storeFuel'])->name('energy.fuel.store');
    Route::delete('energy/fuel/{purchase}', [\App\Http\Controllers\EnergyController::class, 'destroyFuel'])->name('energy.fuel.destroy');
    Route::post('energy/power', [\App\Http\Controllers\EnergyController::class, 'storePower'])->name('energy.power.store');
    Route::post('energy/power/{event}/back', [\App\Http\Controllers\EnergyController::class, 'endOutage'])->name('energy.power.back');
    Route::delete('energy/power/{event}', [\App\Http\Controllers\EnergyController::class, 'destroyPower'])->name('energy.power.destroy');
    Route::get('equipment', [\App\Http\Controllers\EquipmentController::class, 'index'])->name('equipment.index');
    Route::get('equipment/create', [\App\Http\Controllers\EquipmentController::class, 'create'])->name('equipment.create');
    Route::post('equipment', [\App\Http\Controllers\EquipmentController::class, 'store'])->name('equipment.store');
    Route::get('equipment/{equipment}', [\App\Http\Controllers\EquipmentController::class, 'show'])->name('equipment.show');
    Route::get('equipment/{equipment}/edit', [\App\Http\Controllers\EquipmentController::class, 'edit'])->name('equipment.edit');
    Route::put('equipment/{equipment}', [\App\Http\Controllers\EquipmentController::class, 'update'])->name('equipment.update');
    Route::post('equipment/{equipment}/logs', [\App\Http\Controllers\EquipmentController::class, 'storeLog'])->name('equipment.logs.store');
    Route::post('equipment/{equipment}/schedules', [\App\Http\Controllers\EquipmentController::class, 'storeSchedule'])->name('equipment.schedules.store');
    Route::put('equipment/schedules/{schedule}', [\App\Http\Controllers\EquipmentController::class, 'updateSchedule'])->name('equipment.schedules.update');
    Route::get('losses', [\App\Http\Controllers\LossController::class, 'index'])->name('losses.index');
    Route::get('losses/expected', [\App\Http\Controllers\LossController::class, 'expected'])->name('losses.expected');
    Route::post('losses/counts', [\App\Http\Controllers\LossController::class, 'storeCount'])->name('losses.counts.store');
    Route::post('losses', [\App\Http\Controllers\LossController::class, 'store'])->name('losses.store');
    Route::get('losses/{loss}', [\App\Http\Controllers\LossController::class, 'show'])->name('losses.show');
    Route::post('losses/{loss}/close', [\App\Http\Controllers\LossController::class, 'close'])->name('losses.close');
    Route::post('losses/{loss}/reopen', [\App\Http\Controllers\LossController::class, 'reopen'])->name('losses.reopen');
    Route::get('biosecurity', [\App\Http\Controllers\BiosecurityController::class, 'index'])->name('biosecurity.index');
    Route::get('biosecurity/records', [\App\Http\Controllers\BiosecurityController::class, 'records'])->name('biosecurity.records');
    Route::post('biosecurity/records', [\App\Http\Controllers\BiosecurityController::class, 'store'])->name('biosecurity.store');
    Route::post('biosecurity/records/{record}/resolve', [\App\Http\Controllers\BiosecurityController::class, 'resolve'])->name('biosecurity.resolve');
    Route::delete('biosecurity/records/{record}', [\App\Http\Controllers\BiosecurityController::class, 'destroyRecord'])->name('biosecurity.destroy');
    Route::get('biosecurity/visitors', [\App\Http\Controllers\BiosecurityController::class, 'visitors'])->name('biosecurity.visitors');
    Route::post('biosecurity/visitors', [\App\Http\Controllers\BiosecurityController::class, 'storeVisit'])->name('biosecurity.visits.store');
    Route::post('biosecurity/visitors/{visit}/out', [\App\Http\Controllers\BiosecurityController::class, 'signOut'])->name('biosecurity.visits.out');
    Route::get('biosecurity/stations', [\App\Http\Controllers\BiosecurityController::class, 'stations'])->name('biosecurity.stations');
    Route::post('biosecurity/stations', [\App\Http\Controllers\BiosecurityController::class, 'storeStation'])->name('biosecurity.stations.store');
    Route::put('biosecurity/stations/{station}', [\App\Http\Controllers\BiosecurityController::class, 'updateStation'])->name('biosecurity.stations.update');
    Route::post('biosecurity/stations/{station}/refreshed', [\App\Http\Controllers\BiosecurityController::class, 'quickChange'])->name('biosecurity.stations.quick');
    Route::get('water', [\App\Http\Controllers\WaterController::class, 'index'])->name('water.index');
    Route::get('water/sources', [\App\Http\Controllers\WaterController::class, 'sources'])->name('water.sources');
    Route::post('water/sources', [\App\Http\Controllers\WaterController::class, 'storeSource'])->name('water.sources.store');
    Route::put('water/sources/{source}', [\App\Http\Controllers\WaterController::class, 'updateSource'])->name('water.sources.update');
    Route::post('water/tanks', [\App\Http\Controllers\WaterController::class, 'storeTank'])->name('water.tanks.store');
    Route::put('water/tanks/{tank}', [\App\Http\Controllers\WaterController::class, 'updateTank'])->name('water.tanks.update');
    Route::post('water/tanks/{tank}/level', [\App\Http\Controllers\WaterController::class, 'storeLevel'])->name('water.level');
    Route::post('water/draws', [\App\Http\Controllers\WaterController::class, 'storeDraw'])->name('water.draws.store');
    Route::delete('water/draws/{draw}', [\App\Http\Controllers\WaterController::class, 'destroyDraw'])->name('water.draws.destroy');
    Route::post('water/uses', [\App\Http\Controllers\WaterController::class, 'storeUse'])->name('water.uses.store');
    Route::put('water/uses/{use}', [\App\Http\Controllers\WaterController::class, 'updateUse'])->name('water.uses.update');
    Route::delete('water/uses/{use}', [\App\Http\Controllers\WaterController::class, 'destroyUse'])->name('water.uses.destroy');
    Route::get('water/flocks/{flock}', [\App\Http\Controllers\WaterController::class, 'flock'])->name('water.flock');
    Route::get('poultry/health', [HealthController::class, 'index'])->name('health.index');
    Route::get('poultry/health/record', [HealthController::class, 'create'])->name('health.create');
    Route::post('poultry/health', [HealthController::class, 'store'])->name('health.store');
    Route::get('poultry/health/programmes', [HealthController::class, 'programmes'])->name('health.programmes');
    Route::post('poultry/health/programmes', [HealthController::class, 'storeProgramme'])->name('health.programmes.store');
    Route::put('poultry/health/programmes/{programme}', [HealthController::class, 'updateProgramme'])->name('health.programmes.update');
    Route::post('poultry/health/programmes/{programme}/items', [HealthController::class, 'storeItem'])->name('health.programme-items.store');
    Route::put('poultry/health/programme-items/{item}', [HealthController::class, 'updateItem'])->name('health.programme-items.update');
    Route::delete('poultry/health/programme-items/{item}', [HealthController::class, 'destroyItem'])->name('health.programme-items.destroy');
    Route::get('poultry/health/flocks/{flock}', [HealthController::class, 'flock'])->name('health.flock');
    Route::put('poultry/health/flocks/{flock}/programme', [HealthController::class, 'assign'])->name('health.assign');
    Route::get('poultry/health/events/{event}', [HealthController::class, 'show'])->name('health.show');
    Route::get('overview', [PoultryController::class, 'overview'])->name('poultry.overview');
    Route::get('poultry/flocks/{flock}', [PoultryController::class, 'show'])->name('poultry.flocks.show');
    Route::get('poultry/flocks/{flock}/export', [PoultryController::class, 'export'])->name('poultry.flocks.export');
    Route::post('poultry/flocks/{flock}/recalculate', [PoultryController::class, 'recalculate'])->name('poultry.flocks.recalculate');
    Route::get('poultry/merge', [PoultryController::class, 'mergeForm'])->name('poultry.merge');
    Route::post('poultry/merge', [PoultryController::class, 'merge'])->name('poultry.merge.store');

    // Excel imports (poultry and every livestock type), templates and history
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('imports/template/{kind}', [ImportController::class, 'template'])->name('imports.template');
    Route::post('imports/preview', [ImportController::class, 'preview'])->name('imports.preview');
    Route::get('imports/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('imports/{batch}/commit', [ImportController::class, 'commit'])->name('imports.commit');

    // Livestock builder (admin) and recording
    Route::get('livestock/setup', [LivestockTypeController::class, 'index'])->name('livestock.types.index');
    Route::post('livestock/setup', [LivestockTypeController::class, 'store'])->name('livestock.types.store');
    Route::get('livestock/setup/{type}', [LivestockTypeController::class, 'edit'])->name('livestock.types.edit');
    Route::put('livestock/setup/{type}', [LivestockTypeController::class, 'update'])->name('livestock.types.update');
    Route::delete('livestock/setup/{type}', [LivestockTypeController::class, 'destroy'])->name('livestock.types.destroy');
    Route::post('livestock/setup/{type}/fields', [LivestockTypeController::class, 'storeField'])->name('livestock.fields.store');
    Route::put('livestock/setup/{type}/fields/{field}', [LivestockTypeController::class, 'updateField'])->name('livestock.fields.update');
    Route::delete('livestock/setup/{type}/fields/{field}', [LivestockTypeController::class, 'destroyField'])->name('livestock.fields.destroy');

    Route::get('livestock/{type}', [LivestockController::class, 'index'])->name('livestock.index');
    Route::post('livestock/{type}/units', [LivestockController::class, 'storeUnit'])->name('livestock.units.store');
    Route::get('livestock/{type}/units/{unit}', [LivestockController::class, 'show'])->name('livestock.units.show');
    Route::put('livestock/{type}/units/{unit}', [LivestockController::class, 'updateUnit'])->name('livestock.units.update');
    Route::delete('livestock/{type}/units/{unit}', [LivestockController::class, 'destroyUnit'])->name('livestock.units.destroy');
    Route::get('livestock/{type}/export', [LivestockController::class, 'export'])->name('livestock.export');
    Route::post('livestock/{type}/units/{unit}/records', [LivestockController::class, 'storeRecord'])->name('livestock.records.store');
    Route::delete('livestock/{type}/units/{unit}/records/{record}', [LivestockController::class, 'destroyRecord'])->name('livestock.records.destroy');

    // Daily farm diary: planned work, entries, approval and lock, audit trail
    Route::get('diary', [DiaryController::class, 'index'])->name('diary.index');
    Route::get('diary/create', [DiaryController::class, 'create'])->name('diary.create');
    Route::post('diary', [DiaryController::class, 'store'])->name('diary.store');
    Route::post('diary/approve', [DiaryController::class, 'approve'])->name('diary.approve');
    Route::post('diary/reopen', [DiaryController::class, 'reopen'])->name('diary.reopen');
    Route::get('diary/{entry}/edit', [DiaryController::class, 'edit'])->name('diary.edit');
    Route::put('diary/{entry}', [DiaryController::class, 'update'])->name('diary.update');
    Route::delete('diary/{entry}', [DiaryController::class, 'destroy'])->name('diary.destroy');

    // Harvest by plot and grade, and the produce register (lots, movements, labels)
    Route::get('crops/seasons/{season}/harvests/create', [HarvestController::class, 'create'])->name('harvests.create');
    Route::post('crops/seasons/{season}/harvests', [HarvestController::class, 'store'])->name('harvests.store');
    Route::delete('crops/seasons/{season}/harvests/{harvest}', [HarvestController::class, 'destroy'])->name('harvests.destroy');
    Route::get('crops/seasons/{season}/scorecard', [CropMoneyController::class, 'scorecard'])->name('crops.scorecard');
    Route::post('crops/seasons/{season}/costs', [CropMoneyController::class, 'storeCost'])->name('crops.costs.store');
    Route::delete('crops/seasons/{season}/costs/{expense}', [CropMoneyController::class, 'destroyCost'])->name('crops.costs.destroy');
    Route::put('crops/seasons/{season}/split', [CropMoneyController::class, 'updateSplit'])->name('crops.split');
    Route::post('crops/seasons/{season}/counts', [CropMoneyController::class, 'storeCounts'])->name('crops.counts.store');
    Route::post('crops/seasons/{season}/import', [CropMoneyController::class, 'importPreview'])->name('crops.import.preview');
    Route::post('crops/seasons/{season}/import/{batch}', [CropMoneyController::class, 'importConfirm'])->name('crops.import.confirm');
    Route::get('crops/sprays', [SprayController::class, 'index'])->name('sprays.index');
    Route::get('crops/sprays/{spray}', [SprayController::class, 'show'])->name('sprays.show');
    Route::get('crops/seasons/{season}/sprays/create', [SprayController::class, 'create'])->name('sprays.create');
    Route::post('crops/seasons/{season}/sprays', [SprayController::class, 'store'])->name('sprays.store');
    Route::post('produce/{lot}/hold', [SprayController::class, 'hold'])->name('produce.hold');
    Route::post('produce/{lot}/release', [SprayController::class, 'release'])->name('produce.release');
    Route::get('produce', [ProduceController::class, 'index'])->name('produce.index');
    Route::post('produce/lots', [ProduceController::class, 'storeLot'])->name('produce.lots.store');
    Route::get('produce/labels', [ProduceController::class, 'labels'])->name('produce.labels');
    Route::post('produce/products', [ProduceController::class, 'storeProduct'])->name('produce.products.store');
    Route::put('produce/products/{product}', [ProduceController::class, 'updateProduct'])->name('produce.products.update');
    Route::get('produce/{lot}', [ProduceController::class, 'show'])->name('produce.show');
    Route::post('produce/{lot}/move', [ProduceController::class, 'move'])->name('produce.move');
    Route::post('produce/{lot}/recall', [ProduceController::class, 'recall'])->name('produce.recall');

    // Land register: every field, plot, house, pen, pond and store with its size
    Route::get('land', [LandController::class, 'index'])->name('land.index');
    Route::post('land', [LandController::class, 'store'])->name('land.store');
    Route::get('land/{land}', [LandController::class, 'show'])->name('land.show');
    Route::put('land/{land}', [LandController::class, 'update'])->name('land.update');
    Route::delete('land/{land}', [LandController::class, 'destroy'])->name('land.destroy');

    // Crops: profiles (stages, activities, varieties) and seasons with plots and stage observations
    Route::get('crops/setup', [CropSetupController::class, 'index'])->name('crops.setup.index');
    Route::post('crops/setup', [CropSetupController::class, 'store'])->name('crops.setup.store');
    Route::get('crops/setup/{crop}', [CropSetupController::class, 'edit'])->name('crops.setup.edit');
    Route::put('crops/setup/{crop}', [CropSetupController::class, 'update'])->name('crops.setup.update');
    Route::post('crops/setup/{crop}/suggestions', [CropSetupController::class, 'accept'])->name('crops.setup.accept');
    Route::delete('crops/setup/{crop}', [CropSetupController::class, 'destroy'])->name('crops.setup.destroy');

    Route::get('crops', [CropSeasonController::class, 'index'])->name('crops.index');
    Route::get('crops/seasons/create', [CropSeasonController::class, 'create'])->name('crops.seasons.create');
    Route::post('crops/seasons', [CropSeasonController::class, 'store'])->name('crops.seasons.store');
    Route::get('crops/seasons/{season}', [CropSeasonController::class, 'show'])->name('crops.seasons.show');
    Route::put('crops/seasons/{season}', [CropSeasonController::class, 'update'])->name('crops.seasons.update');
    Route::put('crops/seasons/{season}/plots', [CropSeasonController::class, 'updatePlots'])->name('crops.seasons.plots');
    Route::delete('crops/seasons/{season}', [CropSeasonController::class, 'destroy'])->name('crops.seasons.destroy');
    Route::post('crops/seasons/{season}/observations', [CropSeasonController::class, 'storeObservation'])->name('crops.observations.store');
    Route::delete('crops/seasons/{season}/observations/{observation}', [CropSeasonController::class, 'destroyObservation'])->name('crops.observations.destroy');

    // Reports: performance report and admin-defined reports
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/performance', [ReportController::class, 'performance'])->name('reports.performance');
    Route::get('reports/create', [ReportController::class, 'create'])->name('reports.create');
    Route::post('reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('reports/{report}/edit', [ReportController::class, 'edit'])->name('reports.edit');
    Route::put('reports/{report}', [ReportController::class, 'update'])->name('reports.update');
    Route::delete('reports/{report}', [ReportController::class, 'destroy'])->name('reports.destroy');
    Route::get('reports/{report}/export/{format}', [ReportController::class, 'export'])->name('reports.export');

    Route::prefix('flocks/{flock_id}')->group(function () {
        Route::get('weeks', [WeekEntryController::class, 'index'])->name('week-entries.index');
        Route::get('weeks/create', [WeekEntryController::class, 'create'])->name('week-entries.create');
        Route::post('weeks', [WeekEntryController::class, 'store'])->name('week-entries.store');
        Route::put('weeks/{week_id}', [WeekEntryController::class, 'update'])->name('week-entries.update');
        // 'bulk' must be declared before the {week_id} wildcard or it is captured as a week id.
        Route::delete('weeks/bulk', [WeekEntryController::class, 'bulkDestroy'])->name('week-entries.bulk-delete');
        Route::delete('weeks/{week_id}', [WeekEntryController::class, 'destroy'])->name('week-entries.delete');
    });

    // Use resource routing for daily-entries to include all standard CRUD routes
    Route::prefix('daily-entries/{weekId}')->group(function () {
    Route::get('/', [DailyEntryController::class, 'index'])->name('daily-entries.index');
    Route::post('/', [DailyEntryController::class, 'store'])->name('daily-entries.store');
    Route::put('/{id}', [DailyEntryController::class, 'update'])->name('daily-entries.update');
    Route::delete('/{id}', [DailyEntryController::class, 'destroy'])->name('daily-entries.delete');
    Route::get('/create', [DailyEntryController::class, 'create'])->name('daily-entries.create');
    Route::get('/{id}', [DailyEntryController::class, 'show'])->name('daily-entries.show');
});


});
