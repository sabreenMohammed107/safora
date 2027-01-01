<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Services\Translation\NameText;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;

/**
 * One in-app notification (the bell in the top bar), stored in the `notifications` table for an admin,
 * agent or client user. The text is a translation key under lang/{locale}/notifications.php with its
 * parameters, so it reads in the language the user has when they open it.
 */
class SaforaNotice extends Notification
{
    use Queueable;

    /**
     * @param  array<string, string|int|array<string, string>|null>  $params  a name may be stored as {ar, en, ref} (NameText)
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
     * The stored parameters in the reader's language: a billing cycle is stored as its key and an amount as a
     * bare number. Notices stored before that carry the sender's words, which are mapped back too.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    public static function localizedParams(array $params): array
    {
        $params = array_map(fn (mixed $value): string => is_array($value) ? NameText::in($value) : (string) $value, $params);

        if (isset($params['cycle'])) {
            $cycle = $params['cycle'];

            foreach (['ar', 'en'] as $locale) {
                $key = array_search($cycle, (array) trans('common.cycles', [], $locale), true);

                if (is_string($key)) {
                    $cycle = $key;
                    break;
                }
            }

            $params['cycle'] = Lang::has('common.cycles.'.$cycle) ? (string) __('common.cycles.'.$cycle) : $params['cycle'];
        }

        if (isset($params['disposition']) && Lang::has('monitoring.disposition.'.$params['disposition'])) {
            $params['disposition'] = (string) __('monitoring.disposition.'.$params['disposition']);
        }

        if (isset($params['amount'])) {
            $amount = trim(str_replace([trans('common.currency', [], 'ar'), trans('common.currency', [], 'en')], '', $params['amount']));
            $params['amount'] = $amount.' '.__('common.currency');
        }

        return $params;
    }

    /**
     * @return array{key: string, params: array<string, string|int|array<string, string>|null>, url: string, icon: string, tone: string}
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
