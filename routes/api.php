<?php

use App\Http\Controllers\Api\Admin\ActivityLogController;
use App\Http\Controllers\Api\Admin\ExportController;
use App\Http\Controllers\Api\Admin\ImportBatchController;
use App\Http\Controllers\Api\Admin\InnovationController as AdminInnovationController;
use App\Http\Controllers\Api\Admin\MacroIndicatorController as AdminMacroIndicatorController;
use App\Http\Controllers\Api\Admin\NewsSyncController;
use App\Http\Controllers\Api\Admin\PageController as AdminPageController;
use App\Http\Controllers\Api\Admin\TeamController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\HrController;
use App\Http\Controllers\Api\InnovationController;
use App\Http\Controllers\Api\LinkController;
use App\Http\Controllers\Api\MacroIndicatorController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\NewsSourceController;
use App\Http\Controllers\Api\PageController;
use App\Http\Controllers\Api\PartnerController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProductionController;
use App\Http\Controllers\Api\SektoralActivityController;
use App\Http\Controllers\Api\SektoralController;
use App\Http\Controllers\Api\SlideController;
use App\Http\Controllers\Api\SocialSurveyController;
use App\Http\Controllers\Api\TeamCardController;
use App\Http\Controllers\Api\ZiController;
use Illuminate\Support\Facades\Route;

// Tanpa login
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Hanya jika AUTH_ONBOARDING=email
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');

// Ingest & konfigurasi berita otomatis dari worker / GitHub Actions (autentikasi via header X-Sync-Token)
Route::get('/news/sync-config', [NewsSyncController::class, 'syncConfig'])->middleware('throttle:30,1');
Route::post('/news/ingest', [NewsSyncController::class, 'ingest'])->middleware('throttle:10,1');

// Wajib login
Route::middleware(['auth:sanctum', 'usable'])->group(function () {
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/me/profile', [AuthController::class, 'updateProfile'])->name('me.profile');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::put('/password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1')->name('password.change');

    // Konten portal (baca)
    Route::get('/pages', [PageController::class, 'index']);
    Route::get('/pages/{slug}', [PageController::class, 'show']);
    Route::get('/news', [NewsController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/news/archive', [NewsController::class, 'archive'])->middleware('throttle:30,1');
    Route::get('/news/archive/{newsArchive}', [NewsController::class, 'showArchive'])->whereNumber('newsArchive');
    Route::get('/news/{news}', [NewsController::class, 'show'])->whereNumber('news');
    Route::get('/employees', [EmployeeController::class, 'index']);
    Route::get('/slides', [SlideController::class, 'index']);
    Route::get('/sosial/surveys', [SocialSurveyController::class, 'index']);
    Route::get('/sosial/surveys/{survey}', [SocialSurveyController::class, 'show']);
    Route::get('/macro-indicators', [MacroIndicatorController::class, 'index']);
    Route::get('/production/pillars', [ProductionController::class, 'pillars']);
    Route::get('/sektoral', [SektoralController::class, 'index']);
    Route::get('/sektoral/activities', [SektoralActivityController::class, 'index']);
    Route::post('/sektoral/activities', [SektoralActivityController::class, 'store']);
    Route::patch('/sektoral/activities/bulk-update', [SektoralActivityController::class, 'bulkUpdate']);
    Route::post('/sektoral/activities/import', [SektoralActivityController::class, 'import']);
    Route::put('/sektoral/activities/{activity}', [SektoralActivityController::class, 'update']);
    Route::delete('/sektoral/activities/{activity}', [SektoralActivityController::class, 'destroy']);
    Route::get('/zi/pillars', [ZiController::class, 'pillars']);
    Route::get('/partners', [PartnerController::class, 'index']);
    Route::get('/innovations', [InnovationController::class, 'index']);
    Route::get('/hr/awards', [HrController::class, 'awardsIndex']);
    Route::get('/evaluations/periods', [EvaluationController::class, 'periods']);
    Route::post('/evaluations', [EvaluationController::class, 'store']);

    // Aktivitas & Penugasan Monitoring Kepala BPS
    Route::get('/activities', [ActivityController::class, 'index']);
    Route::get('/activities/my-summary', [ActivityController::class, 'mySummary']);
    Route::get('/activities/fastest', [ActivityController::class, 'fastestCompletions']);
    Route::get('/activities/assignees', [ActivityController::class, 'assignees']);
    Route::get('/activities/{activity}/recipients', [ActivityController::class, 'recipients']);
    Route::post('/activities', [ActivityController::class, 'store']);
    Route::put('/activities/{activity}', [ActivityController::class, 'update']);
    Route::patch('/activities/{activity}/status', [ActivityController::class, 'updateStatus']);
    Route::post('/activities/{activity}/status', [ActivityController::class, 'updateStatus']);
    Route::post('/activities/{activity}/recipients/{recipient}/revise', [ActivityController::class, 'reviseRecipient']);
    Route::post('/activities/{activity}/close', [ActivityController::class, 'toggleClose']);
    Route::delete('/activities/{activity}', [ActivityController::class, 'destroy']);

    // Monitoring Log Aktivitas (Super Admin & Kepala BPS)
    Route::get('/activity-logs', [ActivityLogController::class, 'index']);

    // Konten per tim (tulis — dicek TeamContentPolicy di controller)
    Route::apiResource('team-cards', TeamCardController::class)->except(['show']);
    Route::put('/links/sections/rename', [LinkController::class, 'renameSection']);
    Route::delete('/links/sections', [LinkController::class, 'destroySection']);
    Route::apiResource('links', LinkController::class)->except(['show']);
    Route::post('/news', [NewsController::class, 'store']);
    Route::put('/news/archive/{newsArchive}', [NewsController::class, 'updateArchive'])->whereNumber('newsArchive');
    Route::delete('/news/archive/{newsArchive}', [NewsController::class, 'destroyArchive'])->whereNumber('newsArchive');
    Route::put('/news/{news}', [NewsController::class, 'update'])->whereNumber('news');
    Route::delete('/news/{news}', [NewsController::class, 'destroy'])->whereNumber('news');
    Route::get('/nerwilis/news-sync/logs', [NewsSyncController::class, 'index']);
    Route::post('/nerwilis/news-sync/run', [NewsSyncController::class, 'runSync'])->middleware('throttle:5,1');
    Route::post('/nerwilis/news-sync/archive', [NewsSyncController::class, 'runArchive']);
    Route::post('/nerwilis/news-sync/test-ai', [NewsSyncController::class, 'testAi'])->middleware('throttle:10,1');
    Route::get('/nerwilis/news-sources', [NewsSourceController::class, 'index']);
    Route::post('/nerwilis/news-sources', [NewsSourceController::class, 'store']);
    Route::put('/nerwilis/news-sources/{newsSource}', [NewsSourceController::class, 'update']);
    Route::post('/nerwilis/news-sources/{newsSource}/test', [NewsSourceController::class, 'test'])->middleware('throttle:15,1');
    Route::delete('/nerwilis/news-sources/{newsSource}', [NewsSourceController::class, 'destroy']);

    Route::post('/slides', [SlideController::class, 'store']);
    Route::put('/slides/{slide}', [SlideController::class, 'update']);
    Route::delete('/slides/{slide}', [SlideController::class, 'destroy']);

    Route::post('/sosial/surveys', [SocialSurveyController::class, 'store']);
    Route::put('/sosial/surveys/{survey}', [SocialSurveyController::class, 'update']);
    Route::delete('/sosial/surveys/{survey}', [SocialSurveyController::class, 'destroy']);
    Route::post('/sosial/surveys/{survey}/import', [SocialSurveyController::class, 'importRows']);
    Route::post('/sosial/surveys/{survey}/assignments', [SocialSurveyController::class, 'storeAssignment']);
    Route::put('/sosial/surveys/{survey}/assignments/bulk', [SocialSurveyController::class, 'bulkUpdateAssignments']);
    Route::put('/sosial/assignments/{assignment}', [SocialSurveyController::class, 'updateAssignment']);
    Route::delete('/sosial/assignments/{assignment}', [SocialSurveyController::class, 'destroyAssignment']);

    Route::post('/production/pillars', [ProductionController::class, 'storePillar']);
    Route::put('/production/pillars/{pillar}', [ProductionController::class, 'updatePillar']);
    Route::delete('/production/pillars/{pillar}', [ProductionController::class, 'destroyPillar']);
    Route::post('/production/surveys', [ProductionController::class, 'storeSurvey']);
    Route::put('/production/surveys/{survey}', [ProductionController::class, 'updateSurvey']);
    Route::delete('/production/surveys/{survey}', [ProductionController::class, 'destroySurvey']);

    Route::post('/sektoral/agendas', [SektoralController::class, 'storeAgenda']);
    Route::put('/sektoral/agendas/{agenda}', [SektoralController::class, 'updateAgenda']);
    Route::delete('/sektoral/agendas/{agenda}', [SektoralController::class, 'destroyAgenda']);
    Route::post('/sektoral/modules', [SektoralController::class, 'storeModule']);
    Route::put('/sektoral/modules/{module}', [SektoralController::class, 'updateModule']);
    Route::delete('/sektoral/modules/{module}', [SektoralController::class, 'destroyModule']);
    Route::post('/sektoral/bimtek', [SektoralController::class, 'storeBimtek']);
    Route::delete('/sektoral/bimtek/{bimtek}', [SektoralController::class, 'destroyBimtek']);

    Route::post('/zi/pillars', [ZiController::class, 'storePillar']);
    Route::delete('/zi/pillars/{pillar}', [ZiController::class, 'destroyPillar']);
    Route::post('/zi/evidences', [ZiController::class, 'storeEvidence']);
    Route::put('/zi/evidences/{evidence}', [ZiController::class, 'updateEvidence']);
    Route::delete('/zi/evidences/{evidence}', [ZiController::class, 'destroyEvidence']);

    Route::post('/partners', [PartnerController::class, 'store']);
    Route::put('/partners/{partner}', [PartnerController::class, 'update']);
    Route::delete('/partners/{partner}', [PartnerController::class, 'destroy']);

    // SDM (khusus Admin Tim SDM & Super Admin)
    Route::get('/hr/discipline', [HrController::class, 'disciplineIndex']);
    Route::post('/hr/discipline', [HrController::class, 'storeDiscipline']);
    Route::delete('/hr/discipline/{record}', [HrController::class, 'destroyDiscipline']);
    Route::post('/hr/awards', [HrController::class, 'storeAward']);
    Route::delete('/hr/awards/{award}', [HrController::class, 'destroyAward']);
    Route::get('/hr/ppnpn', [HrController::class, 'ppnpnIndex']);
    Route::post('/hr/ppnpn', [HrController::class, 'storePpnpn']);
    Route::delete('/hr/ppnpn/{evaluation}', [HrController::class, 'destroyPpnpn']);

    // Evaluasi (kelola periode & lihat hasil — khusus Admin Tim Evaluasi & Super Admin)
    Route::post('/evaluations/periods', [EvaluationController::class, 'storePeriod']);
    Route::put('/evaluations/periods/{period}', [EvaluationController::class, 'updatePeriod']);
    Route::delete('/evaluations/periods/{period}', [EvaluationController::class, 'destroyPeriod']);
    Route::get('/evaluations/responses', [EvaluationController::class, 'responses']);
    Route::get('/admin/exports/evaluations', [ExportController::class, 'evaluations'])->middleware('throttle:10,1');

    // Khusus Super Admin (React Admin Dashboard)
    Route::prefix('admin')->middleware('super')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::get('/users/{user}', [AdminUserController::class, 'show']);
        Route::put('/users/{user}', [AdminUserController::class, 'update']);
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);
        Route::post('/users/{user}/deactivate', [AdminUserController::class, 'deactivate']);
        Route::post('/users/{user}/activate', [AdminUserController::class, 'activate']);
        Route::post('/users/{user}/unlock', [AdminUserController::class, 'unlock']);
        Route::post('/users/{user}/reset-password', [AdminUserController::class, 'resetPassword']);
        Route::put('/users/{user}/team-admin', [AdminUserController::class, 'setTeamAdmin']);
        Route::put('/users/{user}/super-admin', [AdminUserController::class, 'setSuperAdmin']);

        Route::get('/imports', [ImportBatchController::class, 'index']);
        Route::post('/imports', [ImportBatchController::class, 'store']);
        Route::get('/imports/{batch}', [ImportBatchController::class, 'show']);
        Route::post('/imports/{batch}/apply', [ImportBatchController::class, 'apply']);
        Route::get('/imports/{batch}/credentials', [ImportBatchController::class, 'downloadCredentials']);

        Route::apiResource('teams', TeamController::class)->except(['show']);
        Route::get('/teams/{team}/members', [TeamController::class, 'members']);
        Route::post('/teams/{team}/members', [TeamController::class, 'syncMember']);
        Route::delete('/teams/{team}/members/{user}', [TeamController::class, 'removeMember']);

        Route::apiResource('pages', AdminPageController::class)->except(['show']);
        Route::apiResource('innovations', AdminInnovationController::class)->except(['show']);
        Route::apiResource('macro-indicators', AdminMacroIndicatorController::class)->except(['show']);
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);

        Route::get('/exports/activity-logs', [ExportController::class, 'activityLogs'])->middleware('throttle:10,1');
        Route::get('/exports/users', [ExportController::class, 'users'])->middleware('throttle:10,1');
    });
});
