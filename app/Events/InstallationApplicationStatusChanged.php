<?php

namespace App\Events;

use App\Models\InstallationApplication;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class InstallationApplicationStatusChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly InstallationApplication $application) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('App.Models.User.' . $this->application->user_id)];
    }

    public function broadcastAs(): string
    {
        return 'installation_application.status_changed';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->application->id,
            'ticket_number' => $this->application->ticket_number,
            'status' => $this->application->status->value,
            'updated_at' => $this->application->updated_at?->toIso8601String(),
        ];
    }
}
