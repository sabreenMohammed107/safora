<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientUser;
use App\Models\MailAttachment;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MailParticipant;
use App\Models\MailRecipient;
use App\Models\MailThread;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Writes the system-wide audit trail (App\Models\AuditLog): sign-ins and sign-outs of both guards, failed
 * sign-ins, registrations and every created / updated / deleted / restored model, with who did it, from
 * where (admin console, portal or public pages), the changed values and the request's IP and URL.
 *
 * Only HTTP requests are audited (console commands and seeders are not). Nothing the developer account
 * does is recorded, including what it does while impersonating a client, and it never appears as a subject.
 * Registered as a scoped singleton; hooked to Eloquent and auth events in AppServiceProvider.
 */
class AuditLogger
{
    /** Bookkeeping columns that never make an update worth logging and are left out of snapshots. */
    private const array IGNORED_ATTRIBUTES = ['created_at', 'updated_at', 'deleted_at', 'last_login_at', 'remember_token', 'readable_password'];

    /** Models that are logs themselves. */
    private const array UNAUDITED_MODELS = [
        AuditLog::class, ActivityLog::class, DatabaseNotification::class,
        // Mailbox content is private between its people; sends are logged as one "mail_sent" event.
        MailThread::class, MailMessage::class, MailRecipient::class, MailParticipant::class, MailAttachment::class, MailDraft::class,
    ];

    private const string MASK = '••••••';

    private const int MAX_VALUE_LENGTH = 300;

    private ?string $batch = null;

    /** @var array<int, Admin|null> */
    private array $impersonators = [];

    /** @var array<int, Agent|null> */
    private array $agents = [];

    private bool $paused = false;

    /**
     * Runs the callback without writing audit entries (e.g. bulk maintenance).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutAuditing(callable $callback): mixed
    {
        $paused = $this->paused;
        $this->paused = true;

        try {
            return $callback();
        } finally {
            $this->paused = $paused;
        }
    }

    /**
     * An Eloquent "created", "updated", "deleted" or "restored" event.
     */
    public function modelEvent(string $event, Model $model): void
    {
        if (in_array($model::class, self::UNAUDITED_MODELS, true) || ! $this->isRecording()) {
            return;
        }

        // An admin's hidden portal account is plumbing, not company data (its visits are logged as "impersonated").
        if ($model instanceof ClientUser && $model->isSupportAccount()) {
            return;
        }

        $details = match ($event) {
            'created' => ['new' => $this->snapshot($model, $model->getAttributes())],
            'updated' => $this->diff($model),
            'deleted' => ['old' => $this->snapshot($model, $model->getRawOriginal())],
            default => [],
        };

        // An update that only touched bookkeeping columns (timestamps, last sign-in, remember token).
        if ($details === null) {
            return;
        }

        $this->record($event, $model, $details);
    }

    public function login(Login $event): void
    {
        if (! $event->user instanceof Model) {
            return;
        }

        // An admin or agent opening a company's portal signs in their own support account there on the client guard.
        if ($event->guard === 'client' && in_array($this->area(), [AuditLog::AREA_ADMIN, AuditLog::AREA_AGENT], true)) {
            $subject = $event->user instanceof ClientUser && $event->user->isSupportAccount() ? $event->user->client : $event->user;
            $area = $this->area();
            $this->record('impersonated', $subject, actor: Auth::guard($area === AuditLog::AREA_AGENT ? 'agent' : 'admin')->user(), area: $area);

            return;
        }

        $this->record('login', $event->user, actor: $event->user, area: $this->guardArea($event->guard));
    }

    public function logout(Logout $event): void
    {
        if ($event->user instanceof ClientUser && $event->user->isSupportAccount()) {
            $this->record('impersonation_ended', $event->user->client, area: AuditLog::AREA_PORTAL);

            return;
        }

        if ($event->user instanceof Model) {
            $this->record('logout', $event->user, area: $this->guardArea($event->guard));
        }
    }

    public function failed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        $this->record(
            'login_failed',
            $event->user instanceof Model ? $event->user : null,
            $email !== '' ? ['email' => $email] : [],
            actorName: $email !== '' ? $email : null,
            area: $this->guardArea($event->guard),
        );
    }

    /**
     * Writes one entry. Without an explicit actor, the signed-in user of the request's area is used.
     * An admin's support account in a company's portal is written as that admin.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(
        string $event,
        ?Model $subject = null,
        array $details = [],
        ?Model $actor = null,
        ?string $actorName = null,
        ?string $area = null,
    ): void {
        if (! $this->isRecording()) {
            return;
        }

        $impersonator = null;

        if ($actor === null) {
            $actor = $this->currentActor();
            $impersonator = $this->currentImpersonator();
        }

        $accountActor = $actor;
        $actor = $this->asAdmin($actor);

        if ($actor instanceof Admin || $actor instanceof Agent) {
            $impersonator = null;
        }

        if ($this->isDeveloper($actor) || $this->isDeveloper($impersonator) || $this->isDeveloper($subject)) {
            return;
        }

        $request = $this->request();
        $subjectKey = $subject?->getKey();

        AuditLog::query()->create([
            'area' => $area ?? $this->area(),
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'actor_name' => Str::limit((string) ($actorName ?? Client::typedName($actor) ?? ''), 250, '…') ?: null,
            'impersonator_name' => Client::typedName($impersonator),
            'event' => $event,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => is_int($subjectKey) || (is_string($subjectKey) && ctype_digit($subjectKey)) ? (int) $subjectKey : null,
            'subject_label' => $subject ? $this->label($subject) : null,
            'client_id' => $this->clientId($subject, $accountActor),
            'details' => $details ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 500, '') : null,
            'method' => $request?->method(),
            'url' => $request ? Str::limit($request->fullUrl(), 2000, '') : null,
            'batch' => $this->batch ??= (string) Str::uuid(),
        ]);
    }

    /**
     * True when the developer account is acting in this request, directly or by impersonating a client.
     * Used to keep it out of the clients' activity timelines too.
     */
    public function isDeveloperActing(?Model $actor = null): bool
    {
        return $this->isDeveloper($this->asAdmin($actor ?? $this->currentActor())) || $this->isDeveloper($this->currentImpersonator());
    }

    /**
     * The admin or agent behind a support account (the account itself for anyone else).
     */
    public function asAdmin(?Model $actor): ?Model
    {
        if (! $actor instanceof ClientUser || ! $actor->isSupportAccount()) {
            return $actor;
        }

        if ($actor->agent_id !== null) {
            return $this->agents[(int) $actor->agent_id] ??= Agent::query()->find($actor->agent_id);
        }

        return $this->impersonators[(int) $actor->admin_id] ??= Admin::query()->find($actor->admin_id);
    }

    private function isRecording(): bool
    {
        return ! $this->paused && $this->request()?->route() !== null;
    }

    private function request(): ?Request
    {
        return app()->bound('request') ? app('request') : null;
    }

    private function isDeveloper(mixed $model): bool
    {
        return $model instanceof Admin && $model->is_developer;
    }

    /**
     * The part of the site the request is in, read from its path.
     */
    private function area(): string
    {
        $request = $this->request();

        return match (true) {
            $request === null => AuditLog::AREA_PUBLIC,
            $request->is('admin', 'admin/*') => AuditLog::AREA_ADMIN,
            $request->is('agent', 'agent/*') => AuditLog::AREA_AGENT,
            $request->is('portal', 'portal/*') && Auth::guard('client')->check() => AuditLog::AREA_PORTAL,
            default => AuditLog::AREA_PUBLIC,
        };
    }

    private function guardArea(?string $guard): string
    {
        return match ($guard) {
            'admin' => AuditLog::AREA_ADMIN,
            'agent' => AuditLog::AREA_AGENT,
            default => AuditLog::AREA_PORTAL,
        };
    }

    private function currentActor(): ?Model
    {
        $request = $this->request();

        $user = match (true) {
            $request === null => null,
            $request->is('admin', 'admin/*') => Auth::guard('admin')->user(),
            $request->is('agent', 'agent/*') => Auth::guard('agent')->user(),
            $request->is('portal', 'portal/*') => Auth::guard('client')->user(),
            default => Auth::guard('admin')->user() ?? Auth::guard('client')->user(),
        };

        return $user instanceof Model ? $user : null;
    }

    /**
     * The admin or agent who opened the portal as this client, when the request is in the portal.
     */
    private function currentImpersonator(): Admin|Agent|null
    {
        $request = $this->request();

        if ($request === null || ! $request->hasSession() || ! $request->is('portal', 'portal/*')) {
            return null;
        }

        $personId = $request->session()->get(PortalSession::IMPERSONATOR_KEY);

        if (! is_numeric($personId)) {
            return null;
        }

        if ($request->session()->get(PortalSession::IMPERSONATOR_TYPE_KEY) === 'agent') {
            return $this->agents[(int) $personId] ??= Agent::query()->find((int) $personId);
        }

        return $this->impersonators[(int) $personId] ??= Admin::query()->find((int) $personId);
    }

    /**
     * Old and new values of the changed attributes, or null when only bookkeeping columns changed.
     *
     * @return array{old: array<string, mixed>, new: array<string, mixed>}|null
     */
    private function diff(Model $model): ?array
    {
        $changes = Arr::except($model->getChanges(), self::IGNORED_ATTRIBUTES);

        if ($changes === []) {
            return null;
        }

        $hidden = $model->getHidden();
        $old = [];
        $new = [];

        foreach ($changes as $key => $value) {
            $masked = in_array($key, $hidden, true);
            $old[$key] = $masked ? self::MASK : $this->format($model->getRawOriginal($key));
            $new[$key] = $masked ? self::MASK : $this->format($value);
        }

        return ['old' => $old, 'new' => $new];
    }

    /**
     * The model's stored values without bookkeeping columns; hidden ones (passwords, tokens) are left out.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function snapshot(Model $model, array $attributes): array
    {
        $attributes = Arr::except($attributes, [...self::IGNORED_ATTRIBUTES, ...$model->getHidden(), $model->getKeyName()]);

        return array_map($this->format(...), $attributes);
    }

    private function format(mixed $value): mixed
    {
        return match (true) {
            $value === null, is_bool($value), is_int($value), is_float($value) => $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => Str::limit(is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE), self::MAX_VALUE_LENGTH, '…'),
        };
    }

    /**
     * A readable name for the subject: its code and name (or company, title, email), else "#id".
     */
    private function label(Model $model): string
    {
        $parts = [];

        foreach (['code', 'name', 'company', 'title', 'email'] as $attribute) {
            if (count($parts) === 2) {
                break;
            }

            if (! array_key_exists($attribute, $model->getAttributes())) {
                continue;
            }

            $value = $model->getAttribute($attribute);

            if (is_array($value)) {
                $value = $value[app()->getLocale()] ?? reset($value);
            }

            if (is_scalar($value) && trim((string) $value) !== '' && ! in_array((string) $value, $parts, true)) {
                $parts[] = trim((string) $value);
            }
        }

        return Str::limit($parts !== [] ? implode(' · ', $parts) : '#'.$model->getKey(), 250, '…');
    }

    private function clientId(?Model $subject, ?Model $actor): ?int
    {
        foreach ([$subject, $actor] as $model) {
            if ($model instanceof Client) {
                return $model->getKey();
            }

            $clientId = $model?->getAttributes()['client_id'] ?? null;

            if (is_numeric($clientId)) {
                return (int) $clientId;
            }
        }

        return null;
    }
}
