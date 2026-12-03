<?php

namespace App\Console\Commands;

use App\Hub\Ksef\Ksef;
use App\Models\Order;
use Illuminate\Console\Command;
use Throwable;

/** KSeF: wysyła faktury czekające na wysyłkę i odbiera numery KSeF wysłanych. */
class KsefSync extends Command
{
    protected $signature = 'hub:ksef';

    protected $description = 'Wysyła do KSeF faktury czekające na wysyłkę i pobiera numery KSeF';

    public function handle(): int
    {
        if (! Ksef::configured()) {
            $this->line('KSeF nie jest skonfigurowany.');

            return self::SUCCESS;
        }

        foreach (Order::whereIn('ksef_status', ['queued', 'sent'])->orderBy('id')->get() as $order) {
            try {
                $order->ksef_status === 'sent' ? Ksef::refresh($order) : Ksef::send($order);
                $this->line("{$order->invoice_number}: ".(Ksef::STATUSES[$order->ksef_status] ?? $order->ksef_status).($order->ksef_number ? " ({$order->ksef_number})" : ''));
            } catch (Throwable $e) {
                $this->warn("{$order->invoice_number}: ".$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
