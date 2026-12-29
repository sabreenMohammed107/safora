<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Enums\AdminPermission;
use App\Enums\ClientStatus;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Who a mailbox user may write to, as picker tokens ("type:id" or a group name), and what each token
 * expands to. This is the server-side rule set; the picker only shows what search() returns.
 *
 * Admin  → admins, «فريق SAFORA», any active client (whole company / branch / user), any agency or
 *          agent login, all agents.
 * Agent  → «فريق SAFORA», admins, own team, own active clients (company / branch / user), all own clients.
 * Client → colleagues (user / branch / whole company), «فريق SAFORA», its agent's team.
 */
class RecipientDirectory
{
    /** Tokens without an id. */
    public const array GROUPS = ['team', 'all_agents', 'my_clients'];

    private const int PER_TYPE = 8;

    /**
     * @return list<string>
     */
    public function types(Model $sender): array
    {
        return match (true) {
            $sender instanceof Admin => ['team', 'admin', 'client', 'branch', 'client_user', 'agency', 'agent', 'all_agents'],
            $sender instanceof Agent => ['team', 'admin', 'agent', 'my_clients', 'client', 'branch', 'client_user'],
            $sender instanceof ClientUser => ['client_user', 'branch', 'client', 'team', 'agency'],
            default => [],
        };
    }

    /**
     * Picker suggestions for a search term (empty term = the first few of each kind).
     *
     * @return list<array{token: string, type: string, label: string, detail: string, icon: string}>
     */
    public function search(Model $sender, string $term): array
    {
        $term = trim($term);
        $results = [];

        foreach ($this->types($sender) as $type) {
            if (in_array($type, self::GROUPS, true)) {
                $label = __('mailbox.groups.'.$type);

                if ($term === '' || mb_stripos($label, $term) !== false) {
                    $results[] = $this->entry($type, $type, $label, __('mailbox.groups_detail.'.$type), $this->icon($type));
                }

                continue;
            }

            foreach ($this->candidates($sender, $type, $term)->limit(self::PER_TYPE)->get() as $model) {
                $results[] = $this->describe($type, $model);
            }
        }

        return $results;
    }

    /**
     * Picker entries for tokens already chosen (a saved draft, ?to= on the compose link).
     *
     * @param  list<string>  $tokens
     * @return list<array{token: string, type: string, label: string, detail: string, icon: string}>
     */
    public function describeTokens(Model $sender, array $tokens): array
    {
        return array_values(array_map(fn (Recipient $recipient): array => [
            'token' => $recipient->token,
            'type' => $recipient->type,
            'label' => $recipient->label(),
            'detail' => $recipient->detail,
            'icon' => $this->icon($recipient->type),
        ], array_filter(array_map(fn (string $token): ?Recipient => $this->find($sender, $token), $tokens))));
    }

    public function allows(Model $sender, string $token): bool
    {
        return $this->find($sender, $token) !== null;
    }

    /**
     * The token as the sender may use it, with the people it reaches (sender excluded), or null.
     */
    public function find(Model $sender, string $token): ?Recipient
    {
        [$type, $id] = array_pad(explode(':', $token, 2), 2, null);

        if (! in_array($type, $this->types($sender), true)) {
            return null;
        }

        if (in_array($type, self::GROUPS, true)) {
            return $id === null ? $this->group($sender, $type) : null;
        }

        if (! ctype_digit((string) $id)) {
            return null;
        }

        $model = $this->candidates($sender, $type, '')->whereKey((int) $id)->first();

        return $model === null ? null : $this->recipient($sender, $type, $model);
    }

    /**
     * @param  list<string>  $tokens
     * @return list<Recipient>
     */
    public function resolve(Model $sender, array $tokens): array
    {
        return array_values(array_filter(array_map(fn (string $token): ?Recipient => $this->find($sender, $token), array_unique($tokens))));
    }

    /**
     * The person tokens of a reply, labelled with the person's own name.
     */
    public function personLabel(Model $person): array
    {
        return ['t' => match (true) {
            $person instanceof Admin => 'admin',
            $person instanceof Agent => 'agent',
            default => 'client_user',
        }, 'id' => $person->getKey(), 'name' => MailPeople::name($person), 'detail' => MailPeople::detail($person)];
    }

    private function group(Model $sender, string $type): Recipient
    {
        $people = match ($type) {
            'team' => $this->teamAdmins(),
            'all_agents' => $this->signInAgents(Agent::query())->get(),
            'my_clients' => $this->activeCompanyUsers()
                ->whereIn('client_id', $this->clients($sender)->select('id'))
                ->get(),
        };

        return new Recipient($type, $type, null, '', $this->withoutSender($people, $sender), ['*']);
    }

    private function recipient(Model $sender, string $type, Model $model): Recipient
    {
        $describe = $this->describe($type, $model);

        [$people, $keys] = match ($type) {
            'admin' => [collect([$model]), ['*']],
            'client' => [$this->activeCompanyUsers()->where('client_id', $model->getKey())->get(), ['client:'.$model->getKey()]],
            'branch' => [$this->activeCompanyUsers()->where('branch_id', $model->getKey())->get(), ['client:'.$model->client_id]],
            'client_user' => [collect([$model]), ['client:'.$model->client_id]],
            'agency' => [$model->activeTeam(), $this->agencyKeys($sender, (int) $model->getKey())],
            'agent' => [collect([$model]), $this->agencyKeys($sender, $model->agencyId())],
        };

        return new Recipient($type.':'.$model->getKey(), $type, $describe['label'], $describe['detail'], $this->withoutSender(collect($people), $sender), $keys);
    }

    /**
     * Agents on the sender's own side share every thread; another agency is placed with the clients it
     * serves in the send, or on its own (see Mailbox::partition()).
     *
     * @return list<string>
     */
    private function agencyKeys(Model $sender, int $agencyId): array
    {
        return $sender instanceof Agent && $sender->agencyId() === $agencyId ? ['*'] : ['agency:'.$agencyId];
    }

    /**
     * @return Builder<Model>
     */
    private function candidates(Model $sender, string $type, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $search = fn (Builder $query, array $columns) => $term === '' ? $query
            : $query->where(fn (Builder $inner) => collect($columns)->each(fn (string $column) => $inner->orWhere($column, 'like', $like)));

        return match ($type) {
            'admin' => $search(Admin::query()->visible()->where('active', true)
                ->whereKeyNot($sender instanceof Admin ? $sender->getKey() : 0)->orderBy('name'), ['name', 'name_en', 'email']),
            'client' => $search($this->clients($sender)->orderBy('company'), ['company', 'company_en', 'code']),
            'branch' => $search(ClientBranch::query()->with('client')->where('active', true)
                ->whereIn('client_id', $this->clients($sender)->select('id'))->orderBy('name'), ['name', 'name_en']),
            'client_user' => $search($this->activeCompanyUsers()->with(['client', 'branch'])
                ->whereIn('client_id', $this->clients($sender)->select('id'))
                ->whereKeyNot($sender instanceof ClientUser ? $sender->getKey() : 0)->orderBy('name'), ['name', 'name_en', 'email']),
            'agency' => $search($this->agencies($sender)->orderBy('name'), ['name', 'name_en', 'code', 'email']),
            'agent' => $search($this->agentLogins($sender)->with('parent')
                ->whereKeyNot($sender instanceof Agent ? $sender->getKey() : 0)->orderBy('name'), ['name', 'name_en', 'email', 'code']),
        };
    }

    /**
     * Active companies the sender may write to.
     *
     * @return Builder<Client>
     */
    private function clients(Model $sender): Builder
    {
        $query = Client::query()->where('status', ClientStatus::Active);

        return match (true) {
            $sender instanceof Admin => $query,
            $sender instanceof Agent => $query->where('agent_id', $sender->agencyId()),
            $sender instanceof ClientUser => $query->whereKey($sender->client_id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @return Builder<Agent>
     */
    private function agencies(Model $sender): Builder
    {
        $query = Agent::query()->main()->active();

        return match (true) {
            $sender instanceof Admin => $query,
            $sender instanceof ClientUser => $query->whereKey((int) Client::query()->whereKey($sender->client_id)->value('agent_id')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * @return Builder<Agent>
     */
    private function agentLogins(Model $sender): Builder
    {
        return match (true) {
            $sender instanceof Admin => $this->signInAgents(Agent::query()),
            $sender instanceof Agent => $this->signInAgents(Agent::query())
                ->where(fn (Builder $query) => $query->whereKey($sender->agencyId())->orWhere('parent_id', $sender->agencyId())),
            default => Agent::query()->whereRaw('1 = 0'),
        };
    }

    /**
     * Active agent logins whose main account is active too.
     *
     * @param  Builder<Agent>  $query
     * @return Builder<Agent>
     */
    private function signInAgents(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn (Builder $inner) => $inner->whereNull('parent_id')->orWhereHas('parent', fn (Builder $parent) => $parent->where('active', true)));
    }

    /**
     * @return Builder<ClientUser>
     */
    private function activeCompanyUsers(): Builder
    {
        return ClientUser::query()->companyUsers()->where('active', true);
    }

    /**
     * @return Collection<int, Admin>
     */
    private function teamAdmins(): Collection
    {
        return Admin::query()->visible()->where('active', true)->get()
            ->filter(fn (Admin $admin): bool => $admin->hasPermission(AdminPermission::MailboxTeam))
            ->values()
            ->toBase();
    }

    /**
     * @param  Collection<int, Model>  $people
     * @return Collection<int, Model>
     */
    private function withoutSender(Collection $people, Model $sender): Collection
    {
        return $people->reject(fn (Model $person): bool => MailPeople::key($person) === MailPeople::key($sender))->values()->toBase();
    }

    /**
     * @return array{token: string, type: string, label: string, detail: string, icon: string}
     */
    private function describe(string $type, Model $model): array
    {
        [$label, $detail] = match ($type) {
            'admin' => [$model->name, __('mailbox.safora')],
            'client' => [$model->company, __('mailbox.whole_company', ['code' => $model->code])],
            'branch' => [$model->name, __('mailbox.branch_of', ['company' => $model->client?->company])],
            'client_user' => [$model->name, MailPeople::detail($model)],
            'agency' => [$model->name, __('mailbox.whole_agency', ['code' => $model->code])],
            'agent' => [$model->name, MailPeople::detail($model)],
        };

        return $this->entry($type.':'.$model->getKey(), $type, (string) $label, (string) $detail, $this->icon($type));
    }

    /**
     * @return array{token: string, type: string, label: string, detail: string, icon: string}
     */
    private function entry(string $token, string $type, string $label, string $detail, string $icon): array
    {
        return ['token' => $token, 'type' => $type, 'label' => $label, 'detail' => $detail, 'icon' => $icon];
    }

    public function icon(string $type): string
    {
        return match ($type) {
            'team' => 'fa-shield-halved',
            'admin' => 'fa-user-tie',
            'client' => 'fa-building',
            'branch' => 'fa-store',
            'client_user' => 'fa-user',
            'agency', 'all_agents' => 'fa-handshake',
            'agent' => 'fa-user-tag',
            'my_clients' => 'fa-building-user',
            default => 'fa-user',
        };
    }
}
