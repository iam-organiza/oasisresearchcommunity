import { Head, useForm } from '@inertiajs/react';
import { EyeOff, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Checkbox, Field, fieldClass } from '@/components/membership/form-bits';
import { PublicationsEditor } from '@/components/membership/publications-editor';
import { StepGroup } from '@/components/membership/steps';
import type { Publication } from '@/components/membership/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { profile as profileRoute } from '@/routes/membership';
import { update } from '@/routes/membership/profile';

type Profile = {
    institution: string;
    department: string;
    position: string;
    areas: string;
    orcid: string;
    bio: string;
    listed: boolean;
    show_details: boolean;
    publications: Publication[];
};

type Member = { name: string; grade: string; chapter: string | null };

type Limits = { areas: number; bio: number; publications: number };

const splitAreas = (value: string) =>
    value
        .split(/[,;\n]+/)
        .map((area) => area.trim())
        .filter((area) => area !== '');

/**
 * What other signed-in current members will see in the directory, drawn
 * from the form as they type: nothing, the name line, or the full entry.
 */
function DirectoryPreview({ data, member }: { data: Profile; member: Member }) {
    const areas = splitAreas(data.areas);
    const work = [data.position, data.department, data.institution]
        .map((part) => part.trim())
        .filter(Boolean)
        .join(', ');

    return (
        <section
            aria-labelledby="preview-heading"
            className="grid gap-4 rounded-card border border-border bg-background p-6"
        >
            <div>
                <h2 id="preview-heading" className="font-semibold">
                    How other members see you
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    In the member directory, which only signed-in current
                    members can open.
                </p>
            </div>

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
                        {member.grade}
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
                            {(data.orcid.trim() ||
                                data.publications.length > 0) && (
                                <p className="text-muted-foreground">
                                    {[
                                        data.orcid.trim() && 'ORCID',
                                        data.publications.length > 0 &&
                                            `${data.publications.length} ${data.publications.length === 1 ? 'publication' : 'publications'}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' and ')}{' '}
                                    on their page
                                </p>
                            )}
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}

export default function ResearchProfile({
    profile,
    member,
    limits,
}: {
    profile: Profile;
    member: Member;
    limits: Limits;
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
            // Save is at the foot of a long form: take them to the first answer to fix.
            onError: (found) => {
                const first = Object.keys(found)[0] ?? '';
                const publication = first.match(/^publications\.(\d+)\.(\w+)$/);
                const id = publication
                    ? `pub-${publication[2]}-${publication[1]}`
                    : first;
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

                        <StepGroup
                            as="fieldset"
                            title="The member directory"
                            description="Only signed-in current members can open the directory. It is never public."
                        >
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
                                        }))
                                    }
                                >
                                    List me in the member directory: my name,
                                    grade and chapter.
                                </Checkbox>
                                {data.listed && (
                                    <Checkbox
                                        id="show_details"
                                        checked={data.show_details}
                                        onChange={(checked) =>
                                            setData('show_details', checked)
                                        }
                                    >
                                        Also show my work, research areas, ORCID
                                        iD, bio and publications.
                                    </Checkbox>
                                )}
                            </div>
                        </StepGroup>

                        <div className="flex flex-wrap items-center gap-4 border-t border-border pt-6">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Save profile
                            </Button>
                            {form.recentlySuccessful && (
                                <p
                                    role="status"
                                    className="text-sm text-muted-foreground"
                                >
                                    Saved.
                                </p>
                            )}
                        </div>
                    </form>

                    <aside className="grid gap-6 @4xl:sticky @4xl:top-6">
                        <DirectoryPreview data={data} member={member} />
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
