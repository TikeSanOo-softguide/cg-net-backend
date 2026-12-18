import { useCallback, useEffect } from 'react';
import { router } from '@inertiajs/react';

const BASE_TITLE = typeof document !== 'undefined' ? document.title : '';

let audio: HTMLAudioElement | null = null;
let unlocked = false;
let unlocking = false;

function getAudio() {
    if (!audio) {
        audio = new Audio('/sounds/notify.wav');
        audio.volume = 0.6;
        audio.preload = 'auto';
    }
    return audio;
}

function unlockAudio() {
    if (typeof window === 'undefined' || unlocked || unlocking) return;

    const sound = getAudio();
    unlocking = true;
    sound.muted = true;
    sound
        .play()
        .then(() => {
            sound.pause();
            sound.currentTime = 0;
            sound.muted = false;
            unlocked = true;
            unlocking = false;
            ['click', 'keydown', 'touchstart'].forEach((event) => window.removeEventListener(event, unlockAudio));
        })
        .catch(() => {
            sound.muted = false;
            unlocking = false;
        });
}

if (typeof window !== 'undefined') {
    ['click', 'keydown', 'touchstart'].forEach((event) => window.addEventListener(event, unlockAudio));
}

export function useNotificationAlerts(unreadCount: number, enabled: boolean) {
    const requestPermission = useCallback(async () => {
        if (typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'default') {
            await Notification.requestPermission();
        }
    }, []);

    // Tab title and installed-app badge
    useEffect(() => {
        document.title = enabled && unreadCount > 0 ? `(${unreadCount}) ${BASE_TITLE}` : BASE_TITLE;

        const nav = navigator as Navigator & {
            setAppBadge?: (n?: number) => Promise<void>;
            clearAppBadge?: () => Promise<void>;
        };

        const updateBadge = enabled && unreadCount > 0 ? nav.setAppBadge?.(unreadCount) : nav.clearAppBadge?.();
        void updateBadge?.catch((error: unknown) => {
            console.warn('Unable to update the application notification badge.', error);
        });
    }, [unreadCount, enabled]);

    const notify = useCallback(
        (title: string, body: string, tag: string, href?: string) => {
            if (!enabled) return;

            if (unlocked) {
                const sound = getAudio();
                sound.currentTime = 0;
                sound.play().catch((error: unknown) => {
                    console.warn('Unable to play the notification sound.', error);
                });
            }

            if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                const notification = new Notification(title, {
                    body,
                    icon: '/favicon.ico',
                    tag,
                });
                notification.onclick = () => {
                    window.focus();
                    if (href?.startsWith('/') && !href.startsWith('//')) {
                        router.visit(href);
                    }
                    notification.close();
                };
            }
        },
        [enabled],
    );

    return { requestPermission, notify };
}
