<?php

use App\Http\Controllers\Api\V1;
use App\Support\Documentables;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [V1\AuthController::class, 'login'])->middleware('throttle:login');
    // Telegram webhook — sir sarlavha bilan himoyalangan (autentifikatsiyasiz)
    Route::post('telegram/webhook', V1\TelegramWebhookController::class)->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        // Auth va profil
        Route::post('auth/logout', [V1\AuthController::class, 'logout']);
        Route::get('auth/me', [V1\AuthController::class, 'me']);
        Route::put('profile', [V1\ProfileController::class, 'update']);
        Route::put('profile/password', [V1\ProfileController::class, 'password']);

        Route::get('lookups', V1\LookupController::class);

        // Bildirishnomalar va profil sozlamalari
        Route::get('notifications', [V1\NotificationController::class, 'index']);
        Route::get('notifications/unread-count', [V1\NotificationController::class, 'unreadCount']);
        Route::post('notifications/read-all', [V1\NotificationController::class, 'readAll']);
        Route::post('notifications/{id}/read', [V1\NotificationController::class, 'read'])->whereUuid('id');
        Route::get('profile/notification-preferences', [V1\ProfileNotificationController::class, 'preferences']);
        Route::put('profile/notification-preferences', [V1\ProfileNotificationController::class, 'updatePreferences']);
        Route::get('profile/telegram', [V1\ProfileNotificationController::class, 'telegram']);
        Route::post('profile/telegram/link', [V1\ProfileNotificationController::class, 'link'])->middleware('throttle:10,1');
        Route::delete('profile/telegram', [V1\ProfileNotificationController::class, 'unlink']);

        // Tashkiliy tuzilma
        Route::apiResource('organizations', V1\OrganizationController::class);
        Route::apiResource('departments', V1\DepartmentController::class);

        // Foydalanuvchilar va rollar
        Route::apiResource('users', V1\UserController::class);
        Route::get('permissions', [V1\RoleController::class, 'permissions']);
        Route::apiResource('roles', V1\RoleController::class)->except('show');

        // Katalog
        Route::apiResource('categories', V1\CategoryController::class);
        Route::apiResource('units', V1\UnitController::class);
        Route::apiResource('catalog-items', V1\CatalogItemController::class);

        // Yillik talabnomalar
        Route::get('annual-plans/import-template', [V1\AnnualPlanController::class, 'importTemplate']);
        Route::apiResource('annual-plans', V1\AnnualPlanController::class);
        Route::post('annual-plans/{annual_plan}/transitions/{action}', [V1\AnnualPlanController::class, 'transition'])->where('action', '[a-z_]+');
        Route::get('annual-plans/{annual_plan}/versions', [V1\AnnualPlanController::class, 'versions']);
        Route::get('annual-plans/{annual_plan}/versions/{version}', [V1\AnnualPlanController::class, 'version'])->whereNumber('version');
        Route::get('annual-plans/{annual_plan}/export', [V1\AnnualPlanController::class, 'export']);
        Route::scopeBindings()->group(function () {
            Route::get('annual-plans/{annual_plan}/items', [V1\AnnualPlanItemController::class, 'index']);
            Route::post('annual-plans/{annual_plan}/items', [V1\AnnualPlanItemController::class, 'store']);
            Route::put('annual-plans/{annual_plan}/items/{item}', [V1\AnnualPlanItemController::class, 'update']);
            Route::delete('annual-plans/{annual_plan}/items/{item}', [V1\AnnualPlanItemController::class, 'destroy']);
        });

        // Xarid so‘rovlari va kelishuv
        Route::post('purchase-requests/check-limits', [V1\PurchaseRequestController::class, 'checkLimits']);
        Route::apiResource('purchase-requests', V1\PurchaseRequestController::class);
        Route::post('purchase-requests/{purchase_request}/transitions/{action}', [V1\PurchaseRequestController::class, 'transition'])->where('action', '[a-z_]+');
        Route::post('purchase-requests/{purchase_request}/send-to-ssc', [V1\PurchaseRequestController::class, 'sendToSsc']);
        Route::scopeBindings()->group(function () {
            Route::post('purchase-requests/{purchase_request}/items/{item}/stock-check', [V1\PurchaseRequestStockController::class, 'check']);
            Route::get('purchase-requests/{purchase_request}/items/{item}/similar-stock', [V1\PurchaseRequestStockController::class, 'similar']);
            Route::post('purchase-requests/{purchase_request}/items/{item}/reserve', [V1\PurchaseRequestStockController::class, 'reserve']);
        });
        Route::get('approvals/inbox', [V1\ApprovalController::class, 'inbox']);
        Route::get('nav-counts', [V1\ApprovalController::class, 'navCounts']);

        // Dashboard
        Route::get('dashboard', V1\DashboardController::class)->middleware('can:dashboard.view');

        // Hisobotlar va audit
        Route::middleware('can:reports.view')->group(function () {
            Route::get('reports', [V1\ReportController::class, 'index']);
            Route::get('reports/{key}', [V1\ReportController::class, 'show'])->where('key', '[a-z-]+');
            Route::get('reports/{key}/export', [V1\ReportController::class, 'export'])->where('key', '[a-z-]+')
                ->middleware(['can:reports.export', 'throttle:30,1']);
        });
        Route::middleware('can:audit.view')->group(function () {
            Route::get('activity-logs', [V1\ActivityLogController::class, 'index']);
            Route::get('activity-logs/actions', [V1\ActivityLogController::class, 'actions']);
        });

        // SSC xarid topshiriqlari va bosqichlari
        Route::get('procurement-assignments', [V1\ProcurementAssignmentController::class, 'index']);
        Route::get('procurement-assignments/{procurement_assignment}', [V1\ProcurementAssignmentController::class, 'show']);
        Route::post('procurement-assignments/{procurement_assignment}/accept', [V1\ProcurementAssignmentController::class, 'accept']);
        Route::post('procurement-assignments/{procurement_assignment}/return', [V1\ProcurementAssignmentController::class, 'returnToDepartment']);
        Route::put('procurement-assignments/{procurement_assignment}/responsible', [V1\ProcurementAssignmentController::class, 'responsible']);
        Route::post('procurement-assignments/{procurement_assignment}/complete', [V1\ProcurementAssignmentController::class, 'complete']);
        Route::get('procurement-assignments/{procurement_assignment}/letter', [V1\ProcurementAssignmentController::class, 'letter']);
        Route::post('procurement-assignments/{procurement_assignment}/letter/regenerate', [V1\ProcurementAssignmentController::class, 'regenerateLetter']);
        Route::put('procurement-stages/{procurement_stage}', [V1\ProcurementStageController::class, 'update']);
        Route::get('procurement-stages/{procurement_stage}/logs', [V1\ProcurementStageController::class, 'logs']);
        Route::post('procurement-stage-templates/reorder', [V1\ProcurementStageTemplateController::class, 'reorder']);
        Route::apiResource('procurement-stage-templates', V1\ProcurementStageTemplateController::class)->except('show');
        Route::get('ssc-users', [V1\ProcurementAssignmentController::class, 'sscUsers']);

        // Ombor
        Route::get('warehouses/import-template', [V1\WarehouseController::class, 'importTemplate']);
        Route::apiResource('warehouses', V1\WarehouseController::class);
        Route::get('stock-balances', [V1\StockController::class, 'balances']);
        Route::get('stock-balances/export', [V1\StockController::class, 'exportBalances']);
        Route::get('stock-movements', [V1\StockController::class, 'movements']);
        Route::post('stock-movements', [V1\StockController::class, 'store']);
        Route::get('stock-movements/export', [V1\StockController::class, 'exportMovements']);
        Route::get('catalog-items/{catalog_item}/stock', [V1\StockController::class, 'catalogItemStock']);
        Route::get('stock-reservations', [V1\StockReservationController::class, 'index']);
        Route::post('stock-reservations/{reservation}/issue', [V1\StockReservationController::class, 'issue']);
        Route::post('stock-reservations/{reservation}/release', [V1\StockReservationController::class, 'release']);

        // Excel import (umumiy)
        Route::get('imports', [V1\ImportController::class, 'index']);
        Route::post('imports', [V1\ImportController::class, 'store'])->middleware('throttle:imports');
        Route::get('imports/{import}', [V1\ImportController::class, 'show']);
        Route::get('imports/{import}/rows', [V1\ImportController::class, 'rows']);
        Route::post('imports/{import}/confirm', [V1\ImportController::class, 'confirm']);
        Route::post('imports/{import}/cancel', [V1\ImportController::class, 'cancel']);
        Route::get('imports/{import}/file', [V1\ImportController::class, 'file']);

        // Hujjatlar, izohlar, timeline (polimorf)
        Route::where(['type' => Documentables::pattern(), 'id' => '[0-9]+'])->group(function () {
            Route::get('{type}/{id}/attachments', [V1\DocumentController::class, 'attachments']);
            Route::post('{type}/{id}/attachments', [V1\DocumentController::class, 'storeAttachment']);
            Route::get('{type}/{id}/comments', [V1\DocumentController::class, 'comments']);
            Route::post('{type}/{id}/comments', [V1\DocumentController::class, 'storeComment']);
            Route::get('{type}/{id}/timeline', [V1\DocumentController::class, 'timeline']);
        });
        Route::get('attachments/{attachment}/download', [V1\AttachmentController::class, 'download']);
        Route::get('attachments/{attachment}/versions', [V1\AttachmentController::class, 'versions']);
        Route::post('attachments/{attachment}/replace', [V1\AttachmentController::class, 'replace']);
        Route::delete('attachments/{attachment}', [V1\AttachmentController::class, 'destroy']);

        // Sozlamalar
        Route::get('settings', [V1\SettingsController::class, 'index']);
        Route::put('settings', [V1\SettingsController::class, 'update']);
        Route::post('settings/telegram/test', [V1\SettingsController::class, 'telegramTest'])->middleware('throttle:5,1');
        Route::get('workflow-transitions', [V1\WorkflowSettingsController::class, 'transitions']);
        Route::put('workflow-transitions/{transition}', [V1\WorkflowSettingsController::class, 'updateTransition']);
        Route::get('request-statuses', [V1\WorkflowSettingsController::class, 'statuses']);
        Route::put('request-statuses/{code}', [V1\WorkflowSettingsController::class, 'updateStatus'])->where('code', '[a-z_]+');
    });
});
