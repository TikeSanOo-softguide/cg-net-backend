import { useEffect, useState, type KeyboardEvent, type PointerEvent } from 'react';

import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type ColorFormat = 'hex' | 'rgb' | 'hsl';
type Rgb = { r: number; g: number; b: number };
type Hsv = { h: number; s: number; v: number };

type ColorPickerProps = {
    value: string | null;
    onChange: (value: string) => void;
    ariaLabel: string;
    onClear?: () => void;
    clearLabel?: string;
    required?: boolean;
    ariaInvalid?: boolean;
    onOpenChange?: (open: boolean) => void;
    disabled?: boolean;
    className?: string;
    formatPicker?: boolean;
};

const colorFormats: ColorFormat[] = ['hex', 'rgb', 'hsl'];

function hexToRgb(hex: string): Rgb {
    const value = hex.slice(1);

    return {
        r: Number.parseInt(value.slice(0, 2), 16),
        g: Number.parseInt(value.slice(2, 4), 16),
        b: Number.parseInt(value.slice(4, 6), 16),
    };
}

function rgbToHex({ r, g, b }: Rgb): string {
    const channel = (value: number) =>
        Math.round(Math.max(0, Math.min(255, value)))
            .toString(16)
            .padStart(2, '0');

    return `#${channel(r)}${channel(g)}${channel(b)}`;
}

function rgbToHsl({ r, g, b }: Rgb): [number, number, number] {
    const red = r / 255;
    const green = g / 255;
    const blue = b / 255;
    const max = Math.max(red, green, blue);
    const min = Math.min(red, green, blue);
    const delta = max - min;
    const lightness = (max + min) / 2;

    if (delta === 0) {
        return [0, 0, lightness * 100];
    }

    const saturation = delta / (1 - Math.abs(2 * lightness - 1));
    const hue =
        max === red
            ? ((green - blue) / delta) % 6
            : max === green
              ? (blue - red) / delta + 2
              : (red - green) / delta + 4;

    return [(hue * 60 + 360) % 360, saturation * 100, lightness * 100];
}

function hslToHex(hue: number, saturation: number, lightness: number): string {
    const h = (((hue % 360) + 360) % 360) / 60;
    const s = saturation / 100;
    const l = lightness / 100;
    const chroma = (1 - Math.abs(2 * l - 1)) * s;
    const x = chroma * (1 - Math.abs((h % 2) - 1));
    const match = l - chroma / 2;
    const [r, g, b] =
        h < 1
            ? [chroma, x, 0]
            : h < 2
              ? [x, chroma, 0]
              : h < 3
                ? [0, chroma, x]
                : h < 4
                  ? [0, x, chroma]
                  : h < 5
                    ? [x, 0, chroma]
                    : [chroma, 0, x];

    return rgbToHex({ r: (r + match) * 255, g: (g + match) * 255, b: (b + match) * 255 });
}

function rgbToHsv({ r, g, b }: Rgb): Hsv {
    const red = r / 255;
    const green = g / 255;
    const blue = b / 255;
    const max = Math.max(red, green, blue);
    const min = Math.min(red, green, blue);
    const delta = max - min;
    const hue =
        delta === 0
            ? 0
            : max === red
              ? ((green - blue) / delta) % 6
              : max === green
                ? (blue - red) / delta + 2
                : (red - green) / delta + 4;

    return {
        h: (hue * 60 + 360) % 360,
        s: max === 0 ? 0 : delta / max,
        v: max,
    };
}

function hsvToHex({ h, s, v }: Hsv): string {
    const hue = (((h % 360) + 360) % 360) / 60;
    const chroma = v * s;
    const x = chroma * (1 - Math.abs((hue % 2) - 1));
    const match = v - chroma;
    const [r, g, b] =
        hue < 1
            ? [chroma, x, 0]
            : hue < 2
              ? [x, chroma, 0]
              : hue < 3
                ? [0, chroma, x]
                : hue < 4
                  ? [0, x, chroma]
                  : hue < 5
                    ? [x, 0, chroma]
                    : [chroma, 0, x];

    return rgbToHex({ r: (r + match) * 255, g: (g + match) * 255, b: (b + match) * 255 });
}

function formatColor(hex: string, format: ColorFormat): string {
    const rgb = hexToRgb(hex);

    if (format === 'rgb') {
        return `rgb(${rgb.r}, ${rgb.g}, ${rgb.b})`;
    }

    if (format === 'hsl') {
        const [hue, saturation, lightness] = rgbToHsl(rgb);

        return `hsl(${Math.round(hue)}, ${Math.round(saturation)}%, ${Math.round(lightness)}%)`;
    }

    return hex;
}

function parseColorInput(value: string, format: ColorFormat): string | null {
    const trimmed = value.trim();

    if (format === 'hex') {
        const hex = trimmed.match(/^#?([0-9a-f]{6})$/i);

        return hex ? `#${hex[1].toLowerCase()}` : null;
    }

    const prefix = format === 'rgb' ? 'rgb' : 'hsl';
    const hasPrefix = trimmed.toLowerCase().startsWith(`${prefix}(`);
    const hasClosingParenthesis = trimmed.endsWith(')');

    if (hasPrefix !== hasClosingParenthesis) {
        return null;
    }

    const values = trimmed
        .replace(new RegExp(`^${prefix}\\(\\s*|\\s*\\)$`, 'gi'), '')
        .split(',')
        .map((part) => part.trim());

    if (format === 'rgb' && values.length === 3 && values.every((part) => /^\d{1,3}$/.test(part))) {
        const [r, g, b] = values.map(Number);

        return [r, g, b].every((channel) => channel <= 255) ? rgbToHex({ r, g, b }) : null;
    }

    if (
        format === 'hsl' &&
        values.length === 3 &&
        /^\d+(?:\.\d+)?$/.test(values[0]) &&
        /^\d+(?:\.\d+)?%$/.test(values[1]) &&
        /^\d+(?:\.\d+)?%$/.test(values[2])
    ) {
        const hue = Number(values[0]);
        const saturation = Number(values[1].slice(0, -1));
        const lightness = Number(values[2].slice(0, -1));

        if (hue <= 360 && saturation <= 100 && lightness <= 100) {
            return hslToHex(hue, saturation, lightness);
        }
    }

    return null;
}

function NativeColorPicker({
    value,
    onChange,
    ariaLabel,
    onClear,
    clearLabel = 'Clear',
    required,
    ariaInvalid,
    disabled,
    className,
}: Omit<ColorPickerProps, 'formatPicker'>) {
    const color = value ?? '#ffffff';

    return (
        <div className={cn('group/color-picker relative flex w-fit shrink-0 items-center gap-2', className)}>
            <input
                type="color"
                value={color}
                onChange={(event) => onChange(event.target.value.toLowerCase())}
                aria-label={ariaLabel}
                aria-invalid={ariaInvalid || undefined}
                required={required}
                disabled={disabled}
                className="size-9 cursor-pointer appearance-none overflow-hidden rounded-[10px] border border-input bg-surface p-0 text-foreground shadow-none outline-none transition-colors duration-200 hover:border-primary/35 focus:border-primary focus:ring-1 focus:ring-primary/40 focus:ring-offset-0 disabled:cursor-not-allowed disabled:opacity-60 aria-invalid:border-danger aria-invalid:focus:border-danger aria-invalid:focus:ring-danger/25 [&::-webkit-color-swatch-wrapper]:p-0 [&::-webkit-color-swatch]:rounded-[9px] [&::-webkit-color-swatch]:border-0 [&::-moz-color-swatch]:rounded-[9px] [&::-moz-color-swatch]:border-0"
            />
            {value && onClear ? (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    aria-label={clearLabel}
                    disabled={disabled}
                    onClick={onClear}
                    className="h-7 min-h-7 px-2 text-danger hover:bg-danger/10 hover:text-danger"
                >
                    {clearLabel}
                </Button>
            ) : null}
        </div>
    );
}

function FormatColorPicker({
    value,
    onChange,
    ariaLabel,
    onClear,
    clearLabel = 'Clear',
    required,
    ariaInvalid,
    onOpenChange: notifyOpenChange,
    disabled,
    className,
}: Omit<ColorPickerProps, 'formatPicker'>) {
    const color = value?.toLowerCase() ?? '#ffffff';
    const [format, setFormat] = useState<ColorFormat>('hex');
    const [draft, setDraft] = useState(formatColor(color, 'hex'));
    const [open, setOpen] = useState(false);
    const hsv = rgbToHsv(hexToRgb(color));

    useEffect(() => setDraft(formatColor(color, format)), [color, format]);
    useEffect(() => {
        if (!disabled || !open) {
            return;
        }

        setOpen(false);
        notifyOpenChange?.(false);
    }, [disabled, open, notifyOpenChange]);
    useEffect(() => {
        if (!open) {
            return;
        }

        const closeOnScroll = () => {
            setOpen(false);
            notifyOpenChange?.(false);
        };

        window.addEventListener('scroll', closeOnScroll, true);

        return () => window.removeEventListener('scroll', closeOnScroll, true);
    }, [open, notifyOpenChange]);

    const updateColor = (nextColor: string) => {
        if (disabled) {
            return;
        }

        onChange(nextColor);
        setDraft(formatColor(nextColor, format));
    };

    const updateFromPointer = (event: PointerEvent<HTMLButtonElement>) => {
        const bounds = event.currentTarget.getBoundingClientRect();
        const saturation = Math.max(0, Math.min(1, (event.clientX - bounds.left) / bounds.width));
        const brightness = 1 - Math.max(0, Math.min(1, (event.clientY - bounds.top) / bounds.height));

        updateColor(hsvToHex({ ...hsv, s: saturation, v: brightness }));
    };

    const handlePaletteKeyDown = (event: KeyboardEvent<HTMLButtonElement>) => {
        if (disabled) {
            return;
        }

        const step = event.shiftKey ? 0.1 : 0.02;
        const next = { ...hsv };

        if (event.key === 'ArrowLeft') {
            next.s -= step;
        } else if (event.key === 'ArrowRight') {
            next.s += step;
        } else if (event.key === 'ArrowDown') {
            next.v -= step;
        } else if (event.key === 'ArrowUp') {
            next.v += step;
        } else {
            return;
        }

        event.preventDefault();
        updateColor(hsvToHex({ ...next, s: Math.max(0, Math.min(1, next.s)), v: Math.max(0, Math.min(1, next.v)) }));
    };

    const inputColor = (nextDraft: string) => {
        if (disabled) {
            return;
        }

        setDraft(nextDraft);
        const parsed = parseColorInput(nextDraft, format);

        if (parsed) {
            onChange(parsed);
        }
    };

    return (
        <div className={cn('group/color-picker relative flex w-fit shrink-0 items-center gap-2', className)}>
            <DropdownMenu
                open={open && !disabled}
                onOpenChange={(nextOpen) => {
                    const allowedOpen = nextOpen && !disabled;
                    setOpen(allowedOpen);
                    notifyOpenChange?.(allowedOpen);
                }}
                modal={false}
            >
                <DropdownMenuTrigger asChild disabled={disabled}>
                    <button
                        type="button"
                        aria-label={ariaLabel}
                        aria-expanded={open && !disabled}
                        aria-required={required}
                        aria-invalid={ariaInvalid || undefined}
                        disabled={disabled}
                        style={{ backgroundColor: color }}
                        className="size-9 cursor-pointer rounded-[10px] border border-input shadow-sm outline-none transition-colors hover:border-primary/35 focus:border-primary focus:ring-1 focus:ring-primary/40 focus:ring-offset-0 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary/40 focus-visible:ring-offset-0 data-[state=open]:border-primary data-[state=open]:ring-1 data-[state=open]:ring-primary/40 disabled:cursor-not-allowed disabled:opacity-60 aria-invalid:border-danger aria-invalid:focus:border-danger aria-invalid:focus:ring-danger/25"
                    />
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    side="top"
                    align="start"
                    className="z-[90] w-[272px] space-y-3 border-border bg-popover p-3 text-popover-foreground shadow-lg"
                >
                    <div className="flex rounded-[6px] bg-muted p-0.5" role="tablist" aria-label="Color format">
                        {colorFormats.map((item) => (
                            <button
                                key={item}
                                type="button"
                                role="tab"
                                aria-selected={format === item}
                                disabled={disabled}
                                onClick={() => setFormat(item)}
                                className={cn(
                                    'flex-1 rounded-[5px] px-2 py-1 text-[11px] font-semibold uppercase transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                                    format === item
                                        ? 'bg-primary text-primary-foreground shadow-sm'
                                        : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {item}
                            </button>
                        ))}
                    </div>

                    <button
                        type="button"
                        aria-label={`${ariaLabel} color selection`}
                        disabled={disabled}
                        onPointerDown={(event) => {
                            event.currentTarget.setPointerCapture(event.pointerId);
                            updateFromPointer(event);
                        }}
                        onPointerMove={(event) => {
                            if (event.buttons > 0) {
                                updateFromPointer(event);
                            }
                        }}
                        onKeyDown={handlePaletteKeyDown}
                        style={{ backgroundColor: `hsl(${hsv.h}, 100%, 50%)` }}
                        className="relative block h-32 w-full touch-none overflow-hidden rounded-[6px] border border-border p-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        <span className="pointer-events-none absolute inset-0 bg-gradient-to-r from-white to-transparent" />
                        <span className="pointer-events-none absolute inset-0 bg-gradient-to-t from-black to-transparent" />
                        <span
                            className="pointer-events-none absolute size-3 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-[0_0_0_1px_rgb(0_0_0/0.55)]"
                            style={{ left: `${hsv.s * 100}%`, top: `${(1 - hsv.v) * 100}%` }}
                        />
                    </button>

                    <input
                        type="range"
                        min="0"
                        max="360"
                        step="1"
                        value={hsv.h}
                        aria-label={ariaLabel}
                        disabled={disabled}
                        onChange={(event) => updateColor(hsvToHex({ ...hsv, h: Number(event.target.value) }))}
                        className="h-2 w-full cursor-pointer appearance-none rounded-full disabled:cursor-not-allowed disabled:opacity-60"
                        style={{
                            background: 'linear-gradient(to right, #f00, #ff0, #0f0, #0ff, #00f, #f0f, #f00)',
                        }}
                    />

                    <div className="flex items-center gap-2">
                        <Input
                            value={draft}
                            onChange={(event) => inputColor(event.target.value)}
                            onBlur={() => {
                                if (!parseColorInput(draft, format)) {
                                    setDraft(formatColor(color, format));
                                }
                            }}
                            aria-label={`${ariaLabel} ${format.toUpperCase()}`}
                            disabled={disabled}
                            spellCheck={false}
                            className="h-8 min-w-0 flex-1 font-mono text-xs"
                        />
                        <span
                            aria-hidden="true"
                            className="size-8 shrink-0 rounded-[5px] border border-input"
                            style={{ backgroundColor: color }}
                        />
                    </div>
                </DropdownMenuContent>
            </DropdownMenu>
            {value && onClear ? (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    aria-label={clearLabel}
                    disabled={disabled}
                    onClick={onClear}
                    className="h-7 min-h-7 px-2 text-danger hover:bg-danger/10 hover:text-danger"
                >
                    {clearLabel}
                </Button>
            ) : null}
        </div>
    );
}

export function ColorPicker(props: ColorPickerProps) {
    if (props.formatPicker) {
        return <FormatColorPicker {...props} />;
    }

    return <NativeColorPicker {...props} />;
}
