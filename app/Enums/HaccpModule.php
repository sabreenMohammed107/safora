<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\HaccpControlPoint;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlanTemplate;
use App\Models\HaccpTraceTemplate;
use App\Services\Haccp\LibrarySchema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The HACCP libraries a branch links to and records in (Sprint 8, 02_CLIENT_PORTAL.md): HACCP plans,
 * control points (CCP/OPRP), critical limits and traceability. The value is the `type` of
 * haccp_branch_links and the `module` of haccp_records; each module is a group of sections, and each
 * section is a record table built by ModuleForms.
 */
enum HaccpModule: string
{
    case Plan = 'plan';
    case ControlPoint = 'ctrl';
    case CriticalLimit = 'limit';
    case Trace = 'trace';

    public function permission(): ClientPermission
    {
        return match ($this) {
            self::Plan => ClientPermission::HaccpPlansManage,
            self::ControlPoint => ClientPermission::ControlPointsMonitor,
            self::CriticalLimit => ClientPermission::CriticalLimitsRecord,
            self::Trace => ClientPermission::TraceabilityManage,
        };
    }

    public function planModule(): PlanModule
    {
        return match ($this) {
            self::Plan => PlanModule::Haccp,
            self::ControlPoint => PlanModule::Ccp,
            self::CriticalLimit => PlanModule::Limits,
            self::Trace => PlanModule::Trace,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Plan => 'fa-diagram-project',
            self::ControlPoint => 'fa-crosshairs',
            self::CriticalLimit => 'fa-temperature-half',
            self::Trace => 'fa-route',
        };
    }

    public function label(): string
    {
        return __('modules.'.$this->value.'.title');
    }

    /**
     * @return class-string<Model>
     */
    public function model(): string
    {
        return match ($this) {
            self::Plan => HaccpPlanTemplate::class,
            self::ControlPoint => HaccpControlPoint::class,
            self::CriticalLimit => HaccpCriticalLimit::class,
            self::Trace => HaccpTraceTemplate::class,
        };
    }

    /**
     * Library rows a client may see: active ones (control points: CCP/OPRP only, with their limit).
     *
     * @return Builder<Model>
     */
    public function query(): Builder
    {
        $query = $this->model()::query()->where('status', ProgramStatus::Active);

        return match ($this) {
            self::ControlPoint => $query->whereIn('control_class', [ControlClass::Ccp, ControlClass::Oprp])->whereHas('criticalLimit')->with('criticalLimit'),
            default => $query,
        };
    }

    /**
     * The sector keys a library row belongs to (control points take their limit's sector).
     *
     * @return list<string>
     */
    public function sectorsOf(Model $item): array
    {
        return array_values(array_filter(match ($this) {
            self::Plan => $item->sectors ?? [],
            self::ControlPoint => [$item->criticalLimit?->sector],
            self::CriticalLimit => [$item->sector],
            self::Trace => [$item->sector],
        }));
    }

    /**
     * Section keys of one linked item, in order.
     *
     * @return list<string>
     */
    public function sections(): array
    {
        return match ($this) {
            self::Plan => array_keys(LibrarySchema::PLAN_SECTIONS),
            self::ControlPoint => ['monitoring', 'deviation'],
            self::CriticalLimit => ['readings'],
            self::Trace => array_keys(LibrarySchema::traceTabs()),
        };
    }
}
