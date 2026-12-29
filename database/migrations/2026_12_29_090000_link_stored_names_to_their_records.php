<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Timeline entries and notifications saved before names became bilingual kept the name as typed (Arabic).
     * Where that name still belongs to exactly one record, it is stored as `{ar, ref}` (see NameText), so the
     * English interface shows the record's English name; anything else is left as it was. Plan-draft source
     * references ("02_stages صف 4") become language-neutral ("02_stages #4"). Data only, nothing is removed.
     */
    public function up(): void
    {
        $this->timeline();
        $this->notifications();
        $this->drafts();
    }

    public function down(): void
    {
        // The stored `{ar, ref}` names still read as before (ar), so there is nothing to undo.
    }

    private function timeline(): void
    {
        $fields = [
            'branch' => ['branch'],
            'agent' => ['agent'],
            'name' => [
                'created_by_agent' => 'agent', 'agent_opened_portal' => 'agent', 'registered_via_agent' => 'agent',
                'created_by_admin' => 'admin', 'impersonated' => 'admin',
                'team_member_created' => 'client_user', 'team_member_updated' => 'client_user', 'team_member_activated' => 'client_user',
                'team_member_deactivated' => 'client_user', 'password_reset' => 'client_user',
                'role_created' => 'client_role', 'role_updated' => 'client_role', 'role_deleted' => 'client_role',
                'branch_created' => 'branch', 'branch_updated' => 'branch', 'branch_activated' => 'branch', 'branch_deactivated' => 'branch',
                'sector_removed' => 'sector', 'sector_removed_with_products' => 'sector', 'sector_granted' => 'sector',
                'sector_revoked' => 'sector', 'sector_revoked_with_products' => 'sector',
            ],
        ];

        DB::table('activity_logs')->whereNotNull('properties')->orderBy('id')->chunkById(500, function ($rows) use ($fields): void {
            foreach ($rows as $row) {
                $properties = json_decode((string) $row->properties, true);

                if (! is_array($properties)) {
                    continue;
                }

                $changed = false;

                foreach (['branch', 'agent', 'name'] as $key) {
                    $type = match ($key) {
                        'branch' => 'branch',
                        'agent' => 'agent',
                        default => $fields['name'][$row->event] ?? null,
                    };
                    $value = $properties[$key] ?? null;

                    if ($type === null || ! is_string($value) || $value === '') {
                        continue;
                    }

                    $linked = $this->link($type, $value, (int) $row->client_id);

                    if ($linked !== null) {
                        $properties[$key] = $linked;
                        $changed = true;
                    }
                }

                if ($changed) {
                    DB::table('activity_logs')->where('id', $row->id)->update(['properties' => json_encode($properties, JSON_UNESCAPED_UNICODE)]);
                }
            }
        });
    }

    private function notifications(): void
    {
        $users = ['App\\Models\\ClientUser', 'client_user'];

        DB::table('notifications')->orderBy('id')->chunk(500, function ($rows) use ($users): void {
            foreach ($rows as $row) {
                $data = json_decode((string) $row->data, true);
                $params = $data['params'] ?? null;

                if (! is_array($params)) {
                    continue;
                }

                $clientId = in_array($row->notifiable_type, $users, true)
                    ? (int) DB::table('client_users')->where('id', $row->notifiable_id)->value('client_id')
                    : 0;
                $changed = false;

                foreach (['company' => 'client', 'branch' => 'branch', 'sender' => 'person'] as $key => $type) {
                    $value = $params[$key] ?? null;

                    if (! is_string($value) || $value === '') {
                        continue;
                    }

                    $linked = $this->link($type, $value, $clientId);

                    if ($linked !== null) {
                        $params[$key] = $linked;
                        $changed = true;
                    }
                }

                if ($changed) {
                    $data['params'] = $params;
                    DB::table('notifications')->where('id', $row->id)->update(['data' => json_encode($data, JSON_UNESCAPED_UNICODE)]);
                }
            }
        });
    }

    private function drafts(): void
    {
        DB::table('plan_drafts')->orderBy('id')->chunkById(100, function ($rows): void {
            foreach ($rows as $row) {
                $data = (string) $row->data;
                $fixed = preg_replace_callback('/"ref":"(\d\d_[a-z_]+) ([^"]+?) (\d+)"/u', function (array $match): string {
                    return preg_match('/\p{Arabic}/u', $match[2]) === 1 ? '"ref":"'.$match[1].' #'.$match[3].'"' : $match[0];
                }, $data);

                if (is_string($fixed) && $fixed !== $data) {
                    DB::table('plan_drafts')->where('id', $row->id)->update(['data' => $fixed]);
                }
            }
        });
    }

    /**
     * The stored form of a name that belongs to exactly one record, or null to leave it as it is.
     *
     * @return array<string, string>|null
     */
    private function link(string $type, string $name, int $clientId): ?array
    {
        if ($type === 'sector') {
            $names = DB::table('sectors')->get(['name'])
                ->map(fn ($sector): array => (array) json_decode((string) $sector->name, true))
                ->filter(fn (array $sector): bool => ($sector['ar'] ?? null) === $name)
                ->values();

            return $names->count() === 1 && filled($names[0]['en'] ?? null) ? ['ar' => $name, 'en' => (string) $names[0]['en']] : null;
        }

        if ($type === 'client_role') {
            foreach ((array) trans('portal.default_roles', [], 'ar') as $key => $label) {
                if ($label === $name) {
                    return ['ar' => $name, 'en' => (string) trans('portal.default_roles.'.$key, [], 'en')];
                }
            }
        }

        if ($type === 'person') {
            foreach (['admin' => 'admins', 'agent' => 'agents', 'client_user' => 'client_users'] as $personType => $table) {
                $linked = $this->unique($personType, $table, 'name', $name, $table === 'client_users' && $clientId > 0 ? $clientId : null);

                if ($linked !== null) {
                    return $linked;
                }
            }

            return null;
        }

        [$table, $field, $scoped] = match ($type) {
            'client' => ['clients', 'company', false],
            'branch' => ['client_branches', 'name', true],
            'client_user' => ['client_users', 'name', true],
            'client_role' => ['client_roles', 'name', true],
            'admin' => ['admins', 'name', false],
            'agent' => ['agents', 'name', false],
        };

        return $this->unique($type, $table, $field, $name, $scoped && $clientId > 0 ? $clientId : null);
    }

    /**
     * @return array{ar: string, ref: string}|null
     */
    private function unique(string $type, string $table, string $field, string $name, ?int $clientId): ?array
    {
        $ids = DB::table($table)->where($field, $name)
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
            ->when($table === 'client_roles', fn ($query) => $query->whereNull('key'))
            ->limit(2)->pluck('id');

        return $ids->count() === 1 ? ['ar' => $name, 'ref' => $type.':'.$ids[0].':'.$field] : null;
    }
};
