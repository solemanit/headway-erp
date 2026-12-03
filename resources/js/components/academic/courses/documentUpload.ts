import type { ValidationErrors } from '@/api/types';
import type {
    CourseDocumentUploadPayload,
    CourseModule,
} from '@/types/academic';
import { toId } from './courseForm';

/** Course document types (FileRules::document(); the API may restrict them further). */
export const DOCUMENT_ACCEPT = '.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip';
/** Default document_max_size_mb setting. */
export const DOCUMENT_MAX_MB = 20;
/** erp.uploads.max_files_per_request */
export const DOCUMENT_MAX_FILES = 10;

/** Module filter value for documents that belong to no module. */
export const NO_MODULE = 'none';

/** Identity of a selected file, used to keep its title when the list changes. */
export function fileKey(file: File): string {
    return `${file.name}:${file.size}:${file.lastModified}`;
}

/** The API's default title: the file name without its extension. */
export function defaultDocumentTitle(fileName: string): string {
    const index = fileName.lastIndexOf('.');
    return index > 0 ? fileName.slice(0, index) : fileName;
}

/** Titles of the files that are still selected (removed files drop theirs). */
export function pruneTitles(
    files: readonly File[],
    titles: Readonly<Record<string, string>>,
): Record<string, string> {
    const next: Record<string, string> = {};
    for (const file of files) {
        const key = fileKey(file);
        const title = titles[key];
        if (title !== undefined) {
            next[key] = title;
        }
    }

    return next;
}

/**
 * Upload payload: `titles` follow the order of `files` (an empty title lets
 * the API use the file name); description and module apply to every file.
 */
export function buildUploadPayload(
    files: readonly File[],
    titles: Readonly<Record<string, string>>,
    description: string | null,
    moduleId: unknown,
): CourseDocumentUploadPayload {
    const trimmedDescription = (description ?? '').trim();

    return {
        files: [...files],
        titles: files.map((file) => (titles[fileKey(file)] ?? '').trim()),
        description: trimmedDescription === '' ? null : trimmedDescription,
        course_module_id: toId(moduleId),
    };
}

/** Validation messages for the file at `index` (files.N / titles.N). */
export function fileErrors(
    errors: ValidationErrors,
    index: number,
): { file?: string; title?: string } {
    return {
        file: errors[`files.${index}`]?.[0],
        title: errors[`titles.${index}`]?.[0],
    };
}

/** Messages that are not tied to a single file (e.g. "files", "titles"). */
export function generalUploadError(errors: ValidationErrors): string | undefined {
    return errors.files?.[0] ?? errors.titles?.[0];
}

/** Select options for the course's modules, numbered in syllabus order. */
export function moduleOptions(
    modules: readonly Pick<CourseModule, 'id' | 'title'>[],
): Array<{ value: number; label: string }> {
    return modules.map((module, index) => ({
        value: module.id,
        label: `${index + 1}. ${module.title}`,
    }));
}
