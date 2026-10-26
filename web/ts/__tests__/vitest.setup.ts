/**
 * Keep browser storage isolated and deterministic for saved-view and preference tests.
 * The DOM harness does not show native dialogs; tests can spy on confirm explicitly.
 */
function makeStorage(): Storage {
    const store = new Map<string, string>();
    return {
        get length(): number {
            return store.size;
        },
        clear(): void {
            store.clear();
        },
        getItem(key: string): string | null {
            return store.has(key) ? (store.get(key) as string) : null;
        },
        key(index: number): string | null {
            return Array.from(store.keys())[index] ?? null;
        },
        removeItem(key: string): void {
            store.delete(key);
        },
        setItem(key: string, value: string): void {
            store.set(key, String(value));
        },
    } as Storage;
}

Object.defineProperty(window, 'confirm', {
    value: (): boolean => false,
    configurable: true,
    writable: true,
});

for (const target of [globalThis, (globalThis as { window?: typeof globalThis }).window].filter(Boolean)) {
    Object.defineProperty(target as object, 'localStorage', {
        value: makeStorage(),
        configurable: true,
        writable: true,
    });
    Object.defineProperty(target as object, 'sessionStorage', {
        value: makeStorage(),
        configurable: true,
        writable: true,
    });
}
