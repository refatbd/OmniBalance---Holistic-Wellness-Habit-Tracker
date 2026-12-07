<?php

namespace App\Notifications;

use App\Models\Item;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class LowStockAlert extends Notification implements ShouldQueue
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
        return (new WebPushMessage)
            ->title('Low Stock Alert! ⚠️')
            ->icon('/assets/icons/icon-192x192.png')
            ->body("You are running low on {$this->item->name}. Only {$this->item->stock} {$this->item->unit} left!")
            ->action('View Inventory', '/items');
    }
}
