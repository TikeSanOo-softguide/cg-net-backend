import * as React from 'react';

import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formControlClass } from '@/lib/form-control';
import { cn } from '@/lib/utils';

type InputProps = React.ComponentProps<'input'> & {
    placeholderTooltip?: boolean;
};

function Input({ className, type, placeholderTooltip = false, ...props }: InputProps) {
    const inputRef = React.useRef<HTMLInputElement>(null);
    const placeholderTooltipTimerRef = React.useRef<number | null>(null);
    const [placeholderTooltipOpen, setPlaceholderTooltipOpen] = React.useState(false);
    const { onFocus, onBlur, ...inputProps } = props;

    React.useEffect(() => () => {
        if (placeholderTooltipTimerRef.current !== null) {
            window.clearTimeout(placeholderTooltipTimerRef.current);
        }
    }, []);

    const input = (
        <input
            ref={inputRef}
            type={type}
            className={cn(
                'flex h-10 py-2',
                formControlClass,
                'file:me-3 file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium',
                className,
                placeholderTooltip && '[&:placeholder-shown]:truncate',
            )}
            {...inputProps}
            onFocus={(event) => {
                if (placeholderTooltipTimerRef.current !== null) {
                    window.clearTimeout(placeholderTooltipTimerRef.current);
                }
                placeholderTooltipTimerRef.current = window.setTimeout(() => {
                    if (document.activeElement === inputRef.current) {
                        setPlaceholderTooltipOpen(true);
                    }
                }, 1000);
                onFocus?.(event);
            }}
            onBlur={(event) => {
                if (placeholderTooltipTimerRef.current !== null) {
                    window.clearTimeout(placeholderTooltipTimerRef.current);
                    placeholderTooltipTimerRef.current = null;
                }
                setPlaceholderTooltipOpen(false);
                onBlur?.(event);
            }}
            data-slot="input"
        />
    );

    if (!placeholderTooltip || !props.placeholder) return input;

    return (
        <Tooltip
            open={placeholderTooltipOpen}
            onOpenChange={(open) => {
                if (!open) {
                    setPlaceholderTooltipOpen(false);
                }
            }}
        >
            <TooltipTrigger asChild>{input}</TooltipTrigger>
            <TooltipContent side="top" sideOffset={8} className="max-w-72 whitespace-normal text-left">
                {props.placeholder}
            </TooltipContent>
        </Tooltip>
    );
}

export { Input };
