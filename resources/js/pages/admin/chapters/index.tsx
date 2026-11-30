import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, ExternalLink, UserRoundCog } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { Field, selectClass } from '@/components/membership/form-bits';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { coordinator as saveCoordinator, index } from '@/routes/admin/chapters';
import { index as register } from '@/routes/admin/members';

type State = {
    id: number;
    name: string;
    members: number;
    applicants: number;
    coordinator: { id: number; name: string; current: boolean } | null;
    public_url: string;
};

type Candidate = {
    id: number;
    name: string;
    number: string | null;
    state_id: number | null;
    chapter: string | null;
};

/** Choosing a state chapter's coordinator: a current member, the chapter's own listed first. */
function CoordinatorDialog({
    region,
    candidates,
    onClose,
}: {
    region: Region;
    candidates: Candidate[];
    onClose: () => void;
}) {
    const first = region.states[0];
    const [stateId, setStateId] = useState(String(first?.id ?? ''));
    const state = region.states.find((item) => String(item.id) === stateId);
    const form = useForm({
        membership_id: state?.coordinator ? String(state.coordinator.id) : '',
    });
    const local = candidates.filter((c) => String(c.state_id) === stateId);
    const others = candidates.filter((c) => String(c.state_id) !== stateId);
    const label = (c: Candidate) =>
        `${c.name}${c.number ? `, ${c.number}` : ''}${c.chapter && String(c.state_id) !== stateId ? ` (${c.chapter})` : ''}`;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            membership_id:
                data.membership_id === '' ? null : Number(data.membership_id),
        }));
        form.post(saveCoordinator.url(Number(stateId)), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>Chapter coordinator</DialogTitle>
                        <DialogDescription>
                            A current member. Their name shows on the public
                            chapter page while their membership is current.
                        </DialogDescription>
                    </DialogHeader>
                    <Field id="coordinator-state" label="Chapter">
                        <select
                            id="coordinator-state"
                            className={selectClass}
                            value={stateId}
                            onChange={(e) => {
                                setStateId(e.target.value);
                                const next = region.states.find(
                                    (item) =>
                                        String(item.id) === e.target.value,
                                );
                                form.setData(
                                    'membership_id',
                                    next?.coordinator
                                        ? String(next.coordinator.id)
                                        : '',
                                );
                                form.clearErrors();
                            }}
                        >
                            {region.states.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        id="coordinator-member"
                        label="Coordinator"
                        hint={
                            candidates.length === 0
                                ? 'There are no current members to choose from yet.'
                                : undefined
                        }
                        error={form.errors.membership_id}
                    >
                        <select
                            id="coordinator-member"
                            className={selectClass}
                            value={form.data.membership_id}
                            onChange={(e) =>
                                form.setData('membership_id', e.target.value)
                            }
                            aria-invalid={!!form.errors.membership_id}
                        >
                            <option value="">No coordinator</option>
                            {local.length > 0 && (
                                <optgroup
                                    label={`In ${state?.name ?? 'this chapter'}`}
                                >
                                    {local.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {label(c)}
                                        </option>
                                    ))}
                                </optgroup>
                            )}
                            {others.length > 0 && (
                                <optgroup label="Other chapters">
                                    {others.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {label(c)}
                                        </option>
                                    ))}
                                </optgroup>
                            )}
                        </select>
                    </Field>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type Region = {
    id: number;
    name: string;
    members: number;
    applicants: number;
    states: State[];
};

const count = (value: number) => (value > 0 ? value : '—');

const plural = (value: number, one: string, many: string) =>
    `${value} ${value === 1 ? one : many}`;

/** One regional chapter: its totals, its state chapters busiest first, and its register. */
function RegionCard({
    region,
    candidates,
}: {
    region: Region;
    candidates: Candidate[];
}) {
    const [choosing, setChoosing] = useState(false);
    const busy = region.states.filter(
        (state) => state.members + state.applicants > 0 || state.coordinator,
    );
    const quiet = region.states.filter(
        (state) => state.members + state.applicants === 0 && !state.coordinator,
    );

    return (
        <li
            className="flex flex-col rounded-card border border-border bg-background"
            aria-labelledby={`region-${region.id}`}
        >
            <div className="border-b border-border px-5 py-4">
                <h2
                    id={`region-${region.id}`}
                    className="text-lg leading-snug font-semibold"
                >
                    {region.name}
                </h2>
                <p className="mt-0.5 text-sm text-muted-foreground">
                    {plural(region.states.length, 'state', 'states')}
                    {', '}
                    <span
                        className={cn(
                            region.members > 0 &&
                                'font-semibold text-foreground',
                        )}
                    >
                        {plural(region.members, 'member', 'members')}
                    </span>
                    {', '}
                    {plural(region.applicants, 'applicant', 'applicants')}
                </p>
            </div>

            <table className="w-full text-sm">
                {busy.length > 0 && (
                    <thead>
                        <tr className="text-xs text-muted-foreground">
                            <th className="px-5 pt-3 pb-1 text-left font-medium">
                                State
                            </th>
                            <th className="w-20 px-2 pt-3 pb-1 text-right font-medium">
                                Members
                            </th>
                            <th className="w-24 pt-3 pr-5 pb-1 pl-2 text-right font-medium">
                                Applicants
                            </th>
                        </tr>
                    </thead>
                )}
                <tbody className="divide-y divide-border">
                    {busy.map((state) => (
                        <tr key={state.id}>
                            <th
                                scope="row"
                                className="px-5 py-2 text-left font-medium"
                            >
                                <a
                                    href={state.public_url}
                                    target="_blank"
                                    rel="noopener"
                                    className="inline-flex items-center gap-1 underline decoration-border underline-offset-4 hover:decoration-current"
                                >
                                    {state.name}
                                    <ExternalLink
                                        className="size-3 shrink-0"
                                        aria-hidden
                                    />
                                    <span className="sr-only">
                                        {' '}
                                        (public page, opens in a new tab)
                                    </span>
                                </a>
                                {state.coordinator && (
                                    <span
                                        className={cn(
                                            'block text-xs font-normal',
                                            state.coordinator.current
                                                ? 'text-muted-foreground'
                                                : 'text-destructive-foreground',
                                        )}
                                    >
                                        Coordinator: {state.coordinator.name}
                                        {!state.coordinator.current &&
                                            ' (not current, so not shown publicly)'}
                                    </span>
                                )}
                            </th>
                            <td className="w-20 px-2 py-2 text-right">
                                <span className="font-semibold">
                                    {count(state.members)}
                                </span>
                            </td>
                            <td className="w-24 py-2 pr-5 pl-2 text-right text-muted-foreground">
                                {count(state.applicants)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {quiet.length > 0 && (
                <p className="px-5 py-3 text-sm text-muted-foreground">
                    {busy.length > 0
                        ? 'No one yet in '
                        : 'No one yet in any state: '}
                    {quiet.map((state) => state.name).join(', ')}.
                </p>
            )}

            <div className="mt-auto flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border px-5 py-3">
                <Link
                    href={register.url({ query: { region: region.id } })}
                    className="group inline-flex items-center gap-1 text-sm font-semibold underline decoration-border underline-offset-4 hover:decoration-current"
                >
                    Open the register for {region.name}
                    <ArrowRight
                        aria-hidden
                        className="size-4 transition-transform group-hover:translate-x-0.5"
                    />
                </Link>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setChoosing(true)}
                    aria-label={`Coordinators in ${region.name}`}
                >
                    <UserRoundCog />
                    Coordinators
                </Button>
            </div>
            {choosing && (
                <CoordinatorDialog
                    region={region}
                    candidates={candidates}
                    onClose={() => setChoosing(false)}
                />
            )}
        </li>
    );
}

export default function ChaptersIndex({
    regions,
    candidates,
}: {
    regions: Region[];
    candidates: Candidate[];
}) {
    const states = regions.reduce(
        (total, region) => total + region.states.length,
        0,
    );
    const members = regions.reduce(
        (total, region) => total + region.members,
        0,
    );
    const applicants = regions.reduce(
        (total, region) => total + region.applicants,
        0,
    );

    return (
        <>
            <Head title="Chapters" />
            <div className="w-full px-4 py-8 md:px-8 md:py-10 xl:px-12">
                <Heading
                    title="Chapters"
                    description={`${regions.length} regional chapters, one for each geopolitical zone, holding the ${states} state chapters. Members and applicants belong to the chapter of the state they live in.`}
                />

                <p className="mb-6 flex flex-wrap items-baseline gap-x-6 gap-y-1 rounded-card bg-brand-navy px-5 py-4 text-white md:px-6 dark:bg-brand-night-raised">
                    <span>
                        <span className="text-heading03 font-bold">
                            {members}
                        </span>{' '}
                        <span className="text-brand-on-dark">
                            {members === 1 ? 'member' : 'members'}
                        </span>
                    </span>
                    <span>
                        <span className="text-heading03 font-bold">
                            {applicants}
                        </span>{' '}
                        <span className="text-brand-on-dark">
                            {applicants === 1
                                ? 'applicant in progress'
                                : 'applicants in progress'}
                        </span>
                    </span>
                    <span className="text-sm text-brand-on-dark">
                        Across {regions.length} regional and {states} state
                        chapters
                    </span>
                </p>

                <ul className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,20rem),1fr))] gap-5">
                    {regions.map((region) => (
                        <RegionCard
                            key={region.id}
                            region={region}
                            candidates={candidates}
                        />
                    ))}
                </ul>
            </div>
        </>
    );
}

ChaptersIndex.layout = {
    breadcrumbs: [{ title: 'Chapters', href: index() }],
};
