/** One member in the directory, as the list and the entry page show them. */
export type DirectoryCard = {
    ref: string;
    url: string;
    name: string;
    grade: string;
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
