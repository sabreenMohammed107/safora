<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a client account was created: the public registration page, the admin client center,
 * or an agent (agents are a later step; nothing creates this source yet).
 */
enum ClientSource: string
{
    case Website = 'website';
    case Admin = 'admin';
    case Agent = 'agent';

    public function label(): string
    {
        return __('clients.sources.'.$this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Website => 'fa-globe',
            self::Admin => 'fa-user-shield',
            self::Agent => 'fa-handshake',
        };
    }
}
