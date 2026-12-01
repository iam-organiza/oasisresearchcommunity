import { Head, setLayoutProps } from '@inertiajs/react';
import { Handshake, PenLine, TrendingUp, Users } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Heading from '@/components/heading';
import {
    LockedHint,
    LockedPanel,
    useMemberAccess,
} from '@/components/membership/locked';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';

type Feature = 'directory' | 'services' | 'posts' | 'upgrade';

type Facts = {
    listed?: number;
    services?: { value: string; label: string; description: string }[];
    min_words?: number;
    grades?: { label: string; criteria: string[] }[];
};

type Content = {
    title: string;
    icon: LucideIcon;
    intro: string;
    points: (facts: Facts) => { title: string; text: string }[];
    action: string;
};

const CONTENT: Record<Feature, Content> = {
    directory: {
        title: 'Member directory',
        icon: Users,
        intro: 'Find other OASIS members by name, research area, grade or chapter, and read the profiles they choose to share.',
        points: (facts) => [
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
                text:
                    facts.listed && facts.listed > 0
                        ? `${facts.listed.toLocaleString('en-NG')} ${facts.listed === 1 ? 'member is' : 'members are'} listed. You choose whether you are, and what others see.`
                        : 'You choose whether you are listed, and what others see.',
            },
        ],
        action: 'Search the directory',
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
        action: 'Ask for a quote',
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
        action: 'Write a post',
    },
    upgrade: {
        title: 'Move up a grade',
        icon: TrendingUp,
        intro: 'As your career grows, ask the Registrar to move you to a higher grade. These are the grades and what each asks for.',
        points: (facts) =>
            (facts.grades ?? []).map((grade) => ({
                title: grade.label,
                text: grade.criteria.join(' '),
            })),
        action: 'Ask to move up',
    },
};

export default function LockedFeature({
    feature,
    facts,
}: {
    feature: Feature;
    facts: Facts;
}) {
    const access = useMemberAccess();
    const { currentUrl } = useCurrentUrl();
    const content = CONTENT[feature];
    const Icon = content.icon;
    setLayoutProps({
        breadcrumbs: [{ title: content.title, href: currentUrl }],
    });

    return (
        <>
            <Head title={content.title} />
            <div className="@container w-full max-w-5xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading title={content.title} description={content.intro} />

                {access && <LockedPanel access={access} />}

                <section aria-labelledby="what-title" className="grid gap-4">
                    <h2
                        id="what-title"
                        className="flex items-center gap-3 font-display text-lg font-bold"
                    >
                        <Icon className="size-5" aria-hidden />
                        What you can do here
                    </h2>
                    <ul className="grid gap-4 @2xl:grid-cols-2">
                        {content.points(facts).map((point) => (
                            <li
                                key={point.title}
                                className="grid content-start gap-1 rounded-card border border-border bg-background p-5"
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
                    <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                        <Button type="button" disabled>
                            {content.action}
                        </Button>
                        <LockedHint>
                            Opens once you are a current member.
                        </LockedHint>
                    </div>
                </section>
            </div>
        </>
    );
}
