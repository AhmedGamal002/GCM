<?php

use App\Http\Controllers\Api\V1\AssetCapacityCategoryController;
use App\Http\Controllers\Api\V1\AssetController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\NewPasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetLinkController;
use App\Http\Controllers\Api\V1\ClientTripController;
use App\Http\Controllers\Api\V1\DriverTripController;
use App\Http\Controllers\Api\V1\ClientUserController;
use App\Http\Controllers\Api\V1\ContractorUserController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanyImportController;
use App\Http\Controllers\Api\V1\ContractorController;
use App\Http\Controllers\Api\V1\DriverController;
use App\Http\Controllers\Api\V1\FacilityController;
use App\Http\Controllers\Api\V1\MainServiceController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProjectAssetController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OtpController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SustainabilityReportController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\TripController;
use App\Http\Controllers\Api\V1\TripDocumentController;
use App\Http\Controllers\Api\V1\TripOptionController;
use App\Http\Controllers\Api\V1\TripReminderController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SubServiceController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VehicleCategoryController;
use App\Http\Controllers\Api\V1\VehicleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Single login endpoint for the web panel (cookie) and mobile (token)
    // — see LoginController's docblock. No 'tenant' middleware: the
    // tenant isn't known until after credentials are verified.
    Route::post('/auth/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::post('/auth/logout', [LogoutController::class, 'destroy'])->middleware('auth:sanctum');
    Route::post('/auth/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:password-reset');
    Route::post('/auth/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:password-reset');

    Route::middleware(['auth:sanctum', 'tenant'])->group(function () {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [ProfileController::class, 'update']);
        Route::patch('/me/password', [ProfileController::class, 'updatePassword']);

        // Read-only reference data — every tenant role may read it (e.g.
        // for a role-assignment dropdown). No mutation route exists here
        // at all: Role/Permission CRUD lives entirely under
        // routes/platform.php, guard `platform` — see ARCHITECTURE.md §3.5.
        Route::get('/roles', [RoleController::class, 'index']);

        // /users/export MUST be registered before /users/{user} — {user}
        // is a raw int param (see UserController's docblock), so "export"
        // would otherwise be swallowed by {user} and 404 on findOrFail('export').
        Route::get('/users/export', [UserController::class, 'export']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/status', [UserController::class, 'status']);
        Route::get('/users/{user}/images/{type}', [UserController::class, 'downloadImage'])
            ->whereNumber('user')
            ->name('api.users.images.download');

        // Client accounts (Part 6 of Phase 2, FRD V01.14 §1.4) — created and edited only here,
        // never through the generic /users form (see StoreClientUserRequest).
        Route::post('/client-users', [ClientUserController::class, 'store']);
        Route::patch('/client-users/{user}', [ClientUserController::class, 'update'])->whereNumber('user');
        // General settings (system admin only) — the "expiring soon" thresholds for driver / vehicle documents.
        Route::get('/settings/document-expiry', [\App\Http\Controllers\Api\V1\SettingsController::class, 'showDocumentExpiry']);
        Route::patch('/settings/document-expiry', [\App\Http\Controllers\Api\V1\SettingsController::class, 'updateDocumentExpiry']);
        // The contact number (WhatsApp) and how long a sign-in lasts.
        Route::get('/settings/general', [\App\Http\Controllers\Api\V1\SettingsController::class, 'showGeneral']);
        Route::patch('/settings/general', [\App\Http\Controllers\Api\V1\SettingsController::class, 'updateGeneral']);
        // The tenant's outgoing mailbox (system admin only), and its "send test e-mail" button.
        Route::get('/settings/mail', [\App\Http\Controllers\Api\V1\MailSettingsController::class, 'show']);
        Route::patch('/settings/mail', [\App\Http\Controllers\Api\V1\MailSettingsController::class, 'update']);
        Route::post('/settings/mail/test', [\App\Http\Controllers\Api\V1\MailSettingsController::class, 'test'])->middleware('throttle:mail-test');
        // Contractor users (FRD V01.14 §1.4) — same split, see StoreContractorUserRequest.
        Route::post('/contractor-users', [ContractorUserController::class, 'store']);
        Route::patch('/contractor-users/{user}', [ContractorUserController::class, 'update'])->whereNumber('user');

        // Fleet — Vehicles (Week 3). Read-only reference lists first, then
        // the resource. /vehicles/export and /vehicles/stats MUST come
        // before /vehicles/{vehicle} — {vehicle} is a raw int param (see
        // VehicleController's docblock), so those literals would otherwise
        // be swallowed and 404 on findOrFail('export').
        Route::get('/vehicle-categories', [VehicleCategoryController::class, 'index']);
        Route::get('/vehicle-categories/export', [VehicleCategoryController::class, 'export']);
        Route::post('/vehicle-categories', [VehicleCategoryController::class, 'store']);
        Route::get('/vehicle-categories/{category}', [VehicleCategoryController::class, 'show'])->whereNumber('category');
        Route::patch('/vehicle-categories/{category}', [VehicleCategoryController::class, 'update'])->whereNumber('category');
        Route::delete('/vehicle-categories/{category}', [VehicleCategoryController::class, 'destroy'])->whereNumber('category');

        Route::get('/vehicles/export', [VehicleController::class, 'export']);
        Route::get('/vehicles/stats', [VehicleController::class, 'stats']);
        Route::get('/vehicles', [VehicleController::class, 'index']);
        Route::post('/vehicles', [VehicleController::class, 'store']);
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show']);
        Route::patch('/vehicles/{vehicle}', [VehicleController::class, 'update']);
        Route::patch('/vehicles/{vehicle}/status', [VehicleController::class, 'status']);
        Route::get('/vehicles/{vehicle}/documents/{document}/download', [VehicleController::class, 'downloadDocument'])
            ->name('api.vehicles.documents.download');

        // Assets & Supply Hub (Week 3). Capacity categories first (their
        // `index` is open reference data — the vehicle & asset form
        // dropdowns read it), then the assets resource. /assets/export and
        // /assets/stats (and .../asset-capacity-categories/export) MUST
        // come before the {id} routes — same raw-int-param reasoning as
        // /vehicles above.
        Route::get('/asset-capacity-categories', [AssetCapacityCategoryController::class, 'index']);
        Route::get('/asset-capacity-categories/export', [AssetCapacityCategoryController::class, 'export']);
        Route::post('/asset-capacity-categories', [AssetCapacityCategoryController::class, 'store']);
        Route::get('/asset-capacity-categories/{category}', [AssetCapacityCategoryController::class, 'show'])->whereNumber('category');
        Route::patch('/asset-capacity-categories/{category}', [AssetCapacityCategoryController::class, 'update'])->whereNumber('category');

        Route::get('/assets/export', [AssetController::class, 'export']);
        Route::get('/assets/stats', [AssetController::class, 'stats']);
        Route::get('/assets', [AssetController::class, 'index']);
        Route::post('/assets', [AssetController::class, 'store']);
        Route::get('/assets/{asset}', [AssetController::class, 'show'])->whereNumber('asset');
        Route::patch('/assets/{asset}', [AssetController::class, 'update'])->whereNumber('asset');
        Route::patch('/assets/{asset}/status', [AssetController::class, 'status'])->whereNumber('asset');
        // Take the asset back out of its project (client notes PH02, row 63; inserting is POST /projects/{project}/assets).
        Route::delete('/assets/{asset}/project', [ProjectAssetController::class, 'destroy'])->whereNumber('asset');

        // Intermediate waste facilities (FRD §1.8) — /facilities/export and
        // /facilities/stats MUST come before /facilities/{facility}, same
        // raw-int-param reasoning as /vehicles above.
        Route::get('/facilities/export', [FacilityController::class, 'export']);
        Route::get('/facilities/prefix-available', [FacilityController::class, 'prefixAvailable']);
        Route::get('/facilities/stats', [FacilityController::class, 'stats']);
        Route::get('/facilities', [FacilityController::class, 'index']);
        Route::post('/facilities', [FacilityController::class, 'store']);
        Route::get('/facilities/{facility}', [FacilityController::class, 'show'])->whereNumber('facility');
        Route::patch('/facilities/{facility}', [FacilityController::class, 'update'])->whereNumber('facility');
        Route::patch('/facilities/{facility}/status', [FacilityController::class, 'status'])->whereNumber('facility');
        Route::get('/facilities/{facility}/contract', [FacilityController::class, 'downloadContract'])->whereNumber('facility');

        // Services (FRD §1.9) — /main-services/export MUST come before
        // /main-services/{service}. /sub-services/export (the table on a main
        // service's details page) likewise comes before /sub-services/{service}.
        Route::get('/main-services/export', [MainServiceController::class, 'export']);
        Route::get('/main-services', [MainServiceController::class, 'index']);
        Route::post('/main-services', [MainServiceController::class, 'store']);
        Route::get('/main-services/{service}', [MainServiceController::class, 'show'])->whereNumber('service');
        Route::patch('/main-services/{service}', [MainServiceController::class, 'update'])->whereNumber('service');
        Route::patch('/main-services/{service}/status', [MainServiceController::class, 'status'])->whereNumber('service');
        Route::get('/sub-services/export', [SubServiceController::class, 'export']);
        Route::get('/sub-services', [SubServiceController::class, 'index']);
        Route::post('/sub-services', [SubServiceController::class, 'store']);
        Route::get('/sub-services/{service}', [SubServiceController::class, 'show'])->whereNumber('service');
        Route::patch('/sub-services/{service}', [SubServiceController::class, 'update'])->whereNumber('service');
        Route::patch('/sub-services/{service}/status', [SubServiceController::class, 'status'])->whereNumber('service');

        // Client companies (Part 4 of Phase 2, FRD V01.14 §1.11). /companies/export
        // MUST come before /companies/{company} — same reasoning as /vehicles above.
        Route::get('/companies/export', [CompanyController::class, 'export']);
        Route::get('/companies/prefix-available', [CompanyController::class, 'prefixAvailable']);
        // Many companies from an Excel sheet: the template, a preview that saves nothing, then the import.
        Route::get('/companies/import/template', [CompanyImportController::class, 'template']);
        Route::post('/companies/import/preview', [CompanyImportController::class, 'preview']);
        Route::post('/companies/import', [CompanyImportController::class, 'store']);
        Route::get('/companies', [CompanyController::class, 'index']);
        Route::post('/companies', [CompanyController::class, 'store']);
        Route::get('/companies/{company}', [CompanyController::class, 'show'])->whereNumber('company');
        Route::patch('/companies/{company}', [CompanyController::class, 'update'])->whereNumber('company');
        Route::patch('/companies/{company}/status', [CompanyController::class, 'status'])->whereNumber('company');
        Route::get('/companies/{company}/documents/{type}', [CompanyController::class, 'downloadDocument'])
            ->whereNumber('company')
            ->name('api.companies.documents.download');

        // Contractors (Part 3 of Phase 2, FRD V01.14 §1.10). /contractors/export and
        // /contractors/stats MUST come before /contractors/{contractor}.
        Route::get('/contractors/export', [ContractorController::class, 'export']);
        Route::get('/contractors/prefix-available', [ContractorController::class, 'prefixAvailable']);
        Route::get('/contractors/stats', [ContractorController::class, 'stats']);
        Route::get('/contractors', [ContractorController::class, 'index']);
        Route::post('/contractors', [ContractorController::class, 'store']);
        Route::get('/contractors/{contractor}', [ContractorController::class, 'show'])->whereNumber('contractor');
        Route::patch('/contractors/{contractor}', [ContractorController::class, 'update'])->whereNumber('contractor');
        Route::patch('/contractors/{contractor}/status', [ContractorController::class, 'status'])->whereNumber('contractor');
        Route::get('/contractors/{contractor}/documents/{type}', [ContractorController::class, 'downloadDocument'])
            ->whereNumber('contractor')
            ->name('api.contractors.documents.download');

        // Client projects (Part 5 of Phase 2, FRD V01.14 §1.12). /projects/export MUST come
        // before /projects/{project}. A project's assets are GET /assets?project_id=…;
        // inserting one is POST /projects/{project}/assets (FRD §1.7.3).
        Route::get('/projects/export', [ProjectController::class, 'export']);
        Route::get('/projects', [ProjectController::class, 'index']);
        Route::post('/projects', [ProjectController::class, 'store']);
        Route::get('/projects/{project}', [ProjectController::class, 'show'])->whereNumber('project');
        Route::patch('/projects/{project}', [ProjectController::class, 'update'])->whereNumber('project');
        Route::patch('/projects/{project}/status', [ProjectController::class, 'status'])->whereNumber('project');
        Route::post('/projects/{project}/assets', [ProjectAssetController::class, 'store'])->whereNumber('project');

        // /drivers/export and /drivers/stats MUST be registered before
        // /drivers/{driver} — same reasoning as /users/export (see above).
        Route::get('/drivers/export', [DriverController::class, 'export']);
        Route::get('/drivers/stats', [DriverController::class, 'stats']);
        Route::get('/drivers', [DriverController::class, 'index']);
        Route::post('/drivers', [DriverController::class, 'store']);
        Route::get('/drivers/{driver}', [DriverController::class, 'show']);
        Route::patch('/drivers/{driver}', [DriverController::class, 'update']);
        Route::post('/drivers/{driver}/entry-permits', [DriverController::class, 'addEntryPermit']);
        Route::get('/drivers/{driver}/documents/{type}', [DriverController::class, 'downloadDocument']);
        Route::get('/driver-entry-permits/{permit}/attachment', [DriverController::class, 'downloadEntryPermitAttachment']);

        // ── Phase 3 · 7.3 one-time codes and the client reminder ──
        // The e-mailed code (FRD "ايميل OTP"): ask for one, enter it, ask whether this login is verified. The sensitive
        // trip actions sit behind the `otp` middleware (RequiresOtp). Reminding the client to approve a trip is GCM staff's.
        Route::post('/otp/send', [OtpController::class, 'send'])->middleware('throttle:otp-send');
        Route::post('/otp/verify', [OtpController::class, 'verify'])->middleware('throttle:otp-verify');
        Route::get('/otp/status', [OtpController::class, 'status']);
        Route::post('/trips/{trip}/remind-client', [TripReminderController::class, 'store'])->whereNumber('trip');

        // ── Phase 3 · 8.4 reports (ReportAccess: staff + the client's accounts; the client's project auditor the Excel only) ──
        Route::get('/reports/filters', [ReportController::class, 'filters']);
        Route::get('/reports/charts', [ReportController::class, 'charts']);
        Route::get('/reports/trips-summary/export', [ReportController::class, 'exportTripsSummary']);
        Route::get('/reports/trips-summary', [ReportController::class, 'tripsSummary']);
        // ── 8.5 sustainability reports: asked for, built in the background, downloaded by their owner ──
        Route::get('/reports/sustainability', [SustainabilityReportController::class, 'index']);
        Route::post('/reports/sustainability', [SustainabilityReportController::class, 'store']);
        Route::get('/reports/sustainability/{report}', [SustainabilityReportController::class, 'show'])->whereNumber('report');
        Route::get('/reports/sustainability/{report}/export', [SustainabilityReportController::class, 'export'])->whereNumber('report');

        // ── Phase 3 · 8.3 the signed-in user's dashboard (what he may see of trips, resources, POs + his notifications) ──
        Route::get('/dashboard', [DashboardController::class, 'show']);

        // ── Phase 3 · 8.2 the signed-in user's own in-app notifications (the bell and the notifications page) ──
        Route::get('/notifications/latest', [NotificationController::class, 'latest']);
        Route::post('/notifications/read', [NotificationController::class, 'read']);
        Route::get('/notifications', [NotificationController::class, 'index']);

        // ── Phase 3 · 7.4 GCM's trips (FRD V01.14 §1.14) ──
        // TripPolicy: manage = System Admin / Data Entry, view / export + Auditor. The final approval, rejecting
        // the client's objection and cancelling need the e-mailed code (`otp`, ج15); creating a completed trip
        // directly and accepting the objection don't. Multipart edits: POST with `_method=PATCH`.
        Route::get('/trips/export', [TripController::class, 'export']);
        Route::get('/trips/stats', [TripController::class, 'stats']);
        Route::get('/trips', [TripController::class, 'index']);
        Route::post('/trips', [TripController::class, 'store']);
        Route::get('/trips/{trip}', [TripController::class, 'show'])->whereNumber('trip');
        Route::patch('/trips/{trip}', [TripController::class, 'update'])->whereNumber('trip');
        Route::post('/trips/{trip}/final-approve', [TripController::class, 'finalApprove'])->whereNumber('trip')->middleware('otp');
        Route::post('/trips/{trip}/accept-objection', [TripController::class, 'acceptObjection'])->whereNumber('trip');
        Route::post('/trips/{trip}/reject-objection', [TripController::class, 'rejectObjection'])->whereNumber('trip')->middleware('otp');
        Route::post('/trips/{trip}/cancel', [TripController::class, 'cancel'])->whereNumber('trip')->middleware('otp');
        Route::get('/trips/{trip}/files/{kind}', [TripController::class, 'file'])->whereNumber('trip')->where('kind', '[a-z-]+');

        // ── Phase 3 · 7.5 the client's trips (FRD V01.14 §1.14 "مراجعة العميل للرحلات") ──
        // The list / counters / export / details / files above are open to the client's accounts (their projects
        // only, Trip::scopeVisibleTo). Approving and rejecting need the e-mailed code (`otp`, FRD).
        Route::get('/trips/client-filters', [ClientTripController::class, 'filters']);
        Route::get('/trips/{trip}/client-sub-services', [ClientTripController::class, 'subServices'])->whereNumber('trip');
        Route::post('/trips/{trip}/client-approve', [ClientTripController::class, 'approve'])->whereNumber('trip')->middleware('otp');
        Route::post('/trips/{trip}/client-reject', [ClientTripController::class, 'reject'])->whereNumber('trip')->middleware('otp');

        // ── Phase 3 · 8.1 the trip's generated documents (FRD V01.14 §1.14 "الوثائق المولدة تلقائياً") ──
        // Once the trip is completed: the delivery note / waste manifest inline (staff and client: both; driver and
        // contractor user: the delivery note), and the combined PDF for GCM staff (an /export: vacation and rate limit).
        Route::get('/trips/{trip}/documents/export', [TripDocumentController::class, 'export'])->whereNumber('trip');
        Route::get('/trips/{trip}/documents/{kind}', [TripDocumentController::class, 'show'])->whereNumber('trip')->where('kind', 'delivery-note|waste-manifest');
        // Before the trip is completed: the same documents as a layout preview — the trip's data, no numbers, names, signatures or stamps.
        Route::get('/trips/{trip}/documents/{kind}/preview', [TripDocumentController::class, 'preview'])->whereNumber('trip')->where('kind', 'delivery-note|waste-manifest');

        // ── Phase 3 · 7.6 the driver's trips (FRD V01.14 §1.14 "from the driver's point of view") ──
        // The driver lists and opens his own trips through /trips (Trip::scopeVisibleTo); these two are what only he does.
        Route::post('/driver/trips', [DriverTripController::class, 'store']);
        Route::post('/driver/trips/{trip}/recycle-receipt', [DriverTripController::class, 'attachRecycleReceipt'])->whereNumber('trip');

        // ── Phase 3 · 7.2 the trip form's cascading lists (FRD V01.14 §1.14) ──
        // Read-only; staff form + the driver's own form (TripPolicy). The rules are TripOptions; the server
        // re-checks every choice on save (TripChoiceCheck). Fixed names — B's 7.4 pages build on them.
        Route::prefix('/trips/options')->controller(TripOptionController::class)->group(function () {
            Route::get('/drivers', 'drivers');
            Route::get('/vehicles', 'vehicles');
            Route::get('/companies', 'companies');
            Route::get('/projects', 'projects');
            Route::get('/purchase-orders', 'purchaseOrders');
            Route::get('/main-services', 'mainServices');
            Route::get('/sub-services', 'subServices');
            Route::get('/capacity', 'capacity');
            Route::get('/going-assets', 'goingAssets');
            Route::get('/returning-assets', 'returningAssets');
            Route::get('/facilities', 'facilities');
            Route::get('/client-approvers', 'clientApprovers');
            Route::get('/client-signature', 'clientSignature');
            Route::get('/gcm-approvers', 'gcmApprovers');
            // PH03 row 15: the chosen person's saved signature and stamp, only while he is a choice of the form (TripSigners).
            Route::get('/gcm-signature', 'gcmSignature');
            Route::get('/{side}-signature/{type}', 'signatureImage')->where(['side' => 'client|gcm', 'type' => 'signature|stamp'])->name('api.trips.options.signature-image');
        });

        // ── Phase 3 · 6.2 purchase orders (FRD V01.14 §1.13) ──
        // /purchase-orders/export and /stats MUST come before /purchase-orders/{purchaseOrder}.
        Route::get('/purchase-orders/export', [PurchaseOrderController::class, 'export']);
        Route::get('/purchase-orders/stats', [PurchaseOrderController::class, 'stats']);
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index']);
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store']);
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->whereNumber('purchaseOrder');
        Route::patch('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->whereNumber('purchaseOrder');
        Route::patch('/purchase-orders/{purchaseOrder}/status', [PurchaseOrderController::class, 'status'])->whereNumber('purchaseOrder');
        Route::get('/purchase-orders/{purchaseOrder}/attachment', [PurchaseOrderController::class, 'downloadAttachment'])
            ->whereNumber('purchaseOrder')
            ->name('api.purchase-orders.attachment');
    });
});
