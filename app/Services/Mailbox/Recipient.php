<?php

declare(strict_types=1);

namespace App\Services\Mailbox;

use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One picked recipient token ("branch:5", "team"…) with the people it reaches and the partition keys
 * that keep two client companies out of one thread ("*" = goes with every copy).
 */
final readonly class Recipient
{
    /**
     * @param  Collection<int, Model>  $people
     * @param  list<string>  $keys
     */
    public function __construct(
        public string $token,
        public string $type,
        public ?string $name,
        public string $detail,
        public Collection $people,
        public array $keys,
    ) {}

    public function label(): string
    {
        return $this->name ?? __('mailbox.groups.'.$this->type);
    }

    /**
     * A stored To / CC pick in the reader's language: a person, company or branch is read from its record
     * (English when it has one), a group from the translation files.
     *
     * @param  array{t: string, id?: ?int, name?: ?string}  $label
     */
    public static function labelText(array $label): string
    {
        [$type, $field] = match ($label['t']) {
            'admin' => ['admin', 'name'],
            'agent', 'agency' => ['agent', 'name'],
            'client_user' => ['client_user', 'name'],
            'client' => ['client', 'company'],
            'branch' => ['branch', 'name'],
            default => [null, null],
        };

        $name = $type !== null ? NameText::live($type, $label['id'] ?? null, $field, $label['name'] ?? null) : ($label['name'] ?? null);

        return $name ?? __('mailbox.groups.'.$label['t']);
    }

    /**
     * What the message stores for its To / CC line.
     *
     * @return array{t: string, id: ?int, name: ?string, detail: string}
     */
    public function stored(): array
    {
        $id = str_contains($this->token, ':') ? (int) explode(':', $this->token, 2)[1] : null;

        return ['t' => $this->type, 'id' => $id, 'name' => $this->name, 'detail' => $this->detail];
    }
}
