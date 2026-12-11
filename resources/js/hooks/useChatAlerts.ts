import { useCallback } from 'react';

let audio: HTMLAudioElement | null = null;
let audioUnlocked = false;
let unlockingAudio = false;

function getAudio() {
    if (!audio) {
        audio = new Audio('/sounds/notify.wav');
        audio.volume = 0.6;
        audio.preload = 'auto';
    }

    return audio;
}

function unlockAudio() {
    if (typeof window === 'undefined' || audioUnlocked || unlockingAudio) return;

    const sound = getAudio();
    unlockingAudio = true;
    sound.muted = true;
    sound
        .play()
        .then(() => {
            sound.pause();
            sound.currentTime = 0;
            sound.muted = false;
            audioUnlocked = true;
            unlockingAudio = false;
            ['click', 'keydown', 'touchstart'].forEach((event) => window.removeEventListener(event, unlockAudio));
        })
        .catch(() => {
            sound.muted = false;
            unlockingAudio = false;
        });
}

if (typeof window !== 'undefined') {
    ['click', 'keydown', 'touchstart'].forEach((event) => window.addEventListener(event, unlockAudio));
}

export function useChatAlerts() {
    // Ask permission once, from a user gesture (see button below)
    const requestPermission = useCallback(async () => {
        if (typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'default') {
            await Notification.requestPermission();
        }
    }, []);

    const notify = useCallback((title: string, body: string, url?: string) => {
        if (audioUnlocked) {
            const sound = getAudio();
            sound.currentTime = 0;
            sound.play().catch((error: unknown) => {
                console.warn('Unable to play the chat alert sound.', error);
            });
        }

        if (
            typeof document !== 'undefined' &&
            document.hidden &&
            typeof window !== 'undefined' &&
            'Notification' in window &&
            Notification.permission === 'granted'
        ) {
            const n = new Notification(title, { body, icon: '/favicon.ico', tag: 'support-chat' });
            n.onclick = () => {
                window.focus();
                if (url) window.location.assign(url);
                n.close();
            };
        }
    }, []);

    return { notify, requestPermission };
}
