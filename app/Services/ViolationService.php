<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClientPermission;
use App\Enums\ViolationStatus;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Violation;
use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Portal «المخالفات»: an employee reports a violation in the open branch (photos / videos on the private
 * disk), the branch's managers (`violations.manage`) are notified, take the corrective action outside the
 * system and record it here, which closes the violation and tells the reporter.
 */
class ViolationService
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @param  array{violator_number: string, occurred_at: string, location: string, description: string, immediate_action?: string|null}  $data
     * @param  list<UploadedFile>  $files
     */
    public function report(ClientUser $reporter, ClientBranch $branch, array $data, array $files = []): Violation
    {
        $stored = [];

        try {
            $violation = DB::transaction(function () use ($reporter, $branch, $data, $files, &$stored): Violation {
                $client = Client::query()->lockForUpdate()->findOrFail($branch->client_id);

                $violation = Violation::create([
                    ...$data,
                    'client_id' => $client->id,
                    'branch_id' => $branch->id,
                    'code' => $this->nextCode($client),
                    'status' => ViolationStatus::Open,
                    'reported_by' => $reporter->id,
                ]);

                foreach ($files as $file) {
                    $stored[] = [
                        'path' => $file->store("clients/{$client->id}/violations/{$violation->id}", Violation::DISK),
                        'name' => mb_substr($file->getClientOriginalName(), 0, 150),
                        'mime' => (string) $file->getMimeType(),
                        'size' => (int) $file->getSize(),
                    ];
                }

                if ($stored !== []) {
                    $violation->update(['media' => $stored]);
                }

                $client->logActivity('violation_reported', ['code' => $violation->code, 'branch' => NameText::of($branch)], $reporter);

                return $violation;
            });
        } catch (Throwable $exception) {
            Storage::disk(Violation::DISK)->delete(array_column($stored, 'path'));

            throw $exception;
        }

        $this->notifier->violationReported($violation);

        return $violation;
    }

    /**
     * Records the corrective action and closes the violation. False when it was already closed.
     */
    public function resolve(Violation $violation, ClientUser $manager, string $correctiveAction): bool
    {
        $closed = DB::transaction(function () use ($violation, $manager, $correctiveAction): bool {
            $locked = Violation::query()->lockForUpdate()->findOrFail($violation->id);

            if (! $locked->isOpen()) {
                return false;
            }

            $locked->update([
                'status' => ViolationStatus::Closed,
                'corrective_action' => $correctiveAction,
                'resolved_by' => $manager->id,
                'resolved_at' => now(),
            ]);

            $locked->client->logActivity('violation_resolved', ['code' => $locked->code, 'branch' => NameText::of($locked->branch)], $manager);
            $violation->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($closed) {
            $this->notifier->violationResolved($violation);
        }

        return $closed;
    }

    /**
     * Violations this user may see: managers see every violation of their branches, reporters their own.
     *
     * @param  list<int>  $branchIds
     * @return Builder<Violation>
     */
    public function visibleTo(ClientUser $user, array $branchIds): Builder
    {
        return Violation::query()
            ->where('client_id', $user->client_id)
            ->whereIn('branch_id', $branchIds)
            ->when(! $user->hasPermission(ClientPermission::ViolationsManage), fn (Builder $query): Builder => $query->where('reported_by', $user->id));
    }

    public function canView(ClientUser $user, Violation $violation): bool
    {
        if ($violation->client_id !== $user->client_id) {
            return false;
        }

        if ($violation->reported_by === $user->id) {
            return true;
        }

        return $this->canManage($user, $violation);
    }

    public function canManage(ClientUser $user, Violation $violation): bool
    {
        return $violation->client_id === $user->client_id
            && $user->hasPermission(ClientPermission::ViolationsManage)
            && ($user->isOwner() || $user->branch_id === $violation->branch_id);
    }

    private function nextCode(Client $client): string
    {
        $highest = Violation::query()->where('client_id', $client->id)->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('VIO-%04d', $highest + 1);
    }
}
