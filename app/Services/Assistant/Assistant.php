<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\AdminPermission;
use App\Models\Admin;

/**
 * Whether the admin chat assistant runs, and for whom: on when an API key is set and ASSISTANT_ENABLED isn't
 * false (config assistant.enabled), for admins who manage the HACCP library (haccp.manage).
 */
final class Assistant
{
    public static function enabled(): bool
    {
        return (bool) config('assistant.enabled');
    }

    public static function availableTo(?Admin $admin): bool
    {
        return self::enabled() && $admin !== null && $admin->hasPermission(AdminPermission::HaccpManage);
    }
}
