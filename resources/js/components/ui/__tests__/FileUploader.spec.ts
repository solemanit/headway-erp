import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { validateFile } from '@/utils/files';
import FileUploader from '../FileUploader.vue';

function makeFile(name: string, type: string, sizeBytes: number): File {
    const file = new File(['x'], name, { type });
    Object.defineProperty(file, 'size', { value: sizeBytes });
    return file;
}

async function choose(
    wrapper: ReturnType<typeof mount>,
    files: File[],
): Promise<void> {
    const input = wrapper.find('[data-testid="file-input"]');
    Object.defineProperty(input.element, 'files', {
        value: files,
        configurable: true,
    });
    await input.trigger('change');
}

describe('validateFile', () => {
    it('checks extensions, MIME wildcards and size', () => {
        const pdf = makeFile('notes.PDF', 'application/pdf', 1024);
        const image = makeFile('photo.png', 'image/png', 3 * 1024 * 1024);

        expect(
            validateFile(pdf, { accept: '.pdf,.docx', maxSizeMb: 20 }),
        ).toBeNull();
        expect(validateFile(image, { accept: 'image/*' })).toBeNull();
        expect(validateFile(image, { accept: '.pdf' })).toContain(
            'is not an allowed file type (allowed: PDF)',
        );
        expect(
            validateFile(image, { accept: 'image/*', maxSizeMb: 2 }),
        ).toContain('exceeds the 2 MB limit');
    });
});

describe('FileUploader', () => {
    it('accepts valid files and emits the new model', async () => {
        const wrapper = mount(FileUploader, {
            props: {
                accept: '.pdf,.docx',
                maxSizeMb: 20,
                multiple: true,
                modelValue: [],
            },
        });
        const file = makeFile('syllabus.pdf', 'application/pdf', 2048);

        await choose(wrapper, [file]);

        const updates = wrapper.emitted('update:modelValue');
        expect(updates?.[0]?.[0]).toEqual([file]);
        expect(wrapper.find('[data-testid="rejected-files"]').exists()).toBe(
            false,
        );
    });

    it('rejects files with a disallowed type', async () => {
        const wrapper = mount(FileUploader, {
            props: { accept: '.pdf', modelValue: [] },
        });

        await choose(wrapper, [
            makeFile('virus.exe', 'application/x-msdownload', 100),
        ]);

        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
        expect(wrapper.emitted('rejected')?.[0]?.[0]).toHaveLength(1);
        expect(wrapper.find('[data-testid="rejected-files"]').text()).toContain(
            '“virus.exe” is not an allowed file type',
        );
    });

    it('rejects files over the size limit and keeps the valid ones', async () => {
        const wrapper = mount(FileUploader, {
            props: {
                accept: '.pdf',
                maxSizeMb: 1,
                multiple: true,
                modelValue: [],
            },
        });
        const small = makeFile('small.pdf', 'application/pdf', 500 * 1024);
        const large = makeFile('large.pdf', 'application/pdf', 5 * 1024 * 1024);

        await choose(wrapper, [small, large]);

        expect(wrapper.emitted('update:modelValue')?.[0]?.[0]).toEqual([small]);
        expect(wrapper.find('[data-testid="rejected-files"]').text()).toContain(
            'exceeds the 1 MB limit',
        );
    });

    it('keeps only one file in single mode', async () => {
        const wrapper = mount(FileUploader, { props: { modelValue: [] } });
        const first = makeFile('a.pdf', 'application/pdf', 10);
        const second = makeFile('b.pdf', 'application/pdf', 10);

        await choose(wrapper, [first, second]);

        expect(wrapper.emitted('update:modelValue')?.[0]?.[0]).toEqual([first]);
        expect(wrapper.find('[data-testid="rejected-files"]').text()).toContain(
            'only one file',
        );
    });

    it('lists selected files and removes them', async () => {
        const file = makeFile(
            'report.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            1536,
        );
        const wrapper = mount(FileUploader, {
            props: { modelValue: [file], multiple: true },
        });

        expect(wrapper.text()).toContain('report.docx');
        expect(wrapper.text()).toContain('1.5 KB');

        await wrapper
            .find('button[aria-label="Remove report.docx"]')
            .trigger('click');
        expect(wrapper.emitted('update:modelValue')?.[0]?.[0]).toEqual([]);
    });

    it('shows upload progress and server errors', () => {
        const wrapper = mount(FileUploader, {
            props: {
                modelValue: [],
                progress: 45,
                error: ['The file failed to upload.'],
            },
        });

        expect(
            wrapper.find('[role="progressbar"]').attributes('aria-valuenow'),
        ).toBe('45');
        expect(wrapper.text()).toContain('The file failed to upload.');
    });
});
