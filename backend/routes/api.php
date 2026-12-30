<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgeUnitController;
use App\Http\Controllers\AnswerTypeController;
use App\Http\Controllers\AntibioticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ContractsController;
use App\Http\Controllers\CultureController;
use App\Http\Controllers\DiscountTypeController;
use App\Http\Controllers\DurationUnitController;
use App\Http\Controllers\FrontendLogController;
use App\Http\Controllers\GenderController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PatientPortalController;
use App\Http\Controllers\PromoCodeController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\ReferralPortalController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\LabController;
use App\Http\Controllers\NationalityController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\PatientQuestionController;
use App\Http\Controllers\PatientsController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\PermissionsController;
use App\Http\Controllers\PriceListController;
use App\Http\Controllers\ReferalController;
use App\Http\Controllers\AccountingReportController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ResultStatusController;
use App\Http\Controllers\ResultTypeController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\SampleController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SuperAdminController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\TestGroupController;
use App\Http\Controllers\TitleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\LabDeviceController;
use App\Http\Controllers\DeviceResultController;
use App\Http\Controllers\LabSettingController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * User Auth Api Routes - With Rate Limiting
 */
Route::post('user/register', [AuthController::class, 'register'])
    ->middleware('throttle:register');

Route::post('user/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

Route::post('user/resend_code', [AuthController::class, 'resendCode'])
    ->middleware('throttle:resend-code');

Route::post('user/verify_code', [AuthController::class, 'verifyCode'])
    ->middleware('throttle:verification');

Route::post('user/forget_password', [AuthController::class, 'forgetPassword'])
    ->middleware('throttle:password-reset');

Route::post('user/reset_password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:password-reset');

// Expiring, signed referral report link shared with the patient.
Route::get('referral-report/{id}', [\App\Http\Controllers\ReferralWorkspaceController::class, 'publicReport'])
    ->name('referral-report.show')->middleware('throttle:30,1');

Route::get('lab-background/{labId}', [UserController::class, 'getBackground']);
Route::get('lab-margins/{labId}', [UserController::class, 'getMargins']);
Route::get('lab-settings/{labId}', [LabSettingController::class, 'showPublic']);
Route::get('invoices/public/{id}', [InvoiceController::class, 'publicShow']);
Route::get('report-attachments/{invoice}/{token}', [\App\Http\Controllers\ReportAttachmentController::class, 'show'])
    ->whereNumber('invoice')->whereUuid('token')->name('report-attachments.show')->middleware('throttle:120,1');

// Patient portal (magic link) - public, token-secured, no login required.
Route::get('portal/{token}', [PatientPortalController::class, 'show']);
Route::prefix('portal/{token}')->middleware('throttle:portal-app')->group(function () {
    $controller = \App\Http\Controllers\PortalNotificationController::class;
    Route::get('app-config', [$controller, 'configuration']);
    Route::get('manifest.webmanifest', [$controller, 'manifest']);
    Route::post('push/subscribe', [$controller, 'subscribe'])->middleware('throttle:portal-subscribe');
    Route::post('push/status', [$controller, 'status']);
    Route::post('push/unsubscribe', [$controller, 'unsubscribe']);
    Route::post('push/test', [$controller, 'test'])->middleware('throttle:portal-push-test');
    Route::get('notifications', [$controller, 'inbox']);
    Route::post('notifications/read', [$controller, 'read']);
});

Route::post('portal/{token}/otp/request', [PatientPortalController::class, 'requestOtp'])->middleware('throttle:5,1');
Route::post('portal/{token}/otp/verify', [PatientPortalController::class, 'verifyOtp'])->middleware('throttle:10,1');
Route::post('portal/{token}/redeem', [PatientPortalController::class, 'redeem']);
Route::post('portal/{token}/book-doctor', [PatientPortalController::class, 'bookDoctor']);
Route::get('portal/{token}/catalog', [PatientPortalController::class, 'catalog']);
Route::get('portal/{token}/reports/{id}', [InvoiceController::class, 'portalShow'])->middleware('throttle:60,1');
Route::get('portal/{token}/result-trends', [PatientPortalController::class, 'resultTrends'])->middleware('throttle:30,1');
Route::get('portal/{token}/ai-options', [PatientPortalController::class, 'aiReportOptions'])->middleware('throttle:30,1');
Route::post('portal/{token}/ai-chat', [PatientPortalController::class, 'aiChat'])->middleware('throttle:15,1');

/**
 @ Result status Routes
 */
Route::get('result-status', [ResultStatusController::class, 'index']);

/**
 @ Frontend Log Routes
 */
Route::post('log/error', [FrontendLogController::class, 'error'])->middleware('throttle:30,1');
Route::post('log/warning', [FrontendLogController::class, 'warning'])->middleware('throttle:30,1');
Route::post('log/info', [FrontendLogController::class, 'info'])->middleware('throttle:30,1');
Route::post('log/debug', [FrontendLogController::class, 'debug'])->middleware('throttle:30,1');

/**
 @ Template Downloads (public - no auth needed)
 */
Route::get('tests/download-template', [TestController::class, 'downloadTemplate']);
Route::get('test_groups/download-template', [TestGroupController::class, 'downloadTemplate']);
Route::get('categories/download-template', [CategoryController::class, 'downloadTemplate']);
Route::get('samples/download-template', [SampleController::class, 'downloadTemplate']);
Route::get('packages/download-template', [PackageController::class, 'downloadTemplate']);
Route::get('cultures/download-template', [CultureController::class, 'downloadTemplate']);
Route::get('tests-questions/download-template', [PatientQuestionController::class, 'downloadTemplate']);
Route::get('antibiotics/download-template', [AntibioticsController::class, 'downloadTemplate']);

Route::post('attendance/login',[\App\Http\Controllers\AttendanceStaffController::class,'login'])->middleware('throttle:10,1,attendance-login');

Route::post('device/manual-results', [\App\Http\Controllers\ManualDeviceController::class, 'receive'])
    ->middleware('throttle:120,1,manual-relay');
Route::post('device/bridge/heartbeat', [\App\Http\Controllers\BridgeResultController::class, 'check'])
    ->middleware('throttle:120,1');
Route::post('device/bridge/results', [\App\Http\Controllers\BridgeResultController::class, 'receive'])
    ->middleware(['throttle:60,1', \App\Http\Middleware\AuditActivity::class]);

// Dedicated Madina FA50: minimal patient worklist and all-or-nothing batch to a verified invoice.
Route::prefix('device/bc230')->controller(\App\Http\Controllers\Bc230Controller::class)->group(function () {
    Route::post('sync', 'sync')->middleware('throttle:60,1,bc230-sync');
    Route::post('orders', 'orders')->middleware('throttle:60,1,bc230-orders');
    Route::post('preview', 'preview')->middleware('throttle:60,1,bc230-preview');
    Route::post('batch', 'batch')->middleware(['throttle:20,1,bc230-batch', \App\Http\Middleware\AuditActivity::class]);
    Route::post('receipt', 'receipt')->middleware('throttle:60,1,bc230-receipt');
});

Route::post('device/fa50/worklist', [\App\Http\Controllers\Fa50WorklistController::class, 'worklist'])
    ->middleware('throttle:60,1,fa50-worklist');
Route::post('device/fa50/batch', [\App\Http\Controllers\Fa50WorklistController::class, 'batch'])
    ->middleware(['throttle:20,1,fa50-batch', \App\Http\Middleware\AuditActivity::class]);

// Device Agent Routes (api_token auth via X-Device-Token header)
Route::post('device/results', [DeviceResultController::class, 'receiveResults'])
    ->middleware(['throttle:60,1', \App\Http\Middleware\AuditActivity::class]);
Route::post('device/heartbeat', [DeviceResultController::class, 'heartbeat'])
    ->middleware('throttle:120,1');

Route::group(['middleware' => ['auth:sanctum', \App\Http\Middleware\RestrictAttendancePortal::class, \App\Http\Middleware\EnsureActiveAccount::class, \App\Http\Middleware\RestrictOwnerPortal::class, \App\Http\Middleware\RestrictReferralPortal::class, \App\Http\Middleware\AuditActivity::class]], function (): void {
    Route::post('super-admin/attendance/module', [\App\Http\Controllers\AttendanceController::class, 'platform']);
    foreach (['attendance/admin', 'owner-portal/attendance'] as $prefix) {
        Route::prefix($prefix)->middleware('throttle:60,1')->group(function () {
            $c = \App\Http\Controllers\AttendanceController::class;
            Route::post('staff',[\App\Http\Controllers\AttendanceStaffController::class,'store']); Route::put('staff/{id}',[\App\Http\Controllers\AttendanceStaffController::class,'update'])->whereNumber('id');
            Route::get('/', [$c,'admin']); Route::put('settings',[$c,'settings']);
            Route::post('locations',[$c,'location']); Route::put('locations/{id}',[$c,'location'])->whereNumber('id'); Route::post('shifts',[$c,'shift']); Route::put('shifts/{id}',[$c,'shift'])->whereNumber('id');
            Route::post('assignments',[$c,'assign']); Route::put('assignments/{id}',[$c,'assign'])->whereNumber('id'); Route::put('assignments/{id}/end',[$c,'endAssignment'])->whereNumber('id');
            Route::get('locations/{id}/qr',[$c,'qr'])->whereNumber('id');
            Route::get('report',[$c,'report']); Route::get('audit',[$c,'audit']);
            Route::post('requests/{id}/decision',[$c,'decide'])->whereNumber('id');
        });
    }
    Route::prefix('attendance/me')->middleware('throttle:30,1,attendance-self')->group(function () {
        $c = \App\Http\Controllers\AttendanceController::class;
        Route::get('/',[$c,'me']); Route::post('consent',[$c,'consent']);
        Route::post('challenge',[$c,'challenge'])->middleware('throttle:10,1,attendance-challenge'); Route::post('verify',[$c,'verify']);
        Route::get('history',[$c,'history']); Route::post('requests',[$c,'correction']);
        $n=\App\Http\Controllers\EmployeeNotificationController::class;
        Route::get('notifications',[$n,'index']); Route::post('notifications/{id}/read',[$n,'read'])->whereUuid('id');
        Route::get('push/config',[$n,'config']); Route::post('push/status',[$n,'status']);
        Route::post('push/subscribe',[$n,'subscribe']); Route::post('push/unsubscribe',[$n,'unsubscribe']);
        Route::post('push/test',[$n,'test'])->middleware('throttle:3,1,attendance-push-test');
    });
    Route::get('super-admin/owners', [\App\Http\Controllers\OwnerAccountController::class, 'index']);
    Route::post('super-admin/owners', [\App\Http\Controllers\OwnerAccountController::class, 'store']);
    Route::put('super-admin/owners/{id}', [\App\Http\Controllers\OwnerAccountController::class, 'update'])->whereNumber('id');
    Route::prefix('owner-portal')->group(function () {
        Route::prefix('notifications')->group(function () {
            $controller = \App\Http\Controllers\OwnerNotificationController::class;
            Route::get('/', [$controller, 'index']);
            Route::get('config', [$controller, 'config']);
            Route::post('push/status', [$controller, 'status'])->middleware('throttle:60,1');
            Route::post('push/subscribe', [$controller, 'subscribe'])->middleware('throttle:10,1');
            Route::post('push/unsubscribe', [$controller, 'unsubscribe'])->middleware('throttle:10,1');
            Route::post('push/test', [$controller, 'test'])->middleware('throttle:3,1');
            Route::get('{id}', [$controller, 'show'])->whereUuid('id');
            Route::post('{id}/read', [$controller, 'read'])->whereUuid('id');
        });
        Route::get('me', [\App\Http\Controllers\OwnerPortalController::class, 'me']);
        Route::get('overview', [\App\Http\Controllers\OwnerPortalController::class, 'overview']);
        Route::get('invoices', [\App\Http\Controllers\OwnerPortalController::class, 'invoices']);
        Route::get('invoices/{id}', [\App\Http\Controllers\OwnerPortalController::class, 'invoice'])->whereNumber('id');
        Route::get('activity', [\App\Http\Controllers\OwnerPortalController::class, 'activity']);
        Route::get('activity/{id}', [\App\Http\Controllers\OwnerPortalController::class, 'activityDetail'])->whereNumber('id');
        Route::get('changes', [\App\Http\Controllers\OwnerPortalController::class, 'changes']);
        Route::get('changes/{id}', [\App\Http\Controllers\OwnerPortalController::class, 'changeDetail'])->whereNumber('id');
        Route::get('team', [\App\Http\Controllers\OwnerTeamController::class, 'index']);
        Route::post('team', [\App\Http\Controllers\OwnerTeamController::class, 'store'])->middleware('throttle:30,1');
        Route::put('team/{id}', [\App\Http\Controllers\OwnerTeamController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1');
    });

    /**
     @ User Api Routes
     */
    Route::get('user/access', [AuthController::class, 'access']);
    Route::post('user/create', [AuthController::class, 'store']); // store new user
    Route::post('user/logout', [AuthController::class, 'logoutUser']); // logout user
    Route::get('user/show', [UserController::class, 'index']); // get all users
    Route::get('user/get_user_by_id', [UserController::class, 'getUserById']); // get user by id
    Route::post('user/update', [UserController::class, 'update']); // update user
    Route::delete('user/delete', [UserController::class, 'deleteUser']); // delete user
    Route::post('lab-background', [UserController::class, 'uploadBackground']); // upload report background
    Route::post('lab-margins', [UserController::class, 'saveMargins']); // save print margins

    /**
     @ Activity Routes
     */
    Route::get('activity/show', [ActivityLogController::class, 'index']); // get all activity
    Route::get('activity/export', [ActivityLogController::class, 'export']);
    Route::get('activity/show/{id}', [ActivityLogController::class, 'show'])->whereNumber('id');
    Route::post('activity/actions', [ActivityLogController::class, 'actions'])->middleware('throttle:120,1');

    /**
     @ Roles Routes
     */
    Route::get('roles/show', [RolesController::class, 'index']); // get all roles

    /**
     @ Roles Routes
     */
    Route::post('whatsapp/message', [WhatsAppController::class, 'sendWhatsAppMessage']); // send whatsapp message
    Route::get('patients/{patient}/loyalty', [\App\Http\Controllers\ReceptionLoyaltyController::class, 'show']);
    Route::post('portal/generate', [PatientPortalController::class, 'generateLink']); // create/reuse a patient's magic-link portal URL

    // Promo codes
    Route::get('promo-codes', [PromoCodeController::class, 'index']);
    Route::post('promo-codes', [PromoCodeController::class, 'store']);
    Route::post('promo-codes/generate-batch', [PromoCodeController::class, 'generateBatch']);
    Route::post('promo-codes/preview', [PromoCodeController::class, 'preview']);
    Route::put('promo-codes/{id}', [PromoCodeController::class, 'update']);
    Route::delete('promo-codes/{id}', [PromoCodeController::class, 'destroy']);
    Route::post('invoices/{invoiceId}/apply-promo-code', [PromoCodeController::class, 'applyToInvoice']);
    Route::delete('invoices/{invoiceId}/promo-code', [PromoCodeController::class, 'removeFromInvoice']);

    // Doctors directory (shown in patient portal) + booking requests
    Route::get('doctors', [DoctorController::class, 'index']);
    Route::post('doctors', [DoctorController::class, 'store']);
    Route::post('doctors/{id}', [DoctorController::class, 'update']); // POST + _method=PUT for multipart photo uploads
    Route::delete('doctors/{id}', [DoctorController::class, 'destroy']);
    Route::get('doctor-bookings', [DoctorController::class, 'bookingRequests']);

    // Referral lab portal (small labs/doctors sending samples to this lab)
    Route::prefix('referral-portal/workspace')->group(function () {
        $settings = \App\Http\Controllers\ReferralPrintSettingsController::class;
        $workspace = \App\Http\Controllers\ReferralWorkspaceController::class;
        Route::get('lab-settings', [$settings, 'show']);
        Route::post('lab-settings', [$settings, 'update']);
        Route::post('lab-settings/reset', [$settings, 'reset']);
        Route::delete('lab-settings/logo', [$settings, 'removeLogo']);
        Route::delete('lab-settings/background', [$settings, 'removeBackground']);
        Route::post('invoices/create', [$workspace, 'store']);
        Route::get('invoices/{id}', [$workspace, 'show'])->whereNumber('id');
        Route::post('invoices/{id}/share-report', [$workspace, 'shareReport'])->whereNumber('id');
        Route::post('patients/search-name', [$workspace, 'patients']);
        Route::post('tests/questions', [$workspace, 'questions']);
        Route::get('{resource}', [$workspace, 'lookup'])->whereIn('resource', ['tests','cultures','packages','genders','age-units','titles','nationalities','payment-methods','result-status','labs','collectors','contracts','referrals','templates']);
    });
    Route::get('referral-portal/options' , [ReferralPortalController::class, 'options']);
    Route::get('referral-portal/patients', [ReferralPortalController::class, 'patients']);
    Route::post('referrals/portal-account', [ReferalController::class, 'createPortalAccount']);
    Route::post('referrals/{referral}/doctor-portal', [ReferalController::class, 'enableDoctorPortal'])->whereNumber('referral');
    Route::get('doctor-portal/patients', [\App\Http\Controllers\DoctorPortalController::class, 'patients']);
    Route::get('doctor-portal/patients/{id}', [\App\Http\Controllers\DoctorPortalController::class, 'patientResults'])->whereNumber('id');
    // Doctor's own clinic data is separate from referral laboratory patient records.
    Route::prefix('doctor-portal/clinic')->group(function () {
        Route::get('patients', [\App\Http\Controllers\DoctorClinicController::class, 'patients']);
        Route::post('patients', [\App\Http\Controllers\DoctorClinicController::class, 'storePatient']);
        Route::get('patients/{id}', [\App\Http\Controllers\DoctorClinicController::class, 'showPatient'])->whereNumber('id');
        Route::put('patients/{id}', [\App\Http\Controllers\DoctorClinicController::class, 'updatePatient'])->whereNumber('id');
        Route::get('visits', [\App\Http\Controllers\DoctorClinicController::class, 'visits']);
        Route::post('visits', [\App\Http\Controllers\DoctorClinicController::class, 'storeVisit']);
        Route::get('visits/{id}', [\App\Http\Controllers\DoctorClinicController::class, 'showVisit'])->whereNumber('id');
        Route::put('visits/{id}', [\App\Http\Controllers\DoctorClinicController::class, 'updateVisit'])->whereNumber('id');
        Route::get('visits/{id}/revisions', [\App\Http\Controllers\DoctorClinicController::class, 'visitRevisions'])->whereNumber('id');
    });
    Route::get('referral-portal/connections', [ReferralPortalController::class, 'connections']);
    Route::get('referral-portal/profile', [ReferralPortalController::class, 'profile']);
    Route::post('referral-portal/profile', [ReferralPortalController::class, 'updateProfile']);
    Route::get('referral-portal/price-list/{labId}', [ReferralPortalController::class, 'priceList']);
    Route::get('referral-portal/invoices', [ReferralPortalController::class, 'index']);
    Route::get('referral-portal/financial-report', [ReferralPortalController::class, 'financialReport']);
    Route::get('referral-portal/invoices/{id}', [ReferralPortalController::class, 'show']);
    Route::post('referral-portal/invoices', [ReferralPortalController::class, 'store']);
    Route::put('doctor-bookings/{id}', [DoctorController::class, 'updateBookingRequest']);

    /**
     @ Patients Routes
     */
    Route::post('patients/search-name', [InvoiceController::class, 'searchByName']);
    Route::get('work-register', [\App\Http\Controllers\WorkRegisterController::class, 'index']);
    Route::patch('work-register/{id}', [\App\Http\Controllers\WorkRegisterController::class, 'update'])->whereNumber('id');
    Route::delete('work-register/{id}', [\App\Http\Controllers\WorkRegisterController::class, 'destroy'])->whereNumber('id');
    Route::get('patients/{id?}', [PatientsController::class, 'index']);
    Route::get('patients/show', [PatientsController::class, 'show']);
    Route::post('patients/create', [PatientsController::class, 'store']);
    Route::post('patients/update', [PatientsController::class, 'update']);
    Route::delete('patients/delete', [PatientsController::class, 'destroy']);

    /**
     @ Contracts Routes
     */
    Route::get('contracts/{id?}', [ContractsController::class, 'index']);
    Route::get('contracts/show', [ContractsController::class, 'show']);
    Route::post('contracts/create', [ContractsController::class, 'store']);
    Route::put('contracts/update', [ContractsController::class, 'update']);
    Route::delete('contracts/delete', [ContractsController::class, 'destroy']);

    /**
     @ Titles Routes
     */
    Route::get('titles', [TitleController::class, 'index']);
    Route::get('titles/show', [TitleController::class, 'show']);
    Route::post('titles/create', [TitleController::class, 'store']);
    Route::put('titles/update', [TitleController::class, 'update']);
    Route::delete('titles/delete', [TitleController::class, 'destroy']);

    /**
     @ Genders Routes
     */
    Route::apiResource('genders', GenderController::class);

    /**
     @ Nationalities Routes
     */
    Route::apiResource('nationalities', NationalityController::class);

    /**
     @ Age Units Routes
     */
    Route::apiResource('age-units', AgeUnitController::class);

    /**
     @ Age answers types Routes
     */
    Route::get('answer-types', [AnswerTypeController::class, 'index']);

    /**
     @ Age duration units Routes
     */
    Route::get('duration-units', [DurationUnitController::class, 'index']);

    /**
     @ Age results types Routes
     */
    Route::get('result-types', [ResultTypeController::class, 'index']);

    /**
     @ Referrals Routes
     */
    Route::get('referrals/show', [ReferalController::class, 'show']);
    Route::get('referrals/search', [ReferalController::class, 'searchReferals']);
    Route::get('referrals/{id?}', [ReferalController::class, 'index']);
    Route::post('referrals/create', [ReferalController::class, 'store']);
    Route::put('referrals/update', [ReferalController::class, 'update']);
    Route::delete('referrals/delete', [ReferalController::class, 'destroy']);

    /**
     @ Labs Routes
     */
    Route::get('labs', [LabController::class, 'index']);
    Route::get('collectors', [LabController::class, 'collector']);
    Route::get('labs/show', [LabController::class, 'show']);
    Route::post('labs/create', [LabController::class, 'store']);
    Route::put('labs/update', [LabController::class, 'update']);
    Route::delete('labs/delete', [LabController::class, 'destroy']);

    /**
     @ Price List Routes
     */
    Route::get('price_list/{id?}', [PriceListController::class, 'index']);
    Route::get('price_list/show/{id}', [PriceListController::class, 'show']);
    Route::post('price_list/create', [PriceListController::class, 'store']);
    Route::put('price_list/update', [PriceListController::class, 'update']);
    Route::delete('price_list/delete', [PriceListController::class, 'destroy']);

    /**
     @ categories Routes
     */
    Route::get('categories/{id?}', [CategoryController::class, 'index']);
    Route::get('categories/show', [CategoryController::class, 'show']);
    Route::post('categories/create', [CategoryController::class, 'store']);
    Route::post('categories/import', [CategoryController::class, 'import']);
    Route::put('categories/update', [CategoryController::class, 'update']);
    Route::delete('categories/delete', [CategoryController::class, 'destroy']);

    /**
     @ test groups Routes
     */
    Route::get('test_groups/{id?}', [TestGroupController::class, 'index']);
    Route::get('test_groups/show', [TestGroupController::class, 'show']);
    Route::post('test_groups/create', [TestGroupController::class, 'store']);
    Route::post('test_groups/import', [TestGroupController::class, 'import']);
    Route::put('test_groups/update', [TestGroupController::class, 'update']);
    Route::delete('test_groups/delete', [TestGroupController::class, 'destroy']);

    /**
     @ sample Routes
     */
    Route::get('samples/{id?}', [SampleController::class, 'index']);
    Route::get('samples/show', [SampleController::class, 'show']);
    Route::post('samples/create', [SampleController::class, 'store']);
    Route::post('samples/import', [SampleController::class, 'import']);
    Route::put('samples/update', [SampleController::class, 'update']);
    Route::delete('samples/delete', [SampleController::class, 'destroy']);

    /**
     @ tests Routes
     */
    Route::get('tests/{id?}', [TestController::class, 'index']);
    Route::get('tests/show', [TestController::class, 'show']);
    Route::get('tests/search', [TestController::class, 'search']);
    Route::post('tests/create', [TestController::class, 'store']);
    Route::put('tests/update', [TestController::class, 'update']);
    Route::post('tests/questions', [TestController::class, 'getTestQuestions']);
    Route::post('tests/import', [TestController::class, 'import']);
    Route::delete('tests/delete', [TestController::class, 'destroy']);

    /**
     @ test questions Routes
     */
    Route::get('tests-questions/{id?}', [PatientQuestionController::class, 'index']);
    Route::get('tests-questions/show', [PatientQuestionController::class, 'show']);
    Route::post('tests-questions/create', [PatientQuestionController::class, 'store']);
    Route::put('tests-questions/update', [PatientQuestionController::class, 'update']);
    Route::post('tests-questions/import', [PatientQuestionController::class, 'import']);
    Route::delete('tests-questions/delete', [PatientQuestionController::class, 'destroy']);

    /**
     @ test packages Routes
     */
    Route::get('packages', [PackageController::class, 'index']);
    Route::get('packages/show', [PackageController::class, 'show']);
    Route::post('packages/create', [PackageController::class, 'store']);
    Route::put('packages/update', [PackageController::class, 'update']);
    Route::post('packages/import', [PackageController::class, 'import']);
    Route::delete('packages/delete', [PackageController::class, 'destroy']);

    /**
     @ cultures packages Routes
     */
    Route::get('cultures/{id?}', [CultureController::class, 'index']);
    Route::get('cultures/show', [CultureController::class, 'show']);
    Route::post('cultures/create', [CultureController::class, 'store']);
    Route::put('cultures/update', [CultureController::class, 'update']);
    Route::post('cultures/import', [CultureController::class, 'import']);
    Route::delete('cultures/delete', [CultureController::class, 'destroy']);

    /**
     @ Antibiotics Routes
     */
    Route::get('antibiotics/{id?}', [AntibioticsController::class, 'index']);
    Route::get('antibiotics/show', [AntibioticsController::class, 'show']);
    Route::post('antibiotics/create', [AntibioticsController::class, 'store']);
    Route::put('antibiotics/update', [AntibioticsController::class, 'update']);
    Route::post('antibiotics/import', [AntibioticsController::class, 'import']);
    Route::delete('antibiotics/delete', [AntibioticsController::class, 'destroy']);

    /**
     @ Invoices Routes
     */
    Route::get('invoices', [InvoiceController::class, 'index']);
    Route::get('invoices/{id}/ai-visual-report', [\App\Http\Controllers\AiVisualReportController::class, 'show'])->whereNumber('id')->middleware('throttle:30,1,ai-visual-read');
    Route::post('invoices/{id}/ai-visual-report', [\App\Http\Controllers\AiVisualReportController::class, 'generate'])->whereNumber('id')->middleware('throttle:6,1,ai-visual-generate');
    Route::post('invoices/{id}/ai-visual-report/{reportId}/review', [\App\Http\Controllers\AiVisualReportController::class, 'review'])->whereNumber('id')->whereUuid('reportId')->middleware('throttle:20,1,ai-visual-review');
    Route::post('invoices/{id}/ai-visual-report/{reportId}/verify', [\App\Http\Controllers\AiVisualReportController::class, 'verify'])->whereNumber('id')->whereUuid('reportId')->middleware('throttle:30,1,ai-visual-verify');
    Route::get('invoices/test-filter-options', [InvoiceController::class, 'testFilterOptions']);
    Route::get('invoices/get-samples/{id}', [InvoiceController::class, 'getTestsSamples']);
    Route::get('invoices/show-pdf', [InvoiceController::class, 'downloadInvoice']);
    Route::post('invoices/create', [InvoiceController::class, 'store']);
    Route::post('invoices/pdf', [InvoiceController::class, 'savePdf']);
    Route::post('invoices/sign', [InvoiceController::class, 'signInvoice']);
    Route::post('invoices/search-name', [InvoiceController::class, 'searchByName']);
    Route::post('invoices/search-phone', [InvoiceController::class, 'searchByPhone']);
    Route::post('invoices/search-code', [InvoiceController::class, 'searchByCode']);
    Route::post('invoices/send', [InvoiceController::class, 'sendInvoice']);
    Route::post('invoices/report-action', [InvoiceController::class, 'recordReportAction']);
    Route::put('invoices/update', [InvoiceController::class, 'update']);
    Route::post('invoices/update-result', [InvoiceController::class, 'updateResult']);
    Route::post('invoices/add-payment', [InvoiceController::class, 'addPayment']);
    Route::delete('invoices/delete', [InvoiceController::class, 'destroy']);

    /**
     @ Authenticated Invoice View Routes (moved from public)
     */
    Route::get('invoices/patient-medical-records/{id}', [InvoiceController::class, 'patientMedicalRecords'])->middleware('throttle:30,1');
    Route::get('invoices/patient-history/{id}', [InvoiceController::class, 'patientInvoicesHistory'])->middleware('throttle:30,1');
    Route::get('invoices/patient-latest/{id}', [InvoiceController::class, 'latestPatientInvoice'])->whereNumber('id')->middleware('throttle:30,1');
    Route::get('invoices/{id}/previous-results', [InvoiceController::class, 'previousResults'])->middleware('throttle:30,1');
    Route::get('invoices/{id}/result-trends', [InvoiceController::class, 'resultTrends'])->whereNumber('id')->middleware('throttle:30,1');
    Route::get('invoices/{id}/patient-balance', \App\Http\Controllers\InvoicePatientBalanceController::class)->whereNumber('id');
    Route::get('invoices/{id}/barcode-register', [InvoiceController::class, 'barcodeRegister'])->whereNumber('id');
    Route::get('invoices/{id}', [InvoiceController::class, 'show']);

    /**
     @ Payment Methods Routes
     */
    Route::get('payment-methods/{id?}', [PaymentMethodController::class, 'index']);
    Route::get('payment-methods/show', [PaymentMethodController::class, 'show']);
    Route::post('payment-methods/create', [PaymentMethodController::class, 'store']);
    Route::put('payment-methods/update', [PaymentMethodController::class, 'update']);
    Route::delete('payment-methods/delete', [PaymentMethodController::class, 'destroy']);

    /**
     @ Discount Type Routes
     */
    Route::get('discount-types', [DiscountTypeController::class, 'index']);
    Route::get('discount-types/show', [DiscountTypeController::class, 'show']);
    Route::post('discount-types/create', [DiscountTypeController::class, 'store']);
    Route::put('discount-types/update', [DiscountTypeController::class, 'update']);
    Route::delete('discount-types/delete', [DiscountTypeController::class, 'destroy']);

    /**
     @ Bookings Routes
     */
    Route::get('bookings/{id?}', [BookingController::class, 'index']);
    Route::get('bookings/show', [BookingController::class, 'show']);
    Route::get('bookings/patient-bookings/{id}', [BookingController::class, 'getPatientBookings']);
    Route::post('bookings/create', [BookingController::class, 'store']);
    Route::put('bookings/update', [BookingController::class, 'update']);
    Route::delete('bookings/delete', [BookingController::class, 'destroy']);
    Route::get('/reports', [ReportsController::class, 'getReports']);
    Route::get('/reports/dashboard-stats', [ReportsController::class, 'getDashboardStats']);
    Route::get('/accounting-reports', [AccountingReportController::class, 'report']);
    Route::get('/accounting-reports/options', [AccountingReportController::class, 'options']);
    Route::get('/accounting-reports/invoices', [AccountingReportController::class, 'invoices']);
    Route::get('/accounting-reports/payments', [AccountingReportController::class, 'payments']);
    Route::get('/accounting-reports/export', [AccountingReportController::class, 'export']);
    Route::get('/accounting-reports/invoices/{id}', [AccountingReportController::class, 'detail'])->whereNumber('id');

    /**
     @ Templates Routes
     */
    Route::get('templates', [TemplateController::class, 'index']);
    Route::get('templates/show', [TemplateController::class, 'show']);
    Route::post('templates/create', [TemplateController::class, 'store']);
    Route::put('templates/update', [TemplateController::class, 'update']);
    Route::delete('templates/delete', [TemplateController::class, 'destroy']);

    /**
     @ Permissions Routes
     */
    Route::get('permissions', [PermissionsController::class, 'index']);
    Route::get('permissions/get-permissions', [PermissionsController::class, 'getPermissions']);
    Route::post('permissions/create', [PermissionsController::class, 'store']);
    Route::put('permissions/update', [PermissionsController::class, 'update']);
    Route::delete('permissions/delete', [PermissionsController::class, 'destroy']);

    /**
     @ Roles Routes
     */
    Route::get('roles', [RoleController::class, 'index']);
    Route::post('roles/create', [RoleController::class, 'store']);
    Route::put('roles/update', [RoleController::class, 'update']);
    Route::delete('roles/delete', [RoleController::class, 'destroy']);
    Route::post('roles/assign-role', [RoleController::class, 'assignRole']);
    Route::post('roles/remove-role', [RoleController::class, 'removeRole']);

    /**
     @ Super Admin Routes
     */
    Route::get('super-admin/kpis', [SuperAdminController::class, 'systemKpis']);
    Route::get('super-admin/lab-comparison', [SuperAdminController::class, 'labComparison']);
    Route::get('super-admin/revenue-trend', [SuperAdminController::class, 'revenueTrend']);
    Route::get('super-admin/lab-detail/{labId}', [SuperAdminController::class, 'labDetail']);
    Route::put('super-admin/labs/{lab}/hybrid', [\App\Http\Controllers\HybridController::class,'toggle']);
    Route::post('desktop/connect', [\App\Http\Controllers\HybridController::class,'connectDesktop'])->middleware('throttle:10,1');
    Route::post('desktop/archive', [\App\Http\Controllers\HybridController::class,'archiveDesktop'])->middleware('throttle:90,1');
    Route::post('hybrid/bootstrap', [\App\Http\Controllers\HybridController::class,'bootstrap'])->middleware('throttle:10,1');
    Route::post('hybrid/push', [\App\Http\Controllers\HybridController::class,'push'])->middleware('throttle:60,1');
    Route::get('super-admin/labs', [SuperAdminController::class, 'labsList']);
    Route::get('super-admin/activity-log', [SuperAdminController::class, 'activityLog']);
    Route::get('super-admin/patients', [SuperAdminController::class, 'patientsList']);
    Route::get('super-admin/patient-detail/{patientId}', [SuperAdminController::class, 'patientDetail']);

    /**
     @ Copy lab data between labs (admin only)
     */
    Route::get('super-admin/lab-data/{labId}/{type}', [\App\Http\Controllers\LabDataCopyController::class, 'list']);
    Route::post('super-admin/lab-data/preview', [\App\Http\Controllers\LabDataCopyController::class, 'preview']);
    Route::post('super-admin/lab-data/copy', [\App\Http\Controllers\LabDataCopyController::class, 'copy']);

    /**
     @ Subscriptions Routes
     */
    Route::get('subscription/my', [SubscriptionController::class, 'mySubscription']);
    Route::get('subscriptions', [SubscriptionController::class, 'index']);
    Route::get('subscriptions/{id}', [SubscriptionController::class, 'show']);
    Route::get('subscriptions/{id}/renewal', [SubscriptionController::class, 'renewalPreview']);
    Route::post('subscriptions/{id}/renew', [SubscriptionController::class, 'renew']);
    Route::post('subscriptions/create', [SubscriptionController::class, 'store']);
    Route::put('subscriptions/update', [SubscriptionController::class, 'update']);
    Route::delete('subscriptions/delete', [SubscriptionController::class, 'destroy']);

    /**
     @ Plans Routes
     */
    Route::get('plans', [SubscriptionController::class, 'plans']);

    /**
     * Lab Devices Routes
     */
    Route::get('devices/{id}/test-mappings', [\App\Http\Controllers\DeviceTestMappingController::class, 'index'])->whereNumber('id');
    Route::put('devices/{id}/test-mappings', [\App\Http\Controllers\DeviceTestMappingController::class, 'update'])->whereNumber('id');
    Route::get('devices/options', [LabDeviceController::class, 'options']);
    Route::get('devices', [LabDeviceController::class, 'index']);
    Route::post('devices/create', [LabDeviceController::class, 'store']);
    Route::put('devices/update', [LabDeviceController::class, 'update']);
    Route::delete('devices/delete', [LabDeviceController::class, 'destroy']);
    Route::post('devices/regenerate-token', [LabDeviceController::class, 'regenerateToken']);

    /**
     * Device Results Routes (user-facing)
     */
    Route::prefix('manual-results')->controller(\App\Http\Controllers\ManualDeviceController::class)
        ->middleware('throttle:100,1,manual-inbox')->group(function () {
            Route::get('profile', 'profile');
            Route::put('settings', 'settings');
            Route::get('inbox', 'inbox');
            Route::put('mapping', 'mapping');
            Route::post('options', 'options');
            Route::post('apply', 'apply');
        });

    Route::prefix('lab-basket')->controller(\App\Http\Controllers\LabBasketController::class)
        ->middleware('throttle:100,1,lab-basket')->group(function () {
            Route::post('profile', 'profile');
            Route::post('sync', 'sync');
            Route::post('panel', 'panel');
            Route::post('orders', 'orders');
            Route::post('preview', 'preview');
            Route::post('send', 'send');
            Route::post('receipt', 'receipt');
        });

    Route::get('device-results', [DeviceResultController::class, 'index']);
    Route::post('device-results/{id}/apply', [DeviceResultController::class, 'applyResult']);
    Route::post('device-results/{id}/match', [DeviceResultController::class, 'manualMatch']);

    /**
     * Lab Settings Routes
     */
    Route::get('lab-settings', [LabSettingController::class, 'show']);
    Route::get('lab-settings/ibn-sina/conversations', [\App\Http\Controllers\PatientAiConversationController::class, 'index']);
    Route::get('lab-settings/ibn-sina/conversations/{id}', [\App\Http\Controllers\PatientAiConversationController::class, 'show'])->whereUuid('id');
    Route::prefix('lab-notifications')->group(function () {
        $controller = \App\Http\Controllers\LabNotificationController::class;
        Route::get('labs', [$controller, 'labs']);
        Route::get('settings', [$controller, 'show']);
        Route::put('settings', [$controller, 'update']);
        Route::get('patients', [$controller, 'patients']);
        Route::get('campaigns', [$controller, 'campaigns']);
        Route::post('campaigns', [$controller, 'send'])->middleware('throttle:5,1');
        Route::post('campaigns/{id}/cancel', [$controller, 'cancel']);
        Route::get('history', [$controller, 'history']);
        Route::get('history/{id}', [$controller, 'details']);
        Route::post('history/{id}/retry', [$controller, 'retry'])->middleware('throttle:5,1');
    });
    Route::post('lab-settings', [LabSettingController::class, 'update']);
    Route::delete('lab-settings/logo', [LabSettingController::class, 'removeLogo']);
    Route::delete('lab-settings/background', [LabSettingController::class, 'removeBackground']);
    Route::post('lab-settings/reset', [LabSettingController::class, 'reset']);

    Route::prefix('inventory')->group(function (): void {
        Route::get('options', [InventoryController::class, 'options']);
        Route::get('/', [InventoryController::class, 'index']);
        Route::post('items', [InventoryController::class, 'storeItem']);
        Route::post('kits', [InventoryController::class, 'receiveKit']);
        Route::post('bindings', [InventoryController::class, 'storeBinding']);
        Route::post('kits/{kit}/adjust', [InventoryController::class, 'adjustKit']);
        Route::get('report', [InventoryController::class, 'report']);
        Route::get('report/export', [InventoryController::class, 'export']);
        Route::get('invoices/{invoice}', [InventoryController::class, 'invoice']);
        Route::post('invoices/{invoice}/repeat', [InventoryController::class, 'repeat']);
    });

});

// Optional patient app pairing; every endpoint is disabled by default.
require __DIR__.'/patient-mobile.php';

// Disabled in the live installation; DemoGuard validates isolation before provisioning.
Route::prefix('learning-demo')->middleware('throttle:10,1')->group(function () {
    Route::post('start', [\App\Demo\DemoController::class, 'start']);
    Route::post('resume', [\App\Demo\DemoController::class, 'resume']);
    Route::post('reset', [\App\Demo\DemoController::class, 'reset']);
});
