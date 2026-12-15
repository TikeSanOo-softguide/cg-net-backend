import { useEffect } from 'react';
import { XIcon } from 'lucide-react';

import { cn } from '@/lib/utils';

export type ImagePreviewState = {
    url: string;
    title: string;
};

export function ImagePreviewModal({
    preview,
    previewClassName,
    imageClassName,
    onClose,
}: {
    preview: ImagePreviewState;
    previewClassName?: string;
    imageClassName?: string;
    onClose: () => void;
}) {
    const handleClose = () => {
        if (preview.url.startsWith('blob:')) {
            URL.revokeObjectURL(preview.url);
        }

        onClose();
    };

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                handleClose();
            }
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => {
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [preview.url]);

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/80" onClick={handleClose}>
            <div className={cn('relative overflow-hidden', previewClassName)} onClick={(event) => event.stopPropagation()}>
                <img
                    src={preview.url}
                    alt={preview.title}
                    className={imageClassName ?? 'absolute inset-0 h-full w-full object-cover'}
                    style={{ transform: 'scale(1.02)' }}
                />

                <button
                    type="button"
                    onClick={handleClose}
                    className="absolute right-3 top-3 z-20 rounded-lg bg-black/60 p-2 text-white"
                    aria-label="Close image preview"
                >
                    <XIcon className="size-4" />
                </button>
            </div>
        </div>
    );
}
