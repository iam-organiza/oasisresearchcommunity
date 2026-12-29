import { usePage } from '@inertiajs/react';
import {
    BadgeCheck,
    CalendarCheck,
    CalendarDays,
    CircleArrowUp,
    CircleUserRound,
    BookOpen,
    Banknote,
    Briefcase,
    BookUser,
    Inbox,
    Library,
    Lightbulb,
    ListChecks,
    LayoutDashboard,
    FilePen,
    FileText,
    Flag,
    Globe,
    Handshake,
    GraduationCap,
    Map,
    MessageSquare,
    MessagesSquare,
    Package,
    PenLine,
    Scale,
    ReceiptText,
    ShieldCheck,
    Users,
    Contact,
    History,
    House,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { home } from '@/routes';
import { registrar } from '@/routes/admin';
import { index as applications } from '@/routes/admin/applications';
import { index as chapters } from '@/routes/admin/chapters';
import { index as adminEvents } from '@/routes/admin/events';
import { index as prepMaterials } from '@/routes/admin/exam/materials';
import { index as questionBank } from '@/routes/admin/exam/questions';
import { index as fees } from '@/routes/admin/fees';
import { index as inductionPacks } from '@/routes/admin/packs';
import { index as comments } from '@/routes/admin/comments';
import { index as communityReports } from '@/routes/admin/community-reports';
import { index as featuredMembers } from '@/routes/admin/featured-members';
import { index as memberRegister } from '@/routes/admin/members';
import { index as serviceRequests } from '@/routes/admin/service-requests';
import { index as upgradeRequests } from '@/routes/admin/upgrade-requests';
import { index as memberDirectory } from '@/routes/members';
import { index as memberPosts } from '@/routes/admin/member-posts';
import { index as adminOpportunities } from '@/routes/admin/opportunities';
import { index as posts } from '@/routes/admin/posts';
import {
    account,
    community as communityFeed,
    cpd as myCpd,
    events as myEvents,
    profile as researchProfile,
    show as membership,
    studyMaterials,
} from '@/routes/membership';
import { suggest as suggestOpportunity } from '@/routes/membership/opportunities';
import { index as myPosts } from '@/routes/membership/posts';
import { index as myServices } from '@/routes/membership/services';
import { index as staff } from '@/routes/admin/staff';
import {
    edit as websiteSection,
    history as websiteHistory,
} from '@/routes/admin/website';
import type { Auth, NavItem } from '@/types';

const contentNavItems: NavItem[] = [
    {
        title: 'Posts',
        href: posts(),
        icon: FileText,
    },
    {
        title: 'Comments',
        href: comments(),
        icon: MessageSquare,
    },
    {
        title: 'Member posts',
        href: memberPosts(),
        icon: FilePen,
    },
    {
        title: 'Community reports',
        href: communityReports(),
        icon: Flag,
    },
    {
        title: 'Opportunities',
        href: adminOpportunities(),
        icon: Briefcase,
    },
];

// The public site's own content.
const websiteNavItems: NavItem[] = [
    {
        title: 'Home page',
        href: websiteSection('home'),
        icon: House,
    },
    {
        title: 'Knowledge Base page',
        href: websiteSection('knowledge-base'),
        icon: BookOpen,
    },
    {
        title: 'Featured members',
        href: featuredMembers(),
        icon: Users,
    },
];

// Admins only: the organisation's details and the legal texts.
const websiteAdminNavItems: NavItem[] = [
    {
        title: 'Contact & social',
        href: websiteSection('contact'),
        icon: Contact,
    },
    {
        title: 'Legal pages',
        href: websiteSection('legal'),
        icon: Scale,
    },
];

// Last in the group, for everyone who edits the site.
const websiteHistoryNavItem: NavItem = {
    title: 'Change history',
    href: websiteHistory(),
    icon: History,
    apart: true,
};

const accountNavItems: NavItem[] = [
    {
        title: 'My membership',
        href: membership(),
        icon: BadgeCheck,
    },
    {
        title: 'Fees and payments',
        href: account(),
        icon: ReceiptText,
    },
    {
        title: 'My events',
        href: myEvents(),
        icon: CalendarCheck,
    },
];

/*
 * A member's own areas, grouped by purpose (2026-12-01): their research
 * work, then the community. `currentOnly` items are for current members:
 * always shown, with a lock for anyone else, and the page says what is
 * needed (never hidden).
 */
const researchNavItems: (NavItem & { currentOnly?: boolean })[] = [
    {
        title: 'Research profile',
        href: researchProfile(),
        icon: CircleUserRound,
    },
    {
        title: 'My CPD',
        href: myCpd(),
        icon: GraduationCap,
    },
    {
        title: 'Study materials',
        href: studyMaterials(),
        icon: Library,
        currentOnly: true,
    },
    {
        title: 'My posts',
        href: myPosts(),
        icon: PenLine,
        currentOnly: true,
    },
];

const communityNavItems: (NavItem & { currentOnly?: boolean })[] = [
    {
        title: 'Community feed',
        href: communityFeed(),
        icon: MessagesSquare,
        currentOnly: true,
    },
    {
        title: 'Member directory',
        href: memberDirectory(),
        icon: Users,
        currentOnly: true,
    },
    {
        title: 'Suggest an opportunity',
        href: suggestOpportunity(),
        icon: Lightbulb,
    },
    {
        title: 'Services',
        href: myServices(),
        icon: Handshake,
        currentOnly: true,
    },
];

const membershipNavItems: NavItem[] = [
    {
        title: 'Overview',
        href: registrar(),
        icon: LayoutDashboard,
    },
    {
        title: 'Applications',
        href: applications(),
        icon: Inbox,
    },
    {
        title: 'Member register',
        href: memberRegister(),
        icon: BookUser,
    },
    {
        title: 'Upgrade requests',
        href: upgradeRequests(),
        icon: CircleArrowUp,
    },
    {
        title: 'Service requests',
        href: serviceRequests(),
        icon: Handshake,
    },
    {
        title: 'Induction packs',
        href: inductionPacks(),
        icon: Package,
    },
    {
        title: 'Chapters',
        href: chapters(),
        icon: Map,
    },
    {
        title: 'Events',
        href: adminEvents(),
        icon: CalendarDays,
    },
];

const examNavItems: NavItem[] = [
    {
        title: 'Question bank',
        href: questionBank(),
        icon: ListChecks,
    },
    {
        title: 'Prep materials',
        href: prepMaterials(),
        icon: Library,
    },
];

const moneyNavItems: NavItem[] = [
    {
        title: 'Fees',
        href: fees(),
        icon: Banknote,
    },
];

const adminNavItems: NavItem[] = [
    {
        title: 'Staff',
        href: staff(),
        icon: ShieldCheck,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'View the site',
        href: home(),
        icon: Globe,
    },
];

export function AppSidebar() {
    const {
        auth,
        pendingComments,
        pendingUpgrades,
        pendingSuggestions,
        pendingMemberPosts,
        pendingServiceRequests,
        pendingCommunityReports,
    } = usePage<{
        auth: Auth;
        pendingComments: number | null;
        pendingUpgrades: number | null;
        pendingSuggestions: number | null;
        pendingMemberPosts: number | null;
        pendingServiceRequests: number | null;
        pendingCommunityReports: number | null;
    }>().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    // Each role sees only its own areas, staff work first and their own account last;
    // labels appear once there is more than one group.
    const membersOnly = (items: NavItem[]) =>
        auth.can.manageMembers ? items : [];
    // Never hidden: locked until they are a current member, and the page says what is needed.
    const withLocks = (items: (NavItem & { currentOnly?: boolean })[]) =>
        items.map(({ currentOnly, ...item }) => ({
            ...item,
            locked: Boolean(currentOnly) && !auth.opensMemberAreas,
        }));
    const groups = [
        {
            label: 'Membership',
            items: membersOnly(membershipNavItems).map((item) =>
                item.title === 'Upgrade requests'
                    ? { ...item, badge: pendingUpgrades ?? 0 }
                    : item.title === 'Service requests'
                      ? { ...item, badge: pendingServiceRequests ?? 0 }
                      : item,
            ),
        },
        { label: 'Exam', items: membersOnly(examNavItems) },
        { label: 'Money', items: membersOnly(moneyNavItems) },
        {
            label: 'Knowledge Base',
            items: auth.can.manageContent
                ? contentNavItems.map((item) =>
                      item.title === 'Comments'
                          ? { ...item, badge: pendingComments ?? 0 }
                          : item.title === 'Opportunities'
                            ? { ...item, badge: pendingSuggestions ?? 0 }
                            : item.title === 'Member posts'
                              ? { ...item, badge: pendingMemberPosts ?? 0 }
                              : item.title === 'Community reports'
                                ? {
                                      ...item,
                                      badge: pendingCommunityReports ?? 0,
                                  }
                                : item,
                  )
                : [],
        },
        {
            label: 'Website',
            items: [
                ...(auth.can.manageContent ? websiteNavItems : []),
                ...(auth.can.manageStaff ? websiteAdminNavItems : []),
                ...(auth.can.manageContent ? [websiteHistoryNavItem] : []),
            ],
        },
        { label: 'Admin', items: auth.can.manageStaff ? adminNavItems : [] },
        // Their membership and money, their research, then the community.
        // "My account", not "Membership": staff already have a Membership group.
        { label: 'My account', items: accountNavItems },
        { label: 'My research', items: withLocks(researchNavItems) },
        { label: 'Community', items: withLocks(communityNavItems) },
    ].filter((group) => group.items.length > 0);
    // One current link for the whole sidebar, the closest match: on /membership/cpd,
    // "My CPD", not also "My membership" in another group.
    const current = groups
        .flatMap((group) => group.items)
        .filter((item) => isCurrentOrParentUrl(item.href))
        .sort((a, b) => toUrl(b.href).length - toUrl(a.href).length)[0];

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            className="border-r-sidebar-border"
        >
            <SidebarHeader className="px-3 pt-5 pb-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="text-sidebar-accent-foreground group-data-[collapsible=icon]:p-0! hover:bg-transparent hover:text-sidebar-accent-foreground"
                        >
                            {/* The home page is not a React page, so a plain link loads it in full. */}
                            <a href={home.url()}>
                                <AppLogo />
                            </a>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {groups.map((group) => (
                    <NavMain
                        key={group.label}
                        items={group.items}
                        label={groups.length > 1 ? group.label : undefined}
                        current={current}
                    />
                ))}
            </SidebarContent>

            <SidebarFooter className="gap-1 border-t border-sidebar-border px-3 pt-3 pb-4">
                <NavFooter items={footerNavItems} className="p-0" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
