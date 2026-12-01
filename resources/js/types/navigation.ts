import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** A count beside the link, such as comments waiting; hidden at 0. */
    badge?: number;
    /** Set apart from the links above it by a thin line, like a group's own log. */
    apart?: boolean;
    /** Shown but not usable yet (a member feature for a non-member); the page says what is needed. */
    locked?: boolean;
};
