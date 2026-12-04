import { useCallback, useEffect, useState } from 'react';

/** Kept in this browser only: nothing about the visitor's choice is sent to the server. */
const STORAGE_KEY = 'saf:my-faculty';
const DISMISSED = 'dismissed';

const read = (): string | null => {
    try {
        return window.localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
};

const write = (value: string | null) => {
    try {
        if (value === null) window.localStorage.removeItem(STORAGE_KEY);
        else window.localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Private mode or storage disabled: the choice lasts for this page view only.
    }
};

/**
 * The faculty a visitor follows on the homepage. `facultyId` is null until they pick one;
 * `dismissed` is true once they said "not now", so the picker stays out of their way.
 */
export function useMyFaculty(validIds: string[]) {
    const [stored, setStored] = useState<string | null>(null);
    const validKey = validIds.join(',');

    useEffect(() => {
        setStored(read());
    }, []);

    const choose = useCallback((id: string | null) => {
        write(id);
        setStored(id);
    }, []);

    const dismiss = useCallback(() => choose(DISMISSED), [choose]);

    // Ignore a stored id that no longer belongs to this competition's faculties.
    const facultyId = stored && stored !== DISMISSED && validKey.split(',').includes(stored) ? stored : null;

    return { facultyId, dismissed: stored === DISMISSED, choose, dismiss };
}
