<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * One in-app notification (the bell in the top bar), stored in the `notifications` table for an admin,
 * agent or client user. The text is a translation key under lang/{locale}/notifications.php with its
 * parameters, so it reads in the language the user has when they open it.
 */
class SaforaNotice extends Notification
{
    use Queueable;

    /**
     * @param  array<string, string|int|null>  $params
     */
    public function __construct(
        public readonly string $key,
        public readonly array $params,
        public readonly string $url,
        public readonly string $icon = 'fa-bell',
        public readonly string $tone = 'teal',
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{key: string, params: array<string, string|int|null>, url: string, icon: string, tone: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'key' => $this->key,
            'params' => $this->params,
            'url' => $this->url,
            'icon' => $this->icon,
            'tone' => $this->tone,
        ];
    }
}
