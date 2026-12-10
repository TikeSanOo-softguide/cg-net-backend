<?php

namespace App\Support;

final class FcmPush
{
    /** Must match the Android notification channel created by the mobile app. */
    public const ANDROID_CHANNEL_ID = 'cg_net_default';

    /**
     * Channel sound is the system default. Do not send `sound: default` here —
     * FCM treats that as a raw resource name and many devices play nothing.
     *
     * @return array{priority: string, notification: array{channel_id: string}}
     */
    public static function android(): array
    {
        return [
            'priority' => 'high',
            'notification' => [
                'channel_id' => self::ANDROID_CHANNEL_ID,
            ],
        ];
    }

    /**
     * @return array{payload: array{aps: array{sound: string, badge?: int}}}
     */
    public static function ios(?int $badge = null): array
    {
        $aps = ['sound' => 'default'];

        if ($badge !== null) {
            $aps['badge'] = $badge;
        }

        return ['payload' => ['aps' => $aps]];
    }
}
