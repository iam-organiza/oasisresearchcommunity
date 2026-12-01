import { Link } from '@inertiajs/react';
import { ChevronDown, Lock } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

/** The current link gets a crimson bar on its left edge, like a ribbon marking a page. */
const currentMark = [
    'relative h-9 gap-3 rounded-control px-3',
    'before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-full',
    'before:bg-sidebar-primary before:opacity-0 before:transition-opacity',
    'data-[active=true]:font-semibold data-[active=true]:before:opacity-100',
    'group-data-[collapsible=icon]:before:inset-y-1.5',
].join(' ');

/** Which groups this person folded away, kept in this browser only. */
const foldedKey = (label: string) => `sidebar-folded:${label}`;

const readFolded = (label: string): boolean => {
    try {
        return window.localStorage.getItem(foldedKey(label)) === '1';
    } catch {
        return false;
    }
};

const writeFolded = (label: string, folded: boolean) => {
    try {
        if (folded) {
            window.localStorage.setItem(foldedKey(label), '1');
        } else {
            window.localStorage.removeItem(foldedKey(label));
        }
    } catch {
        // Private windows: the group simply opens again next time.
    }
};

/**
 * One group of links. With a heading, the heading folds the links away; the
 * group holding the current page opens itself, and a folded group shows its
 * waiting count beside the heading. In icon mode every link shows, and a
 * count becomes a dot on its icon.
 */
export function NavMain({
    items,
    label,
    current,
}: {
    items: NavItem[];
    label?: string;
    /** The one current link across the whole sidebar, when the sidebar has several groups. */
    current?: NavItem;
}) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const listId = useId();
    // The closest match only: on /membership/profile, "Research profile", not also "My membership".
    // The sidebar passes one for all its groups; on its own, the group finds its own.
    const mine =
        current ??
        items
            .filter((item) => isCurrentOrParentUrl(item.href))
            .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];
    const holdsCurrent = mine !== undefined && items.includes(mine);
    const [folded, setFolded] = useState(
        () => Boolean(label) && !holdsCurrent && readFolded(label ?? ''),
    );

    // Arriving on a page in a folded group opens it.
    useEffect(() => {
        if (holdsCurrent && label) {
            setFolded(false);
            writeFolded(label, false);
        }
    }, [holdsCurrent, label]);

    const toggle = () => {
        setFolded((was) => {
            writeFolded(label ?? '', !was);

            return !was;
        });
    };

    const waiting = items.reduce((sum, item) => sum + (item.badge ?? 0), 0);

    return (
        <SidebarGroup className="px-3 py-0">
            {label && (
                <SidebarGroupLabel asChild>
                    <button
                        type="button"
                        onClick={toggle}
                        aria-expanded={!folded}
                        aria-controls={listId}
                        className="w-full cursor-pointer gap-2 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                    >
                        <span className="flex-1 text-left">{label}</span>
                        {folded && waiting > 0 && (
                            <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand-crimson px-1.5 text-xs font-semibold text-white tabular-nums">
                                {waiting}
                                <span className="sr-only"> waiting</span>
                            </span>
                        )}
                        <ChevronDown
                            aria-hidden
                            className={cn(
                                'transition-transform motion-reduce:transition-none',
                                folded && '-rotate-90',
                            )}
                        />
                    </button>
                </SidebarGroupLabel>
            )}
            <SidebarMenu
                id={listId}
                className={cn(
                    'gap-1',
                    folded && 'hidden group-data-[collapsible=icon]:flex',
                )}
            >
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        {item.apart && (
                            <SidebarSeparator className="mx-3 my-1.5 group-data-[collapsible=icon]:mx-1" />
                        )}
                        <SidebarMenuButton
                            asChild
                            isActive={item === mine}
                            tooltip={{
                                children: item.badge
                                    ? `${item.title} (${item.badge} waiting)`
                                    : item.locked
                                      ? `${item.title} (for members)`
                                      : item.title,
                            }}
                            className={currentMark}
                        >
                            <Link href={item.href} prefetch>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                                {item.locked && (
                                    <>
                                        <Lock
                                            aria-hidden
                                            className="ml-auto !size-3.5 text-sidebar-foreground/60 group-data-[collapsible=icon]:hidden"
                                        />
                                        <span className="sr-only">
                                            {' '}
                                            (for members)
                                        </span>
                                    </>
                                )}
                            </Link>
                        </SidebarMenuButton>
                        {item.badge ? (
                            <>
                                <SidebarMenuBadge className="top-2 rounded-full bg-brand-crimson text-white">
                                    {item.badge}
                                    <span className="sr-only"> waiting</span>
                                </SidebarMenuBadge>
                                {/* Icon mode hides the count; a dot keeps the news. */}
                                <span
                                    aria-hidden
                                    className="pointer-events-none absolute top-1 right-1 hidden size-2 rounded-full bg-brand-crimson ring-2 ring-sidebar group-data-[collapsible=icon]:block"
                                />
                            </>
                        ) : null}
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
