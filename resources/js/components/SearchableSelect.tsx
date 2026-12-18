import * as React from 'react';
import { createPortal } from 'react-dom';
import { CheckIcon, ChevronDownIcon, ChevronUpIcon, SearchIcon } from 'lucide-react';

import { UnreadNotificationDot } from '@/components/UnreadNotificationDot';
import { cn } from '@/lib/utils';

export type SearchableSelectOption = {
    value: string;
    label: string;
    group?: string;
    unread?: boolean;
    unreadLabel?: string;
};

type SearchableSelectProps = {
    id?: string;
    value: string;
    onValueChange: (value: string) => void;
    options: SearchableSelectOption[];
    placeholder?: string;
    searchPlaceholder?: string;
    noResultsMessage?: string;
    className?: string;
    triggerClassName?: string;
    disabled?: boolean;
};

function SearchableSelect({
    id,
    value,
    onValueChange,
    options,
    placeholder = 'Select...',
    searchPlaceholder = 'Search...',
    noResultsMessage = 'No results found.',
    className,
    triggerClassName,
    disabled = false,
}: SearchableSelectProps) {
    const [open, setOpen] = React.useState(false);
    const [search, setSearch] = React.useState('');
    const containerRef = React.useRef<HTMLDivElement>(null);
    const dropdownRef = React.useRef<HTMLDivElement>(null);
    const [dropdownPosition, setDropdownPosition] = React.useState({
        top: 0,
        left: 0,
        width: 0,
    });
    const searchRef = React.useRef<HTMLInputElement>(null);
    const selectedOption = options.find((option) => option.value === value);
    const filteredOptions = React.useMemo(() => {
        const keyword = search.trim().toLowerCase();

        if (!keyword) {
            return options;
        }
        return options.filter((option) => option.label.toLowerCase().includes(keyword));
    }, [options, search]);

    const closeDropdown = React.useCallback(() => {
        setOpen(false);
        setSearch('');
    }, []);

    React.useEffect(() => {
        const handleClickOutside = (event: MouseEvent) => {
            const target = event.target as Node;

            if (
                containerRef.current &&
                !containerRef.current.contains(target) &&
                !dropdownRef.current?.contains(target)
            ) {
                setOpen(false);
                setSearch('');
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
        };
    }, []);

    React.useEffect(() => {
        if (!open) {
            return;
        }
        const handlePointerDown = (event: PointerEvent) => {
            const target = event.target as Node;
            const clickedTrigger = containerRef.current?.contains(target);
            const clickedDropdown = dropdownRef.current?.contains(target);
            if (!clickedTrigger && !clickedDropdown) {
                closeDropdown();
            }
        };
        document.addEventListener('pointerdown', handlePointerDown, true);
        return () => {
            document.removeEventListener('pointerdown', handlePointerDown, true);
        };
    }, [open, closeDropdown]);
    React.useEffect(() => {
        if (!open) {
            return;
        }
        const updatePosition = () => {
            const trigger = containerRef.current?.getBoundingClientRect();
            if (!trigger) {
                return;
            }
            setDropdownPosition({ top: trigger.bottom + 4, left: trigger.left, width: trigger.width });
        };
        updatePosition();
        window.addEventListener('resize', updatePosition);
        window.addEventListener('scroll', updatePosition, true);
        requestAnimationFrame(() => {
            searchRef.current?.focus();
        });
        return () => {
            window.removeEventListener('resize', updatePosition);
            window.removeEventListener('scroll', updatePosition, true);
        };
    }, [open]);
    React.useEffect(() => {
        if (disabled && open) {
            closeDropdown();
        }
    }, [disabled, open, closeDropdown]);
    const handleOpen = () => {
        if (disabled) {
            return;
        }
        setOpen((current) => !current);
    };
    const handleSelect = (optionValue: string) => {
        onValueChange(optionValue);
        closeDropdown();
    };

    return (
        <div ref={containerRef} className={cn('relative w-full', className)}>
            <button
                id={id}
                type="button"
                disabled={disabled}
                onClick={handleOpen}
                className={cn(
                    'group flex h-8 w-full min-w-0 items-center justify-between gap-2',
                    'rounded-[8px] border border-input bg-surface',
                    'px-3 text-left text-[11px] leading-[1.7] text-foreground whitespace-nowrap',
                    'shadow-none outline-none transition-colors duration-200',
                    'hover:border-primary/35',
                    'focus-visible:border-primary',
                    'focus-visible:ring-1',
                    'focus-visible:ring-primary/40',
                    'focus-visible:ring-offset-0',
                    open && 'border-primary ring-1 ring-primary/40',
                    'disabled:cursor-not-allowed',
                    'disabled:border-input',
                    'disabled:bg-muted',
                    'disabled:opacity-70',
                    'disabled:hover:border-input',
                    '[&_svg]:pointer-events-none',
                    '[&_svg]:size-4',
                    '[&_svg]:shrink-0',
                    '[&_svg]:text-muted-foreground',
                    '[&_svg]:transition-colors',
                    open && '[&_svg]:text-primary',
                    triggerClassName,
                )}
            >
                <span
                    className={cn('block min-w-0 flex-1 truncate text-left', !selectedOption && 'text-muted-foreground')}
                >
                    {selectedOption?.label ?? placeholder}
                </span>
                {selectedOption?.unread && selectedOption.unreadLabel ? (
                    <UnreadNotificationDot
                        label={selectedOption.unreadLabel}
                        className="size-1.5 ring-2 ring-background"
                    />
                ) : open ? (
                    <ChevronUpIcon className="size-4" />
                ) : (
                    <ChevronDownIcon className="size-4" />
                )}{' '}
            </button>
            {open &&
                typeof document !== 'undefined' &&
                createPortal(
                    <div
                        ref={dropdownRef}
                        style={{
                            top: dropdownPosition.top,
                            left: dropdownPosition.left,
                            width: dropdownPosition.width,
                        }}
                        className={cn(
                            'fixed z-[999] mt-1',
                            'w-full min-w-32',
                            'overflow-hidden rounded-[6px]',
                            'border border-white/40',
                            'bg-[rgba(255,255,255,0.74)]',
                            'leading-[1.7]',
                            'text-popover-foreground',
                            'shadow-[0_18px_40px_rgba(15,23,42,0.16)]',
                            'backdrop-blur-xl',
                            'dark:border-white/12',
                            'dark:bg-[rgba(18,28,30,0.82)]',
                            'dark:shadow-[0_18px_45px_rgba(0,0,0,0.4)]',
                            'animate-in fade-in-0 zoom-in-95',
                        )}
                    >
                        <div className="border-b border-border p-2">
                            <div className="relative">
                                <SearchIcon
                                    className={cn(
                                        'pointer-events-none absolute',
                                        'left-2.5 top-1/2',
                                        '-translate-y-1/2',
                                        'size-4 text-muted-foreground',
                                    )}
                                />
                                <input
                                    ref={searchRef}
                                    type="text"
                                    value={search}
                                    onChange={(event) => setSearch(event.target.value)}
                                    placeholder={searchPlaceholder}
                                    className={cn(
                                        'h-8 w-full rounded-[6px]',
                                        'border border-input',
                                        'bg-surface',
                                        'pl-8 pr-2',
                                        'text-[11px] leading-[1.7] text-foreground',
                                        'outline-none',
                                        'placeholder:text-muted-foreground',
                                        'transition-colors',
                                        'focus:border-primary',
                                        'focus:ring-1',
                                        'focus:ring-primary/40',
                                    )}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Escape') {
                                            closeDropdown();
                                        }
                                    }}
                                />
                            </div>
                        </div>
                        <div className="max-h-60 overflow-y-auto p-1">
                            {filteredOptions.length > 8 && (
                                <div className="flex items-center justify-center py-1 text-muted-foreground">
                                    <ChevronUpIcon className="size-4" />{' '}
                                </div>
                            )}
                            {filteredOptions.length === 0 ? (
                                <div className="px-2 py-6 text-center text-[11px] text-muted-foreground">
                                    {noResultsMessage}
                                </div>
                            ) : (
                                filteredOptions.map((option, index) => {
                                    const isSelected = option.value === value;
                                    const showGroup =
                                        option.group && filteredOptions[index - 1]?.group !== option.group;

                                    return (
                                        <React.Fragment key={option.value}>
                                            {showGroup && (
                                                <div className="flex items-center gap-2 px-2 pb-1 pt-2 text-[10px] font-semibold uppercase tracking-wide text-muted-foreground">
                                                    <span className="h-px flex-1 bg-border" />
                                                    <span className="shrink-0">{option.group}</span>
                                                    <span className="h-px flex-1 bg-border" />
                                                </div>
                                            )}
                                            <button
                                                type="button"
                                                onClick={() => handleSelect(option.value)}
                                                className={cn(
                                                    'relative flex w-full',
                                                    'cursor-default',
                                                    'items-center gap-2',
                                                    'rounded-[6px]',
                                                    'py-1.5 pr-8 pl-2',
                                                    'text-sm text-foreground',
                                                    'outline-hidden',
                                                    'select-none',
                                                    'transition-colors',
                                                    'hover:bg-accent',
                                                    'hover:text-accent-foreground',
                                                    isSelected && 'bg-accent text-accent-foreground',
                                                )}
                                            >
                                                <span className="min-w-0 whitespace-normal break-words text-left">
                                                    {option.label}
                                                </span>
                                                <span className="absolute right-2 flex size-3.5 items-center justify-center">
                                                    {option.unread && option.unreadLabel ? (
                                                        <UnreadNotificationDot
                                                            label={option.unreadLabel}
                                                            className="size-1.5 ring-2 ring-background"
                                                        />
                                                    ) : (
                                                        isSelected && <CheckIcon className="size-4" />
                                                    )}{' '}
                                                </span>
                                            </button>
                                        </React.Fragment>
                                    );
                                })
                            )}
                            {filteredOptions.length > 8 && (
                                <div className="flex items-center justify-center py-1 text-muted-foreground">
                                    <ChevronDownIcon className="size-4" />{' '}
                                </div>
                            )}
                        </div>
                    </div>,
                    document.body,
                )}
        </div>
    );
}

export { SearchableSelect };
