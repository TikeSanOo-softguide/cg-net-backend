<?php

namespace Tests\Unit;

use App\Support\FcmPush;
use Tests\TestCase;

class FcmPushTest extends TestCase
{
    public function test_android_uses_the_app_default_channel_and_system_sound(): void
    {
        $this->assertSame(
            [
                'priority' => 'high',
                'notification' => [
                    'channel_id' => 'cg_net_default',
                ],
            ],
            FcmPush::android(),
        );
    }

    public function test_ios_uses_the_system_sound_and_optional_badge(): void
    {
        $this->assertSame(
            ['payload' => ['aps' => ['sound' => 'default']]],
            FcmPush::ios(),
        );
        $this->assertSame(
            ['payload' => ['aps' => ['sound' => 'default', 'badge' => 3]]],
            FcmPush::ios(3),
        );
    }
}
