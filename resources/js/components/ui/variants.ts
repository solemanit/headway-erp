import { cn } from '@/utils/cn';
import type { ButtonSize, ButtonVariant, StatusTone } from './types';

const BUTTON_BASE =
    'inline-flex shrink-0 items-center justify-center gap-2 rounded-lg font-medium whitespace-nowrap transition-colors duration-150 select-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500 disabled:cursor-not-allowed aria-disabled:cursor-not-allowed aria-disabled:opacity-60';

const BUTTON_VARIANTS: Record<ButtonVariant, string> = {
    primary:
        'bg-brand-500 text-white shadow-theme-xs hover:bg-brand-600 disabled:bg-brand-300 dark:disabled:bg-brand-800 dark:disabled:text-brand-300',
    secondary:
        'bg-gray-100 text-gray-800 hover:bg-gray-200 disabled:text-gray-400 dark:bg-white/5 dark:text-white/90 dark:hover:bg-white/10 dark:disabled:text-gray-600',
    outline:
        'bg-white text-gray-700 shadow-theme-xs ring-1 ring-gray-300 ring-inset hover:bg-gray-50 hover:text-gray-800 disabled:text-gray-400 dark:bg-gray-800 dark:text-gray-300 dark:ring-gray-700 dark:hover:bg-white/5 dark:hover:text-white disabled:hover:bg-white dark:disabled:text-gray-600 dark:disabled:hover:bg-gray-800',
    danger: 'bg-error-500 text-white shadow-theme-xs hover:bg-error-600 focus-visible:outline-error-500 disabled:bg-error-300 dark:disabled:bg-error-900 dark:disabled:text-error-300',
    success:
        'bg-success-500 text-white shadow-theme-xs hover:bg-success-600 focus-visible:outline-success-500 disabled:bg-success-300 dark:disabled:bg-success-900 dark:disabled:text-success-300',
    ghost: 'bg-transparent text-gray-700 hover:bg-gray-100 hover:text-gray-800 disabled:text-gray-400 dark:text-gray-300 dark:hover:bg-white/5 dark:hover:text-white dark:disabled:text-gray-600 disabled:hover:bg-transparent',
};

const BUTTON_SIZES: Record<ButtonSize, string> = {
    sm: 'h-9 px-3.5 text-sm [&_svg]:size-4',
    md: 'h-11 px-4 text-sm [&_svg]:size-5',
    lg: 'h-12 px-5 text-base [&_svg]:size-5',
};

const ICON_ONLY_SIZES: Record<ButtonSize, string> = {
    sm: 'size-9 px-0 [&_svg]:size-4',
    md: 'size-11 px-0 [&_svg]:size-5',
    lg: 'size-12 px-0 [&_svg]:size-5',
};

export interface ButtonClassOptions {
    variant?: ButtonVariant;
    size?: ButtonSize;
    iconOnly?: boolean;
    block?: boolean;
    class?: string;
}

/** Classes for AppButton — also usable on RouterLinks or reka triggers. */
export function buttonClasses(options: ButtonClassOptions = {}): string {
    const size = options.size ?? 'md';

    return cn(
        BUTTON_BASE,
        BUTTON_VARIANTS[options.variant ?? 'primary'],
        options.iconOnly ? ICON_ONLY_SIZES[size] : BUTTON_SIZES[size],
        options.block && 'w-full',
        options.class,
    );
}

/** Shared text-input look (TailAdmin). */
export const INPUT_BASE =
    'h-11 w-full rounded-lg border bg-transparent px-4 py-2.5 text-sm text-gray-800 shadow-theme-xs outline-hidden transition-colors placeholder:text-gray-400 focus:ring-3 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500 read-only:bg-gray-50 dark:bg-gray-900 dark:text-white/90 dark:placeholder:text-white/30 dark:disabled:bg-gray-800 dark:disabled:text-gray-400 dark:read-only:bg-white/[0.03]';

export const INPUT_STATE_DEFAULT =
    'border-gray-300 focus:border-brand-300 focus:ring-brand-500/20 dark:border-gray-700 dark:focus:border-brand-800';

export const INPUT_STATE_ERROR =
    'border-error-300 focus:border-error-300 focus:ring-error-500/20 dark:border-error-700 dark:focus:border-error-800';

export function inputClasses(invalid: boolean, extra?: string): string {
    return cn(
        INPUT_BASE,
        invalid ? INPUT_STATE_ERROR : INPUT_STATE_DEFAULT,
        extra,
    );
}

/** Light badge colours per tone (TailAdmin badges). */
export const TONE_BADGE: Record<StatusTone, string> = {
    success:
        'bg-success-50 text-success-700 dark:bg-success-500/15 dark:text-success-500',
    warning:
        'bg-warning-50 text-warning-700 dark:bg-warning-500/15 dark:text-orange-400',
    error: 'bg-error-50 text-error-700 dark:bg-error-500/15 dark:text-error-500',
    info: 'bg-blue-light-50 text-blue-light-700 dark:bg-blue-light-500/15 dark:text-blue-light-500',
    gray: 'bg-gray-100 text-gray-700 dark:bg-white/5 dark:text-white/80',
    brand: 'bg-brand-50 text-brand-600 dark:bg-brand-500/15 dark:text-brand-400',
};

export const TONE_DOT: Record<StatusTone, string> = {
    success: 'bg-success-500',
    warning: 'bg-warning-500',
    error: 'bg-error-500',
    info: 'bg-blue-light-500',
    gray: 'bg-gray-400',
    brand: 'bg-brand-500',
};

/** Icon tile colours (StatisticsCard, EmptyState, ConfirmationModal). */
export const TONE_ICON: Record<StatusTone, string> = {
    success:
        'bg-success-50 text-success-600 dark:bg-success-500/15 dark:text-success-500',
    warning:
        'bg-warning-50 text-warning-600 dark:bg-warning-500/15 dark:text-orange-400',
    error: 'bg-error-50 text-error-600 dark:bg-error-500/15 dark:text-error-500',
    info: 'bg-blue-light-50 text-blue-light-600 dark:bg-blue-light-500/15 dark:text-blue-light-500',
    gray: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-white/90',
    brand: 'bg-brand-50 text-brand-500 dark:bg-brand-500/15 dark:text-brand-400',
};

/** Floating panels (dropdowns, popovers, select lists). */
export const POPOVER_PANEL =
    'z-[99999] rounded-2xl border border-gray-200 bg-white p-2 shadow-theme-lg outline-hidden data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=top]:slide-in-from-bottom-2 dark:border-gray-800 dark:bg-gray-dark';

export const MENU_ITEM =
    'relative flex w-full cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-gray-700 outline-hidden transition-colors select-none hover:bg-gray-100 focus-visible:bg-gray-100 data-[highlighted]:bg-gray-100 data-[disabled]:pointer-events-none data-[disabled]:opacity-50 dark:text-gray-300 dark:hover:bg-white/5 dark:focus-visible:bg-white/5 dark:data-[highlighted]:bg-white/5 [&_svg]:size-4 [&_svg]:shrink-0 [&_svg]:text-gray-500 dark:[&_svg]:text-gray-400';

export const MENU_ITEM_DANGER =
    'text-error-600 hover:bg-error-50 data-[highlighted]:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10 dark:data-[highlighted]:bg-error-500/10 [&_svg]:text-error-500 dark:[&_svg]:text-error-400';
