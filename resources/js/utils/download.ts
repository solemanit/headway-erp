import { getBlob } from '@/api/http';

/** Extract the file name from a Content-Disposition header (RFC 6266 / 5987). */
export function filenameFromContentDisposition(
    header: string | null | undefined,
): string | null {
    if (!header) {
        return null;
    }
    const extended = /filename\*\s*=\s*([^']*)'[^']*'([^;]+)/i.exec(header);
    if (extended?.[2]) {
        try {
            return decodeURIComponent(extended[2].trim().replace(/^"|"$/g, ''));
        } catch {
            return extended[2].trim();
        }
    }
    const plain = /filename\s*=\s*("([^"]*)"|[^;]+)/i.exec(header);
    if (plain) {
        const name = (plain[2] ?? plain[1] ?? '').trim();
        return name === '' ? null : name;
    }

    return null;
}

/** Save a Blob as a file through a temporary object URL. */
export function saveBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.rel = 'noopener';
    link.style.display = 'none';
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

function headerValue(headers: unknown, name: string): string | null {
    if (headers && typeof headers === 'object') {
        const value = (headers as Record<string, unknown>)[name];
        if (typeof value === 'string') {
            return value;
        }
    }

    return null;
}

/**
 * Download an API file (exports, attachments). The file name comes from the
 * Content-Disposition header, falling back to `fallbackName`.
 */
export async function downloadFile(
    url: string,
    params?: Record<string, unknown>,
    fallbackName = 'download',
): Promise<void> {
    const response = await getBlob(url, params);
    const filename =
        filenameFromContentDisposition(
            headerValue(response.headers, 'content-disposition'),
        ) ?? fallbackName;
    saveBlob(response.data, filename);
}

/**
 * Open an inline PDF in a new tab. The tab is opened synchronously (inside the
 * click handler) so pop-up blockers allow it; if blocked, the PDF is downloaded.
 */
export async function openPdf(
    url: string,
    params?: Record<string, unknown>,
    fallbackName = 'document.pdf',
): Promise<void> {
    const tab = window.open('', '_blank');
    if (tab) {
        tab.opener = null;
    }
    try {
        const response = await getBlob(url, params);
        const blob =
            response.data.type === 'application/pdf'
                ? response.data
                : new Blob([response.data], { type: 'application/pdf' });
        const objectUrl = URL.createObjectURL(blob);
        if (tab) {
            tab.location.href = objectUrl;
        } else {
            saveBlob(
                blob,
                filenameFromContentDisposition(
                    headerValue(response.headers, 'content-disposition'),
                ) ?? fallbackName,
            );
        }
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 5 * 60_000);
    } catch (error) {
        tab?.close();
        throw error;
    }
}

/** Fetch a PDF and open the browser print dialog for it (hidden iframe). */
export async function printPdf(
    url: string,
    params?: Record<string, unknown>,
): Promise<void> {
    const response = await getBlob(url, params);
    const blob =
        response.data.type === 'application/pdf'
            ? response.data
            : new Blob([response.data], { type: 'application/pdf' });
    const objectUrl = URL.createObjectURL(blob);

    await new Promise<void>((resolve) => {
        const frame = document.createElement('iframe');
        frame.style.position = 'fixed';
        frame.style.right = '0';
        frame.style.bottom = '0';
        frame.style.width = '0';
        frame.style.height = '0';
        frame.style.border = '0';
        frame.setAttribute('aria-hidden', 'true');
        frame.src = objectUrl;
        frame.onload = () => {
            try {
                frame.contentWindow?.focus();
                frame.contentWindow?.print();
            } finally {
                resolve();
                window.setTimeout(() => {
                    frame.remove();
                    URL.revokeObjectURL(objectUrl);
                }, 60_000);
            }
        };
        document.body.appendChild(frame);
    });
}
