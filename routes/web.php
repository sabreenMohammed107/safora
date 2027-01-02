<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Agent as AgentArea;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Portal;
use App\Http\Controllers\ReferralController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/portal');

Route::post('/locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

/*
|--------------------------------------------------------------------------
| Admin (guard: admin)
|--------------------------------------------------------------------------
*/

/*
| Mailbox routes, registered in the admin, agent and portal groups (names admin.mailbox.*, …).
*/
$mailboxRoutes = function (): void {
    Route::get('mailbox', [MailboxController::class, 'index'])->name('mailbox.index');
    Route::get('mailbox/compose', [MailboxController::class, 'create'])->name('mailbox.create');
    Route::get('mailbox/recipients', [MailboxController::class, 'recipients'])->middleware('throttle:120,1')->name('mailbox.recipients');
    Route::post('mailbox', [MailboxController::class, 'store'])->middleware('throttle:30,1')->name('mailbox.store');
    Route::post('mailbox/bulk', [MailboxController::class, 'bulk'])->name('mailbox.bulk');
    Route::post('mailbox/read-all', [MailboxController::class, 'readAll'])->name('mailbox.read-all');
    Route::post('mailbox/drafts', [MailboxController::class, 'saveDraft'])->middleware('throttle:120,1')->name('mailbox.drafts.save');
    Route::delete('mailbox/drafts/{draft}', [MailboxController::class, 'destroyDraft'])->whereNumber('draft')->name('mailbox.drafts.destroy');
    Route::get('mailbox/attachments/{attachment}', [MailboxController::class, 'attachment'])->whereNumber('attachment')->name('mailbox.attachment');
    Route::get('mailbox/messages/{message}/forward', [MailboxController::class, 'forward'])->whereNumber('message')->name('mailbox.forward');
    Route::post('mailbox/messages/{message}/translate', [MailboxController::class, 'translate'])->whereNumber('message')->middleware('throttle:20,1')->name('mailbox.translate');
    Route::post('mailbox/messages/{message}/forward', [MailboxController::class, 'forwardStore'])->whereNumber('message')->middleware('throttle:30,1')->name('mailbox.forward.store');
    Route::get('mailbox/{thread}', [MailboxController::class, 'show'])->whereNumber('thread')->name('mailbox.show');
    Route::post('mailbox/{thread}/reply', [MailboxController::class, 'reply'])->whereNumber('thread')->middleware('throttle:30,1')->name('mailbox.reply');
    Route::patch('mailbox/{thread}', [MailboxController::class, 'update'])->whereNumber('thread')->name('mailbox.update');
};

Route::prefix('admin')->name('admin.')->group(function () use ($mailboxRoutes) {
    Route::middleware('guest:admin')->group(function () {
        Route::get('login', [Admin\Auth\SessionController::class, 'create'])->name('login');
        Route::post('login', [Admin\Auth\SessionController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth:admin', 'admin.active', 'auth.session', 'password.change:admin'])->group(function () use ($mailboxRoutes) {
        Route::post('logout', [Admin\Auth\SessionController::class, 'destroy'])->name('logout');

        Route::get('/', Admin\DashboardController::class)->name('dashboard');

        Route::get('profile', [Admin\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [Admin\ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [Admin\ProfileController::class, 'updatePassword'])->name('profile.password');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
        $mailboxRoutes();

        // Before clients/{client}, so "create" is not read as a client id.
        Route::middleware('can:clients.create')->group(function () {
            Route::get('clients/create', [Admin\ClientController::class, 'create'])->name('clients.create');
            Route::post('clients', [Admin\ClientController::class, 'store'])->name('clients.store');
        });

        Route::middleware('can:clients.view')->group(function () {
            Route::get('clients', [Admin\ClientController::class, 'index'])->name('clients.index');
            Route::get('clients/{client}', [Admin\ClientController::class, 'show'])->name('clients.show');
        });

        Route::middleware('can:clients.approve')->group(function () {
            Route::post('clients/{client}/approve', [Admin\ClientStatusController::class, 'approve'])->name('clients.approve');
            Route::post('clients/{client}/reject', [Admin\ClientStatusController::class, 'reject'])->name('clients.reject');
            Route::post('clients/{client}/payment', [Admin\ClientPaymentController::class, 'store'])->name('clients.payment');
        });

        Route::middleware('can:clients.approve')->group(function () {
            Route::get('requests', [Admin\ClientRequestController::class, 'index'])->name('requests.index');
            Route::post('requests/{clientRequest}/approve', [Admin\ClientRequestController::class, 'approve'])->name('requests.approve');
            Route::post('requests/{clientRequest}/reject', [Admin\ClientRequestController::class, 'reject'])->name('requests.reject');
        });

        Route::middleware('can:clients.suspend')->group(function () {
            Route::post('clients/{client}/suspend', [Admin\ClientStatusController::class, 'suspend'])->name('clients.suspend');
            Route::post('clients/{client}/reactivate', [Admin\ClientStatusController::class, 'reactivate'])->name('clients.reactivate');
        });

        Route::get('clients/{client}/documents/{document}', [Admin\ClientDocumentController::class, 'show'])
            ->scopeBindings()
            ->middleware('can:clients.documents')
            ->name('clients.documents.show');

        Route::post('clients/{client}/impersonate', [Admin\ImpersonationController::class, 'store'])
            ->middleware('can:clients.impersonate')
            ->name('clients.impersonate');

        Route::middleware('can:clients.accounts')->scopeBindings()->group(function () {
            Route::get('clients/{client}/branches/create', [Admin\ClientBranchController::class, 'create'])->name('clients.branches.create');
            Route::post('clients/{client}/branches', [Admin\ClientBranchController::class, 'store'])->name('clients.branches.store');
            Route::get('clients/{client}/branches/{branch}/edit', [Admin\ClientBranchController::class, 'edit'])->name('clients.branches.edit');
            Route::put('clients/{client}/branches/{branch}', [Admin\ClientBranchController::class, 'update'])->name('clients.branches.update');
            Route::patch('clients/{client}/branches/{branch}/status', [Admin\ClientBranchController::class, 'updateStatus'])->name('clients.branches.status');

            Route::get('clients/{client}/users/create', [Admin\ClientUserController::class, 'create'])->name('clients.users.create');
            Route::post('clients/{client}/users', [Admin\ClientUserController::class, 'store'])->name('clients.users.store');
            Route::get('clients/{client}/users/{user}/edit', [Admin\ClientUserController::class, 'edit'])->name('clients.users.edit');
            Route::put('clients/{client}/users/{user}', [Admin\ClientUserController::class, 'update'])->name('clients.users.update');
            Route::patch('clients/{client}/users/{user}/status', [Admin\ClientUserController::class, 'updateStatus'])->name('clients.users.status');
            Route::post('clients/{client}/users/{user}/password', [Admin\ClientUserController::class, 'resetPassword'])->name('clients.users.password');
            Route::post('clients/{client}/users/{user}/password/show', [Admin\ClientUserController::class, 'showPassword'])->name('clients.users.password.show');
        });

        Route::middleware('can:plans.manage')->group(function () {
            Route::get('plans', [Admin\PlanController::class, 'index'])->name('plans.index');
            Route::put('plans/{plan:code}', [Admin\PlanController::class, 'update'])->name('plans.update');
            Route::put('payment-settings', [Admin\PaymentSettingsController::class, 'update'])->name('payment-settings.update');
        });

        Route::middleware('can:categories.manage')->group(function () {
            Route::resource('categories', Admin\SectorCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::patch('categories/{category}/status', [Admin\SectorCategoryController::class, 'toggle'])->name('categories.status');
        });

        Route::middleware('can:clients.sectors')->group(function () {
            Route::post('clients/{client}/sectors', [Admin\ClientSectorController::class, 'store'])->name('clients.sectors.store');
            Route::delete('clients/{client}/sectors/{sector}', [Admin\ClientSectorController::class, 'destroy'])->name('clients.sectors.destroy');
        });

        Route::resource('staff', Admin\StaffController::class)->except(['show', 'destroy'])->parameters(['staff' => 'staff']);
        Route::post('staff/{staff}/password', [Admin\StaffController::class, 'resetPassword'])->name('staff.password');
        Route::resource('roles', Admin\RoleController::class)->except(['index', 'show']);

        // The audit trail is read-only: there are no routes that change or delete entries.
        Route::get('audit-logs', [Admin\AuditLogController::class, 'index'])->middleware('can:audit.view')->name('audit-logs.index');

        // Agents: deactivated, never deleted.
        Route::middleware('can:agents.manage')->group(function () {
            Route::resource('agents', Admin\AgentController::class)->except(['destroy']);
            Route::patch('agents/{agent}/status', [Admin\AgentController::class, 'updateStatus'])->name('agents.status');
            Route::post('agents/{agent}/password', [Admin\AgentController::class, 'resetPassword'])->name('agents.password');
            Route::post('agents/{agent}/password/show', [Admin\AgentController::class, 'showPassword'])->name('agents.password.show');
        });

        Route::middleware('can:haccp.manage')->prefix('haccp')->name('haccp.')->group(function () {
            Route::get('programs', [Admin\HaccpProgramController::class, 'index'])->name('programs.index');
            Route::post('programs', [Admin\HaccpProgramController::class, 'store'])->name('programs.store');
            Route::put('programs/{program:code}', [Admin\HaccpProgramController::class, 'update'])->name('programs.update');
            Route::delete('programs/{program:code}', [Admin\HaccpProgramController::class, 'destroy'])->name('programs.destroy');

            // Training courses for the portal's «العاملون والشهادات», and the expiry alert window.
            Route::get('monitoring', [Admin\MonitoringController::class, 'index'])->middleware('can:clients.view')->name('monitoring.index');
            Route::put('monitoring/defaults', [Admin\MonitoringController::class, 'defaults'])->name('monitoring.defaults');
            Route::get('trainings', [Admin\TrainingCourseController::class, 'index'])->name('trainings.index');
            Route::post('trainings', [Admin\TrainingCourseController::class, 'store'])->name('trainings.store');
            Route::put('trainings/settings', [Admin\TrainingCourseController::class, 'settings'])->name('trainings.settings');
            Route::put('trainings/{course}', [Admin\TrainingCourseController::class, 'update'])->whereNumber('course')->name('trainings.update');

            Route::get('program-sectors', [Admin\ProgramGroupSectorController::class, 'index'])->name('program-sectors.index');
            Route::put('program-sectors', [Admin\ProgramGroupSectorController::class, 'update'])->name('program-sectors.update');

            Route::get('forms', [Admin\HaccpFormController::class, 'index'])->name('forms.index');
            Route::get('forms/create', [Admin\HaccpFormController::class, 'create'])->name('forms.create');
            Route::post('forms', [Admin\HaccpFormController::class, 'store'])->name('forms.store');
            Route::get('forms/{form}/edit', [Admin\HaccpFormController::class, 'edit'])->name('forms.edit');
            Route::put('forms/{form}', [Admin\HaccpFormController::class, 'update'])->name('forms.update');
            Route::patch('forms/{form}/status', [Admin\HaccpFormController::class, 'updateStatus'])->name('forms.status');
            Route::post('forms/{form}/copy', [Admin\HaccpFormController::class, 'copy'])->name('forms.copy');
            Route::delete('forms/{form}', [Admin\HaccpFormController::class, 'destroy'])->name('forms.destroy');
            Route::get('forms/{form}/print', [Admin\HaccpFormController::class, 'print'])->name('forms.print');
            Route::get('forms/{form}/map', [Admin\HaccpFormController::class, 'map'])->name('forms.map');

            // HACCP plans (5_HACCPPlans.html): one plan document per product.
            Route::get('raw-materials', [Admin\RawMaterialLibraryController::class, 'index'])->name('raw-materials.index');
            Route::get('product-plans', [Admin\ProductPlanDocumentController::class, 'index'])->name('product-plans.index');
            Route::get('product-plans/materials/{key}', [Admin\ProductPlanDocumentController::class, 'material'])->name('product-plans.material')->where('key', '[A-Za-z0-9_-]+');
            Route::get('product-plans/{product:code}', [Admin\ProductPlanDocumentController::class, 'show'])->name('product-plans.show');
            Route::put('product-plans/{product:code}', [Admin\ProductPlanDocumentController::class, 'update'])->name('product-plans.update');
            Route::get('product-plans/{product:code}/suggested-materials', [Admin\ProductPlanDocumentController::class, 'suggested'])->name('product-plans.suggested');

            // Traceability & recall (6_TraceabilityRecall.html): a trace file per product.
            Route::get('product-trace', [Admin\ProductTraceController::class, 'index'])->name('product-trace.index');
            Route::get('product-trace/{product:code}', [Admin\ProductTraceController::class, 'show'])->name('product-trace.show');
            Route::put('product-trace/{product:code}', [Admin\ProductTraceController::class, 'update'])->name('product-trace.update');
            Route::delete('product-trace/{product:code}', [Admin\ProductTraceController::class, 'destroy'])->name('product-trace.destroy');

            // Critical limits & temperatures (9_CriticalLimits.html): the limits of every product's plan.
            Route::get('critical-limits', [Admin\CriticalLimitController::class, 'index'])->name('critical-limits.index');
            Route::get('critical-limits/options', [Admin\CriticalLimitController::class, 'options'])->name('critical-limits.options');
            Route::get('critical-limits/{criticalLimit}', [Admin\CriticalLimitController::class, 'show'])->whereNumber('criticalLimit')->name('critical-limits.show');
            Route::post('critical-limits', [Admin\CriticalLimitController::class, 'store'])->name('critical-limits.store');
            Route::put('critical-limits/{criticalLimit}', [Admin\CriticalLimitController::class, 'update'])->name('critical-limits.update');
            Route::delete('critical-limits/{criticalLimit}', [Admin\CriticalLimitController::class, 'destroy'])->name('critical-limits.destroy');

            Route::resource('limits', Admin\HaccpCriticalLimitController::class)->except('show');
            Route::resource('points', Admin\HaccpControlPointController::class)->except('show');

            Route::get('plans/shared', [Admin\HaccpPlanTemplateController::class, 'editShared'])->name('plans.shared');
            Route::put('plans/shared', [Admin\HaccpPlanTemplateController::class, 'updateShared'])->name('plans.shared.update');
            Route::resource('plans', Admin\HaccpPlanTemplateController::class)->parameters(['plans' => 'template']);

            Route::resource('trace', Admin\HaccpTraceTemplateController::class)->except('show');

            Route::resource('hazards', Admin\HazardController::class)->except('show');
            Route::resource('hazards.associations', Admin\HazardAssociationController::class)->only(['store', 'update', 'destroy'])->scoped();
        });

        // Reference data from the seed workbook: sectors, storage types, products (HACCP plans), general hazards.
        Route::middleware('can:haccp.manage')->prefix('reference')->name('reference.')->group(function () {
            Route::resource('sectors', Admin\SectorController::class)->except('show');
            Route::resource('storage-types', Admin\StorageTypeController::class)->except('show')->parameters(['storage-types' => 'storageType']);
            Route::get('risk-classes', [Admin\RiskClassRuleController::class, 'index'])->name('risk-classes.index');
            Route::put('risk-classes', [Admin\RiskClassRuleController::class, 'update'])->name('risk-classes.update');
            Route::resource('products', Admin\ProductController::class);
            Route::resource('general-hazards', Admin\GeneralHazardController::class)->except('show')->parameters(['general-hazards' => 'generalHazard']);

            // A product is a HACCP plan: its own stages, the hazards at each stage, and their critical limits.
            Route::resource('products.stages', Admin\ProductStageController::class)->only(['store', 'update', 'destroy'])
                ->parameters(['stages' => 'stage'])->scoped();
            Route::post('products/{product}/stages/{stage}/move', [Admin\ProductStageController::class, 'move'])
                ->name('products.stages.move')->scopeBindings();
            Route::resource('products.stages.hazards', Admin\StageHazardController::class)->only(['store', 'update', 'destroy'])
                ->parameters(['stages' => 'stage', 'hazards' => 'hazard'])->scoped();
            Route::resource('products.stages.hazards.limits', Admin\StageCriticalLimitController::class)->only(['store', 'update', 'destroy'])
                ->parameters(['stages' => 'stage', 'hazards' => 'hazard', 'limits' => 'criticalLimit'])->scoped();
            Route::put('products/{product}/plan-rows/{stageHazard}', [Admin\PlanRowController::class, 'update'])->name('products.plan-rows.update');

            // Draft plans of new products made by the admin assistant: review, accept / reject, create the product.
            Route::resource('plan-drafts', Admin\PlanDraftController::class)->only(['index', 'show', 'update', 'destroy'])
                ->parameters(['plan-drafts' => 'planDraft']);
            Route::post('plan-drafts/{planDraft}/decisions', [Admin\PlanDraftController::class, 'decide'])->name('plan-drafts.decide');
            Route::post('plan-drafts/{planDraft}/remove', [Admin\PlanDraftController::class, 'remove'])->name('plan-drafts.remove');
            Route::put('plan-drafts/{planDraft}/items/{key}', [Admin\PlanDraftController::class, 'updateItem'])
                ->where('key', 'k[0-9]+')->name('plan-drafts.items.update');
            Route::post('plan-drafts/{planDraft}/commit', [Admin\PlanDraftController::class, 'commit'])->name('plan-drafts.commit');
        });

        // Admin chat assistant (Claude + tools, App\Services\Assistant): drafts HACCP plans of new products.
        Route::middleware(['can:haccp.manage', 'throttle:assistant'])->prefix('assistant')->name('assistant.')->group(function () {
            Route::post('message', [Admin\AssistantController::class, 'message'])->name('message');
            Route::post('upload', [Admin\AssistantController::class, 'upload'])->name('upload');
            Route::post('reset', [Admin\AssistantController::class, 'reset'])->name('reset');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Agents (guard: agent)
|--------------------------------------------------------------------------
| Agents add and follow their own clients (agent.client → 404 for anyone else's) and manage their
| branches and users. Approving, rejecting and suspending clients stays in the admin console.
*/

// An agent's referral link: remembers the agent and opens the public registration form.
Route::get('r/{referralCode}', ReferralController::class)->where('referralCode', '[A-Za-z0-9]+')->name('referral');

Route::prefix('agent')->name('agent.')->group(function () use ($mailboxRoutes) {
    Route::middleware('guest:agent')->group(function () {
        Route::get('login', [AgentArea\Auth\SessionController::class, 'create'])->name('login');
        Route::post('login', [AgentArea\Auth\SessionController::class, 'store'])->name('login.store');
    });

    Route::middleware(['auth:agent', 'agent.active', 'auth.session', 'password.change:agent'])->group(function () use ($mailboxRoutes) {
        Route::post('logout', [AgentArea\Auth\SessionController::class, 'destroy'])->name('logout');

        Route::get('/', AgentArea\DashboardController::class)->name('dashboard');

        Route::get('profile', [AgentArea\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('profile', [AgentArea\ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [AgentArea\ProfileController::class, 'updatePassword'])->name('profile.password');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
        $mailboxRoutes();

        // «فريقي»: the main account's team members (members get 403).
        Route::middleware('agent.main')->group(function () {
            Route::get('team', [AgentArea\TeamController::class, 'index'])->name('team.index');
            Route::post('team', [AgentArea\TeamController::class, 'store'])->middleware('throttle:20,1')->name('team.store');
            Route::patch('team/{member}/status', [AgentArea\TeamController::class, 'updateStatus'])->name('team.status');
            Route::post('team/{member}/password', [AgentArea\TeamController::class, 'resetPassword'])->name('team.password');
        });

        Route::get('clients', [AgentArea\ClientController::class, 'index'])->name('clients.index');
        Route::get('clients/create', [AgentArea\ClientController::class, 'create'])->name('clients.create');
        Route::post('clients', [AgentArea\ClientController::class, 'store'])->name('clients.store');

        Route::middleware('agent.client')->scopeBindings()->group(function () {
            Route::get('clients/{client}', [AgentArea\ClientController::class, 'show'])->name('clients.show');
            Route::post('clients/{client}/portal', [AgentArea\ClientPortalController::class, 'store'])->name('clients.portal');

            Route::get('clients/{client}/branches/create', [AgentArea\ClientBranchController::class, 'create'])->name('clients.branches.create');
            Route::post('clients/{client}/branches', [AgentArea\ClientBranchController::class, 'store'])->name('clients.branches.store');
            Route::get('clients/{client}/branches/{branch}/edit', [AgentArea\ClientBranchController::class, 'edit'])->name('clients.branches.edit');
            Route::put('clients/{client}/branches/{branch}', [AgentArea\ClientBranchController::class, 'update'])->name('clients.branches.update');
            Route::patch('clients/{client}/branches/{branch}/status', [AgentArea\ClientBranchController::class, 'updateStatus'])->name('clients.branches.status');

            Route::get('clients/{client}/users/create', [AgentArea\ClientUserController::class, 'create'])->name('clients.users.create');
            Route::post('clients/{client}/users', [AgentArea\ClientUserController::class, 'store'])->name('clients.users.store');
            Route::get('clients/{client}/users/{user}/edit', [AgentArea\ClientUserController::class, 'edit'])->name('clients.users.edit');
            Route::put('clients/{client}/users/{user}', [AgentArea\ClientUserController::class, 'update'])->name('clients.users.update');
            Route::patch('clients/{client}/users/{user}/status', [AgentArea\ClientUserController::class, 'updateStatus'])->name('clients.users.status');
            Route::post('clients/{client}/users/{user}/password', [AgentArea\ClientUserController::class, 'resetPassword'])->name('clients.users.password');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Client portal (guard: client)
|--------------------------------------------------------------------------
*/

Route::prefix('portal')->name('portal.')->group(function () use ($mailboxRoutes) {
    Route::middleware('guest:client')->group(function () {
        Route::get('login', [Portal\Auth\SessionController::class, 'create'])->name('login');
        Route::post('login', [Portal\Auth\SessionController::class, 'store'])->name('login.store');

        Route::get('register', [Portal\RegistrationController::class, 'create'])->name('register');
        // Public and creates an account with uploads: limited per IP against spam and storage abuse.
        Route::post('register', [Portal\RegistrationController::class, 'store'])->middleware('throttle:5,10')->name('register.store');
    });

    Route::middleware(['auth:client', 'auth.session', 'password.change:client'])->group(function () use ($mailboxRoutes) {
        Route::post('logout', [Portal\Auth\SessionController::class, 'destroy'])->name('logout');
        Route::get('blocked', Portal\BlockedController::class)->name('blocked');
        Route::get('payment', [Portal\PaymentController::class, 'show'])->name('payment');
        Route::post('payment', [Portal\PaymentController::class, 'store'])->middleware('throttle:10,1')->name('payment.confirm');

        Route::middleware('portal.access')->group(function () use ($mailboxRoutes) {
            Route::get('/', Portal\HomeController::class)->name('home');
            Route::put('branch', [Portal\BranchController::class, 'update'])->name('branch.update');

            Route::get('account', [Portal\AccountController::class, 'edit'])->name('account.edit');
            Route::put('account', [Portal\AccountController::class, 'update'])->name('account.update');
            Route::put('account/password', [Portal\AccountController::class, 'updatePassword'])->name('account.password');
            Route::post('account/logo', [Portal\AccountController::class, 'updateLogo'])->middleware('throttle:10,1')->name('account.logo');
            Route::delete('account/logo', [Portal\AccountController::class, 'destroyLogo'])->name('account.logo.destroy');

            Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::get('notifications/{notification}', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');
            $mailboxRoutes();

            Route::middleware('can:branches.manage')->group(function () {
                Route::get('branches', [Portal\CompanyBranchController::class, 'index'])->name('branches.index');
                Route::get('branches/create', [Portal\CompanyBranchController::class, 'create'])->name('branches.create');
                Route::post('branches', [Portal\CompanyBranchController::class, 'store'])->name('branches.store');
                Route::get('branches/{companyBranch}/edit', [Portal\CompanyBranchController::class, 'edit'])->name('branches.edit');
                Route::put('branches/{companyBranch}', [Portal\CompanyBranchController::class, 'update'])->name('branches.update');
                Route::patch('branches/{companyBranch}/status', [Portal\CompanyBranchController::class, 'updateStatus'])->name('branches.status');
            });

            Route::middleware('can:prp.access')->prefix('prp')->name('prp.')->group(function () {
                Route::get('/', [Portal\PrpController::class, 'index'])->name('index');
                Route::get('programs/{prpProgram}', [Portal\PrpController::class, 'show'])->name('show');

                Route::middleware('can:prp.customize')->group(function () {
                    Route::get('programs/{prpProgram}/customize', [Portal\PrpCustomizationController::class, 'edit'])->name('customize.edit');
                    Route::put('programs/{prpProgram}/customize', [Portal\PrpCustomizationController::class, 'update'])->name('customize.update');
                    Route::delete('programs/{prpProgram}/customize', [Portal\PrpCustomizationController::class, 'destroy'])->name('customize.destroy');
                });

                Route::middleware('can:records.view')->group(function () {
                    Route::get('forms/{prpForm}', [Portal\FormWorkspaceController::class, 'show'])->name('forms.show');
                    Route::get('forms/{prpForm}/print', [Portal\FormWorkspaceController::class, 'print'])->name('forms.print');
                });

                Route::put('forms/{prpForm}/header', [Portal\FormWorkspaceController::class, 'updateHeader'])->middleware('can:records.edit')->name('forms.header');

                Route::middleware('can:records.create')->group(function () {
                    Route::get('forms/{prpForm}/records/create', [Portal\FormRecordController::class, 'create'])->name('records.create');
                    Route::post('forms/{prpForm}/records', [Portal\FormRecordController::class, 'store'])->name('records.store');
                });

                Route::middleware('can:records.edit')->group(function () {
                    Route::get('forms/{prpForm}/records/{prpRecord}/edit', [Portal\FormRecordController::class, 'edit'])->name('records.edit');
                    Route::put('forms/{prpForm}/records/{prpRecord}', [Portal\FormRecordController::class, 'update'])->name('records.update');
                });

                Route::delete('forms/{prpForm}/records/{prpRecord}', [Portal\FormRecordController::class, 'destroy'])->middleware('can:records.delete')->name('records.destroy');
            });

            Route::get('products', [Portal\ProductController::class, 'index'])->name('products.index');
            Route::put('products', [Portal\ProductController::class, 'update'])->middleware('can:products.manage')->name('products.update');
            Route::get('products/catalog', [Portal\ProductController::class, 'catalog'])->name('products.catalog');
            Route::post('products/adopt', [Portal\ProductController::class, 'adopt'])->middleware('can:products.manage')->name('products.adopt');
            Route::post('sectors', [Portal\ClientSectorController::class, 'store'])->middleware('can:products.manage')->name('sectors.store');
            Route::delete('sectors', [Portal\ClientSectorController::class, 'destroy'])->middleware('can:products.manage')->name('sectors.destroy');
            Route::delete('products/{planProduct}', [Portal\ProductController::class, 'destroy'])->middleware('can:products.manage')->name('products.destroy');

            // Product HACCP plans (11_ClientCenter): one plan per branch product, read from SAFORA's plan until
            // the branch's first change copies it; hazards, control points and limits are drawn from those plans.
            Route::middleware('can:haccp.plans.view')->group(function () {
                Route::get('product-plans', [Portal\ProductPlanController::class, 'index'])->name('product-plans.index');
                Route::get('product-plans/{planProduct}', [Portal\ProductPlanController::class, 'show'])->name('product-plans.show');
                // «بيانات الخطة»: the plan document, SAFORA's until the branch saves its own copy.
                Route::get('product-plans/{planProduct}/document', [Portal\ProductPlanDocumentController::class, 'show'])->name('product-plans.document');
                Route::get('product-plans/{planProduct}/document/materials/{key}', [Portal\ProductPlanDocumentController::class, 'material'])
                    ->where('key', '[A-Za-z0-9_-]+')->name('product-plans.document.material');
                Route::get('product-plans/{planProduct}/document/suggested-materials', [Portal\ProductPlanDocumentController::class, 'suggested'])->name('product-plans.document.suggested');
                Route::get('plan-hazards', [Portal\PlanHazardController::class, 'index'])->name('plan-hazards.index');
                Route::get('plan-limits', [Portal\PlanLimitController::class, 'index'])->name('plan-limits.index');
                Route::get('plan-controls', [Portal\PlanControlPointController::class, 'index'])->name('plan-controls.index');

                Route::middleware('can:haccp_plans.manage')->prefix('product-plans/{planProduct}')->name('product-plans.')
                    ->where(['stage' => '[A-Za-z0-9_-]+', 'hazard' => '[A-Za-z0-9_-]+', 'limit' => '[A-Za-z0-9_-]+'])
                    ->group(function () {
                        Route::delete('copy', [Portal\ProductPlanController::class, 'destroy'])->name('restore');
                        Route::put('document', [Portal\ProductPlanDocumentController::class, 'update'])->name('document.update');
                        Route::delete('document', [Portal\ProductPlanDocumentController::class, 'destroy'])->name('document.restore');
                        Route::post('stages', [Portal\ProductPlanStageController::class, 'store'])->name('stages.store');
                        Route::put('stages/{stage}', [Portal\ProductPlanStageController::class, 'update'])->name('stages.update');
                        Route::post('stages/{stage}/move', [Portal\ProductPlanStageController::class, 'move'])->name('stages.move');
                        Route::delete('stages/{stage}', [Portal\ProductPlanStageController::class, 'destroy'])->name('stages.destroy');
                        Route::post('stages/{stage}/hazards', [Portal\ProductPlanHazardController::class, 'store'])->name('hazards.store');
                        Route::put('stages/{stage}/hazards/{hazard}', [Portal\ProductPlanHazardController::class, 'update'])->name('hazards.update');
                        Route::delete('stages/{stage}/hazards/{hazard}', [Portal\ProductPlanHazardController::class, 'destroy'])->name('hazards.destroy');
                        Route::put('stages/{stage}/hazards/{hazard}/row', [Portal\ProductPlanRowController::class, 'update'])->name('rows.update');
                        Route::post('stages/{stage}/hazards/{hazard}/limits', [Portal\ProductPlanLimitController::class, 'store'])->name('limits.store');
                        Route::put('limits/{limit}', [Portal\ProductPlanLimitController::class, 'update'])->name('limits.update');
                        Route::delete('limits/{limit}', [Portal\ProductPlanLimitController::class, 'destroy'])->name('limits.destroy');
                    });
            });

            // Traceability & recall (11_ClientCenter): a trace file per branch product, SAFORA's until the branch saves its own copy.
            Route::middleware('can:traceability.manage')->group(function () {
                Route::get('product-trace', [Portal\ProductTraceController::class, 'index'])->name('product-trace.index');
                Route::get('product-trace/{planProduct}', [Portal\ProductTraceController::class, 'show'])->name('product-trace.show');
                Route::put('product-trace/{planProduct}', [Portal\ProductTraceController::class, 'update'])->name('product-trace.update');
                Route::delete('product-trace/{planProduct}', [Portal\ProductTraceController::class, 'destroy'])->name('product-trace.destroy');
            });

            Route::get('product-requests', [Portal\ProductRequestController::class, 'index'])->name('product-requests.index');

            // Violations: report (`violations.report`), follow up and record the corrective action (`violations.manage`).
            Route::get('violations', [Portal\ViolationController::class, 'index'])->name('violations.index');
            Route::middleware('can:violations.report')->group(function () {
                Route::get('violations/create', [Portal\ViolationController::class, 'create'])->name('violations.create');
                Route::post('violations', [Portal\ViolationController::class, 'store'])->middleware('throttle:20,1')->name('violations.store');
            });
            Route::get('violations/{violation}', [Portal\ViolationController::class, 'show'])->name('violations.show');
            Route::get('violations/{violation}/media/{index}', [Portal\ViolationController::class, 'media'])->whereNumber('index')->name('violations.media');
            Route::put('violations/{violation}/resolve', [Portal\ViolationController::class, 'resolve'])->middleware('can:violations.manage')->name('violations.resolve');

            // Employees, health certificates and training (HACCP pack, PRP module): read with employees.view,
            // changes with employees.manage in the open branch; company courses are added by owners.
            Route::middleware('can:employees.view')->prefix('employees')->name('employees.')->group(function () {
                Route::get('/', [Portal\EmployeeController::class, 'index'])->name('index');
                Route::get('export', [Portal\EmployeeController::class, 'export'])->name('export');
                Route::get('print', [Portal\EmployeeController::class, 'print'])->name('print');
                Route::get('matrix', [Portal\EmployeeController::class, 'matrix'])->name('matrix');
                Route::get('courses', [Portal\TrainingCourseController::class, 'index'])->name('courses.index');
                Route::get('courses/{courseCode}', [Portal\TrainingCourseController::class, 'show'])->name('courses.show');
                Route::get('certificates', [Portal\EmployeeController::class, 'certificates'])->name('certificates.index');

                Route::middleware('can:employees.manage')->group(function () {
                    Route::post('courses', [Portal\TrainingCourseController::class, 'store'])->name('courses.store');
                    Route::put('courses/{trainingCourse}', [Portal\TrainingCourseController::class, 'update'])->name('courses.update');
                    Route::get('session', [Portal\EmployeeRecordController::class, 'session'])->name('session.create');
                    Route::post('session', [Portal\EmployeeRecordController::class, 'storeSession'])->middleware('throttle:20,1')->name('session.store');
                    Route::get('create', [Portal\EmployeeController::class, 'create'])->name('create');
                    Route::post('/', [Portal\EmployeeController::class, 'store'])->middleware('throttle:30,1')->name('store');
                    Route::get('{employee}/edit', [Portal\EmployeeController::class, 'edit'])->name('edit');
                    Route::put('{employee}', [Portal\EmployeeController::class, 'update'])->name('update');
                    Route::patch('{employee}/status', [Portal\EmployeeController::class, 'status'])->name('status');
                    Route::patch('{employee}/officer', [Portal\EmployeeController::class, 'officer'])->name('officer');
                    Route::post('{employee}/certificates', [Portal\EmployeeRecordController::class, 'storeCertificate'])->middleware('throttle:30,1')->name('certificates.store');
                    Route::delete('{employee}/certificates/{certificate}', [Portal\EmployeeRecordController::class, 'destroyCertificate'])->name('certificates.destroy');
                    Route::post('{employee}/trainings', [Portal\EmployeeRecordController::class, 'storeTraining'])->middleware('throttle:30,1')->name('trainings.store');
                    Route::delete('{employee}/trainings/{training}', [Portal\EmployeeRecordController::class, 'destroyTraining'])->name('trainings.destroy');
                });

                Route::get('{employee}', [Portal\EmployeeController::class, 'show'])->name('show');
                Route::get('{employee}/certificates/{certificate}/file', [Portal\EmployeeRecordController::class, 'certificateFile'])->name('certificates.file');
                Route::get('{employee}/trainings/{training}/file', [Portal\EmployeeRecordController::class, 'trainingFile'])->name('trainings.file');
            });
            // Daily monitoring (HACCP pack, plan module Ccp): monitoring.view reads; monitoring.record takes the
            // rounds and decides on held products; monitoring.manage sets up, follows up and signs off. Writes
            // work on the open branch; corrections are checked in the controller (record, or manage once locked).
            Route::middleware('can:monitoring.view')->prefix('monitoring')->name('monitoring.')->group(function () {
                Route::get('/', [Portal\MonitoringController::class, 'index'])->name('index');
                Route::get('tasks', [Portal\MonitoringController::class, 'tasks'])->name('tasks');
                Route::get('points/{planProduct}/{stage}/{hazard}', [Portal\MonitoringController::class, 'show'])->name('show');
                Route::put('readings/{monitoringReading}/correct', [Portal\MonitoringRoundController::class, 'correct'])->name('readings.correct');

                Route::middleware('can:monitoring.record')->group(function () {
                    Route::get('round', [Portal\MonitoringRoundController::class, 'create'])->name('round');
                    Route::post('round', [Portal\MonitoringRoundController::class, 'store'])->middleware('throttle:30,1')->name('round.store');
                    Route::put('readings/{monitoringReading}/release', [Portal\MonitoringRoundController::class, 'release'])->name('readings.release');
                });

                Route::middleware('can:monitoring.manage')->group(function () {
                    Route::get('review', [Portal\MonitoringReviewController::class, 'index'])->name('review');
                    Route::post('review/approve', [Portal\MonitoringReviewController::class, 'approve'])->name('review.approve');
                    Route::put('readings/{monitoringReading}/note', [Portal\MonitoringReviewController::class, 'note'])->name('readings.note');
                    Route::get('settings', [Portal\MonitoringSettingsController::class, 'edit'])->name('settings');
                    Route::put('settings', [Portal\MonitoringSettingsController::class, 'update'])->name('settings.update');
                    Route::put('settings/company', [Portal\MonitoringSettingsController::class, 'updateCompany'])->name('settings.company');
                });
            });
            Route::post('product-requests', [Portal\ProductRequestController::class, 'store'])->middleware('can:product_requests.create')->name('product-requests.store');

            // HACCP plans, control points, critical limits, traceability (Sprint 8): {module} is a HaccpModule value.
            Route::middleware('can:haccp.module,module')->prefix('haccp/{module}')->name('haccp.')->group(function () {
                Route::get('/', [Portal\HaccpModuleController::class, 'index'])->name('index');

                Route::middleware('can:products.manage')->group(function () {
                    Route::post('{moduleItem}/link', [Portal\HaccpModuleController::class, 'link'])->name('link');
                    Route::delete('{moduleItem}/link', [Portal\HaccpModuleController::class, 'unlink'])->name('unlink');
                });

                Route::get('{moduleItem}/{section?}', [Portal\HaccpModuleController::class, 'show'])->middleware('can:records.view')->name('show');

                Route::middleware('can:records.create')->group(function () {
                    Route::get('{moduleItem}/{section}/records/create', [Portal\ModuleRecordController::class, 'create'])->name('records.create');
                    Route::post('{moduleItem}/{section}/records', [Portal\ModuleRecordController::class, 'store'])->name('records.store');
                });

                Route::middleware('can:records.edit')->group(function () {
                    Route::get('{moduleItem}/{section}/records/{moduleRecord}/edit', [Portal\ModuleRecordController::class, 'edit'])->name('records.edit');
                    Route::put('{moduleItem}/{section}/records/{moduleRecord}', [Portal\ModuleRecordController::class, 'update'])->name('records.update');
                    Route::put('{moduleItem}/{section}/records', [Portal\ModuleRecordController::class, 'sync'])->name('records.sync');
                });

                Route::delete('{moduleItem}/{section}/records/{moduleRecord}', [Portal\ModuleRecordController::class, 'destroy'])->middleware('can:records.delete')->name('records.destroy');
            });

            // Company raw materials and packaging, and the open branch's product descriptions (HACCP step 2).
            Route::middleware('can:haccp_plans.manage')->group(function () {
                Route::middleware('can:records.view')->group(function () {
                    Route::get('raw-materials', [Portal\RawMaterialController::class, 'index'])->name('raw-materials.index');
                    Route::get('packaging-materials', [Portal\PackagingMaterialController::class, 'index'])->name('packaging-materials.index');
                    Route::get('product-descriptions', [Portal\ProductDescriptionController::class, 'index'])->name('product-descriptions.index');
                    Route::get('product-descriptions/{product}', [Portal\ProductDescriptionController::class, 'edit'])->name('product-descriptions.edit');
                });

                Route::middleware('can:records.create')->group(function () {
                    Route::get('raw-materials/create', [Portal\RawMaterialController::class, 'create'])->name('raw-materials.create');
                    Route::post('raw-materials', [Portal\RawMaterialController::class, 'store'])->name('raw-materials.store');
                    Route::get('packaging-materials/create', [Portal\PackagingMaterialController::class, 'create'])->name('packaging-materials.create');
                    Route::post('packaging-materials', [Portal\PackagingMaterialController::class, 'store'])->name('packaging-materials.store');
                });

                Route::middleware('can:records.edit')->group(function () {
                    Route::get('raw-materials/{rawMaterial}/edit', [Portal\RawMaterialController::class, 'edit'])->name('raw-materials.edit');
                    Route::put('raw-materials/{rawMaterial}', [Portal\RawMaterialController::class, 'update'])->name('raw-materials.update');
                    Route::get('packaging-materials/{packagingMaterial}/edit', [Portal\PackagingMaterialController::class, 'edit'])->name('packaging-materials.edit');
                    Route::put('packaging-materials/{packagingMaterial}', [Portal\PackagingMaterialController::class, 'update'])->name('packaging-materials.update');
                    Route::put('product-descriptions/{product}', [Portal\ProductDescriptionController::class, 'update'])->name('product-descriptions.update');
                });

                Route::middleware('can:records.delete')->group(function () {
                    Route::delete('raw-materials/{rawMaterial}', [Portal\RawMaterialController::class, 'destroy'])->name('raw-materials.destroy');
                    Route::delete('packaging-materials/{packagingMaterial}', [Portal\PackagingMaterialController::class, 'destroy'])->name('packaging-materials.destroy');
                });
            });

            // The open branch's HACCP team and process flow diagrams (Codex steps 1, 4 and 5).
            Route::middleware('can:haccp_plans.manage')->group(function () {
                Route::middleware('can:records.view')->group(function () {
                    Route::get('haccp-team', [Portal\HaccpTeamMemberController::class, 'index'])->name('haccp-team.index');
                    Route::get('process-flows', [Portal\ProcessFlowController::class, 'index'])->name('process-flows.index');
                    Route::get('process-flows/{processFlow}', [Portal\ProcessFlowController::class, 'show'])->name('process-flows.show');
                });

                Route::middleware('can:records.create')->group(function () {
                    Route::get('haccp-team/create', [Portal\HaccpTeamMemberController::class, 'create'])->name('haccp-team.create');
                    Route::post('haccp-team', [Portal\HaccpTeamMemberController::class, 'store'])->name('haccp-team.store');
                    Route::post('process-flows', [Portal\ProcessFlowController::class, 'store'])->name('process-flows.store');
                    Route::post('process-flows/{processFlow}/steps', [Portal\ProcessStepController::class, 'store'])->name('process-flows.steps.store');
                });

                Route::middleware('can:records.edit')->group(function () {
                    Route::get('haccp-team/{haccpTeamMember}/edit', [Portal\HaccpTeamMemberController::class, 'edit'])->name('haccp-team.edit');
                    Route::put('haccp-team/{haccpTeamMember}', [Portal\HaccpTeamMemberController::class, 'update'])->name('haccp-team.update');
                    Route::post('process-flows/{processFlow}/verify', [Portal\ProcessFlowController::class, 'verify'])->name('process-flows.verify');
                    Route::put('process-flows/{processFlow}/steps/{processStep}', [Portal\ProcessStepController::class, 'update'])->name('process-flows.steps.update');
                    Route::patch('process-flows/{processFlow}/steps/{processStep}/move', [Portal\ProcessStepController::class, 'move'])->name('process-flows.steps.move');
                });

                Route::middleware('can:records.delete')->group(function () {
                    Route::delete('haccp-team/{haccpTeamMember}', [Portal\HaccpTeamMemberController::class, 'destroy'])->name('haccp-team.destroy');
                    Route::delete('process-flows/{processFlow}/steps/{processStep}', [Portal\ProcessStepController::class, 'destroy'])->name('process-flows.steps.destroy');
                });
            });

            // HACCP plan builder (12 Codex steps), decision tree, CCP control plans, readings, approval, print and infographic.
            Route::middleware('can:haccp_plans.manage')->prefix('haccp-plans')->name('haccp-plans.')->group(function () {
                Route::middleware('can:records.view')->group(function () {
                    Route::get('/', [Portal\HaccpPlanController::class, 'index'])->name('index');
                    Route::get('{haccpPlan}', [Portal\HaccpPlanController::class, 'show'])->name('show');
                    Route::get('{haccpPlan}/print', [Portal\HaccpPlanController::class, 'print'])->name('print');
                    Route::get('{haccpPlan}/infographic', [Portal\HaccpPlanController::class, 'infographic'])->name('infographic');
                });

                Route::middleware('can:records.create')->group(function () {
                    Route::post('/', [Portal\HaccpPlanController::class, 'store'])->name('store');
                    Route::post('{haccpPlan}/controls/{haccpPlanControl}/readings', [Portal\CcpReadingController::class, 'store'])->name('readings.store');
                });

                Route::middleware('can:records.edit')->group(function () {
                    Route::put('{haccpPlan}/decisions/{hazardAnalysis}', [Portal\HaccpPlanDecisionController::class, 'update'])->name('decisions.update');
                    Route::put('{haccpPlan}/controls/{hazardAnalysis}', [Portal\HaccpPlanControlController::class, 'update'])->name('controls.update');
                    Route::post('{haccpPlan}/approve', [Portal\HaccpPlanController::class, 'approve'])->name('approve');
                });
            });

            // Hazard analysis of the open branch's products, pre-filled from the hazard library.
            Route::middleware('can:haccp_plans.manage')->prefix('hazard-analysis')->name('hazard-analysis.')->group(function () {
                Route::get('/', [Portal\HazardAnalysisController::class, 'index'])->middleware('can:records.view')->name('index');

                Route::middleware('can:records.create')->group(function () {
                    Route::post('prefill', [Portal\HazardAnalysisController::class, 'prefill'])->name('prefill');
                    Route::post('flows/{processFlow}/rows', [Portal\HazardAnalysisController::class, 'store'])->name('store');
                });

                Route::put('{hazardAnalysis}', [Portal\HazardAnalysisController::class, 'update'])->middleware('can:records.edit')->name('update');
                Route::delete('{hazardAnalysis}', [Portal\HazardAnalysisController::class, 'destroy'])->middleware('can:records.delete')->name('destroy');
            });

            Route::get('subscription', Portal\SubscriptionController::class)
                ->middleware('can:subscription.view')
                ->name('subscription');

            Route::get('team', Portal\TeamController::class)->name('team.index');

            Route::middleware('can:users.manage')->group(function () {
                Route::get('team/members/create', [Portal\TeamMemberController::class, 'create'])->name('team.members.create');
                Route::post('team/members', [Portal\TeamMemberController::class, 'store'])->name('team.members.store');
                Route::get('team/members/{teamMember}/edit', [Portal\TeamMemberController::class, 'edit'])->name('team.members.edit');
                Route::put('team/members/{teamMember}', [Portal\TeamMemberController::class, 'update'])->name('team.members.update');
                Route::patch('team/members/{teamMember}/status', [Portal\TeamMemberController::class, 'updateStatus'])->name('team.members.status');
                Route::post('team/members/{teamMember}/password', [Portal\TeamMemberController::class, 'resetPassword'])->name('team.members.password');
            });

            Route::middleware('can:roles.manage')->group(function () {
                Route::get('team/roles/create', [Portal\TeamRoleController::class, 'create'])->name('team.roles.create');
                Route::post('team/roles', [Portal\TeamRoleController::class, 'store'])->name('team.roles.store');
                Route::get('team/roles/{teamRole}/edit', [Portal\TeamRoleController::class, 'edit'])->name('team.roles.edit');
                Route::put('team/roles/{teamRole}', [Portal\TeamRoleController::class, 'update'])->name('team.roles.update');
                Route::delete('team/roles/{teamRole}', [Portal\TeamRoleController::class, 'destroy'])->name('team.roles.destroy');
            });
        });
    });
});
