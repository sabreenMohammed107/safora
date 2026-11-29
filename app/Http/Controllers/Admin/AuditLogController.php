<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The system-wide audit trail, read-only (`can:audit.view`): who signed in, registered, added, changed
 * or deleted what, and when. There are deliberately no actions that edit or remove entries.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->value();
        $event = in_array($request->string('event')->value(), AuditLog::EVENTS, true) ? $request->string('event')->value() : null;
        $area = in_array($request->string('area')->value(), [AuditLog::AREA_ADMIN, AuditLog::AREA_AGENT, AuditLog::AREA_PORTAL, AuditLog::AREA_PUBLIC], true)
            ? $request->string('area')->value() : null;
        $from = $this->date($request->string('from')->value());
        $to = $this->date($request->string('to')->value());
        $client = $request->filled('client')
            ? Client::query()->where('code', $request->string('client')->trim()->value())->first(['id', 'code', 'company'])
            : null;

        $logs = AuditLog::query()
            ->with('client:id,code,company')
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            ->when($event, fn (Builder $query) => $query->where('event', $event))
            ->when($area, fn (Builder $query) => $query->where('area', $area))
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', $to->endOfDay()))
            ->when($request->filled('client'), fn (Builder $query) => $query->where('client_id', $client?->id ?? 0))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.audit-logs.index', [
            'logs' => $logs,
            'search' => $search,
            'event' => $event,
            'area' => $area,
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'clientCode' => $request->string('client')->trim()->value(),
        ]);
    }

    private function date(string $value): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        return Carbon::createFromFormat('Y-m-d', $value) ?: null;
    }
}
