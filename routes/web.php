<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MediaController;
use Illuminate\Support\Facades\Auth;

use App\Http\Controllers\{
    DashboardController,
    UserController,
    RoleController,
    COAController,
    SubHeadOfAccController,
    AccountMappingController,
    TaxMasterController,
    CustomerController,
    VendorController,
    PartyImportController,
    LocationController,
    ProductCategoryController,
    MeasurementUnitController,
    ProductController,
    ServiceTypeController,
    CustomerSkuRateController,
    BrokerController,
    TermAndConditionController,
    VoucherController,
    ForecastController,
    JobController,
    PurchaseOrderController,
    PurchaseOrderObjectionController,
    PurchaseOrderAmendmentController,
    ConversionPurchaseOrderController,
    ChallanController,
    PurchaseReceivingController,
    PurchaseReturnController,
    IssuanceController,
    StockMovementController,
    ProcessingIssueController,
    PdcController,
};

Auth::routes();

Route::middleware(['auth'])->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 1 — CHART OF ACCOUNTS, SUB HEADS, MAPPINGS, TAX
    // ════════════════════════════════════════════════════════════════
    Route::prefix('coa')->name('coa.')->group(function () {
        Route::get('/',                 [COAController::class, 'index'])                  ->name('index')  ->middleware('check.permission:coa.index');
        Route::post('/',                [COAController::class, 'store'])                  ->name('store')  ->middleware('check.permission:coa.create');
        Route::get('{id}/edit',         [COAController::class, 'edit'])                   ->name('edit')   ->middleware('check.permission:coa.edit');
        Route::put('{id}',              [COAController::class, 'update'])                 ->name('update') ->middleware('check.permission:coa.edit');
        Route::delete('{id}',           [COAController::class, 'destroy'])                ->name('destroy')->middleware('check.permission:coa.delete');
        Route::get('import',            [COAController::class, 'importForm'])             ->name('import.form')->middleware('check.permission:coa.create');
        Route::post('import',           [COAController::class, 'import'])                 ->name('import')->middleware('check.permission:coa.create');
        Route::get('import/template',   [COAController::class, 'downloadImportTemplate']) ->name('import.template')->middleware('check.permission:coa.create');
        Route::get('next-code',         [COAController::class, 'nextCode'])               ->name('next_code')->middleware('check.permission:coa.create');
    });

    Route::prefix('shoa')->name('shoa.')->group(function () {
        Route::get('/',          [SubHeadOfAccController::class, 'index'])   ->name('index')  ->middleware('check.permission:shoa.index');
        Route::post('/',         [SubHeadOfAccController::class, 'store'])   ->name('store')  ->middleware('check.permission:shoa.create');
        Route::get('{id}/edit',  [SubHeadOfAccController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:shoa.edit');
        Route::put('{id}',       [SubHeadOfAccController::class, 'update'])  ->name('update') ->middleware('check.permission:shoa.edit');
        Route::delete('{id}',    [SubHeadOfAccController::class, 'destroy']) ->name('destroy')->middleware('check.permission:shoa.delete');
    });

    Route::get('accounts/mapping', [AccountMappingController::class, 'index'])->name('account-mappings.index')->middleware('check.permission:coa.edit');
    Route::put('accounts/mapping', [AccountMappingController::class, 'update'])->name('account-mappings.update')->middleware('check.permission:coa.edit');

    Route::prefix('tax-masters')->name('tax-masters.')->group(function () {
        Route::get('/',          [TaxMasterController::class, 'index'])   ->name('index')  ->middleware('check.permission:tax_masters.index');
        Route::post('/',         [TaxMasterController::class, 'store'])   ->name('store')  ->middleware('check.permission:tax_masters.create');
        Route::get('{id}/edit',  [TaxMasterController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:tax_masters.edit');
        Route::put('{id}',       [TaxMasterController::class, 'update'])  ->name('update') ->middleware('check.permission:tax_masters.edit');
        Route::delete('{id}',    [TaxMasterController::class, 'destroy']) ->name('destroy')->middleware('check.permission:tax_masters.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 2 — PARTIES (CUSTOMERS, VENDORS, BROKERS)
    // ════════════════════════════════════════════════════════════════
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::get('/',          [CustomerController::class, 'index'])   ->name('index')  ->middleware('check.permission:customers.index');
        Route::post('/',         [CustomerController::class, 'store'])   ->name('store')  ->middleware('check.permission:customers.create');
        Route::get('{id}/edit',  [CustomerController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:customers.edit');
        Route::put('{id}',       [CustomerController::class, 'update'])  ->name('update') ->middleware('check.permission:customers.edit');
        Route::delete('{id}',    [CustomerController::class, 'destroy']) ->name('destroy')->middleware('check.permission:customers.delete');
    });

    Route::prefix('vendors')->name('vendors.')->group(function () {
        Route::get('/',          [VendorController::class, 'index'])   ->name('index')  ->middleware('check.permission:vendors.index');
        Route::post('/',         [VendorController::class, 'store'])   ->name('store')  ->middleware('check.permission:vendors.create');
        Route::get('{id}/edit',  [VendorController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:vendors.edit');
        Route::put('{id}',       [VendorController::class, 'update'])  ->name('update') ->middleware('check.permission:vendors.edit');
        Route::delete('{id}',    [VendorController::class, 'destroy']) ->name('destroy')->middleware('check.permission:vendors.delete');
    });

    Route::prefix('brokers')->name('brokers.')->group(function () {
        Route::get('/',          [BrokerController::class, 'index'])   ->name('index')  ->middleware('check.permission:brokers.index');
        Route::post('/',         [BrokerController::class, 'store'])   ->name('store')  ->middleware('check.permission:brokers.create');
        Route::get('{id}/edit',  [BrokerController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:brokers.edit');
        Route::put('{id}',       [BrokerController::class, 'update'])  ->name('update') ->middleware('check.permission:brokers.edit');
        Route::delete('{id}',    [BrokerController::class, 'destroy']) ->name('destroy')->middleware('check.permission:brokers.delete');
    });

    Route::get('/{type}/import',  [PartyImportController::class, 'form'])  ->whereIn('type', ['customer', 'vendor'])->name('parties.import.form')->middleware('check.permission:customers.create');
    Route::post('/{type}/import', [PartyImportController::class, 'import'])->whereIn('type', ['customer', 'vendor'])->name('parties.import')->middleware('check.permission:customers.create');

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 3 — LOCATIONS
    // ════════════════════════════════════════════════════════════════
    Route::prefix('locations')->name('locations.')->group(function () {
        Route::get('/',          [LocationController::class, 'index'])   ->name('index')  ->middleware('check.permission:locations.index');
        Route::post('/',         [LocationController::class, 'store'])   ->name('store')  ->middleware('check.permission:locations.create');
        Route::get('{id}/edit',  [LocationController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:locations.edit');
        Route::put('{id}',       [LocationController::class, 'update'])  ->name('update') ->middleware('check.permission:locations.edit');
        Route::delete('{id}',    [LocationController::class, 'destroy']) ->name('destroy')->middleware('check.permission:locations.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 4 — PRODUCT CATEGORIES, MEASUREMENT UNITS, PRODUCTS
    // ════════════════════════════════════════════════════════════════
    Route::prefix('product-categories')->name('product_categories.')->group(function () {
        Route::get('/',          [ProductCategoryController::class, 'index'])   ->name('index')  ->middleware('check.permission:product_categories.index');
        Route::post('/',         [ProductCategoryController::class, 'store'])   ->name('store')  ->middleware('check.permission:product_categories.create');
        Route::get('{id}/edit',  [ProductCategoryController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:product_categories.edit');
        Route::put('{id}',       [ProductCategoryController::class, 'update'])  ->name('update') ->middleware('check.permission:product_categories.edit');
        Route::delete('{id}',    [ProductCategoryController::class, 'destroy']) ->name('destroy')->middleware('check.permission:product_categories.delete');
    });

    Route::prefix('measurement-units')->name('measurement_units.')->group(function () {
        Route::get('/',          [MeasurementUnitController::class, 'index'])   ->name('index')  ->middleware('check.permission:measurement_units.index');
        Route::post('/',         [MeasurementUnitController::class, 'store'])   ->name('store')  ->middleware('check.permission:measurement_units.create');
        Route::get('{id}/edit',  [MeasurementUnitController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:measurement_units.edit');
        Route::put('{id}',       [MeasurementUnitController::class, 'update'])  ->name('update') ->middleware('check.permission:measurement_units.edit');
        Route::delete('{id}',    [MeasurementUnitController::class, 'destroy']) ->name('destroy')->middleware('check.permission:measurement_units.delete');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/',                              [ProductController::class, 'index'])          ->name('index')  ->middleware('check.permission:products.index');
        Route::get('create',                         [ProductController::class, 'create'])         ->name('create') ->middleware('check.permission:products.create');
        Route::get('export',                         [ProductController::class, 'export'])         ->name('export') ->middleware('check.permission:products.index');
        Route::post('/',                              [ProductController::class, 'store'])          ->name('store')  ->middleware('check.permission:products.create');
        Route::get('{id}/edit',                       [ProductController::class, 'edit'])           ->name('edit')   ->middleware('check.permission:products.edit');
        Route::put('{id}',                            [ProductController::class, 'update'])         ->name('update') ->middleware('check.permission:products.edit');
        Route::delete('{id}',                         [ProductController::class, 'destroy'])        ->name('destroy')->middleware('check.permission:products.delete');
        Route::get('import',                          [ProductController::class, 'importForm'])     ->name('import.form')->middleware('check.permission:products.create');
        Route::post('import',                         [ProductController::class, 'import'])         ->name('import')->middleware('check.permission:products.create');
        Route::get('import-xero',                     [ProductController::class, 'xeroImportForm']) ->name('import_xero.form')->middleware('check.permission:products.create');
        Route::post('import-xero',                    [ProductController::class, 'xeroImport'])     ->name('import_xero')->middleware('check.permission:products.create');
    });

    Route::get('helpers/products/attribute-schema/{categoryId}', [ProductController::class, 'attributeSchema'])->name('helpers.products.attribute_schema');

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 5 — USERS, ROLES & PERMISSIONS
    // ════════════════════════════════════════════════════════════════
    Route::resource('roles', RoleController::class)->except(['show'])->middleware('check.permission:user_roles.index');

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/',                    [UserController::class, 'index'])          ->name('index')  ->middleware('check.permission:users.index');
        Route::post('/',                   [UserController::class, 'store'])          ->name('store')  ->middleware('check.permission:users.create');
        Route::get('{id}/edit',            [UserController::class, 'show'])           ->name('edit')   ->middleware('check.permission:users.edit');
        Route::put('{id}',                 [UserController::class, 'update'])         ->name('update') ->middleware('check.permission:users.edit');
        Route::delete('{id}',              [UserController::class, 'destroy'])        ->name('destroy')->middleware('check.permission:users.delete');
        Route::put('{id}/change-password', [UserController::class, 'changePassword']) ->name('changePassword');
        Route::put('{id}/toggle-active',   [UserController::class, 'toggleActive'])   ->name('toggleActive');
        Route::post('change-my-password',  [UserController::class, 'changeMyPassword'])->name('changeMyPassword');
    });

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 6 — SERVICE TYPES
    // ════════════════════════════════════════════════════════════════
    Route::prefix('service-types')->name('service_types.')->group(function () {
        Route::get('/',          [ServiceTypeController::class, 'index'])   ->name('index')  ->middleware('check.permission:service_types.index');
        Route::post('/',         [ServiceTypeController::class, 'store'])   ->name('store')  ->middleware('check.permission:service_types.create');
        Route::get('{id}/edit',  [ServiceTypeController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:service_types.edit');
        Route::put('{id}',       [ServiceTypeController::class, 'update'])  ->name('update') ->middleware('check.permission:service_types.edit');
        Route::delete('{id}',    [ServiceTypeController::class, 'destroy']) ->name('destroy')->middleware('check.permission:service_types.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 7 — CUSTOMER SKU RATES
    // ════════════════════════════════════════════════════════════════
    Route::prefix('customer-sku-rates')->name('customer_sku_rates.')->group(function () {
        Route::get('/',                               [CustomerSkuRateController::class, 'index'])   ->name('index')  ->middleware('check.permission:customer_sku_rates.index');
        Route::post('/',                               [CustomerSkuRateController::class, 'store'])   ->name('store')  ->middleware('check.permission:customer_sku_rates.create');
        Route::get('history/{customerId}/{productId}', [CustomerSkuRateController::class, 'history']) ->name('history')->middleware('check.permission:customer_sku_rates.index');
        Route::get('suggest',                          [CustomerSkuRateController::class, 'suggest']) ->name('suggest')->middleware('check.permission:customer_sku_rates.index');
        Route::delete('{id}',                          [CustomerSkuRateController::class, 'destroy']) ->name('destroy')->middleware('check.permission:customer_sku_rates.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // MASTER SETUP 8 — TERMS & CONDITIONS
    // ════════════════════════════════════════════════════════════════
    Route::prefix('terms-and-conditions')->name('terms_and_conditions.')->group(function () {
        Route::get('/',          [TermAndConditionController::class, 'index'])   ->name('index')  ->middleware('check.permission:terms_and_conditions.index');
        Route::post('/',         [TermAndConditionController::class, 'store'])   ->name('store')  ->middleware('check.permission:terms_and_conditions.create');
        Route::get('{id}/edit',  [TermAndConditionController::class, 'edit'])    ->name('edit')   ->middleware('check.permission:terms_and_conditions.edit');
        Route::put('{id}',       [TermAndConditionController::class, 'update'])  ->name('update') ->middleware('check.permission:terms_and_conditions.edit');
        Route::delete('{id}',    [TermAndConditionController::class, 'destroy']) ->name('destroy')->middleware('check.permission:terms_and_conditions.delete');
    });

    Route::get('helpers/terms-and-conditions/{type}', [TermAndConditionController::class, 'forType'])->name('terms_and_conditions.for_type');

    // Cross-module helper search endpoints
    Route::prefix('helpers')->name('helpers.')->group(function () {
        Route::get('vendors/search',   [VendorController::class, 'search'])->name('vendors.search');
        Route::get('customers/search', [CustomerController::class, 'search'])->name('customers.search');
        Route::get('accounts/search',  [COAController::class, 'search'])->name('accounts.search');
        Route::get('brokers/search',   [BrokerController::class, 'search'])->name('brokers.search');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 1 — FORECASTING / PLANNING
    // ════════════════════════════════════════════════════════════════
    Route::prefix('forecasts')->name('forecasts.')->group(function () {
        Route::get('/',                               [ForecastController::class, 'index'])            ->name('index')  ->middleware('check.permission:forecasts.index');
        Route::get('create',                          [ForecastController::class, 'create'])           ->name('create') ->middleware('check.permission:forecasts.create');
        Route::post('/',                               [ForecastController::class, 'store'])            ->name('store')  ->middleware('check.permission:forecasts.create');
        Route::post('{id}/approve',                    [ForecastController::class, 'approve'])          ->name('approve')->middleware('check.permission:forecasts.edit');
        Route::post('{id}/reject',                     [ForecastController::class, 'reject'])           ->name('reject') ->middleware('check.permission:forecasts.edit');
        Route::delete('{id}',                          [ForecastController::class, 'destroy'])          ->name('destroy')->middleware('check.permission:forecasts.delete');
        Route::get('approved-for-product/{productId}', [ForecastController::class, 'approvedForProduct'])->name('approved_for_product')->middleware('check.permission:forecasts.index');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 2 — CUSTOMER ORDERS (JOBS)
    // ════════════════════════════════════════════════════════════════
    Route::prefix('jobs')->name('jobs.')->group(function () {
        Route::get('/',              [JobController::class, 'index'])       ->name('index')  ->middleware('check.permission:jobs.index');
        Route::get('create',         [JobController::class, 'create'])      ->name('create') ->middleware('check.permission:jobs.create');
        Route::get('suggest-rate',   [JobController::class, 'suggestRate']) ->name('suggest_rate')->middleware('check.permission:jobs.index');
        Route::post('/',             [JobController::class, 'store'])       ->name('store')  ->middleware('check.permission:jobs.create');
        Route::get('{id}',           [JobController::class, 'show'])        ->name('show')   ->middleware('check.permission:jobs.index');
        Route::get('{id}/edit',      [JobController::class, 'edit'])        ->name('edit')   ->middleware('check.permission:jobs.edit');
        Route::get('{id}/print',     [JobController::class, 'print'])       ->name('print')  ->middleware('check.permission:jobs.print');
        Route::put('{id}',           [JobController::class, 'update'])      ->name('update') ->middleware('check.permission:jobs.edit');
        Route::post('{id}/approve',  [JobController::class, 'approve'])     ->name('approve')->middleware('check.permission:jobs.edit');
        Route::post('{id}/reject',   [JobController::class, 'reject'])      ->name('reject') ->middleware('check.permission:jobs.edit');
        Route::delete('{id}',        [JobController::class, 'destroy'])     ->name('destroy')->middleware('check.permission:jobs.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 3 — PURCHASE ORDER (Purchasing / Weaving / Processing)
    //                 + OBJECTIONS + AMENDMENTS
    // ════════════════════════════════════════════════════════════════
    Route::prefix('purchase-orders')->name('purchase_orders.')->group(function () {
        Route::get('/',                                 [PurchaseOrderController::class, 'index'])              ->name('index')  ->middleware('check.permission:purchase_orders.index');
        Route::get('create',                            [PurchaseOrderController::class, 'create'])             ->name('create') ->middleware('check.permission:purchase_orders.create');
        Route::post('calculate',                        [PurchaseOrderController::class, 'calculate'])          ->name('calculate')->middleware('check.permission:purchase_orders.create');        
        Route::get('vendor-locations/{vendorId}',       [PurchaseOrderController::class, 'vendorLocations'])    ->name('vendor_locations')->middleware('check.permission:purchase_orders.index');
        Route::get('category-products/{categoryId}',    [PurchaseOrderController::class, 'categoryProducts'])   ->name('category_products')->middleware('check.permission:purchase_orders.index');
        Route::get('forecasts-for-product/{productId}', [PurchaseOrderController::class, 'forecastsForProduct'])->name('forecasts_for_product')->middleware('check.permission:purchase_orders.index');
        Route::get('job-items/{jobId}',                 [PurchaseOrderController::class, 'jobItems'])           ->name('job_items')->middleware('check.permission:purchase_orders.index');
        Route::post('/',                                 [PurchaseOrderController::class, 'store'])              ->name('store')  ->middleware('check.permission:purchase_orders.create');
        Route::get('{id}/edit',                          [PurchaseOrderController::class, 'edit'])               ->name('edit')   ->middleware('check.permission:purchase_orders.edit');
        Route::put('{id}',                               [PurchaseOrderController::class, 'update'])             ->name('update') ->middleware('check.permission:purchase_orders.edit');
        Route::delete('{id}',                            [PurchaseOrderController::class, 'destroy'])            ->name('destroy')->middleware('check.permission:purchase_orders.delete');
        Route::post('{id}/submit',                       [PurchaseOrderController::class, 'submit'])             ->name('submit') ->middleware('check.permission:purchase_orders.create');
        Route::post('{id}/recall',                       [PurchaseOrderController::class, 'recall'])             ->name('recall') ->middleware('check.permission:purchase_orders.create');
        Route::post('{id}/approve',                      [PurchaseOrderController::class, 'approve'])            ->name('approve')->middleware('check.permission:purchase_orders.edit');
        Route::post('{id}/reject',                       [PurchaseOrderController::class, 'reject'])             ->name('reject') ->middleware('check.permission:purchase_orders.edit');
        Route::post('{id}/revert-approval',              [PurchaseOrderController::class, 'revertApproval'])     ->name('revert') ->middleware('check.permission:purchase_orders.edit');
        Route::get('{id}/print',                         [PurchaseOrderController::class, 'print'])              ->name('print')  ->middleware('check.permission:purchase_orders.print');
        Route::get('{id}',                               [PurchaseOrderController::class, 'show'])               ->name('show')   ->middleware('check.permission:purchase_orders.index');

        // Amendments
        Route::get('{poId}/amend',  [PurchaseOrderAmendmentController::class, 'create']) ->name('amendments.create')->middleware('check.permission:purchase_orders.edit');
        Route::post('{poId}/amend', [PurchaseOrderAmendmentController::class, 'store'])  ->name('amendments.store') ->middleware('check.permission:purchase_orders.edit');
    });

    Route::prefix('purchase-order-objections')->name('purchase_order_objections.')->group(function () {
        Route::get('/',                    [PurchaseOrderObjectionController::class, 'index'])   ->name('index')  ->middleware('check.permission:purchase_orders.index');
        Route::get('{poId}/create',        [PurchaseOrderObjectionController::class, 'create'])  ->name('create') ->middleware('check.permission:purchase_orders.index');
        Route::post('{poId}',              [PurchaseOrderObjectionController::class, 'store'])   ->name('store')  ->middleware('check.permission:purchase_orders.index');
        Route::post('{id}/resolve',        [PurchaseOrderObjectionController::class, 'resolve']) ->name('resolve')->middleware('check.permission:purchase_orders.edit');
    });

    Route::prefix('purchase-order-amendments')->name('purchase_order_amendments.')->group(function () {
        Route::post('{id}/approve', [PurchaseOrderAmendmentController::class, 'approve'])->name('approve')->middleware('check.permission:purchase_orders.edit');
        Route::post('{id}/reject',  [PurchaseOrderAmendmentController::class, 'reject']) ->name('reject') ->middleware('check.permission:purchase_orders.edit');
    });

    Route::get('purchase-order-objections', [PurchaseOrderObjectionController::class, 'index'])->name('purchase_order_objections.index')->middleware('check.permission:purchase_orders.index');

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 4 — CHALLAN
    // ════════════════════════════════════════════════════════════════
    Route::prefix('challans')->name('challans.')->group(function () {
        Route::get('/',                   [ChallanController::class, 'index'])            ->name('index')  ->middleware('check.permission:challans.index');
        Route::get('pending',             [ChallanController::class, 'pending'])          ->name('pending')->middleware('check.permission:challans.index');
        Route::get('create',              [ChallanController::class, 'create'])           ->name('create') ->middleware('check.permission:challans.create');
        Route::get('po-items/{poId}',     [ChallanController::class, 'poItems'])          ->name('po_items')->middleware('check.permission:challans.index');
        Route::post('/',                  [ChallanController::class, 'store'])            ->name('store')  ->middleware('check.permission:challans.create');
        Route::get('{id}/print',          [ChallanController::class, 'print'])            ->name('print')  ->middleware('check.permission:challans.index');
        Route::get('{id}',                [ChallanController::class, 'show'])             ->name('show')   ->middleware('check.permission:challans.index');
        Route::get('{id}/edit',           [ChallanController::class, 'edit'])             ->name('edit')   ->middleware('check.permission:challans.edit');
        Route::put('{id}',                [ChallanController::class, 'update'])           ->name('update') ->middleware('check.permission:challans.edit');
        // Category incharge inspection (further restricted to the category's incharges in the controller)
        Route::get('{id}/review',         [ChallanController::class, 'reviewForm'])       ->name('review_form')->middleware('check.permission:challans.index');
        Route::post('{id}/review',        [ChallanController::class, 'review'])           ->name('review')     ->middleware('check.permission:challans.index');
        Route::get('{id}/review-direct',  [ChallanController::class, 'reviewDirectForm']) ->name('review_direct_form')->middleware('check.permission:challans.index');
        Route::post('{id}/review-direct', [ChallanController::class, 'reviewDirect'])     ->name('review_direct')     ->middleware('check.permission:challans.index');
        Route::post('{id}/reject-direct', [ChallanController::class, 'rejectDirect'])     ->name('reject_direct')     ->middleware('check.permission:challans.index');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 5 — PURCHASE RECEIVING (all 3 types) + RETURNS
    // ════════════════════════════════════════════════════════════════
    // Opening stock at go-live: own warehouses + greige lying at the mills
    Route::prefix('opening-stock')->name('opening_stock.')->group(function () {
        $c = \App\Http\Controllers\OpeningStockController::class;
        Route::get('/',               [$c, 'index'])        ->name('index')         ->middleware('check.permission:opening_stock.index');
        Route::get('create',          [$c, 'create'])       ->name('create')        ->middleware('check.permission:opening_stock.create');
        Route::get('template',        [$c, 'template'])     ->name('template')      ->middleware('check.permission:opening_stock.create');
        Route::post('import-preview', [$c, 'importPreview'])->name('import_preview')->middleware('check.permission:opening_stock.create');
        Route::post('/',              [$c, 'store'])        ->name('store')         ->middleware('check.permission:opening_stock.create');
        Route::get('{id}',            [$c, 'show'])         ->name('show')          ->middleware('check.permission:opening_stock.index')->whereNumber('id');
        Route::get('{id}/edit',       [$c, 'edit'])         ->name('edit')          ->middleware('check.permission:opening_stock.edit')->whereNumber('id');
        Route::put('{id}',            [$c, 'update'])       ->name('update')        ->middleware('check.permission:opening_stock.edit')->whereNumber('id');
        Route::post('{id}/approve',   [$c, 'approve'])      ->name('approve')       ->middleware('check.permission:opening_stock.approve')->whereNumber('id');
        Route::delete('{id}',         [$c, 'destroy'])      ->name('destroy')       ->middleware('check.permission:opening_stock.delete')->whereNumber('id');
    });

    // Mill bills: the mill's processing bill matched to its GRNs
    Route::prefix('mill-bills')->name('mill_bills.')->group(function () {
        $c = \App\Http\Controllers\MillBillController::class;
        Route::get('/',            [$c, 'index']) ->name('index') ->middleware('check.permission:mill_bills.index');
        Route::get('create',       [$c, 'create'])->name('create')->middleware('check.permission:mill_bills.create');
        Route::post('/',           [$c, 'store']) ->name('store') ->middleware('check.permission:mill_bills.create');
        Route::get('{id}',         [$c, 'show'])  ->name('show')  ->middleware('check.permission:mill_bills.index')->whereNumber('id');
        Route::get('{id}/print',   [$c, 'print']) ->name('print') ->middleware('check.permission:mill_bills.print')->whereNumber('id');
        Route::post('{id}/cancel', [$c, 'cancel'])->name('cancel')->middleware('check.permission:mill_bills.delete')->whereNumber('id');
    });

    Route::prefix('production-expenses')->name('production_expenses.')->group(function () {
        $c = \App\Http\Controllers\ProductionExpenseController::class;
        Route::get('/',         [$c, 'index'])  ->name('index')  ->middleware('check.permission:production_orders.index');
        Route::post('/',        [$c, 'store'])  ->name('store')  ->middleware('check.permission:production_orders.index');
        Route::put('{id}',      [$c, 'update']) ->name('update') ->middleware('check.permission:production_orders.index')->whereNumber('id');
        Route::delete('{id}',   [$c, 'destroy'])->name('destroy')->middleware('check.permission:production_orders.index')->whereNumber('id');
    });
    Route::prefix('wht-notes')->name('wht_notes.')->group(function () {
        $c = \App\Http\Controllers\WhtNoteController::class;
        Route::get('/',       [$c, 'index'])  ->name('index')  ->middleware('check.permission:vouchers.index');
        Route::post('/',      [$c, 'store'])  ->name('store')  ->middleware('check.permission:vouchers.index');
        Route::delete('{id}', [$c, 'destroy'])->name('destroy')->middleware('check.permission:vouchers.index')->whereNumber('id');
    });
    Route::prefix('bank-statements')->name('bank_statements.')->group(function () {
        $c = \App\Http\Controllers\BankStatementController::class;
        Route::get('/',         [$c, 'index'])  ->name('index')  ->middleware('check.permission:vouchers.index');
        Route::get('import',    [$c, 'create']) ->name('create') ->middleware('check.permission:vouchers.index');
        Route::post('prepare',  [$c, 'prepare'])->name('prepare')->middleware('check.permission:vouchers.index');
        Route::post('/',        [$c, 'store'])  ->name('store')  ->middleware('check.permission:vouchers.index');
        Route::get('{id}',      [$c, 'show'])   ->name('show')   ->middleware('check.permission:vouchers.index')->whereNumber('id');
        Route::delete('{id}',   [$c, 'destroy'])->name('destroy')->middleware('check.permission:vouchers.index')->whereNumber('id');
    });
    Route::get('activity-log', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity_logs.index');
    Route::get('accounts-dashboard', [\App\Http\Controllers\AccountsDashboardController::class, 'index'])->name('accounts.dashboard');

    Route::prefix('purchase-receivings')->name('purchase_receivings.')->group(function () {
        Route::get('/',                  [PurchaseReceivingController::class, 'index'])       ->name('index')  ->middleware('check.permission:purchase_receivings.index');
        Route::get('create/{challanId}', [PurchaseReceivingController::class, 'create'])       ->name('create') ->middleware('check.permission:purchase_receivings.create');
        Route::post('/',                 [PurchaseReceivingController::class, 'store'])        ->name('store')  ->middleware('check.permission:purchase_receivings.create');
        Route::post('store-weaving',     [PurchaseReceivingController::class, 'storeWeaving'])  ->name('store_weaving')->middleware('check.permission:purchase_receivings.create');
        Route::get('{id}/print',         [PurchaseReceivingController::class, 'print'])        ->name('print')  ->middleware('check.permission:purchase_receivings.index');
        Route::get('{id}',               [PurchaseReceivingController::class, 'show'])         ->name('show')   ->middleware('check.permission:purchase_receivings.index');
        Route::post('{id}/approve',      [PurchaseReceivingController::class, 'approve'])      ->name('approve')->middleware('check.permission:purchase_receivings.edit');
        Route::post('{id}/unapprove',    [PurchaseReceivingController::class, 'unapprove'])    ->name('unapprove')->middleware('check.permission:purchase_receivings.edit');
        Route::get('{id}/edit',          [PurchaseReceivingController::class, 'edit'])         ->name('edit')   ->middleware('check.permission:purchase_receivings.edit');
        Route::put('{id}',               [PurchaseReceivingController::class, 'update'])       ->name('update') ->middleware('check.permission:purchase_receivings.edit');
        Route::post('{id}/reject',       [PurchaseReceivingController::class, 'reject'])       ->name('reject') ->middleware('check.permission:purchase_receivings.edit');
        Route::post('{id}/invoice',      [PurchaseReceivingController::class, 'saveInvoice'])  ->name('invoice')->middleware('check.permission:purchase_receivings.index');
    });

    Route::prefix('purchase-returns')->name('purchase_returns.')->group(function () {
        Route::get('/',                    [PurchaseReturnController::class, 'index'])  ->name('index')  ->middleware('check.permission:purchase_returns.index');
        Route::get('create/{receivingId}', [PurchaseReturnController::class, 'create']) ->name('create') ->middleware('check.permission:purchase_returns.create');
        Route::post('/',                    [PurchaseReturnController::class, 'store'])  ->name('store')  ->middleware('check.permission:purchase_returns.create');
        Route::get('{id}/edit',             [PurchaseReturnController::class, 'edit'])   ->name('edit')   ->middleware('check.permission:purchase_returns.edit');
        Route::put('{id}',                  [PurchaseReturnController::class, 'update']) ->name('update') ->middleware('check.permission:purchase_returns.edit');
    });

    // ════════════════════════════════════════════════════════════════
    // REPORTS — Yarn, Greige, Packaging Material (each family has its own reports.* permission)
    Route::get('reports', [\App\Http\Controllers\ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{group}/{key}', [\App\Http\Controllers\ReportController::class, 'show'])
        ->where(['group' => 'yarn|greige|packaging|processing|accounts', 'key' => '[a-z_]+'])->name('reports.show');

    // OPERATIONAL 6 — ISSUANCE (Yarn for Weaving, Greige for Processing, …)
    // ════════════════════════════════════════════════════════════════
    Route::prefix('issuances')->name('issuances.')->group(function () {
        Route::get('/',                 [IssuanceController::class, 'index'])     ->name('index')  ->middleware('check.permission:issuances.index');
        Route::get('create',            [IssuanceController::class, 'create'])    ->name('create') ->middleware('check.permission:issuances.create');
        Route::get('po-details/{poId}', [IssuanceController::class, 'poDetails']) ->name('po_details')->middleware('check.permission:issuances.index');
        Route::get('job-details/{jobId}', [IssuanceController::class, 'jobDetails'])->name('job_details')->middleware('check.permission:issuances.index');
        Route::post('/',                [IssuanceController::class, 'store'])     ->name('store')  ->middleware('check.permission:issuances.create');
        Route::get('{id}',              [IssuanceController::class, 'show'])      ->name('show')   ->middleware('check.permission:issuances.index');
        Route::get('{id}/edit',         [IssuanceController::class, 'edit'])      ->name('edit')   ->middleware('check.permission:issuances.edit');
        Route::put('{id}',              [IssuanceController::class, 'update'])    ->name('update') ->middleware('check.permission:issuances.edit');
        Route::delete('{id}',           [IssuanceController::class, 'destroy'])   ->name('destroy')->middleware('check.permission:issuances.delete');
        Route::get('{id}/print',        [IssuanceController::class, 'print'])     ->name('print')  ->middleware('check.permission:issuances.print');
        Route::post('{id}/gate-out',    [IssuanceController::class, 'gateOut'])   ->name('gate_out')->middleware('check.permission:stock_movements.gate');
    });
    // Old bookmarks
    Route::redirect('yarn-issues', 'issuances');
    Route::redirect('yarn-issues/create', 'issuances/create?type=yarn_weaving');

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 7 — STOCK MOVEMENT + GATE PASS / CHALLAN OUT
    // ════════════════════════════════════════════════════════════════
    Route::get('jobs/{id}/dispatch',  [\App\Http\Controllers\JobDispatchController::class, 'create'])->name('jobs.dispatch')      ->middleware('check.permission:jobs.edit');
    Route::post('jobs/{id}/dispatch', [\App\Http\Controllers\JobDispatchController::class, 'store']) ->name('jobs.dispatch.store')->middleware('check.permission:jobs.edit');
    Route::post('jobs/{id}/tolerance', [\App\Http\Controllers\JobDispatchController::class, 'tolerance'])->name('jobs.tolerance')->middleware('check.permission:jobs.edit');

    Route::get('statements', [\App\Http\Controllers\StatementController::class, 'index'])->name('statements.index')->middleware('check.permission:reports.processing');

    Route::prefix('customer-invoices')->name('customer_invoices.')->group(function () {
        Route::get('/',                     [\App\Http\Controllers\CustomerInvoiceController::class, 'index'])      ->name('index')     ->middleware('check.permission:customer_invoices.index');
        Route::get('create',                [\App\Http\Controllers\CustomerInvoiceController::class, 'create'])     ->name('create')    ->middleware('check.permission:customer_invoices.create');
        Route::get('sale',                  [\App\Http\Controllers\CommercialInvoiceController::class, 'pending'])      ->name('sale')      ->middleware('check.permission:customer_invoices.create');
        Route::get('settings',              [\App\Http\Controllers\CommercialInvoiceController::class, 'settings'])     ->name('settings')  ->middleware('check.permission:company_settings.edit');
        Route::put('settings',              [\App\Http\Controllers\CommercialInvoiceController::class, 'saveSettings'])->name('settings.save')->middleware('check.permission:company_settings.edit');
        Route::get('uninvoiced/{customerId}', [\App\Http\Controllers\CustomerInvoiceController::class, 'uninvoiced'])->name('uninvoiced')->middleware('check.permission:customer_invoices.create');
        Route::post('/',                    [\App\Http\Controllers\CustomerInvoiceController::class, 'store'])      ->name('store')     ->middleware('check.permission:customer_invoices.create');
        Route::get('{id}',                  [\App\Http\Controllers\CustomerInvoiceController::class, 'show'])       ->name('show')      ->middleware('check.permission:customer_invoices.index')->whereNumber('id');
        Route::get('{id}/print',            [\App\Http\Controllers\CustomerInvoiceController::class, 'print'])      ->name('print')     ->middleware('check.permission:customer_invoices.print');
        Route::post('{id}/cancel',          [\App\Http\Controllers\CustomerInvoiceController::class, 'cancel'])     ->name('cancel')    ->middleware('check.permission:customer_invoices.delete');
    });
    Route::prefix('customer-returns')->name('customer_returns.')->group(function () {
        Route::get('/',                         [\App\Http\Controllers\CustomerReturnController::class, 'index'])          ->name('index')     ->middleware('check.permission:customer_returns.index');
        Route::get('create',                    [\App\Http\Controllers\CustomerReturnController::class, 'create'])         ->name('create')    ->middleware('check.permission:customer_returns.create');
        Route::get('returnable/{customerId}',   [\App\Http\Controllers\CustomerReturnController::class, 'returnable'])     ->name('returnable')->middleware('check.permission:customer_returns.create');
        Route::post('/',                        [\App\Http\Controllers\CustomerReturnController::class, 'store'])          ->name('store')     ->middleware('check.permission:customer_returns.create');
        Route::get('{id}',                      [\App\Http\Controllers\CustomerReturnController::class, 'show'])           ->name('show')      ->middleware('check.permission:customer_returns.index')->whereNumber('id');
        Route::get('credit-notes/{id}',         [\App\Http\Controllers\CustomerReturnController::class, 'creditNote'])     ->name('credit_note')->middleware('check.permission:customer_returns.index');
        Route::post('credit-notes/{id}/apply',  [\App\Http\Controllers\CustomerReturnController::class, 'applyCreditNote'])->name('credit_note.apply')->middleware('check.permission:customer_returns.create');
    });
    Route::prefix('customer-receipts')->name('customer_receipts.')->group(function () {
        Route::get('/',                     [\App\Http\Controllers\CustomerReceiptController::class, 'index'])       ->name('index')        ->middleware('check.permission:customer_receipts.index');
        Route::get('create',                [\App\Http\Controllers\CustomerReceiptController::class, 'create'])      ->name('create')       ->middleware('check.permission:customer_receipts.create');
        Route::get('open-invoices/{customerId}', [\App\Http\Controllers\CustomerReceiptController::class, 'openInvoices'])->name('open_invoices')->middleware('check.permission:customer_receipts.create');
        Route::post('/',                    [\App\Http\Controllers\CustomerReceiptController::class, 'store'])       ->name('store')        ->middleware('check.permission:customer_receipts.create');
        Route::get('{id}',                  [\App\Http\Controllers\CustomerReceiptController::class, 'show'])        ->name('show')         ->middleware('check.permission:customer_receipts.index')->whereNumber('id');
        Route::delete('{id}',               [\App\Http\Controllers\CustomerReceiptController::class, 'destroy'])     ->name('destroy')      ->middleware('check.permission:customer_receipts.delete');
        Route::post('{id}/clear',            [\App\Http\Controllers\CustomerReceiptController::class, 'clear'])       ->name('clear')        ->middleware('check.permission:customer_receipts.edit');
        Route::post('{id}/bounce',           [\App\Http\Controllers\CustomerReceiptController::class, 'bounce'])      ->name('bounce')       ->middleware('check.permission:customer_receipts.edit');
        Route::post('{id}/apply',            [\App\Http\Controllers\CustomerReceiptController::class, 'apply'])       ->name('apply')        ->middleware('check.permission:customer_receipts.create');
    });

    Route::prefix('sale-orders')->name('sale_orders.')->group(function () {
        Route::get('/',              [\App\Http\Controllers\SaleOrderController::class, 'index'])   ->name('index')   ->middleware('check.permission:sale_orders.index');
        Route::get('create',         [\App\Http\Controllers\SaleOrderController::class, 'create'])  ->name('create')  ->middleware('check.permission:sale_orders.create');
        Route::get('sellable',       [\App\Http\Controllers\SaleOrderController::class, 'sellable'])->name('sellable')->middleware('check.permission:sale_orders.index');
        Route::post('/',             [\App\Http\Controllers\SaleOrderController::class, 'store'])   ->name('store')   ->middleware('check.permission:sale_orders.create');
        Route::get('{id}',           [\App\Http\Controllers\SaleOrderController::class, 'show'])    ->name('show')    ->middleware('check.permission:sale_orders.index')->whereNumber('id');
        Route::get('{id}/edit',      [\App\Http\Controllers\SaleOrderController::class, 'edit'])    ->name('edit')    ->middleware('check.permission:sale_orders.edit');
        Route::put('{id}',           [\App\Http\Controllers\SaleOrderController::class, 'update'])  ->name('update')  ->middleware('check.permission:sale_orders.edit');
        Route::get('{id}/print',     [\App\Http\Controllers\SaleOrderController::class, 'print'])   ->name('print')   ->middleware('check.permission:sale_orders.print');
        Route::post('{id}/approve',  [\App\Http\Controllers\SaleOrderController::class, 'approve']) ->name('approve') ->middleware('check.permission:sale_orders.edit');
        Route::post('{id}/reject',   [\App\Http\Controllers\SaleOrderController::class, 'reject'])  ->name('reject')  ->middleware('check.permission:sale_orders.edit');
        Route::post('{id}/close',    [\App\Http\Controllers\SaleOrderController::class, 'close'])   ->name('close')   ->middleware('check.permission:sale_orders.edit');
        Route::post('{id}/deliver',  [\App\Http\Controllers\SaleOrderController::class, 'deliver']) ->name('deliver') ->middleware('check.permission:sale_orders.create');
    });

    // Production order per customer job (kanta → QC → remedy / reprocess → …)
    Route::prefix('production-orders')->name('job_production.')->group(function () {
        $c = \App\Http\Controllers\JobProductionController::class;
        Route::get('/',                         [$c, 'index'])       ->name('index')        ->middleware('check.permission:production_orders.index');
        Route::get('create',                    [$c, 'create'])      ->name('create')       ->middleware('check.permission:production_orders.create');
        Route::get('ongoing',                   [$c, 'ongoing'])     ->name('ongoing')      ->middleware('check.permission:production_orders.index');
        Route::post('/',                        [$c, 'store'])       ->name('store')        ->middleware('check.permission:production_orders.create');
        Route::get('{id}',                      [$c, 'show'])        ->name('show')         ->middleware('check.permission:production_orders.index')->whereNumber('id');
        Route::post('{id}/kanta',               [$c, 'storeKanta'])  ->name('kanta.store')  ->middleware('check.permission:production_orders.create')->whereNumber('id');
        Route::delete('{id}/kanta/{kantaId}',   [$c, 'destroyKanta'])->name('kanta.destroy')->middleware('check.permission:production_orders.delete')->whereNumber('id');
        Route::post('{id}/qc',                  [$c, 'storeQc'])     ->name('qc.store')     ->middleware('check.permission:production_orders.create')->whereNumber('id');
        Route::delete('{id}/qc/{qcId}',         [$c, 'destroyQc'])   ->name('qc.destroy')   ->middleware('check.permission:production_orders.delete')->whereNumber('id');
        Route::post('{id}/remedy/{remedyId}',   [$c, 'remedyStatus'])->name('remedy.status')->middleware('check.permission:production_orders.edit')->whereNumber('id');
        Route::post('{id}/cutting',             [$c, 'storeCut'])    ->name('cutting.store')  ->middleware('check.permission:production_orders.create')->whereNumber('id');
        Route::delete('{id}/cutting/{cutId}',   [$c, 'destroyCut'])  ->name('cutting.destroy')->middleware('check.permission:production_orders.delete')->whereNumber('id');
        // Job closing report, close / reopen
        Route::get('{id}/closing',        [\App\Http\Controllers\JobClosingController::class, 'show'])  ->name('closing')       ->middleware('check.permission:production_orders.index')->whereNumber('id');
        Route::get('{id}/closing/print',  [\App\Http\Controllers\JobClosingController::class, 'print']) ->name('closing.print') ->middleware('check.permission:production_orders.index')->whereNumber('id');
        Route::post('{id}/close',         [\App\Http\Controllers\JobClosingController::class, 'close']) ->name('close')         ->middleware('check.permission:production_orders.edit')->whereNumber('id');
        Route::post('{id}/reopen',        [\App\Http\Controllers\JobClosingController::class, 'reopen'])->name('reopen')        ->middleware('check.permission:production_orders.delete')->whereNumber('id');
        // Dispatch of a final packing list and the commercial invoice
        Route::post('{id}/packing/{plId}/dispatch', [\App\Http\Controllers\PackingListController::class, 'dispatch'])->name('packing.dispatch')->middleware('check.permission:production_orders.edit');
        Route::get('{id}/invoice/create',  [\App\Http\Controllers\CommercialInvoiceController::class, 'create'])->name('invoice.create')->middleware('check.permission:customer_invoices.create');
        Route::post('{id}/invoice',        [\App\Http\Controllers\CommercialInvoiceController::class, 'store']) ->name('invoice.store') ->middleware('check.permission:customer_invoices.create');
        // Packing list (= dispatch sheet) and packaging consumption
        $pk = \App\Http\Controllers\PackingListController::class;
        Route::get('{id}/packing/create',             [$pk, 'create'])          ->name('packing.create')     ->middleware('check.permission:production_orders.create')->whereNumber('id');
        Route::post('{id}/packing',                   [$pk, 'store'])           ->name('packing.store')      ->middleware('check.permission:production_orders.create')->whereNumber('id');
        Route::get('{id}/packing/{plId}',             [$pk, 'show'])            ->name('packing.show')       ->middleware('check.permission:production_orders.index')->whereNumber(['id', 'plId']);
        Route::get('{id}/packing/{plId}/edit',        [$pk, 'edit'])            ->name('packing.edit')       ->middleware('check.permission:production_orders.edit')->whereNumber(['id', 'plId']);
        Route::put('{id}/packing/{plId}',             [$pk, 'update'])          ->name('packing.update')     ->middleware('check.permission:production_orders.edit')->whereNumber(['id', 'plId']);
        Route::post('{id}/packing/{plId}/finalize',   [$pk, 'finalize'])        ->name('packing.finalize')   ->middleware('check.permission:production_orders.edit')->whereNumber(['id', 'plId']);
        Route::post('{id}/packing/{plId}/reopen',     [$pk, 'reopen'])          ->name('packing.reopen')     ->middleware('check.permission:production_orders.edit')->whereNumber(['id', 'plId']);
        Route::delete('{id}/packing/{plId}',          [$pk, 'destroy'])         ->name('packing.destroy')    ->middleware('check.permission:production_orders.delete')->whereNumber(['id', 'plId']);
        Route::get('{id}/packing/{plId}/print',       [$pk, 'print'])           ->name('packing.print')      ->middleware('check.permission:production_orders.index')->whereNumber(['id', 'plId']);
        Route::get('{id}/packing/{plId}/consumption', [$pk, 'printConsumption'])->name('packing.consumption')->middleware('check.permission:production_orders.index')->whereNumber(['id', 'plId']);
    });
    Route::prefix('cutting-program')->name('cutting_programs.')->group(function () {
        $c = \App\Http\Controllers\CuttingProgramController::class;
        Route::get('/',          [$c, 'index'])     ->name('index')    ->middleware('check.permission:cutting_programs.index');
        Route::get('import',     [$c, 'importForm'])->name('import')   ->middleware('check.permission:cutting_programs.create');
        Route::post('preview',   [$c, 'preview'])   ->name('preview')  ->middleware('check.permission:cutting_programs.create');
        Route::post('confirm',   [$c, 'confirm'])   ->name('confirm')  ->middleware('check.permission:cutting_programs.create');
        Route::delete('{id}',    [$c, 'destroy'])   ->name('destroy')  ->middleware('check.permission:cutting_programs.delete')->whereNumber('id');
    });
    Route::prefix('production-masters')->name('production_masters.')->group(function () {
        $c = \App\Http\Controllers\ProductionMasterController::class;
        Route::get('/',         [$c, 'index'])  ->name('index')  ->middleware('check.permission:production_masters.index');
        Route::post('/',        [$c, 'store'])  ->name('store')  ->middleware('check.permission:production_masters.create');
        Route::put('{id}',      [$c, 'update']) ->name('update') ->middleware('check.permission:production_masters.edit');
        Route::delete('{id}',   [$c, 'destroy'])->name('destroy')->middleware('check.permission:production_masters.delete');
    });

    Route::prefix('production')->name('production.')->group(function () {
        Route::get('/',                    [\App\Http\Controllers\ProductionController::class, 'index'])   ->name('index')   ->middleware('check.permission:production_orders.index');
        Route::get('packaging-list',       [\App\Http\Controllers\ProductionController::class, 'bom'])     ->name('bom')     ->middleware('check.permission:production_orders.index');
        Route::post('packaging-list',      [\App\Http\Controllers\ProductionController::class, 'saveBom']) ->name('bom.save')->middleware('check.permission:production_orders.edit');
        Route::get('job-items/{jobId}',    [\App\Http\Controllers\ProductionController::class, 'jobItems'])->name('job_items')->middleware('check.permission:production_orders.create');
        Route::get('{type}/create',        [\App\Http\Controllers\ProductionController::class, 'create'])  ->name('create')  ->middleware('check.permission:production_orders.create')->whereIn('type', ['cutting', 'packing']);
        Route::get('{type}/stock',         [\App\Http\Controllers\ProductionController::class, 'stock'])   ->name('stock')   ->middleware('check.permission:production_orders.create')->whereIn('type', ['cutting', 'packing']);
        Route::post('{type}',              [\App\Http\Controllers\ProductionController::class, 'store'])   ->name('store')   ->middleware('check.permission:production_orders.create')->whereIn('type', ['cutting', 'packing']);
        Route::get('{id}',                 [\App\Http\Controllers\ProductionController::class, 'show'])    ->name('show')    ->middleware('check.permission:production_orders.index')->whereNumber('id');
    });

    Route::prefix('reprocess')->name('reprocess.')->group(function () {
        Route::get('/',          [\App\Http\Controllers\ReprocessController::class, 'index'])    ->name('index')    ->middleware('check.permission:purchase_orders.index');
        Route::get('create',     [\App\Http\Controllers\ReprocessController::class, 'create'])   ->name('create')   ->middleware('check.permission:purchase_orders.create');
        Route::get('available',  [\App\Http\Controllers\ReprocessController::class, 'available'])->name('available')->middleware('check.permission:purchase_orders.create');
        Route::post('/',         [\App\Http\Controllers\ReprocessController::class, 'store'])    ->name('store')    ->middleware('check.permission:purchase_orders.create');
    });

    Route::prefix('qc-inspections')->name('qc_inspections.')->group(function () {
        Route::get('/',                    [\App\Http\Controllers\QcInspectionController::class, 'index'])  ->name('index') ->middleware('check.permission:qc_inspections.index');
        Route::post('start/{receivingId}', [\App\Http\Controllers\QcInspectionController::class, 'start'])  ->name('start') ->middleware('check.permission:qc_inspections.create');
        Route::get('{id}',                 [\App\Http\Controllers\QcInspectionController::class, 'show'])   ->name('show')  ->middleware('check.permission:qc_inspections.index');
        Route::put('{id}',                 [\App\Http\Controllers\QcInspectionController::class, 'update']) ->name('update')->middleware('check.permission:qc_inspections.create');
        Route::post('{id}/reopen',         [\App\Http\Controllers\QcInspectionController::class, 'reopen']) ->name('reopen')->middleware('check.permission:qc_inspections.edit');
        Route::get('{id}/print',           [\App\Http\Controllers\QcInspectionController::class, 'print'])  ->name('print') ->middleware('check.permission:qc_inspections.print');
    });

    Route::prefix('stock-movements')->name('stock_movements.')->group(function () {
        Route::get('/',              [StockMovementController::class, 'index'])         ->name('index')   ->middleware('check.permission:stock_movements.index');
        Route::get('gate',           [StockMovementController::class, 'gate'])          ->name('gate')    ->middleware('check.permission:stock_movements.gate');
        Route::get('create',         [StockMovementController::class, 'create'])        ->name('create')  ->middleware('check.permission:stock_movements.create');
        Route::get('available-lots', [StockMovementController::class, 'availableLots']) ->name('available_lots')->middleware('check.permission:stock_movements.index');
        Route::post('/',             [StockMovementController::class, 'store'])         ->name('store')   ->middleware('check.permission:stock_movements.create');
        Route::get('{id}',           [StockMovementController::class, 'show'])          ->name('show')    ->middleware('check.permission:stock_movements.index');
        Route::get('{id}/gate-pass', [StockMovementController::class, 'gatePass'])      ->name('gate_pass')->middleware('check.permission:stock_movements.index');
        // approve / reject / receive are further limited to the location in-charge (or superadmin) in the controller
        Route::post('{id}/approve',  [StockMovementController::class, 'approve'])       ->name('approve') ->middleware('check.permission:stock_movements.index');
        Route::post('{id}/reject',   [StockMovementController::class, 'reject'])        ->name('reject')  ->middleware('check.permission:stock_movements.index');
        Route::post('{id}/revert-approval', [StockMovementController::class, 'revertApproval'])->name('revert')->middleware('check.permission:stock_movements.index');
        Route::get('{id}/edit',      [StockMovementController::class, 'edit'])          ->name('edit')    ->middleware('check.permission:stock_movements.create');
        Route::get('{id}/correct',   [StockMovementController::class, 'correctForm'])   ->name('correct_form')->middleware('check.permission:stock_movements.index');
        Route::post('{id}/correct',  [StockMovementController::class, 'correctInTransit'])->name('correct') ->middleware('check.permission:stock_movements.index');
        Route::post('{id}/cancel-transit', [StockMovementController::class, 'cancelInTransit'])->name('cancel_transit')->middleware('check.permission:stock_movements.index');
        Route::put('{id}',           [StockMovementController::class, 'update'])        ->name('update')  ->middleware('check.permission:stock_movements.create');
        Route::post('{id}/gate-out', [StockMovementController::class, 'gateOut'])       ->name('gate_out')->middleware('check.permission:stock_movements.gate');
        Route::post('{id}/receive',  [StockMovementController::class, 'receive'])       ->name('receive') ->middleware('check.permission:stock_movements.index');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 8 — PROCESSING ISSUE (Mill employee, lot-tracked)
    // ════════════════════════════════════════════════════════════════
    Route::prefix('processing-issues')->name('processing_issues.')->group(function () {
        Route::get('/',                 [ProcessingIssueController::class, 'index'])         ->name('index')  ->middleware('check.permission:processing_issues.index');
        Route::get('create',            [ProcessingIssueController::class, 'create'])        ->name('create') ->middleware('check.permission:processing_issues.create');
        Route::get('po-details/{poId}', [ProcessingIssueController::class, 'poDetails'])      ->name('po_details')->middleware('check.permission:processing_issues.index');
        Route::get('available-stock',   [ProcessingIssueController::class, 'availableStock']) ->name('available_stock')->middleware('check.permission:processing_issues.index');
        Route::post('/',                 [ProcessingIssueController::class, 'store'])          ->name('store')  ->middleware('check.permission:processing_issues.create');
        Route::delete('{id}',            [ProcessingIssueController::class, 'destroy'])        ->name('destroy')->middleware('check.permission:processing_issues.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 9 — VOUCHER ENGINE
    // ════════════════════════════════════════════════════════════════
    Route::prefix('vouchers/{type}')->name('vouchers.')->group(function () {
        Route::get('/',        [VoucherController::class, 'index'])   ->name('index')  ->middleware('check.permission:vouchers.index');
        Route::get('create',   [VoucherController::class, 'create'])  ->name('create') ->middleware('check.permission:vouchers.create');
        Route::post('/',       [VoucherController::class, 'store'])   ->name('store')  ->middleware('check.permission:vouchers.create');
        Route::get('{id}',     [VoucherController::class, 'show'])    ->name('show')   ->middleware('check.permission:vouchers.index');
        Route::get('{id}/edit', [VoucherController::class, 'edit'])   ->name('edit')   ->middleware('check.permission:vouchers.edit');
        Route::put('{id}',     [VoucherController::class, 'update'])  ->name('update') ->middleware('check.permission:vouchers.edit');
        Route::delete('{id}',  [VoucherController::class, 'destroy']) ->name('destroy')->middleware('check.permission:vouchers.delete');
    });

    // ════════════════════════════════════════════════════════════════
    // OPERATIONAL 10 — PDC (POST DATED CHEQUES)
    // ════════════════════════════════════════════════════════════════
    Route::prefix('pdcs')->name('pdcs.')->group(function () {
        Route::get('/',                      [PdcController::class, 'index'])     ->name('index')  ->middleware('check.permission:pdcs.index');
        Route::get('uncleared',              [PdcController::class, 'uncleared']) ->name('uncleared')->middleware('check.permission:pdcs.index');
        Route::get('{id}',                   [PdcController::class, 'show'])      ->name('show')   ->middleware('check.permission:pdcs.index');
        Route::post('{id}/cheques',          [PdcController::class, 'addCheque']) ->name('add_cheque')->middleware('check.permission:pdcs.edit');
        Route::post('{id}/cheques/batch',    [PdcController::class, 'addCheques'])->name('add_cheques')->middleware('check.permission:pdcs.edit');
        Route::post('cheques/{id}/signed',   [PdcController::class, 'markSigned']) ->name('mark_signed') ->middleware('check.permission:pdcs.edit');
        Route::post('cheques/{id}/issued',   [PdcController::class, 'markIssued']) ->name('mark_issued') ->middleware('check.permission:pdcs.edit');
        Route::post('cheques/{id}/cleared',  [PdcController::class, 'markCleared'])->name('mark_cleared')->middleware('check.permission:pdcs.edit');
        Route::post('cheques/{id}/bounced',  [PdcController::class, 'markBounced'])->name('mark_bounced')->middleware('check.permission:pdcs.edit');
    });

});

// Uploaded files (challan photos, voice notes). Works without `php artisan storage:link`.
Route::get('media/{path}', [MediaController::class, 'show'])->where('path', '.*')->name('media.show');