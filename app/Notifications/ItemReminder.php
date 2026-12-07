<?php

namespace App\Notifications;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * "Time to take your X" reminder for an item (medication, supplement, meal)
 * that has a reminder_time set and has not yet been logged today.
 */
class ItemReminder extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 3;
    public int $timeout = 45;
    public bool $deleteWhenMissingModels = true;

    public $item;

    public function __construct(Item $item)
    {
        $this->item = $item;
    }

    public function via($notifiable)
    {
        return [WebPushChannel::class];
    }

    public function toWebPush($notifiable, $notification)
    {
        $icon = $this->item->icon ? $this->item->icon . ' ' : '';
        $timing = $this->item->timing ? " ({$this->item->timing})" : '';

        return (new WebPushMessage)
            ->title("Reminder: {$icon}{$this->item->name}")
            ->icon('/assets/icons/icon-192x192.png')
            ->body("It's time to take your {$this->item->name}{$timing}. Tap to log it.")
            ->action('Open Tracker', '/dashboard');
    }
}
