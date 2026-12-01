import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Download,
    EyeOff,
    FileText,
    Trash2,
    Upload,
    Users,
} from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import {
    Checkbox,
    Field,
    FieldError,
    fieldClass,
} from '@/components/membership/form-bits';
import { LockedHint } from '@/components/membership/locked';
import { PublicationsEditor } from '@/components/membership/publications-editor';
import { StepGroup } from '@/components/membership/steps';
import type { Publication } from '@/components/membership/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { profile as profileRoute } from '@/routes/membership';
import { update } from '@/routes/membership/profile';
import {
    copy as copyCv,
    destroy as destroyCv,
    store as storeCv,
} from '@/routes/membership/profile/cv';

type Profile = {
    institution: string;
    department: string;
    position: string;
    areas: string;
    orcid: string;
    links: Record<LinkKey, string>;
    bio: string;
    listed: boolean;
    show_details: boolean;
    share_cv: boolean;
    publications: Publication[];
};

type LinkKey = 'scholar' | 'researchgate' | 'linkedin' | 'website';

type Cv = { name: string; size: number; uploaded: string; url: string };

type Member = { name: string; grade: string | null; chapter: string | null };

type Limits = {
    areas: number;
    bio: number;
    publications: number;
    cv_megabytes: number;
};

const linkHints: Record<LinkKey, string> = {
    scholar: 'https://scholar.google.com/citations?user=…',
    researchgate: 'https://www.researchgate.net/profile/…',
    linkedin: 'https://www.linkedin.com/in/…',
    website: 'https://',
};

const megabytes = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

const splitAreas = (value: string) =>
    value
        .split(/[,;\n]+/)
        .map((area) => area.trim())
        .filter((area) => area !== '');

/**
 * What other signed-in current members will see in the directory, drawn
 * from the form as they type: nothing, the name line, or the full entry.
 */
function DirectoryPreview({
    data,
    member,
    hasCv,
}: {
    data: Profile;
    member: Member;
    hasCv: boolean;
}) {
    const areas = splitAreas(data.areas);
    const linkCount = Object.values(data.links).filter(
        (link) => link.trim() !== '',
    ).length;
    const extras = [
        data.orcid.trim() && 'ORCID iD',
        linkCount > 0 && `${linkCount} ${linkCount === 1 ? 'link' : 'links'}`,
        data.publications.length > 0 &&
            `${data.publications.length} ${data.publications.length === 1 ? 'publication' : 'publications'}`,
        hasCv && data.share_cv && 'CV to download',
    ].filter((part): part is string => Boolean(part));
    const work = [data.position, data.department, data.institution]
        .map((part) => part.trim())
        .filter(Boolean)
        .join(', ');

    return (
        <div className="grid gap-4">
            {!data.listed ? (
                <p className="flex items-start gap-3 rounded-control bg-muted p-4 text-sm">
                    <EyeOff className="mt-0.5 size-4 shrink-0" aria-hidden />
                    You are not listed. Other members won&rsquo;t find you in
                    the directory.
                </p>
            ) : (
                <div
                    className={cn(
                        'relative overflow-clip rounded-control border border-brand-line bg-brand-paper p-5',
                        'dark:border-white/10 dark:bg-brand-night-raised',
                    )}
                >
                    <span
                        aria-hidden
                        className="absolute inset-y-0 left-0 w-1 bg-brand-crimson-strong dark:bg-brand-crimson"
                    />
                    <p className="font-display text-lg leading-snug font-bold text-balance">
                        {member.name}
                    </p>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        {member.grade ?? 'Your grade'}
                        {member.chapter && `, ${member.chapter} chapter`}
                    </p>
                    {data.show_details && (
                        <div className="mt-4 grid gap-3 border-t border-brand-line pt-4 text-sm dark:border-white/10">
                            {work && <p>{work}</p>}
                            {areas.length > 0 && (
                                <ul
                                    aria-label="Research areas"
                                    className="flex flex-wrap gap-1.5"
                                >
                                    {areas.map((area) => (
                                        <li
                                            key={area}
                                            className="rounded-full bg-background px-2.5 py-0.5 text-xs font-medium ring-1 ring-brand-line ring-inset dark:bg-white/10 dark:ring-white/10"
                                        >
                                            {area}
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {data.bio.trim() && (
                                <p className="line-clamp-4 text-muted-foreground">
                                    {data.bio.trim()}
                                </p>
                            )}
                            {extras.length > 0 && (
                                <p className="text-muted-foreground">
                                    {extras.join(', ')} on your entry
                                </p>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

/**
 * Their CV: upload, replace, take the one from their application, download
 * or remove. Each saves at once, apart from the profile form.
 */
function CvBlock({
    cv,
    applicationCv,
    maxMegabytes,
}: {
    cv: Cv | null;
    applicationCv: boolean;
    maxMegabytes: number;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const { confirm, dialog } = useConfirm();
    const error = usePage<{ errors: Record<string, string> }>().props.errors.cv;
    // Keeps any unsaved edits in the profile form while the CV saves.
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const upload = (file: File | undefined) => {
        if (file) {
            router.post(
                storeCv.url(),
                { cv: file },
                { ...options, forceFormData: true },
            );
        }
        if (input.current) {
            input.current.value = '';
        }
    };
    const remove = async () => {
        if (
            await confirm({
                title: 'Remove your CV?',
                description:
                    'It is deleted from the site, and other members can no longer download it.',
                confirmLabel: 'Remove CV',
                tone: 'danger',
            })
        ) {
            router.delete(destroyCv.url(), options);
        }
    };

    return (
        <div className="grid gap-4">
            <p className="text-sm text-muted-foreground">
                PDF, up to {maxMegabytes} MB. If you share it below, other
                members can read it, so take out your phone number, home address
                and date of birth first.
            </p>
            {cv && (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-control border border-border p-4">
                    <FileText
                        className="size-5 shrink-0 text-muted-foreground"
                        aria-hidden
                    />
                    <div className="min-w-48 flex-1">
                        <p className="truncate font-medium">{cv.name}</p>
                        <p className="text-sm text-muted-foreground">
                            {megabytes(cv.size)}, added {cv.uploaded}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            {/* A file download, so a plain link. */}
                            <a href={cv.url}>
                                <Download />
                                Download
                            </a>
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={busy}
                            onClick={remove}
                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                        >
                            <Trash2 />
                            Remove
                        </Button>
                    </div>
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                <input
                    ref={input}
                    id="cv"
                    type="file"
                    accept="application/pdf,.pdf"
                    className="sr-only"
                    tabIndex={-1}
                    aria-hidden
                    onChange={(e) => upload(e.target.files?.[0])}
                />
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={() => input.current?.click()}
                >
                    {busy ? <Spinner /> : <Upload />}
                    {cv ? 'Replace your CV' : 'Upload your CV'}
                </Button>
                {!cv && applicationCv && (
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={busy}
                        onClick={() => router.post(copyCv.url(), {}, options)}
                    >
                        Use the CV from my application
                    </Button>
                )}
            </div>
            <FieldError message={error} />
            {dialog}
        </div>
    );
}

export default function ResearchProfile({
    profile,
    cv,
    application_cv: applicationCv,
    link_labels: linkLabels,
    member,
    limits,
    can_add_cv: canAddCv,
    is_current: isCurrent,
}: {
    profile: Profile;
    cv: Cv | null;
    application_cv: boolean;
    link_labels: Record<LinkKey, string>;
    member: Member;
    limits: Limits;
    /** On the register: a CV can be kept on the profile. */
    can_add_cv: boolean;
    /** A current member: the directory choices take effect now. */
    is_current: boolean;
}) {
    const form = useForm<Profile>(profile);
    const { data, setData, errors, processing } = form;
    const errorFor = (key: string) =>
        (errors as Record<string, string | undefined>)[key];
    const bioLeft = limits.bio - data.bio.length;

    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url(), {
            preserveScroll: true,
            // The form is long: take them to the first answer to fix.
            onError: (found) => {
                const first = Object.keys(found)[0] ?? '';
                const publication = first.match(/^publications\.(\d+)\.(\w+)$/);
                const id = publication
                    ? `pub-${publication[2]}-${publication[1]}`
                    : first.replace('.', '-');
                document.getElementById(id)?.focus();
            },
        });
    };

    return (
        <>
            <Head title="Research profile" />
            <div className="@container w-full max-w-7xl px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Research profile"
                    description="Your work, research and publications, and what other members can see of them."
                />

                <div className="grid items-start gap-10 @4xl:grid-cols-[minmax(0,1fr)_20rem] @6xl:grid-cols-[minmax(0,1fr)_23rem]">
                    <form onSubmit={save} noValidate className="grid gap-12">
                        <StepGroup title="Your work">
                            <div className="grid gap-6 @xl:grid-cols-2">
                                <Field
                                    id="position"
                                    label="Current role or rank"
                                    error={errors.position}
                                >
                                    <Input
                                        id="position"
                                        value={data.position}
                                        onChange={(e) =>
                                            setData('position', e.target.value)
                                        }
                                        aria-invalid={!!errors.position}
                                    />
                                </Field>
                                <Field
                                    id="institution"
                                    label="Institution or organisation"
                                    error={errors.institution}
                                >
                                    <Input
                                        id="institution"
                                        value={data.institution}
                                        onChange={(e) =>
                                            setData(
                                                'institution',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={!!errors.institution}
                                    />
                                </Field>
                                <Field
                                    id="department"
                                    label="Department or unit"
                                    error={errors.department}
                                    optional
                                >
                                    <Input
                                        id="department"
                                        value={data.department}
                                        onChange={(e) =>
                                            setData(
                                                'department',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </StepGroup>

                        <StepGroup title="Your research">
                            <div className="grid gap-6">
                                <Field
                                    id="areas"
                                    label="Research areas"
                                    hint={`Separate them with commas, up to ${limits.areas}. For example: maternal health, survey methods, agricultural economics.`}
                                    error={errors.areas}
                                    optional
                                >
                                    <Input
                                        id="areas"
                                        value={data.areas}
                                        onChange={(e) =>
                                            setData('areas', e.target.value)
                                        }
                                        aria-invalid={!!errors.areas}
                                    />
                                </Field>
                                <Field
                                    id="orcid"
                                    label="ORCID iD"
                                    hint="Your 16-character iD, or your orcid.org address."
                                    error={errors.orcid}
                                    optional
                                >
                                    <Input
                                        id="orcid"
                                        value={data.orcid}
                                        placeholder="0000-0000-0000-0000"
                                        autoComplete="off"
                                        spellCheck={false}
                                        className="max-w-xs"
                                        onChange={(e) =>
                                            setData('orcid', e.target.value)
                                        }
                                        aria-invalid={!!errors.orcid}
                                    />
                                </Field>
                                <Field
                                    id="bio"
                                    label="Short bio"
                                    hint={
                                        bioLeft >= 0
                                            ? `${bioLeft} characters left.`
                                            : `${-bioLeft} characters too many.`
                                    }
                                    error={errors.bio}
                                    optional
                                >
                                    <textarea
                                        id="bio"
                                        rows={5}
                                        value={data.bio}
                                        onChange={(e) =>
                                            setData('bio', e.target.value)
                                        }
                                        aria-invalid={
                                            !!errors.bio || bioLeft < 0
                                        }
                                        className={fieldClass}
                                    />
                                </Field>
                            </div>
                        </StepGroup>

                        <StepGroup
                            title="Links"
                            description="Where else your work is. Each is optional."
                        >
                            <div className="grid gap-6 @xl:grid-cols-2">
                                {(Object.keys(linkLabels) as LinkKey[]).map(
                                    (key) => (
                                        <Field
                                            key={key}
                                            id={`links-${key}`}
                                            label={linkLabels[key]}
                                            error={errorFor(`links.${key}`)}
                                            optional
                                        >
                                            <Input
                                                id={`links-${key}`}
                                                type="url"
                                                inputMode="url"
                                                placeholder={linkHints[key]}
                                                value={data.links[key]}
                                                onChange={(e) =>
                                                    setData('links', {
                                                        ...data.links,
                                                        [key]: e.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!errorFor(`links.${key}`)
                                                }
                                            />
                                        </Field>
                                    ),
                                )}
                            </div>
                        </StepGroup>

                        <StepGroup title="Your CV">
                            {canAddCv ? (
                                <CvBlock
                                    cv={cv}
                                    applicationCv={applicationCv}
                                    maxMegabytes={limits.cv_megabytes}
                                />
                            ) : (
                                <LockedHint>
                                    You can add a CV here once you are on the
                                    register. Until then, the CV in your
                                    application is the one the Registrar sees.
                                </LockedHint>
                            )}
                        </StepGroup>

                        <StepGroup
                            as="fieldset"
                            title="Publications"
                            description="Journal articles, books, ebooks and book chapters, with a link or DOI address where there is one."
                        >
                            <PublicationsEditor
                                publications={data.publications}
                                onChange={(list) =>
                                    setData('publications', list)
                                }
                                errorFor={errorFor}
                                max={limits.publications}
                            />
                        </StepGroup>

                        {/* Sticks to the bottom of the screen while the form is in view, so saving is always at hand. */}
                        <div className="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border bg-background/95 px-4 py-3 backdrop-blur supports-[backdrop-filter]:bg-background/80 md:-mx-0 md:rounded-t-card md:px-5">
                            <p
                                role="status"
                                className="min-w-0 flex-1 text-sm text-muted-foreground"
                            >
                                {processing
                                    ? 'Saving…'
                                    : form.isDirty
                                      ? 'You have unsaved changes.'
                                      : form.recentlySuccessful
                                        ? 'Saved.'
                                        : 'All changes saved.'}
                            </p>
                            <Button
                                type="submit"
                                disabled={processing}
                                variant={form.isDirty ? 'default' : 'outline'}
                            >
                                {processing && <Spinner />}
                                Save profile
                            </Button>
                        </div>
                    </form>

                    <aside className="-order-1 grid gap-4 @4xl:sticky @4xl:top-6 @4xl:order-none @4xl:max-h-[calc(100dvh-3rem)] @4xl:overflow-y-auto">
                        <section
                            aria-labelledby="visibility-heading"
                            className="grid gap-5 rounded-card border border-border bg-background p-6"
                        >
                            <div>
                                <h2
                                    id="visibility-heading"
                                    className="font-semibold"
                                >
                                    Who sees what
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    The member directory is only for signed-in
                                    current members. It is never public.
                                </p>
                                {!isCurrent && (
                                    <div className="mt-3">
                                        <LockedHint>
                                            Your choices are saved now and take
                                            effect once your membership starts.
                                            Until then nobody sees your profile.
                                        </LockedHint>
                                    </div>
                                )}
                            </div>
                            <fieldset>
                                <legend className="sr-only">
                                    Your directory choices
                                </legend>
                                <div className="grid gap-2">
                                    <Checkbox
                                        id="listed"
                                        checked={data.listed}
                                        onChange={(checked) =>
                                            form.setData((current) => ({
                                                ...current,
                                                listed: checked,
                                                show_details: checked
                                                    ? current.show_details
                                                    : false,
                                                share_cv: checked
                                                    ? current.share_cv
                                                    : false,
                                            }))
                                        }
                                    >
                                        List me in the member directory: my
                                        name, grade and chapter.
                                    </Checkbox>
                                    {data.listed && (
                                        <Checkbox
                                            id="show_details"
                                            checked={data.show_details}
                                            onChange={(checked) =>
                                                form.setData((current) => ({
                                                    ...current,
                                                    show_details: checked,
                                                    share_cv: checked
                                                        ? current.share_cv
                                                        : false,
                                                }))
                                            }
                                        >
                                            Also show my work, research areas,
                                            ORCID iD, links, bio and
                                            publications.
                                        </Checkbox>
                                    )}
                                    {data.listed &&
                                        data.show_details &&
                                        (cv ? (
                                            <Checkbox
                                                id="share_cv"
                                                checked={data.share_cv}
                                                onChange={(checked) =>
                                                    setData('share_cv', checked)
                                                }
                                            >
                                                Let other current members
                                                download my CV. Only signed-in
                                                current members can, from your
                                                directory entry. It is never
                                                public. You can untick this or
                                                remove your CV at any time.
                                            </Checkbox>
                                        ) : (
                                            <p className="px-1 text-sm text-muted-foreground">
                                                Upload a CV in &ldquo;Your
                                                CV&rdquo; to let other members
                                                download it.
                                            </p>
                                        ))}
                                </div>
                            </fieldset>
                            <div className="hidden border-t border-border pt-5 @4xl:block">
                                <p className="mb-3 text-sm font-semibold">
                                    How other members see you
                                </p>
                                <DirectoryPreview
                                    data={data}
                                    member={member}
                                    hasCv={cv !== null}
                                />
                            </div>
                            {/* On narrow screens the preview folds away, so the form isn't pushed far down. */}
                            <details className="group border-t border-border pt-4 @4xl:hidden">
                                <summary className="cursor-pointer text-sm font-semibold underline-offset-4 hover:underline">
                                    How other members see you
                                </summary>
                                <div className="mt-3">
                                    <DirectoryPreview
                                        data={data}
                                        member={member}
                                        hasCv={cv !== null}
                                    />
                                </div>
                            </details>
                        </section>
                        <p className="flex items-start gap-3 px-1 text-sm text-muted-foreground">
                            <Users
                                className="mt-0.5 size-4 shrink-0"
                                aria-hidden
                            />
                            Your email address and phone number are never shown
                            to other members.
                        </p>
                    </aside>
                </div>
            </div>
        </>
    );
}

ResearchProfile.layout = {
    breadcrumbs: [{ title: 'Research profile', href: profileRoute() }],
};
