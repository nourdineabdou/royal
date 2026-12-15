<?php

use App\Http\Controllers\Api;
use App\Http\Controllers\ReceptionController;
use App\Http\Controllers\StockScanController;
use Illuminate\Support\Facades\Route;

/*
| API de l'application mobile (préfixe /api). Connexion par jeton :
| « Authorization: Bearer <jeton> » reçu à la connexion.
*/

Route::post('/login', [Api\AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('api.token')->group(function () {
    Route::get('/me', [Api\AuthController::class, 'me']);
    Route::post('/logout', [Api\AuthController::class, 'logout']);
    Route::post('/password', [Api\AuthController::class, 'password']);

    // ── Stock ──
    Route::get('/stocks', [Api\StockController::class, 'index']);
    Route::get('/stocks/{stock}/items', [Api\StockController::class, 'items']);
    Route::get('/stocks/{stock}/levels', [Api\StockController::class, 'levels']);
    Route::get('/stocks/{stock}/movements', [Api\StockController::class, 'movements']);
    Route::get('/catalog', [Api\StockController::class, 'catalog']);
    Route::post('/stock/adjust', [Api\StockController::class, 'adjust']);
    // Mêmes règles que le site : recherche d'un code, sortie par scan, association d'un code inconnu
    Route::post('/scan/lookup', [StockScanController::class, 'lookup']);
    Route::post('/stock/out', [StockScanController::class, 'store']);
    Route::post('/scan/link', [StockScanController::class, 'link']);

    // ── Sortie cuisine ──
    Route::get('/kitchen', [Api\KitchenController::class, 'overview']);
    Route::get('/kitchen/form', [Api\KitchenController::class, 'formData']);
    Route::post('/kitchen/requests', [Api\KitchenController::class, 'store']);
    Route::post('/kitchen/store-requests', [Api\KitchenController::class, 'storeFromStore']);
    Route::get('/kitchen/requests/{kitchenRequest}', [Api\KitchenController::class, 'show']);
    Route::post('/kitchen/requests/{kitchenRequest}/take', [Api\KitchenController::class, 'take']);
    Route::post('/kitchen/requests/{kitchenRequest}/contest', [Api\KitchenController::class, 'contest']);
    Route::post('/kitchen/requests/{kitchenRequest}/cancel', [Api\KitchenController::class, 'cancel']);
    Route::post('/kitchen/requests/{kitchenRequest}/prepare', [Api\KitchenController::class, 'prepare']);
    Route::post('/kitchen/requests/{kitchenRequest}/approve', [Api\KitchenController::class, 'approve']);
    Route::post('/kitchen/requests/{kitchenRequest}/reject', [Api\KitchenController::class, 'reject']);

    // ── Achats ──
    Route::prefix('purchases')->group(function () {
        Route::get('/', [Api\PurchaseController::class, 'overview']);
        Route::get('/deliveries', [Api\PurchaseController::class, 'deliveries']);
        Route::get('/reception-form', [Api\PurchaseController::class, 'receptionForm']);
        // Même enregistrement que le site (quantités relues en base, BC créé pour une réception directe)
        Route::post('/receptions', [ReceptionController::class, 'store']);
        Route::get('/orders', [Api\PurchaseController::class, 'orders']);
        Route::get('/orders/{order}', [Api\PurchaseController::class, 'showOrder']);
        Route::post('/orders/{order}/confirm', [Api\PurchaseController::class, 'confirmOrder']);
        Route::post('/orders/{order}/cancel', [Api\PurchaseController::class, 'cancelOrder']);
        Route::post('/orders/{order}/validate-invoice', [Api\AccountingController::class, 'validateInvoice']);
        Route::get('/requests', [Api\PurchaseController::class, 'requests']);
        Route::post('/requests', [Api\PurchaseController::class, 'storeRequest']);
        Route::get('/requests/{purchaseRequest}', [Api\PurchaseController::class, 'showRequest']);
        Route::post('/requests/{purchaseRequest}/approve', [Api\PurchaseController::class, 'approve']);
        Route::post('/requests/{purchaseRequest}/validate', [Api\PurchaseController::class, 'validateRequest']);
        Route::post('/requests/{purchaseRequest}/reject', [Api\PurchaseController::class, 'reject']);
        Route::get('/ruptures', [Api\PurchaseController::class, 'ruptures']);
    });

    // ── Catalogue des achats : produits, unités, emballages, codes-barres ──
    Route::prefix('catalog')->group(function () {
        Route::get('/products', [Api\CatalogController::class, 'products']);
        Route::get('/products/form', [Api\CatalogController::class, 'productForm']);
        Route::post('/products', [Api\CatalogController::class, 'storeProduct']);
        Route::get('/products/{product}', [Api\CatalogController::class, 'product']);
        Route::put('/products/{product}', [Api\CatalogController::class, 'updateProduct']);
        Route::post('/products/{product}/validate', [Api\CatalogController::class, 'validateProduct']);
        Route::delete('/products/{product}/validate', [Api\CatalogController::class, 'unvalidateProduct']);
        Route::post('/products/{product}/deactivate', [Api\CatalogController::class, 'deactivateProduct']);
        Route::post('/products/{product}/activate', [Api\CatalogController::class, 'activateProduct']);
        Route::delete('/products/{product}', [Api\CatalogController::class, 'destroyProduct']);
        Route::post('/categories', [Api\CatalogController::class, 'storeCategory']);
        Route::get('/units', [Api\CatalogController::class, 'units']);
        Route::post('/units', [Api\CatalogController::class, 'storeUnit']);
        Route::put('/units/{unit}', [Api\CatalogController::class, 'updateUnit']);
        Route::delete('/units/{unit}', [Api\CatalogController::class, 'destroyUnit']);
        Route::get('/packagings', [Api\CatalogController::class, 'packagings']);
        Route::post('/packagings', [Api\CatalogController::class, 'storePackaging']);
        Route::put('/packagings/{packaging}', [Api\CatalogController::class, 'updatePackaging']);
        Route::delete('/packagings/{packaging}', [Api\CatalogController::class, 'destroyPackaging']);
        Route::delete('/codes/{productPackaging}', [Api\CatalogController::class, 'removeCode']);
    });

    // ── Comptabilité ──
    Route::prefix('accounting')->group(function () {
        Route::get('/', [Api\AccountingController::class, 'overview']);
        Route::get('/invoices', [Api\AccountingController::class, 'invoices']);
        Route::get('/invoices/{order}', [Api\AccountingController::class, 'invoice']);
        Route::post('/invoices/{order}/validate', [Api\AccountingController::class, 'validateInvoice']);
        Route::post('/invoices/{order}/pay', [Api\AccountingController::class, 'pay']);
        Route::get('/supplier-balances', [Api\AccountingController::class, 'supplierBalances']);
        Route::get('/expenses', [Api\AccountingController::class, 'expenses']);
        Route::post('/expenses', [Api\AccountingController::class, 'storeExpense']);
        Route::get('/registers', [Api\AccountingController::class, 'registers']);
        Route::get('/registers/{register}', [Api\AccountingController::class, 'register']);
        Route::post('/registers/{register}/validate', [Api\AccountingController::class, 'validateRegister']);
    });
});
