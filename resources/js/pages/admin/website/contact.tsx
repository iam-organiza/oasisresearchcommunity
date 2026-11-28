import { Head, Link, useForm } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SocialIcon } from '@/components/social-icon';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { history, update } from '@/routes/admin/website';

const PLATFORMS = ['Facebook', 'Instagram', 'LinkedIn', 'WhatsApp'] as const;

type Contact = {
    tagline: string;
    support_email: string;
    phones: string[];
    address: string[];
    map_embed_url: string;
    social: Record<string, string>;
};

function Field({
    id,
    label,
    icon,
    hint,
    error,
    children,
}: {
    id: string;
    label: string;
    icon?: ReactNode;
    hint?: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label
                htmlFor={id}
                className="flex items-center gap-2 font-semibold"
            >
                {icon}
                {label}
            </Label>
            {children}
            {hint && <p className="text-sm text-muted-foreground">{hint}</p>}
            <InputError
                className="font-semibold text-destructive"
                message={error}
            />
        </div>
    );
}

/** As on the site, a long address may break after the "@", not in the middle of a word. */
const emailWithBreak = (email: string): ReactNode => {
    const [name, domain] = email.trim().split('@');

    if (!name) {
        return '—';
    }

    return domain === undefined ? (
        name
    ) : (
        <>
            {name}@<wbr />
            {domain}
        </>
    );
};

/** The map preview only loads a Google Maps embed, never anything else typed in. */
const mapPreviewUrl = (value: string): string | null => {
    const src = value.match(/src=["']([^"']+)["']/i)?.[1] ?? value.trim();

    try {
        const url = new URL(src.replaceAll('&amp;', '&'));

        return url.protocol === 'https:' &&
            url.hostname === 'www.google.com' &&
            url.pathname.startsWith('/maps/embed')
            ? url.toString()
            : null;
    } catch {
        return null;
    }
};

/**
 * The organisation's contact details and social links. Admins only: they
 * appear in the site's header and footer, the Contact Us section, every
 * email and receipt, and the privacy policy.
 */
export default function ContactSettings({
    sections,
}: {
    sections: { key: string; values: Contact }[];
}) {
    const values = sections[0].values;
    const form = useForm<Contact>({
        ...values,
        phones: [0, 1, 2].map((i) => values.phones[i] ?? ''),
        address: [0, 1, 2].map((i) => values.address[i] ?? ''),
    });
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const leaveDialog = useUnsavedChanges(form.isDirty, 'the contact details');
    const preview = mapPreviewUrl(data.map_embed_url);

    const setListItem = (
        field: 'phones' | 'address',
        index: number,
        value: string,
    ) =>
        setData(
            field,
            data[field].map((item, i) => (i === index ? value : item)),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(update.url('contact'), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    const shownPhones = data.phones
        .map((phone) => phone.trim())
        .filter(Boolean);
    const shownSocial = PLATFORMS.filter((name) => data.social[name]?.trim());

    return (
        <>
            <Head title="Contact & social" />
            {leaveDialog}
            <div className="px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Contact & social"
                    description="Shown in the site's header and footer, the Contact Us section, emails, receipts and the privacy policy. Saving updates them all at once."
                />

                {/* The form, and beside it (in view on wide screens) what visitors see. */}
                <div className="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(0,30rem)]">
                    <form
                        onSubmit={submit}
                        noValidate
                        className="@container grid gap-8 rounded-card border border-border bg-background p-6 md:p-8"
                    >
                        <fieldset className="grid gap-6">
                            <legend className="mb-5 text-heading03 font-semibold">
                                How to reach us
                            </legend>
                            <Field
                                id="tagline"
                                label="Tagline"
                                hint="Under the name on the home page and in the footer."
                                error={errors.tagline}
                            >
                                <Input
                                    id="tagline"
                                    value={data.tagline}
                                    maxLength={60}
                                    onChange={(event) =>
                                        setData('tagline', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="support_email"
                                label="Email address"
                                hint="Where readers, members and applicants write to. Shown on every email and receipt."
                                error={errors.support_email}
                            >
                                <Input
                                    id="support_email"
                                    type="email"
                                    value={data.support_email}
                                    onChange={(event) =>
                                        setData(
                                            'support_email',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <fieldset className="grid gap-2">
                                <legend className="mb-2 text-sm font-semibold">
                                    Phone numbers
                                </legend>
                                <div className="grid gap-3 @xl:grid-cols-3">
                                    {data.phones.map((phone, i) => (
                                        <div key={i} className="grid gap-1">
                                            <Input
                                                aria-label={`Phone number ${i + 1}`}
                                                value={phone}
                                                placeholder={
                                                    i === 0
                                                        ? '+234 703 635 6635'
                                                        : 'Optional'
                                                }
                                                onChange={(event) =>
                                                    setListItem(
                                                        'phones',
                                                        i,
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                className="font-semibold text-destructive"
                                                message={errors[`phones.${i}`]}
                                            />
                                        </div>
                                    ))}
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    Up to three, with the country code. Leave a
                                    box empty to show fewer.
                                </p>
                                <InputError
                                    className="font-semibold text-destructive"
                                    message={errors.phones}
                                />
                            </fieldset>
                        </fieldset>

                        <fieldset className="grid gap-6 border-t border-border pt-8">
                            <legend className="sr-only">Address and map</legend>
                            <p className="text-heading03 font-semibold">
                                Address and map
                            </p>
                            <div className="grid gap-6 @xl:grid-cols-3">
                                {(
                                    [
                                        ['Office', 'National Secretariat'],
                                        [
                                            'Street',
                                            'No. 11 Banjul Street, Wuse 2,',
                                        ],
                                        ['Town and country', 'Abuja, Nigeria'],
                                    ] as const
                                ).map(([label, placeholder], i) => (
                                    <Field
                                        key={label}
                                        id={`address-${i}`}
                                        label={label}
                                        error={errors[`address.${i}`]}
                                    >
                                        <Input
                                            id={`address-${i}`}
                                            value={data.address[i]}
                                            placeholder={placeholder}
                                            onChange={(event) =>
                                                setListItem(
                                                    'address',
                                                    i,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                ))}
                            </div>
                            {/* The map's long link stays folded away unless it is being changed or has a problem. */}
                            <details
                                open={Boolean(errors.map_embed_url)}
                                className="group rounded-control border border-border"
                            >
                                <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-4 px-4 text-sm font-semibold hover:bg-accent [&::-webkit-details-marker]:hidden">
                                    Change the map location
                                    <ChevronDown
                                        aria-hidden
                                        className="size-4 text-muted-foreground transition-transform group-open:rotate-180"
                                    />
                                </summary>
                                <div className="border-t border-border p-4">
                                    <Field
                                        id="map_embed_url"
                                        label="Google Maps embed"
                                        hint="In Google Maps, find the office, choose Share, then Embed a map, then Copy HTML, and paste it here. The preview shows the result."
                                        error={errors.map_embed_url}
                                    >
                                        <textarea
                                            id="map_embed_url"
                                            rows={3}
                                            value={data.map_embed_url}
                                            onChange={(event) =>
                                                setData(
                                                    'map_embed_url',
                                                    event.target.value,
                                                )
                                            }
                                            className="w-full rounded-control border border-input bg-background px-3 py-2 font-mono text-xs break-all outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/20"
                                        />
                                    </Field>
                                </div>
                            </details>
                        </fieldset>

                        <fieldset className="grid gap-6 border-t border-border pt-8">
                            <legend className="sr-only">Social links</legend>
                            <div>
                                <p className="text-heading03 font-semibold">
                                    Social links
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Shown as icons in the header and footer.
                                    Leave a box empty to hide that icon.
                                </p>
                            </div>
                            <div className="grid gap-6 @xl:grid-cols-2">
                                {PLATFORMS.map((name) => (
                                    <Field
                                        key={name}
                                        id={`social-${name}`}
                                        label={name}
                                        icon={
                                            <SocialIcon
                                                name={name}
                                                className="size-4"
                                            />
                                        }
                                        error={errors[`social.${name}`]}
                                    >
                                        <Input
                                            id={`social-${name}`}
                                            type="url"
                                            value={data.social[name] ?? ''}
                                            placeholder="https://"
                                            onChange={(event) =>
                                                setData('social', {
                                                    ...data.social,
                                                    [name]: event.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                ))}
                            </div>
                        </fieldset>

                        {/* Quiet until something changes, as on the other Website screens. */}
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
                                {processing ? 'Saving' : 'Save contact details'}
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
                            <p className="w-full text-sm text-muted-foreground">
                                Every save is kept in the{' '}
                                <Link
                                    href={history()}
                                    className="font-semibold text-foreground underline underline-offset-4"
                                >
                                    change history
                                </Link>
                                , where any earlier version can be put back.
                            </p>
                        </div>
                    </form>

                    {/*
                        What visitors see, drawn from the fields as they are typed: the Contact Us card
                        laid over the map, then the footer's details and icons. In the site's colours.
                    */}
                    <section
                        aria-labelledby="visitor-view"
                        className="grid gap-3 xl:sticky xl:top-6"
                    >
                        <h2 id="visitor-view" className="text-sm font-semibold">
                            As visitors see it
                        </h2>
                        <div
                            aria-hidden
                            className="relative overflow-hidden rounded-card bg-brand-desk ring-1 ring-brand-line"
                        >
                            {preview ? (
                                <iframe
                                    src={preview}
                                    title="Map"
                                    loading="lazy"
                                    tabIndex={-1}
                                    referrerPolicy="no-referrer-when-downgrade"
                                    className="pointer-events-none absolute inset-0 size-full border-0"
                                />
                            ) : (
                                <p className="absolute top-3 left-3 rounded-control bg-brand-sheet/90 px-2 py-1 text-xs text-brand-navy/70">
                                    No map yet
                                </p>
                            )}
                            <div className="relative ml-auto w-[82%] p-4">
                                <div className="rounded-card bg-brand-sheet p-5 text-brand-navy shadow-lg ring-1 ring-brand-line">
                                    <p className="font-display text-2xl leading-none font-black">
                                        Contact Us
                                    </p>
                                    <dl className="mt-4 border-b border-brand-line text-sm">
                                        <div className="border-t border-brand-line py-3">
                                            <dt className="text-xs font-semibold text-brand-navy/60">
                                                Send Us Email
                                            </dt>
                                            <dd className="mt-0.5 font-display font-bold wrap-break-word underline decoration-brand-line underline-offset-4">
                                                {emailWithBreak(
                                                    data.support_email,
                                                )}
                                            </dd>
                                        </div>
                                        <div className="border-t border-brand-line py-3">
                                            <dt className="text-xs font-semibold text-brand-navy/60">
                                                Let's Speak
                                            </dt>
                                            <dd className="mt-0.5 flex flex-wrap gap-x-4 font-display font-bold">
                                                {shownPhones.length
                                                    ? shownPhones.map(
                                                          (phone) => (
                                                              <span key={phone}>
                                                                  {phone}
                                                              </span>
                                                          ),
                                                      )
                                                    : '—'}
                                            </dd>
                                        </div>
                                        <div className="border-t border-brand-line py-3">
                                            <dt className="text-xs font-semibold text-brand-navy/60">
                                                {data.address[0].trim() ||
                                                    'Office'}
                                            </dt>
                                            <dd className="mt-0.5 font-display font-bold">
                                                {[
                                                    data.address[1],
                                                    data.address[2],
                                                ]
                                                    .map((line) => line.trim())
                                                    .filter(Boolean)
                                                    .join(' ') || '—'}
                                            </dd>
                                        </div>
                                    </dl>
                                </div>
                            </div>
                        </div>

                        {/* The footer's column of details and the icons, as at the foot of every page. */}
                        <div
                            aria-hidden
                            className="rounded-card bg-brand-navy p-5 text-white ring-1 ring-white/10"
                        >
                            <p className="font-display text-lg font-bold">
                                {data.tagline.trim() || 'Tagline'}
                            </p>
                            <ul className="mt-3 grid gap-1 text-sm font-semibold text-brand-on-dark">
                                <li className="wrap-break-word">
                                    {emailWithBreak(data.support_email)}
                                </li>
                                {shownPhones.map((phone) => (
                                    <li key={phone}>{phone}</li>
                                ))}
                            </ul>
                            <div className="mt-4 flex gap-2">
                                {shownSocial.length ? (
                                    shownSocial.map((name) => (
                                        <span
                                            key={name}
                                            className="flex size-9 items-center justify-center rounded-control bg-white/10"
                                        >
                                            <SocialIcon
                                                name={name}
                                                className="size-4"
                                            />
                                        </span>
                                    ))
                                ) : (
                                    <span className="text-sm text-brand-on-dark">
                                        No social icons
                                    </span>
                                )}
                            </div>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            The same email also goes on every email the site
                            sends, on receipts and in the privacy policy.
                        </p>
                    </section>
                </div>
            </div>
        </>
    );
}

ContactSettings.layout = {
    breadcrumbs: [
        { title: 'Contact & social', href: '/admin/website/contact' },
    ],
};
