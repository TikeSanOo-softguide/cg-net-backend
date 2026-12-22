import * as React from 'react';

import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formControlClass } from '@/lib/form-control';
import { cn } from '@/lib/utils';

type InputProps = React.ComponentProps<'input'> & {
    placeholderTooltip?: boolean;
};

function Input({ className, type, placeholderTooltip = false, ...props }: InputProps) {
    const inputRef = React.useRef<HTMLInputElement>(null);
    const tooltipTimerRef = React.useRef<number | null>(null);
    const isHoveredRef = React.useRef(false);
    const isFocusedRef = React.useRef(false);
    const [tooltipOpen, setTooltipOpen] = React.useState(false);
    const { onPointerEnter, onPointerLeave, onFocus, onBlur, ...inputProps } = props;

    React.useEffect(
        () => () => {
            if (tooltipTimerRef.current !== null) {
                window.clearTimeout(tooltipTimerRef.current);
            }
        },
        [],
    );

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
            onPointerEnter={(event) => {
                if (placeholderTooltip && props.placeholder) {
                    isHoveredRef.current = true;
                    setTooltipOpen(true);
                }
                onPointerEnter?.(event);
            }}
            onPointerLeave={(event) => {
                if (placeholderTooltip && props.placeholder) {
                    isHoveredRef.current = false;
                    if (!isFocusedRef.current) setTooltipOpen(false);
                }
                onPointerLeave?.(event);
            }}
            onFocus={(event) => {
                if (placeholderTooltip && props.placeholder) {
                    isFocusedRef.current = true;
                    if (tooltipTimerRef.current !== null) {
                        window.clearTimeout(tooltipTimerRef.current);
                    }
                    tooltipTimerRef.current = window.setTimeout(() => {
                        if (document.activeElement === inputRef.current) {
                            setTooltipOpen(true);
                        }
                    }, 1000);
                }
                onFocus?.(event);
            }}
            onBlur={(event) => {
                if (placeholderTooltip && props.placeholder) {
                    isFocusedRef.current = false;
                    if (tooltipTimerRef.current !== null) {
                        window.clearTimeout(tooltipTimerRef.current);
                        tooltipTimerRef.current = null;
                    }
                    if (!isHoveredRef.current) setTooltipOpen(false);
                }
                onBlur?.(event);
            }}
            data-slot="input"
        />
    );

    if (!placeholderTooltip || !props.placeholder) return input;

    return (
        <Tooltip open={tooltipOpen}>
            <TooltipTrigger asChild>{input}</TooltipTrigger>
            <TooltipContent side="top" sideOffset={8} className="max-w-72 whitespace-normal text-left">
                {props.placeholder}
            </TooltipContent>
        </Tooltip>
    );
}

export { Input };
