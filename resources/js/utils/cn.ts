import { clsx, type ClassValue } from 'clsx';
import { extendTailwindMerge } from 'tailwind-merge';

/**
 * tailwind-merge must know the custom TailAdmin tokens; otherwise
 * `text-theme-sm` would be treated as a colour and dropped next to
 * `text-gray-500`.
 */
const twMerge = extendTailwindMerge({
    extend: {
        theme: {
            text: [
                'theme-xs',
                'theme-sm',
                'theme-xl',
                'title-sm',
                'title-md',
                'title-lg',
                'title-xl',
                'title-2xl',
            ],
            shadow: [
                'theme-xs',
                'theme-sm',
                'theme-md',
                'theme-lg',
                'theme-xl',
                'focus-ring',
                'tooltip',
            ],
            breakpoint: ['2xsm', 'xsm', '3xl'],
        },
    },
});

/** Compose class names (clsx) and resolve Tailwind conflicts (tailwind-merge). */
export function cn(...inputs: ClassValue[]): string {
    return twMerge(clsx(inputs));
}
