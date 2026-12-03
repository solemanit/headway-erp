import { formatFileSize } from './format';

export interface FileValidationOptions {
    /** Same syntax as the `accept` attribute: ".pdf,.docx,image/*". */
    accept?: string;
    /** Maximum size per file in megabytes. */
    maxSizeMb?: number;
}

function acceptTokens(accept: string | undefined): string[] {
    return (accept ?? '')
        .split(',')
        .map((token) => token.trim().toLowerCase())
        .filter(Boolean);
}

export function fileExtension(name: string): string {
    const index = name.lastIndexOf('.');

    return index > 0 ? name.slice(index + 1).toLowerCase() : '';
}

/** Does the file match an `accept` attribute value? An empty accept allows everything. */
export function matchesAccept(file: File, accept?: string): boolean {
    const tokens = acceptTokens(accept);
    if (tokens.length === 0) {
        return true;
    }
    const name = file.name.toLowerCase();
    const type = (file.type || '').toLowerCase();

    return tokens.some((token) => {
        if (token.startsWith('.')) {
            return name.endsWith(token);
        }
        if (token.endsWith('/*')) {
            return type.startsWith(token.slice(0, -1));
        }
        return type === token;
    });
}

/** Human readable list of accepted types: ".pdf,.docx" → "PDF, DOCX". */
export function describeAccept(accept?: string): string {
    return acceptTokens(accept)
        .map((token) => {
            if (token.startsWith('.')) {
                return token.slice(1).toUpperCase();
            }
            if (token.endsWith('/*')) {
                const group = token.slice(0, -2);
                return `${group.charAt(0).toUpperCase()}${group.slice(1)} files`;
            }
            return token.split('/').pop()?.toUpperCase() ?? token;
        })
        .join(', ');
}

/** Validate one file; returns an error message or null when valid. */
export function validateFile(
    file: File,
    options: FileValidationOptions = {},
): string | null {
    if (!matchesAccept(file, options.accept)) {
        const allowed = describeAccept(options.accept);
        return `“${file.name}” is not an allowed file type${allowed ? ` (allowed: ${allowed})` : ''}.`;
    }
    if (
        options.maxSizeMb !== undefined &&
        file.size > options.maxSizeMb * 1024 * 1024
    ) {
        return `“${file.name}” is ${formatFileSize(file.size)}, which exceeds the ${options.maxSizeMb} MB limit.`;
    }

    return null;
}
