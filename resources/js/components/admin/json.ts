/** JSON with object keys sorted, so `{a,b}` and `{b,a}` compare equal. */
export function stableStringify(value: unknown): string {
    if (Array.isArray(value)) {
        return `[${value.map((item) => stableStringify(item)).join(',')}]`;
    }
    if (value !== null && typeof value === 'object') {
        const record = value as Record<string, unknown>;
        const entries = Object.keys(record)
            .sort()
            .map(
                (key) =>
                    `${JSON.stringify(key)}:${stableStringify(record[key])}`,
            );
        return `{${entries.join(',')}}`;
    }

    return JSON.stringify(value ?? null);
}

/** Deep equality for JSON-like values (object key order ignored). */
export function sameJson(a: unknown, b: unknown): boolean {
    return stableStringify(a) === stableStringify(b);
}
