import { useEffect, useState } from 'react';
import { EyeIcon, EyeOffIcon } from 'lucide-react';

import { useTranslation } from '@/hooks/useTranslation';
import { formatTopUpPin } from '@/lib/top-up-cards';

type Props = {
    id: number;
    pin: string | null;
};

export function TopUpCardPinCell({ id, pin }: Props) {
    const { t } = useTranslation();
    const [revealed, setRevealed] = useState(false);

    useEffect(() => {
        setRevealed(false);
    }, [id, pin]);

    if (!pin) {
        return '—';
    }

    return (
        <div className="flex items-center gap-2">
            <span>{formatTopUpPin(revealed ? pin : undefined)}</span>
            <button
                type="button"
                aria-label={t(revealed ? 'top_up_cards.hide_pin' : 'top_up_cards.reveal_pin')}
                title={t(revealed ? 'top_up_cards.hide_pin' : 'top_up_cards.reveal_pin')}
                className="inline-flex size-7 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                onClick={(event) => {
                    event.stopPropagation();
                    setRevealed((value) => !value);
                }}
            >
                {revealed ? <EyeOffIcon className="size-4" /> : <EyeIcon className="size-4" />}
            </button>
        </div>
    );
}
