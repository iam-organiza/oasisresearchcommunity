export type User = {
    id: number;
    user_ref: string;
    first_name: string;
    last_name: string;
    name: string;
    role: 'admin' | 'editor' | 'registrar' | 'member';
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    /** Which staff areas this person may open. */
    can: {
        manageContent: boolean;
        manageMembers: boolean;
        manageStaff: boolean;
    };
    /** On the member register, whatever their standing. */
    isMember: boolean;
    /** Active and not lapsed: the member directory is open to them. */
    isCurrentMember: boolean;
    /** Current members, and admins without a membership: the member areas open. */
    opensMemberAreas: boolean;
    /** What a non-member still needs before the member features open. */
    access: MemberAccess | null;
};

export type MemberAccess = {
    current: boolean;
    /** On the register at any standing (CPD and the research profile open). */
    has_record: boolean;
    /** Has a membership number (the certificate and card open). */
    has_number: boolean;
    /** One sentence on what is still needed, or null for current members. */
    need: string | null;
    action: { label: string; url: string } | null;
};
