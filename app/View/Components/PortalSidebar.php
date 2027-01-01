<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Enums\ClientPermission;
use App\Enums\HaccpModule;
use App\Enums\PlanModule;
use App\Models\Plan;
use App\Services\Employees\EmployeeRegister;
use App\Services\Haccp\PlanSlice;
use App\Services\Mailbox\MailboxQuery;
use App\Services\Monitoring\MonitoringBoard;
use App\Services\PortalCounts;
use App\Services\PortalSession;
use App\Services\ViolationService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\Component;

/**
 * Client portal navigation, as in 11_ClientCenter.html (portalMenu): home and products, the HACCP pack,
 * the ISO pack, then product requests and "my account" (which holds branches, users and the
 * subscription). Items outside the client's plan show a lock; items not built yet are disabled; the
 * others show their count.
 */
class PortalSidebar extends Component
{
    /** ISO 22000 pack screens of the mockup (ISO_PACK), not built yet. */
    public const array ISO_PACK = [
        'iso_policy' => 'fa-bullseye',
        'iso_docs' => 'fa-folder-open',
        'iso_training' => 'fa-user-graduate',
        'iso_suppliers' => 'fa-truck-field',
        'iso_audit' => 'fa-clipboard-check',
        'iso_mgmt' => 'fa-people-group',
        'iso_nc' => 'fa-circle-exclamation',
        'iso_emergency' => 'fa-shield-halved',
    ];

    /**
     * @var list<array{key: string, icon: string, label: string, sub?: string, items: list<array<string, mixed>>}>
     */
    public array $groups;

    /**
     * @var list<array<string, mixed>>
     */
    public array $top;

    /**
     * @var list<array<string, mixed>>
     */
    public array $bottom;

    public function __construct(public PortalSession $portal, PortalCounts $counts)
    {
        $plan = $portal->user()->client->subscription?->plan;
        $gate = Gate::forUser($portal->user());
        $plans = $gate->allows('haccp.plans.view');
        $trace = $gate->allows(ClientPermission::TraceabilityManage->value);

        $item = fn (string $key, string $icon, ?PlanModule $module = null, ?string $route = null, int|string|null $badge = null, array $also = []): array => [
            'key' => $key,
            'icon' => $icon,
            'label' => __('portal.nav.'.$key),
            'route' => $route,
            'locked' => $module !== null && ! $this->planHas($plan, $module),
            'badge' => $badge ?: null,
            'also' => $also,
        ];

        $products = $counts->products()->count();
        $employees = $gate->allows(ClientPermission::EmployeesView->value);
        $expiredCertificates = $employees
            ? (app(EmployeeRegister::class)->expiredCertificateCounts([$portal->user()->client_id], $counts->branchIds())[$portal->user()->client_id] ?? 0)
            : 0;
        $rows = $plans ? $counts->planRows() : null;
        $monitoring = $gate->allows(ClientPermission::MonitoringView->value);
        $holds = $monitoring ? array_sum(app(MonitoringBoard::class)->holdCounts($counts->branchIds())) : 0;

        $this->top = [
            $item('home', 'fa-house', route: 'portal.home'),
            $item('products', 'fa-boxes-stacked', route: 'portal.products.index', badge: $products),
        ];

        $this->groups = [
            [
                'key' => 'haccp', 'icon' => 'fa-shield-heart', 'label' => __('portal.nav.haccp_pack'), 'sub' => 'HACCP',
                'items' => [
                    $item('prp', 'fa-layer-group', PlanModule::Prp, $gate->allows(ClientPermission::PrpAccess->value) ? 'portal.prp.index' : null, $counts->programs()),
                    [...$item('employees', 'fa-id-card-clip', PlanModule::Prp, $employees ? 'portal.employees.index' : null, $expiredCertificates), 'alert' => $expiredCertificates > 0],
                    $item('haccp_plans', 'fa-diagram-project', PlanModule::Haccp, $plans ? 'portal.product-plans.index' : null, $plans ? $products : null, ['portal.plan-controls.*']),
                    [...$item('monitoring', 'fa-temperature-arrow-up', PlanModule::Ccp, $monitoring ? 'portal.monitoring.index' : null, $holds), 'alert' => $holds > 0],
                    $item('plan_hazards', 'fa-triangle-exclamation', PlanModule::Haccp, $plans ? 'portal.plan-hazards.index' : null, $rows['hazards'] ?? null),
                    $item('critical_limits', 'fa-temperature-half', PlanModule::Limits, $plans ? 'portal.plan-limits.index' : null, $rows ? count(array_filter($rows['limits'], fn (array $row): bool => PlanSlice::hasValue($row['limit']))) : null),
                    $item('traceability', HaccpModule::Trace->icon(), PlanModule::Trace, $trace ? 'portal.product-trace.index' : null, $trace ? $products : null),
                ],
            ],
            [
                'key' => 'iso', 'icon' => 'fa-award', 'label' => __('portal.nav.iso_pack'), 'sub' => 'ISO 22000',
                'items' => array_map(fn (string $key, string $icon): array => $item($key, $icon, PlanModule::Iso), array_keys(self::ISO_PACK), self::ISO_PACK),
            ],
        ];

        $user = $portal->user();
        $violations = null;

        if ($user->hasPermission(ClientPermission::ViolationsReport) || $user->hasPermission(ClientPermission::ViolationsManage)) {
            $branchIds = $portal->currentBranch() ? [$portal->currentBranch()->id] : $user->accessibleBranches()->pluck('id')->all();
            $open = $user->hasPermission(ClientPermission::ViolationsManage)
                ? app(ViolationService::class)->visibleTo($user, $branchIds)->open()->count()
                : null;
            $violations = [...$item('violations', 'fa-triangle-exclamation', route: 'portal.violations.index', badge: $open), 'tone' => 'text-rose', 'alert' => true];
        }

        // The mailbox is the company users' own; it is closed during an admin / agent visit.
        $mailbox = $portal->isImpersonated() || $user->isSupportAccount() ? null
            : $item('mailbox', 'fa-envelope', route: 'portal.mailbox.index', badge: app(MailboxQuery::class)->unreadCount($user));

        $this->bottom = array_values(array_filter([
            $mailbox,
            $violations,
            $item('product_requests', 'fa-inbox', route: 'portal.product-requests.index', badge: $counts->pendingRequests()),
            $item('account', 'fa-id-card', route: 'portal.account.edit', also: ['portal.branches.*', 'portal.team.*', 'portal.subscription']),
        ]));
    }

    public function render(): View|Closure|string
    {
        return view('components.portal-sidebar');
    }

    private function planHas(?Plan $plan, PlanModule $module): bool
    {
        return $plan?->loadMissing('modules', 'includedPlan.modules')->hasModule($module) ?? false;
    }
}
