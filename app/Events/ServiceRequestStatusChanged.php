<?php

namespace App\Events;

use App\Enums\RequestStatus;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ServiceRequestStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $userId,
        public readonly string $type,
        public readonly int $requestId,
        public readonly RequestStatus $status,
        public readonly ?string $ticketNumber = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.' . $this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'service_request.status_changed';
    }

    /**
     * @return array{type: string, id: int, status: string, ticket_number: string|null}
     */
    public function broadcastWith(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->requestId,
            'status' => $this->status->value,
            'ticket_number' => $this->ticketNumber,
        ];
    }
}
