<?php

namespace App\Events;

use App\Support\TenantContext;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

class TableBillPrintRequested implements ShouldBroadcastNow
{
    use InteractsWithSockets, SerializesModels;

    public ?string $tenantId = null;

    public function __construct(
        public readonly string $tableId,
        public readonly string $tableName,
        public readonly array $order,
        ?string $tenantId = null,
    ) {
        $this->tenantId = $tenantId ?? app(TenantContext::class)->id();
    }

    /**
     * Broadcast on the tenant-scoped private 'orders.{tenantId}' channel.
     *
     * @return array<Channel>
     */
    public function broadcastOn(): array
    {
        $ordersChannel = $this->tenantId ? "orders.{$this->tenantId}" : 'orders';

        return [new PrivateChannel($ordersChannel)];
    }

    /**
     * Custom broadcast event name.
     */
    public function broadcastAs(): string
    {
        return 'table.bill.printed';
    }

    /**
     * Data sent to listeners.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'table_id' => $this->tableId,
            'table_name' => $this->tableName,
            'order' => $this->order,
        ];
    }
}
