<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;

/**
 * Base class for every application notification (docs/ARCHITECTURE.md §9).
 *
 * Queued. Delivered to the database channel for users, plus the mail channel
 * when the subclass defines toMail() and the notifiable has an e-mail route
 * (students are notified with Notification::route('mail', $email), which only
 * uses mail). The database payload is always:
 *   { title, message, url (SPA path or null), icon (lucide name), level }
 *
 * Subclasses implement title() and message() and may override url(), icon()
 * and level().
 */
abstract class BaseNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const string LEVEL_INFO = 'info';

    public const string LEVEL_SUCCESS = 'success';

    public const string LEVEL_WARNING = 'warning';

    public const string LEVEL_ERROR = 'error';

    public const array LEVELS = [self::LEVEL_INFO, self::LEVEL_SUCCESS, self::LEVEL_WARNING, self::LEVEL_ERROR];

    abstract public function title(object $notifiable): string;

    abstract public function message(object $notifiable): string;

    /** SPA path the notification links to, e.g. "/invoices/12". */
    public function url(object $notifiable): ?string
    {
        return null;
    }

    /** Lucide icon name, e.g. "receipt". */
    public function icon(object $notifiable): string
    {
        return 'bell';
    }

    /** One of LEVELS. */
    public function level(object $notifiable): string
    {
        return self::LEVEL_INFO;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $channels = [];

        if (! $notifiable instanceof AnonymousNotifiable) {
            $channels[] = 'database';
        }

        if (method_exists($this, 'toMail') && $this->hasMailRoute($notifiable)) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * Database payload.
     *
     * @return array{title: string, message: string, url: string|null, icon: string, level: string}
     */
    public function toArray(object $notifiable): array
    {
        $level = $this->level($notifiable);

        return [
            'title' => $this->title($notifiable),
            'message' => $this->message($notifiable),
            'url' => $this->url($notifiable),
            'icon' => $this->icon($notifiable),
            'level' => in_array($level, self::LEVELS, true) ? $level : self::LEVEL_INFO,
        ];
    }

    private function hasMailRoute(object $notifiable): bool
    {
        if (! method_exists($notifiable, 'routeNotificationFor')) {
            return false;
        }

        $route = $notifiable->routeNotificationFor('mail', $this);

        return is_string($route) ? trim($route) !== '' : ! empty($route);
    }
}
