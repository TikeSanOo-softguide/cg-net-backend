<?php

namespace App\Notifications;

final class FcmDeliveryFailureState
{
    private bool $failed = false;

    public function markFailed(): void
    {
        $this->failed = true;
    }

    public function hasFailed(): bool
    {
        return $this->failed;
    }
}
