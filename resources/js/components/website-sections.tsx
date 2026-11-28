import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, Plus, X } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import { SectionThumb } from '@/components/section-thumb';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { history, update } from '@/routes/admin/website';

type Item = { title: string; text: string };
type Values = Record<string, string | string[] | Item[] | null>;
export type SectionData = {
    key: string;
    label: string;
    hint: string;
    values: Values;
};
type Errors = Record<string, string | undefined>;

/** Where each section is on the public page, for "See it on the site". */
const ANCHORS: Record<string, string> = {
    'home.hero': '',
    'home.services': '#what-we-do',
    'home.benefits': '#membership',
    'home.categories': '#membership',
    'home.join': '#about-us',
    'home.about': '#about-us',
    'home.search': '',
    'knowledge-base.intro': '',
    'knowledge-base.search': '',
};

/**
 * The top of the Knowledge Base as the site shows it, small: its heading,
 * the introduction being typed, and the search box beside them. In the
 * site's own colours whatever the admin theme, as it is a picture of the page.
 */
function KnowledgeBaseHeaderPreview({ intro }: { intro: string }) {
    return (
        <div className="grid gap-2">
            <p className="text-sm font-semibold">Preview</p>
            <div
                aria-hidden
                className="@container rounded-control bg-brand-paper p-5 text-brand-navy ring-1 ring-brand-line sm:p-6"
            >
                <div className="grid items-end gap-5 @2xl:grid-cols-12">
                    <div className="@2xl:col-span-7">
                        <p className="font-display text-3xl leading-none font-black tracking-tight">
                            Knowledge Base
                        </p>
                        <p className="mt-3 text-sm leading-relaxed text-brand-navy/75">
                            {intro.trim() || 'The introduction appears here.'}
                        </p>
                    </div>
                    <div className="@2xl:col-span-5">
                        <p className="text-xs font-semibold">
                            Search the Knowledge Base
                        </p>
                        <div className="mt-1.5 flex gap-2">
                            <span className="flex h-10 min-w-0 flex-1 items-center rounded-control bg-brand-sheet px-3 text-xs text-brand-navy/50 ring-1 ring-brand-line">
                                Sampling, ethics, MEL
                            </span>
                            <span className="flex h-10 items-center rounded-control bg-brand-navy px-4 text-xs font-semibold text-white">
                                Search
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

/** How tall each section is drawn in the page map, roughly in proportion to the real page. */
const THUMB_HEIGHT: Record<string, string> = {
    'home.hero': 'h-16',
    'home.services': 'h-12',
    'home.benefits': 'h-12',
    'home.categories': 'h-12',
    'home.join': 'h-9',
    'home.about': 'h-14',
    'home.search': 'h-9',
    'knowledge-base.intro': 'h-12',
    'knowledge-base.search': 'h-9',
};

const fieldClass =
    'w-full rounded-control border border-input bg-background px-3 py-2 text-base shadow-none outline-none md:text-sm focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/20 aria-invalid:border-destructive';

/** A text box with a count against its limit, so nothing is cut off on the page. */
function TextBox({
    id,
    label,
    value,
    max,
    rows = 3,
    error,
    hint,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    max: number;
    rows?: number;
    error?: string;
    hint?: string;
    onChange: (value: string) => void;
}) {
    const over = value.length > max;

    return (
        <div className="grid content-start gap-2">
            <div className="flex items-baseline justify-between gap-4">
                <Label htmlFor={id} className="font-semibold">
                    {label}
                </Label>
                <span
                    className={cn(
                        'text-xs tabular-nums',
                        over
                            ? 'font-semibold text-destructive'
                            : 'text-muted-foreground',
                    )}
                >
                    {value.length} / {max}
                </span>
            </div>
            {rows === 1 ? (
                <Input
                    id={id}
                    value={value}
                    aria-invalid={error || over ? true : undefined}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <textarea
                    id={id}
                    rows={rows}
                    value={value}
                    aria-invalid={error || over ? true : undefined}
                    onChange={(event) => onChange(event.target.value)}
                    className={fieldClass}
                />
            )}
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <InputError
                className="font-semibold text-destructive"
                message={error}
            />
        </div>
    );
}

/** Title-and-text items: the four services (fixed) or the benefits (one to five). */
function ItemList({
    name,
    items,
    errors,
    fixed,
    min = 1,
    max,
    titleMax,
    textMax,
    noun,
    onChange,
}: {
    name: string;
    items: Item[];
    errors: Errors;
    fixed?: boolean;
    min?: number;
    max: number;
    titleMax: number;
    textMax: number;
    noun: string;
    onChange: (items: Item[]) => void;
}) {
    const set = (index: number, field: keyof Item, value: string) =>
        onChange(
            items.map((item, i) =>
                i === index ? { ...item, [field]: value } : item,
            ),
        );

    return (
        <div className="grid gap-4">
            <ol className="grid gap-4 @3xl:grid-cols-2">
                {items.map((item, i) => (
                    <li
                        key={i}
                        className="grid gap-4 rounded-control border border-border p-4"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <p className="text-sm font-semibold text-muted-foreground">
                                {noun} {i + 1}
                            </p>
                            {!fixed && items.length > min && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        onChange(
                                            items.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    <X />
                                    Remove
                                </Button>
                            )}
                        </div>
                        <TextBox
                            id={`${name}-${i}-title`}
                            label="Name"
                            rows={1}
                            value={item.title}
                            max={titleMax}
                            error={errors[`${name}.${i}.title`]}
                            onChange={(value) => set(i, 'title', value)}
                        />
                        <TextBox
                            id={`${name}-${i}-text`}
                            label="Text"
                            value={item.text}
                            max={textMax}
                            error={errors[`${name}.${i}.text`]}
                            onChange={(value) => set(i, 'text', value)}
                        />
                    </li>
                ))}
            </ol>
            {!fixed && items.length < max && (
                <Button
                    type="button"
                    variant="outline"
                    className="justify-self-start"
                    onClick={() =>
                        onChange([...items, { title: '', text: '' }])
                    }
                >
                    <Plus />
                    Add a {noun.toLowerCase()}
                </Button>
            )}
            <InputError
                className="font-semibold text-destructive"
                message={errors[name]}
            />
        </div>
    );
}

/**
 * One section of the home page in its own card and form: saving it puts
 * just this section live and adds it to the change history.
 */
function SectionForm({
    section,
    sitePath,
    onDirtyChange,
}: {
    section: SectionData;
    sitePath: string;
    onDirtyChange: (key: string, dirty: boolean) => void;
}) {
    const form = useForm<Values>(section.values);
    const { data, setData, processing } = form;
    const errors = form.errors as Errors;
    // Only the plain-text fields go through here; lists have their own editors.
    const text = (field: string): string => {
        const value = data[field];

        return typeof value === 'string' ? value : '';
    };
    const anchor = ANCHORS[section.key] ?? '';

    useEffect(() => {
        onDirtyChange(section.key, form.isDirty);
    }, [form.isDirty, section.key, onDirtyChange]);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.put(update.url(section.key), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    // Built only for this card's section: the others' fields are not in its data.
    const fieldsFor = (key: string): ReactNode => {
        switch (key) {
            case 'home.hero':
                return (
                    <TextBox
                        id="hero-intro"
                        label="Opening paragraph"
                        value={text('intro')}
                        max={400}
                        rows={4}
                        error={errors.intro}
                        onChange={(value) => setData('intro', value)}
                    />
                );
            case 'home.services':
                return (
                    <>
                        <TextBox
                            id="services-intro"
                            label="Introduction"
                            value={text('intro')}
                            max={400}
                            error={errors.intro}
                            onChange={(value) => setData('intro', value)}
                        />
                        <ItemList
                            name="services"
                            noun="Service"
                            fixed
                            max={4}
                            titleMax={24}
                            textMax={200}
                            items={data.services as Item[]}
                            errors={errors}
                            onChange={(items) => setData('services', items)}
                        />
                    </>
                );
            case 'home.benefits':
                return (
                    <>
                        <TextBox
                            id="benefits-intro"
                            label="Introduction"
                            value={text('intro')}
                            max={400}
                            rows={4}
                            error={errors.intro}
                            onChange={(value) => setData('intro', value)}
                        />
                        <ItemList
                            name="benefits"
                            noun="Benefit"
                            max={5}
                            titleMax={24}
                            textMax={200}
                            items={data.benefits as Item[]}
                            errors={errors}
                            onChange={(items) => setData('benefits', items)}
                        />
                    </>
                );
            case 'home.categories':
                return (
                    <>
                        <TextBox
                            id="categories-intro"
                            label="Introduction"
                            value={text('intro')}
                            max={500}
                            rows={4}
                            error={errors.intro}
                            onChange={(value) => setData('intro', value)}
                        />
                        <TextBox
                            id="categories-institutional"
                            label="Institutional Members line"
                            value={text('institutional')}
                            max={200}
                            rows={2}
                            error={errors.institutional}
                            onChange={(value) =>
                                setData('institutional', value)
                            }
                        />
                    </>
                );
            case 'home.join':
                return (
                    <TextBox
                        id="join-headline"
                        label="Headline"
                        value={text('headline')}
                        max={100}
                        rows={2}
                        error={errors.headline}
                        onChange={(value) => setData('headline', value)}
                    />
                );
            case 'home.about':
                return (
                    <>
                        <TextBox
                            id="about-intro"
                            label="Introduction"
                            value={text('intro')}
                            max={800}
                            rows={6}
                            error={errors.intro}
                            onChange={(value) => setData('intro', value)}
                        />
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-semibold">
                                Core values
                            </legend>
                            <div className="flex flex-wrap gap-2">
                                {(data.values as string[]).map((value, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center gap-1"
                                    >
                                        <Input
                                            aria-label={`Core value ${i + 1}`}
                                            value={value}
                                            className="w-40"
                                            onChange={(event) =>
                                                setData(
                                                    'values',
                                                    (
                                                        data.values as string[]
                                                    ).map((v, j) =>
                                                        j === i
                                                            ? event.target.value
                                                            : v,
                                                    ),
                                                )
                                            }
                                        />
                                        {(data.values as string[]).length >
                                            1 && (
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Remove ${value || `core value ${i + 1}`}`}
                                                onClick={() =>
                                                    setData(
                                                        'values',
                                                        (
                                                            data.values as string[]
                                                        ).filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <X />
                                            </Button>
                                        )}
                                    </div>
                                ))}
                                {(data.values as string[]).length < 4 && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            setData('values', [
                                                ...(data.values as string[]),
                                                '',
                                            ])
                                        }
                                    >
                                        <Plus />
                                        Add a value
                                    </Button>
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                One word each, up to four. The page adds the
                                full stop.
                            </p>
                            <InputError
                                className="font-semibold text-destructive"
                                message={
                                    errors.values ??
                                    Object.entries(errors).find(([k]) =>
                                        k.startsWith('values.'),
                                    )?.[1]
                                }
                            />
                        </fieldset>
                        <div className="grid gap-6 @3xl:grid-cols-2">
                            <TextBox
                                id="about-vision"
                                label="Vision"
                                value={text('vision')}
                                max={200}
                                error={errors.vision}
                                onChange={(value) => setData('vision', value)}
                            />
                            <TextBox
                                id="about-mission"
                                label="Mission"
                                value={text('mission')}
                                max={300}
                                error={errors.mission}
                                onChange={(value) => setData('mission', value)}
                            />
                        </div>
                        <TextBox
                            id="about-recognition"
                            label="Registration line"
                            value={text('recognition')}
                            max={400}
                            rows={3}
                            error={errors.recognition}
                            onChange={(value) => setData('recognition', value)}
                        />
                    </>
                );
            case 'knowledge-base.intro':
                return (
                    <>
                        <TextBox
                            id="kb-intro"
                            label="Introduction"
                            value={text('intro')}
                            max={300}
                            rows={3}
                            error={errors.intro}
                            onChange={(value) => setData('intro', value)}
                        />
                        <KnowledgeBaseHeaderPreview intro={text('intro')} />
                    </>
                );
            default:
                // Every page's search title and description share one form.
                return key.endsWith('.search') ? (
                    <>
                        <TextBox
                            id={`${key}-title`}
                            label="Search title"
                            rows={1}
                            value={text('title')}
                            max={60}
                            error={errors.title}
                            hint="The whole title, as it shows in search results and on the browser tab."
                            onChange={(value) => setData('title', value)}
                        />
                        <TextBox
                            id={`${key}-description`}
                            label="Search description"
                            value={text('description')}
                            max={160}
                            rows={3}
                            error={errors.description}
                            onChange={(value) => setData('description', value)}
                        />
                        {/* Roughly how a search result will look. */}
                        <div
                            aria-hidden
                            className="rounded-control border border-border bg-muted/40 p-4"
                        >
                            <p className="text-xs text-muted-foreground">
                                oasisresearchcommunity.org
                                {sitePath === '/' ? '' : sitePath}
                            </p>
                            <p className="mt-1 truncate text-lg leading-snug text-blue-800 dark:text-blue-300">
                                {text('title') || 'Search title'}
                            </p>
                            <p className="mt-1 line-clamp-2 text-sm text-muted-foreground">
                                {text('description') || 'Search description'}
                            </p>
                        </div>
                    </>
                ) : null;
        }
    };

    return (
        <form
            id={section.key.replace('.', '-')}
            onSubmit={submit}
            noValidate
            className="@container scroll-mt-6 rounded-card border border-border bg-background p-6 md:p-8"
        >
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                {/* The same drawing as in the page map, so the form and the page section connect. */}
                <div className="flex min-w-0 items-start gap-4">
                    <SectionThumb
                        sectionKey={section.key}
                        className="mt-1 hidden h-12 w-20 shrink-0 sm:block"
                    />
                    <div className="min-w-0">
                        <h2 className="text-heading03 font-semibold">
                            {section.label}
                        </h2>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            {section.hint}
                        </p>
                    </div>
                </div>
                <a
                    href={`${sitePath}${anchor}`}
                    target="_blank"
                    rel="noreferrer"
                    className="inline-flex items-center gap-1.5 text-sm font-semibold underline decoration-border underline-offset-4 hover:decoration-current"
                >
                    See it on the site
                    <ExternalLink className="size-3.5" />
                </a>
            </div>

            {/* minmax(0, 1fr): long unbroken text (a search title preview) cannot push the boxes past the card. */}
            <div className="mt-6 grid grid-cols-[minmax(0,1fr)] gap-6">
                {fieldsFor(section.key)}
            </div>

            {/* Quiet until something changes; then the save stands out with a crimson "not saved" mark. */}
            <div
                className={cn(
                    'mt-6 flex flex-wrap items-center gap-3 border-t pt-5 transition-colors',
                    form.isDirty ? 'border-brand-crimson/40' : 'border-border',
                )}
            >
                <Button
                    type="submit"
                    variant={form.isDirty ? 'default' : 'outline'}
                    disabled={processing || !form.isDirty}
                >
                    {processing ? 'Saving' : `Save ${section.label}`}
                </Button>
                <p className="flex items-center gap-2 text-sm text-muted-foreground">
                    {form.isDirty && !processing ? (
                        <>
                            <span
                                aria-hidden
                                className="size-2 rounded-full bg-brand-crimson"
                            />
                            Not saved yet
                        </>
                    ) : (
                        !processing && 'No changes'
                    )}
                </p>
            </div>
        </form>
    );
}

/**
 * One public page's words, section by section (the Home page, the
 * Knowledge Base page). Editors and admins both use it; each section saves
 * on its own and goes live at once.
 */
export function WebsiteSectionsPage({
    sections,
    title,
    description,
    what,
    sitePath,
    note,
}: {
    sections: SectionData[];
    title: string;
    description: string;
    /** As in "Your changes to the home page have not been saved". */
    what: string;
    /** The public page's address, for "See it on the site". */
    sitePath: string;
    /** A line under the section list pointing to related pages. */
    note: string;
}) {
    const [dirty, setDirty] = useState<Record<string, boolean>>({});
    const onDirtyChange = useCallback(
        (key: string, isDirty: boolean) =>
            setDirty((current) =>
                current[key] === isDirty
                    ? current
                    : { ...current, [key]: isDirty },
            ),
        [],
    );
    const leaveDialog = useUnsavedChanges(
        Object.values(dirty).some(Boolean),
        what,
    );

    // The section in view, marked in the page map.
    const [current, setCurrent] = useState(sections[0]?.key ?? '');
    useEffect(() => {
        const cards = sections
            .map((section) =>
                document.getElementById(section.key.replace('.', '-')),
            )
            .filter((card): card is HTMLElement => card !== null);
        const observer = new IntersectionObserver(
            (entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort(
                        (a, b) =>
                            a.boundingClientRect.top - b.boundingClientRect.top,
                    )[0];

                const key = sections.find(
                    (section) =>
                        section.key.replace('.', '-') === visible?.target.id,
                )?.key;

                if (key) {
                    setCurrent(key);
                }
            },
            { rootMargin: '-15% 0px -70% 0px' },
        );
        cards.forEach((card) => observer.observe(card));

        return () => observer.disconnect();
    }, [sections]);

    return (
        <>
            <Head title={title} />
            {leaveDialog}
            <div className="px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading title={title} description={description} />

                <div className="flex flex-col gap-8 xl:flex-row xl:items-start">
                    {/*
                        The page map: each section drawn small in the site's colours, in page order.
                        A strip across the top on narrower screens; beside the cards, in view, on wide ones.
                    */}
                    <nav
                        aria-label={`${title} sections`}
                        className="min-w-0 rounded-card border border-border bg-background p-3 xl:sticky xl:top-6 xl:max-h-[calc(100svh-3rem)] xl:w-60 xl:shrink-0 xl:overflow-y-auto xl:overscroll-contain xl:p-4"
                    >
                        <p className="hidden px-1 pb-3 text-sm font-semibold xl:block">
                            The page, top to bottom
                        </p>
                        <ol className="flex gap-3 overflow-x-auto pb-1 xl:grid xl:gap-2 xl:overflow-visible xl:pb-0">
                            {sections.map((section) => {
                                const isCurrent = current === section.key;
                                const outside = section.key.endsWith('.search');

                                return (
                                    <li
                                        key={section.key}
                                        className={cn(
                                            'shrink-0',
                                            outside &&
                                                'xl:mt-2 xl:border-t xl:border-border xl:pt-3',
                                        )}
                                    >
                                        {outside && (
                                            <p className="hidden px-1 pb-2 text-xs font-semibold text-muted-foreground xl:block">
                                                Outside the page
                                            </p>
                                        )}
                                        <a
                                            href={`#${section.key.replace('.', '-')}`}
                                            aria-current={
                                                isCurrent
                                                    ? 'location'
                                                    : undefined
                                            }
                                            className={cn(
                                                'group relative flex w-28 flex-col gap-1.5 rounded-control p-1.5 transition-colors xl:w-auto',
                                                'hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                                isCurrent && 'bg-accent',
                                            )}
                                        >
                                            {isCurrent && (
                                                <span
                                                    aria-hidden
                                                    className="absolute inset-y-2 -left-1 hidden w-1 rounded-full bg-brand-crimson xl:block"
                                                />
                                            )}
                                            <span className="relative">
                                                <SectionThumb
                                                    sectionKey={section.key}
                                                    className={cn(
                                                        'w-full transition-shadow',
                                                        THUMB_HEIGHT[
                                                            section.key
                                                        ] ?? 'h-11',
                                                        isCurrent &&
                                                            'ring-2 ring-brand-navy dark:ring-brand-on-dark',
                                                    )}
                                                />
                                                {dirty[section.key] && (
                                                    <span
                                                        title="Not saved yet"
                                                        className="absolute -top-1 -right-1 size-3 rounded-full bg-brand-crimson ring-2 ring-background"
                                                    />
                                                )}
                                            </span>
                                            <span
                                                className={cn(
                                                    'text-xs leading-snug',
                                                    isCurrent
                                                        ? 'font-semibold'
                                                        : 'text-muted-foreground group-hover:text-foreground',
                                                )}
                                            >
                                                {section.label}
                                                {dirty[section.key] && (
                                                    <span className="sr-only">
                                                        {' '}
                                                        (not saved yet)
                                                    </span>
                                                )}
                                            </span>
                                        </a>
                                    </li>
                                );
                            })}
                        </ol>
                        <p className="mt-3 hidden border-t border-border px-1 pt-3 text-sm text-muted-foreground xl:block">
                            {note} Every save is in the{' '}
                            <Link
                                href={history()}
                                className="font-semibold text-foreground underline underline-offset-4"
                            >
                                change history
                            </Link>
                            .
                        </p>
                    </nav>

                    <div className="grid min-w-0 flex-1 gap-6">
                        {sections.map((section) => (
                            <SectionForm
                                key={section.key}
                                section={section}
                                sitePath={sitePath}
                                onDirtyChange={onDirtyChange}
                            />
                        ))}
                    </div>
                </div>
            </div>
        </>
    );
}
