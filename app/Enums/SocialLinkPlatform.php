<?php

namespace App\Enums;

enum SocialLinkPlatform: string
{
    case YouTube = 'YouTube';
    case Facebook = 'Facebook';
    case TikTok = 'TikTok';
    case Viber = 'Viber';
    case Telegram = 'Telegram';
    case WeChat = 'WeChat';
    case Website = 'Website';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $platform): string => $platform->value, self::cases());
    }
}
