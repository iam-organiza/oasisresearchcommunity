import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    Check,
    Library,
    Handshake,
    MessagesSquare,
    PenLine,
    TrendingUp,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Heading from '@/components/heading';
import { LockedPanel, useMemberAccess } from '@/components/membership/locked';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import type { MemberAccess } from '@/types/auth';

type Feature =
    | 'directory'
    | 'services'
    | 'posts'
    | 'upgrade'
    | 'community'
    | 'materials';

type Facts = {
    listed?: number;
    services?: { value: string; label: string; description: string }[];
    min_words?: number;
    grades?: { label: string; criteria: string[] }[];
    recent_posts?: number;
    materials?: number;
};

type Step = {
    key: string;
    label: string;
    state: 'done' | 'current' | 'upcoming' | 'skipped';
    detail: string | null;
};

type Point = { title: string; text: string };

type Content = {
    title: string;
    icon: LucideIcon;
    intro: string;
    points: (facts: Facts) => Point[];
    /** A live figure that shows how much is going on, never whose. */
    figure?: (facts: Facts) => { value: number; label: string } | null;
    /** The points are a ladder, lowest first. */
    ladder?: boolean;
};

const CONTENT: Record<Feature, Content> = {
    materials: {
        title: 'Study materials',
        icon: Library,
        intro: 'Guides, readings and videos from OASIS on research methods and each research area, the same ones applicants use to prepare for the membership exam.',
        figure: (facts) =>
            facts.materials
                ? {
                      value: facts.materials,
                      label:
                          facts.materials === 1
                              ? 'study material is published'
                              : 'study materials are published',
                  }
                : null,
        points: () => [
            {
                title: 'Grouped by research area',
                text: 'General guides first, then one group for each research area.',
            },
            {
                title: 'Files and links',
                text: 'Download the guides OASIS keeps, or open the readings and videos it links to.',
            },
            {
                title: 'Yours as a member',
                text: 'Come back to them whenever you like, long after the exam.',
            },
            {
                title: 'Applicants get them too',
                text: 'Once the exam fee is paid, they open on the exam page to help you prepare.',
            },
        ],
    },
    directory: {
        title: 'Member directory',
        icon: Users,
        intro: 'Find other OASIS members by name, research area, grade or chapter, and read the profiles they choose to share.',
        figure: (facts) =>
            facts.listed
                ? {
                      value: facts.listed,
                      label:
                          facts.listed === 1
                              ? 'member is listed in the directory'
                              : 'members are listed in the directory',
                  }
                : null,
        points: () => [
            {
                title: 'Search by name or interest',
                text: 'Type a name, an institution or a research area, or pick one of the areas members work in most.',
            },
            {
                title: 'Filter by grade and chapter',
                text: 'Narrow the list to Fellows, Members, Graduate or Student Members, or to one state chapter.',
            },
            {
                title: 'Read their profiles',
                text: 'Their institution, role, research areas, publications and, when they share it, their CV.',
            },
            {
                title: 'Be found yourself',
                text: 'You choose whether you are listed, and what others see.',
            },
        ],
    },
    services: {
        title: 'Services at member rates',
        icon: Handshake,
        intro: 'Ask OASIS for professional help with your research work. The Registrar sends a quote at the member rate, and you only pay if you accept it.',
        points: (facts) =>
            (facts.services ?? []).map((service) => ({
                title: service.label,
                text: service.description,
            })),
    },
    posts: {
        title: 'Write for the Knowledge Base',
        icon: PenLine,
        intro: 'Share what you know about a method, a field or your research with everyone who reads the OASIS Knowledge Base.',
        points: (facts) => [
            {
                title: 'Write in a simple editor',
                text: `Headings, lists, quotes and pictures. Send it once it has at least ${facts.min_words ?? 150} words.`,
            },
            {
                title: 'The editors read every post',
                text: 'They publish it, ask for changes with a note, or explain why not.',
            },
            {
                title: 'Published with your name',
                text: 'Your post carries your name and grade on the byline.',
            },
            {
                title: 'Follow every post',
                text: 'See which are drafts, with the editors, or published, and read their comments.',
            },
        ],
    },
    upgrade: {
        title: 'Move up a grade',
        icon: TrendingUp,
        intro: 'As your career grows, ask the Registrar to move you to a higher grade. These are the grades and what each asks for.',
        ladder: true,
        points: (facts) =>
            (facts.grades ?? []).map((grade) => ({
                title: grade.label,
                text: grade.criteria.join(' '),
            })),
    },
    community: {
        title: 'Community feed',
        icon: MessagesSquare,
        intro: 'Talk with other OASIS members: share what you are working on, ask for help, and see what is new across OASIS.',
        figure: (facts) =>
            facts.recent_posts
                ? {
                      value: facts.recent_posts,
                      label:
                          facts.recent_posts === 1
                              ? 'post from members in the last 30 days'
                              : 'posts from members in the last 30 days',
                  }
                : null,
        points: () => [
            {
                title: 'Post an update',
                text: 'A question, a call for co-authors, a paper you published or an event you are going to. Text and links.',
            },
            {
                title: 'Like and comment',
                text: 'Answer other members, and let them know their work was read.',
            },
            {
                title: 'See what is new',
                text: 'New Knowledge Base articles, events, opportunities and members appear beside the posts.',
            },
            {
                title: 'Kept friendly',
                text: 'Only members can read it, and the editors look at anything reported.',
            },
        ],
    },
};

export default function LockedFeature({
    feature,
    facts,
    journey,
}: {
    feature: Feature;
    facts: Facts;
    journey: Step[];
}) {
    const access = useMemberAccess();
    const { currentUrl } = useCurrentUrl();
    const content = CONTENT[feature];
    const Icon = content.icon;
    const figure = content.figure?.(facts) ?? null;
    const points = content.points(facts);
    setLayoutProps({
        breadcrumbs: [{ title: content.title, href: currentUrl }],
    });

    return (
        <>
            <Head title={content.title} />
            <div className="w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading title={content.title} description={content.intro} />

                {access &&
                    (journey.length > 0 ? (
                        <WayIn access={access} steps={journey} />
                    ) : (
                        <LockedPanel access={access} />
                    ))}

                {figure && (
                    <p className="mb-10 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span className="font-display text-4xl font-bold tabular-nums">
                            {figure.value.toLocaleString('en-NG')}
                        </span>
                        <span className="text-muted-foreground">
                            {figure.label}
                        </span>
                    </p>
                )}

                <section
                    aria-labelledby="what-title"
                    className="@container grid gap-5"
                >
                    <h2
                        id="what-title"
                        className="flex items-center gap-3 font-display text-lg font-bold"
                    >
                        <Icon className="size-5" aria-hidden />
                        {content.ladder
                            ? 'The grades, from first to highest'
                            : 'What opens for you'}
                    </h2>
                    {content.ladder ? (
                        <Ladder points={points} />
                    ) : (
                        <ul className="grid gap-x-10 @2xl:grid-cols-2">
                            {points.map((point) => (
                                <li
                                    key={point.title}
                                    className="grid content-start gap-1 border-t border-border py-4"
                                >
                                    <span className="font-semibold">
                                        {point.title}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {point.text}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

/**
 * The navy panel for someone on their way to membership: each step from
 * Apply to Member, where they are now, and the one button for that step.
 */
function WayIn({ access, steps }: { access: MemberAccess; steps: Step[] }) {
    return (
        <section
            aria-labelledby="way-in-title"
            className="@container mb-10 grid gap-5 rounded-card bg-brand-navy p-5 text-white md:p-6 dark:bg-white/10"
        >
            <h2 id="way-in-title" className="font-semibold">
                Your way in
            </h2>
            <ol className="grid gap-2 @3xl:grid-cols-6 @3xl:gap-3">
                {steps.map((step) => (
                    <li
                        key={step.key}
                        aria-current={
                            step.state === 'current' ? 'step' : undefined
                        }
                        className={cn(
                            'grid grid-cols-[1.5rem_minmax(0,1fr)] items-start gap-x-3 rounded-lg px-2 py-1.5 @3xl:grid-cols-1 @3xl:gap-y-2 @3xl:px-3 @3xl:py-3',
                            step.state === 'current' && 'bg-white/12',
                        )}
                    >
                        <StepMarker state={step.state} />
                        <span className="grid gap-0.5">
                            <span
                                className={cn(
                                    'text-sm font-semibold',
                                    step.state === 'upcoming' &&
                                        'text-white/75',
                                    step.state === 'skipped' &&
                                        'text-white/55 line-through decoration-white/40',
                                )}
                            >
                                {step.label}
                                <span className="sr-only">
                                    {` (${STATE_WORDS[step.state]})`}
                                </span>
                            </span>
                            {step.detail && (
                                <span
                                    className={cn(
                                        'text-xs',
                                        step.state === 'current'
                                            ? 'text-white/85'
                                            : 'text-white/60',
                                    )}
                                >
                                    {step.detail}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ol>
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-white/15 pt-4">
                <p className="min-w-0 flex-1 basis-64 text-white/85">
                    {access.need}
                </p>
                {access.action && (
                    <Button
                        asChild
                        className="bg-white text-brand-navy hover:bg-white/90"
                    >
                        <Link href={access.action.url}>
                            {access.action.label}
                        </Link>
                    </Button>
                )}
            </div>
        </section>
    );
}

const STATE_WORDS: Record<Step['state'], string> = {
    done: 'done',
    current: 'you are here',
    upcoming: 'still to come',
    skipped: 'not needed',
};

function StepMarker({ state }: { state: Step['state'] }) {
    if (state === 'done') {
        return (
            <span
                aria-hidden
                className="mt-0.5 flex size-5 items-center justify-center rounded-full bg-white text-brand-navy"
            >
                <Check className="size-3.5" strokeWidth={3} />
            </span>
        );
    }

    return (
        <span
            aria-hidden
            className={cn(
                'mt-0.5 flex size-5 items-center justify-center rounded-full border-2',
                state === 'current' && 'border-white',
                state === 'upcoming' && 'border-white/40',
                state === 'skipped' && 'border-dashed border-white/30',
            )}
        >
            {state === 'current' && (
                <span className="size-2 rounded-full bg-white" />
            )}
        </span>
    );
}

/** The grades as a ladder: one rung each, lowest first, in a single column. */
function Ladder({ points }: { points: Point[] }) {
    return (
        <ol className="grid">
            {points.map((point, index) => (
                <li
                    key={point.title}
                    className="relative grid grid-cols-[2rem_minmax(0,1fr)] gap-x-4 pb-6 last:pb-0"
                >
                    {index < points.length - 1 && (
                        <span
                            aria-hidden
                            className="absolute top-8 bottom-0 left-4 w-px -translate-x-1/2 bg-border"
                        />
                    )}
                    <span
                        aria-hidden
                        className="flex size-8 items-center justify-center rounded-full border border-border bg-background font-display text-sm font-bold tabular-nums"
                    >
                        {index + 1}
                    </span>
                    <span className="grid max-w-prose gap-1 pt-1">
                        <span className="font-semibold">{point.title}</span>
                        <span className="text-sm text-muted-foreground">
                            {point.text}
                        </span>
                    </span>
                </li>
            ))}
        </ol>
    );
}
