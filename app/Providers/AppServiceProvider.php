<?php

namespace App\Providers;

use App\Enums\AdminPermission;
use App\Enums\ClientPermission;
use App\Enums\HaccpModule;
use App\Models\Admin;
use App\Models\ClientBranch;
use App\Models\ClientRequest;
use App\Models\ClientRole;
use App\Models\ClientUser;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\HaccpForm;
use App\Models\HaccpPlan;
use App\Models\HaccpProgram;
use App\Models\HaccpRecord;
use App\Models\HaccpTeamMember;
use App\Models\HazardAnalysis;
use App\Models\MonitoringReading;
use App\Models\PackagingMaterial;
use App\Models\ProcessFlow;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\TrainingCourse;
use App\Models\Violation;
use App\Services\AuditLogger;
use App\Services\PortalCounts;
use App\Services\PortalSession;
use App\Services\PricingService;
use App\Services\Translation\EnglishFiller;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(PricingService::class, fn (): PricingService => new PricingService(
            vatRate: (float) config('safora.vat_rate'),
            currency: (string) config('safora.currency'),
        ));

        $this->app->scoped(PortalSession::class);
        $this->app->scoped(PortalCounts::class);
        $this->app->scoped(AuditLogger::class);
        $this->app->scoped(EnglishFiller::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());

        $this->registerPermissionGates();
        $this->registerTenantBindings();
        $this->registerAuditTrail();
        $this->registerEnglishFill();
        $this->registerRateLimits();
    }

    /**
     * Data typed in Arabic only gets its English after the response (EnglishFiller, config assistant.english_fill).
     */
    private function registerEnglishFill(): void
    {
        foreach (EnglishFiller::models() as $model) {
            $model::saved(fn (Model $saved) => $this->app->make(EnglishFiller::class)->later($saved));
        }
    }

    /**
     * The admin chat assistant: messages a minute and an hour per admin (config/assistant.php).
     */
    private function registerRateLimits(): void
    {
        RateLimiter::for('assistant', function (Request $request): array {
            $who = $request->user('admin')?->id ?: $request->ip();

            return [
                Limit::perMinute((int) config('assistant.per_minute'))->by('assistant-m:'.$who),
                Limit::perHour((int) config('assistant.per_hour'))->by('assistant-h:'.$who),
            ];
        });
    }

    /**
     * Every model insert, update, delete and restore, and every sign-in, sign-out and failed sign-in,
     * goes to the audit trail (App\Services\AuditLogger decides what is recorded).
     */
    private function registerAuditTrail(): void
    {
        foreach (['created', 'updated', 'deleted', 'restored'] as $modelEvent) {
            Event::listen("eloquent.{$modelEvent}: *", function (string $eventName, array $payload) use ($modelEvent): void {
                if (($payload[0] ?? null) instanceof Model) {
                    $this->app->make(AuditLogger::class)->modelEvent($modelEvent, $payload[0]);
                }
            });
        }

        Event::listen(Login::class, fn (Login $event) => $this->app->make(AuditLogger::class)->login($event));
        Event::listen(Logout::class, fn (Logout $event) => $this->app->make(AuditLogger::class)->logout($event));
        Event::listen(Failed::class, fn (Failed $event) => $this->app->make(AuditLogger::class)->failed($event));
    }

    /**
     * Every AdminPermission / ClientPermission value is a Gate ability for its user type, so
     * `can:clients.approve` middleware and `@can('users.manage')` work with the dynamic roles.
     * This only grants; anything else falls through to model policies and is denied by default.
     */
    private function registerPermissionGates(): void
    {
        Gate::before(function (Authenticatable $user, string $ability): ?bool {
            $granted = match (true) {
                $user instanceof Admin => ($permission = AdminPermission::tryFrom($ability)) && $user->hasPermission($permission),
                $user instanceof ClientUser => ($permission = ClientPermission::tryFrom($ability)) && $user->hasPermission($permission),
                default => false,
            };

            return $granted ?: null;
        });

        // A HACCP module screen needs that module's permission (which also requires it in the plan).
        Gate::define('haccp.module', fn (Authenticatable $user, HaccpModule|string $module): bool => $user instanceof ClientUser
            && ($module = $module instanceof HaccpModule ? $module : HaccpModule::tryFrom($module)) !== null
            && $user->hasPermission($module->permission()));

        // The product HACCP plans (and their hazards, control points and limits) are readable by every
        // company user whose plan includes HACCP; changing a branch's copy needs haccp_plans.manage.
        Gate::define('haccp.plans.view', fn (Authenticatable $user): bool => $user instanceof ClientUser
            && ClientPermission::HaccpPlansManage->isAvailableOn($user->client->subscription?->plan));
    }

    /**
     * Portal route parameters resolve only within the signed-in user's company, so another
     * tenant's ids return 404 instead of revealing that the record exists.
     */
    private function registerTenantBindings(): void
    {
        $tenantClientId = fn (): ?int => Auth::guard('client')->user()?->client_id;

        // The developer account does not exist as far as the staff screens are concerned (404, not 403).
        Route::bind('staff', fn (string $value): Admin => Admin::query()->visible()->findOrFail($value));

        Route::bind('teamRole', fn (string $value): ClientRole => ClientRole::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('teamMember', fn (string $value): ClientUser => ClientUser::query()
            ->where('client_id', $tenantClientId())
            ->whereNull('admin_id')
            ->whereNull('agent_id')
            ->findOrFail($value));

        Route::bind('companyBranch', fn (string $value): ClientBranch => ClientBranch::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Clients only ever see active PRP programs of the groups linked to their sector, and active forms of
        // those programs; drafts and other sectors' programs are 404.
        Route::bind('prpProgram', fn (string $value): HaccpProgram => HaccpProgram::query()
            ->active()
            ->visibleTo(Auth::guard('client')->user()?->client)
            ->where('code', $value)
            ->firstOrFail());

        Route::bind('prpForm', fn (string $value): HaccpForm => HaccpForm::query()
            ->active()
            ->whereHas('program', fn ($program) => $program->active()->visibleTo(Auth::guard('client')->user()?->client))
            ->where('code', $value)
            ->firstOrFail());

        // Company-scoped here; ViolationService::canView() also checks the branch / reporter.
        Route::bind('violation', fn (string $value): Violation => Violation::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Employees bind by code within the company; EmployeeRegister::canView() also checks the branch.
        // Certificates and trainings are company-scoped here; the controller ties them to the {employee}.
        Route::bind('employee', fn (string $value): Employee => Employee::query()
            ->where('client_id', $tenantClientId())
            ->where('code', $value)
            ->firstOrFail());

        Route::bind('certificate', fn (string $value): EmployeeHealthCertificate => EmployeeHealthCertificate::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('training', fn (string $value): EmployeeTraining => EmployeeTraining::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Only the company's own courses can be edited from the portal (SAFORA's are read-only there).
        Route::bind('trainingCourse', fn (string $value): TrainingCourse => TrainingCourse::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Company-scoped here; the controller also requires the record to belong to the open branch and form.
        Route::bind('prpRecord', fn (string $value): HaccpRecord => HaccpRecord::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Active library rows of the route's module, by their public key (plan key or code).
        Route::bind('moduleItem', function (string $value, IlluminateRoute $route): Model {
            $module = $route->parameter('module');
            $module = $module instanceof HaccpModule ? $module : HaccpModule::tryFrom((string) $module) ?? abort(404);

            return $module->query()->where((new ($module->model()))->getRouteKeyName(), $value)->firstOrFail();
        });

        // Company-scoped here; the controller also requires the open branch, item and section.
        Route::bind('moduleRecord', fn (string $value): HaccpRecord => HaccpRecord::query()
            ->where('client_id', $tenantClientId())
            ->whereNotNull('module')
            ->findOrFail($value));

        Route::bind('rawMaterial', fn (string $value): RawMaterial => RawMaterial::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('packagingMaterial', fn (string $value): PackagingMaterial => PackagingMaterial::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // An active product (catalogue or the company's own) that one of the company's branches makes;
        // the plan controllers narrow it to the open branch (or the branches in "all branches" mode).
        // Company-scoped here; the monitoring controllers also tie it to the open branch.
        Route::bind('monitoringReading', fn (string $value): MonitoringReading => MonitoringReading::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('planProduct', fn (string $value): Product => Product::query()
            ->active()
            ->where('code', $value)
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', $tenantClientId()))
            ->whereExists(fn ($query) => $query->from('branch_products')
                ->join('client_branches', 'client_branches.id', '=', 'branch_products.branch_id')
                ->whereColumn('branch_products.product_id', 'products.id')
                ->where('client_branches.client_id', $tenantClientId()))
            ->firstOrFail());

        // Company-scoped here; the plan controllers also require the open branch.
        Route::bind('haccpPlan', fn (string $value): HaccpPlan => HaccpPlan::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Company-scoped here; HaccpTeamMemberController also requires the open branch.
        Route::bind('haccpTeamMember', fn (string $value): HaccpTeamMember => HaccpTeamMember::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        // Company-scoped here; HazardAnalysisController also requires the open branch.
        Route::bind('processFlow', fn (string $value): ProcessFlow => ProcessFlow::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('hazardAnalysis', fn (string $value): HazardAnalysis => HazardAnalysis::query()
            ->where('client_id', $tenantClientId())
            ->findOrFail($value));

        Route::bind('clientRequest', fn (string $value): ClientRequest => ClientRequest::query()->products()->findOrFail($value));
    }
}
