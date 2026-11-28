import { Head, Link, useForm } from '@inertiajs/react';
import { ExternalLink, Pencil, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { SectionThumb } from '@/components/section-thumb';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { history, update } from '@/routes/admin/website';

type LegalValues = { body: string; updated: string | null };
type LegalSection = {
    key: string;
    label: string;
    hint: string;
    values: LegalValues;
};

/** Where each document lives on the site. */
const PATHS: Record<string, string> = {
    'legal.terms': '/terms-conditions',
    'legal.privacy': '/privacy-policy',
};

/**
 * The document as the site lays it out: clause headings (h3) numbered into a
 * contents column beside the text. The headings get anchors so the contents
 * links work inside the preview.
 */
function withContents(html: string): string {
    const clauses: string[] = [];
    const body = html.replace(/<h3>([\s\S]*?)<\/h3>/g, (_, heading: string) => {
        clauses.push(heading.replace(/<[^>]+>/g, ''));

        return `<h3 id="clause-${clauses.length}">${heading}</h3>`;
    });

    if (clauses.length === 0) {
        return `<div class="article-body">${body}</div>`;
    }

    const contents = clauses
        .map(
            (title, i) =>
                `<li><a href="#clause-${i + 1}" style="display:block;padding:.5rem 0;border-top:1px solid var(--color-brand-line);font-weight:600;color:inherit;text-decoration:none">${title}</a></li>`,
        )
        .join('');

    return `<div class="doc"><nav class="doc-contents"><p style="margin:0 0 .5rem;font-size:.75rem;font-weight:700;letter-spacing:.02em;color:var(--color-brand-crimson-strong)">Contents</p><ol style="list-style:none;margin:0;padding:0;font-size:.875rem;border-bottom:1px solid var(--color-brand-line)">${contents}</ol></nav>
<div class="article-body">${body}</div></div>`;
}

/**
 * The legal text as it will look, in a sandbox: the site's stylesheet loads
 * (same origin) but nothing in the text can run (no allow-scripts).
 */
function DocumentPreview({
    html,
    contents,
    className,
}: {
    html: string;
    contents: boolean;
    className?: string;
}) {
    const styles = useMemo(
        () =>
            [...document.querySelectorAll('link[rel="stylesheet"]')]
                .map(
                    (link) =>
                        `<link rel="stylesheet" href="${(link as HTMLLinkElement).href}">`,
                )
                .join(''),
        [],
    );
    const inner = contents
        ? withContents(html)
        : `<div class="article-body">${html}</div>`;

    return (
        <iframe
            title="Preview"
            // Same origin so the site's stylesheet loads; scripts stay blocked (no allow-scripts).
            sandbox="allow-same-origin"
            srcDoc={`<!doctype html><html><head>${styles}<style>html{scroll-behavior:smooth}body{margin:0;padding:1.25rem;background:#fff;color:#080250}.doc{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem}@media (min-width:48rem){body{padding:2rem}.doc{grid-template-columns:minmax(0,14rem) minmax(0,1fr);gap:2.5rem;align-items:start}.doc-contents{position:sticky;top:0}}</style></head><body>${inner}</body></html>`}
            className={cn(
                'w-full rounded-control border border-border bg-white',
                className,
            )}
        />
    );
}

/**
 * One legal document: read as it is on the site, then "Edit the text" opens
 * the HTML beside a live preview. Publishing asks first, as it is legal text.
 */
function LegalDocument({
    section,
    hidden,
    onDirtyChange,
}: {
    section: LegalSection;
    hidden: boolean;
    onDirtyChange: (key: string, dirty: boolean) => void;
}) {
    const form = useForm({ ...section.values, touch_updated: false });
    const { data, setData, processing } = form;
    const [editing, setEditing] = useState(false);
    const { confirm, dialog } = useConfirm();

    useEffect(() => {
        onDirtyChange(section.key, form.isDirty);
    }, [form.isDirty, section.key, onDirtyChange]);

    // After publishing, take the saved version (with its new "Last updated" date, worked out on the server),
    // so the header is right and the next publish does not send the old date back.
    const saved = section.values;
    useEffect(() => {
        const fresh = { ...saved, touch_updated: false };
        form.setDefaults(fresh);
        form.setData(fresh);
        // Only when the saved version itself changes.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [saved]);

    const submit = async (event: FormEvent) => {
        event.preventDefault();

        const yes = await confirm({
            title: `Publish the changed ${section.label}?`,
            description:
                'This is legal text. Saving puts it on the site straight away, so make sure the wording has been approved. The version there now stays in the change history.',
            confirmLabel: `Publish ${section.label}`,
            cancelLabel: 'Not yet',
        });

        if (!yes) {
            return;
        }

        form.put(update.url(section.key), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    const discard = async () => {
        if (
            form.isDirty &&
            !(await confirm({
                title: 'Discard your changes?',
                description: `Your changes to the ${section.label} have not been saved. Discarding them puts back the text as it is on the site.`,
                confirmLabel: 'Discard changes',
                cancelLabel: 'Keep editing',
                tone: 'danger',
            }))
        ) {
            return;
        }

        form.reset();
        setEditing(false);
    };

    return (
        <section
            hidden={hidden}
            aria-labelledby={`${section.key}-title`}
            className="rounded-card border border-border bg-background"
        >
            {dialog}
            {/* The document's own header: what it is, when it was last updated, where it is. */}
            <header className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 border-b border-border p-6 md:px-8">
                <div className="min-w-0">
                    <h2
                        id={`${section.key}-title`}
                        className="text-heading03 font-semibold"
                    >
                        {section.label}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {data.updated
                            ? `The page says “Last updated ${data.updated}”.`
                            : 'The page shows no “Last updated” date.'}{' '}
                        <a
                            href={PATHS[section.key]}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1 font-semibold text-foreground underline decoration-border underline-offset-4 hover:decoration-current"
                        >
                            See it on the site
                            <ExternalLink className="size-3.5" />
                        </a>
                    </p>
                </div>
                {editing ? (
                    <Button type="button" variant="outline" onClick={discard}>
                        <X />
                        {form.isDirty ? 'Discard changes' : 'Close the editor'}
                    </Button>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setEditing(true)}
                    >
                        <Pencil />
                        Edit the text
                    </Button>
                )}
            </header>

            {editing ? (
                <form
                    onSubmit={submit}
                    noValidate
                    className="@container grid gap-6 p-6 md:p-8"
                >
                    <p className="max-w-3xl text-sm text-muted-foreground">
                        Change the words between the tags. Keep &lt;h3&gt; for
                        numbered headings, &lt;p&gt; for paragraphs and
                        &lt;li&gt; for list items. The support email and address
                        follow Contact & social.
                    </p>
                    {/* The text and its result side by side on wide screens. */}
                    <div className="grid gap-6 @4xl:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label
                                htmlFor={`${section.key}-body`}
                                className="font-semibold"
                            >
                                Text, with its HTML tags
                            </Label>
                            <textarea
                                id={`${section.key}-body`}
                                value={data.body}
                                spellCheck
                                aria-invalid={
                                    form.errors.body ? true : undefined
                                }
                                onChange={(event) =>
                                    setData('body', event.target.value)
                                }
                                className="h-[65svh] min-h-96 w-full rounded-control border border-input bg-background px-3 py-2 font-mono text-xs leading-relaxed outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/20"
                            />
                            <InputError
                                className="font-semibold text-destructive"
                                message={form.errors.body}
                            />
                        </div>
                        <div className="grid content-start gap-2">
                            <p className="text-sm font-semibold">Preview</p>
                            <DocumentPreview
                                html={data.body}
                                contents={false}
                                className="h-[65svh] min-h-96"
                            />
                        </div>
                    </div>

                    <label className="-mx-2 flex min-h-10 cursor-pointer items-start gap-3 rounded-control px-2 py-2 hover:bg-accent">
                        <input
                            type="checkbox"
                            checked={data.touch_updated}
                            onChange={(event) =>
                                setData('touch_updated', event.target.checked)
                            }
                            className="mt-0.5 size-4 accent-primary"
                        />
                        <span>
                            <span className="font-semibold">
                                Set “Last updated” to today
                            </span>
                            <span className="block text-sm text-muted-foreground">
                                For a real change to the wording. Leave it
                                unticked for a small correction. Any date
                                written in the text itself is separate.
                            </span>
                        </span>
                    </label>

                    <div
                        className={cn(
                            'flex flex-wrap items-center gap-x-4 gap-y-3 border-t pt-6',
                            form.isDirty
                                ? 'border-brand-crimson/40'
                                : 'border-border',
                        )}
                    >
                        <Button
                            type="submit"
                            variant={form.isDirty ? 'default' : 'outline'}
                            disabled={processing || !form.isDirty}
                        >
                            {processing
                                ? 'Publishing'
                                : `Publish ${section.label}`}
                        </Button>
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            {form.isDirty && !processing ? (
                                <>
                                    <span
                                        aria-hidden
                                        className="size-2 rounded-full bg-brand-crimson"
                                    />
                                    Not published yet
                                </>
                            ) : (
                                !processing && 'No changes'
                            )}
                        </p>
                    </div>
                </form>
            ) : (
                // Reading first: the document as visitors read it, contents and all.
                <div className="p-4 md:p-6">
                    <DocumentPreview
                        html={data.body}
                        contents
                        className="h-[70svh] min-h-96"
                    />
                </div>
            )}
        </section>
    );
}

/**
 * Website → Legal pages (admins only): the Terms & Conditions and the
 * Privacy Policy, one at a time, read first and edited on request.
 */
export default function LegalPagesContent({
    sections,
}: {
    sections: LegalSection[];
}) {
    const [current, setCurrent] = useState(sections[0]?.key ?? '');
    const [dirty, setDirty] = useState<Record<string, boolean>>({});
    const onDirtyChange = useCallback(
        (key: string, isDirty: boolean) =>
            setDirty((was) =>
                was[key] === isDirty ? was : { ...was, [key]: isDirty },
            ),
        [],
    );
    const leaveDialog = useUnsavedChanges(
        Object.values(dirty).some(Boolean),
        'the legal pages',
    );

    return (
        <>
            <Head title="Legal pages" />
            {leaveDialog}
            <div className="px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Legal pages"
                    description="The Terms & Conditions and the Privacy Policy, as visitors read them. These are legal texts: change them only once the new wording has been approved."
                />

                {/* One document at a time; both stay loaded, so switching keeps unsaved edits. */}
                <div
                    role="tablist"
                    aria-label="Legal documents"
                    className="mb-6 flex flex-wrap gap-2"
                >
                    {sections.map((section) => {
                        const selected = section.key === current;

                        return (
                            <button
                                key={section.key}
                                type="button"
                                role="tab"
                                aria-selected={selected}
                                onClick={() => setCurrent(section.key)}
                                className={cn(
                                    'flex min-h-12 items-center gap-3 rounded-control border px-3 pr-4 text-sm font-semibold transition-colors',
                                    'focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none',
                                    selected
                                        ? 'border-brand-navy bg-background shadow-sm dark:border-brand-on-dark'
                                        : 'border-border text-muted-foreground hover:bg-accent hover:text-foreground',
                                )}
                            >
                                <SectionThumb
                                    sectionKey={section.key}
                                    className="h-8 w-11"
                                />
                                {section.label}
                                {dirty[section.key] && (
                                    <span
                                        title="Not published yet"
                                        className="size-2 rounded-full bg-brand-crimson"
                                    >
                                        <span className="sr-only">
                                            (not published yet)
                                        </span>
                                    </span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {sections.map((section) => (
                    <LegalDocument
                        key={section.key}
                        section={section}
                        hidden={section.key !== current}
                        onDirtyChange={onDirtyChange}
                    />
                ))}

                <p className="mt-6 text-sm text-muted-foreground">
                    Every published version is kept in the{' '}
                    <Link
                        href={history()}
                        className="font-semibold text-foreground underline underline-offset-4"
                    >
                        change history
                    </Link>
                    , where any earlier version or the original text can be put
                    back.
                </p>
            </div>
        </>
    );
}

LegalPagesContent.layout = {
    breadcrumbs: [{ title: 'Legal pages', href: '/admin/website/legal' }],
};
