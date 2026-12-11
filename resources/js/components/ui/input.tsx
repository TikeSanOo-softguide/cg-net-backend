import * as React from 'react';

import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formControlClass } from '@/lib/form-control';
import { cn } from '@/lib/utils';

type InputProps = React.ComponentProps<'input'> & {
    placeholderTooltip?: boolean;
};

function Input({ className, type, placeholderTooltip = false, ...props }: InputProps) {
    const input = (
        <input
            type={type}
            className={cn(
                'flex h-10 py-2',
                formControlClass,
                'file:me-3 file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium',
                className,
                placeholderTooltip && '[&:placeholder-shown]:truncate',
            )}
            {...props}
            data-slot="input"
        />
    );

    if (!placeholderTooltip || !props.placeholder) return input;

    return (
        <Tooltip>
            <TooltipTrigger asChild onFocus={(event) => event.preventDefault()}>
                {input}
            </TooltipTrigger>
            <TooltipContent side="top" sideOffset={8} className="max-w-72 whitespace-normal text-left">
                {props.placeholder}
            </TooltipContent>
        </Tooltip>
    );
}

export { Input };
