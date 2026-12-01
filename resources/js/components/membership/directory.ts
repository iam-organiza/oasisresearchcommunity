/** One member in the directory, as the list and the entry page show them. */
export type DirectoryCard = {
    ref: string;
    url: string;
    name: string;
    grade: string;
    grade_key: 'fellow' | 'member' | 'graduate' | 'student';
    chapter: string | null;
    position: string | null;
    department: string | null;
    institution: string | null;
    areas: string[];
    shows_details: boolean;
};

/** Their work as one line: role, then department and institution. */
export const workLine = (member: DirectoryCard) =>
    [member.position, member.department, member.institution]
        .filter(Boolean)
        .join(', ');

/** Two initials for the circle beside a name: first and last word. */
export const initials = (name: string) => {
    const words = name.trim().split(/\s+/).filter(Boolean);
    const first = words[0]?.[0] ?? '';
    const last = words.length > 1 ? (words[words.length - 1]?.[0] ?? '') : '';

    return (first + last).toUpperCase();
};

const LAST_SEARCH = 'directory:last-search';

/** Remember the directory as it was left (search and filters), for the entry's back link. */
export const rememberDirectory = (address: string) => {
    try {
        window.sessionStorage.setItem(LAST_SEARCH, address);
    } catch {
        // Storage can be blocked; the back link then goes to the plain directory.
    }
};

/** The directory as it was left, if it was left in this tab. */
export const lastDirectory = (): string | null => {
    try {
        return window.sessionStorage.getItem(LAST_SEARCH);
    } catch {
        return null;
    }
};
