import {
    Field,
    fieldClass,
    selectClass,
} from '@/components/membership/form-bits';
import type { Option } from '@/components/membership/form-bits';
import { Input } from '@/components/ui/input';

export type OpportunityValues = {
    title: string;
    kind: string;
    organisation: string;
    location: string;
    summary: string;
    description: string;
    apply_url: string;
    apply_note: string;
    closes_on: string;
};

export const emptyOpportunity: OpportunityValues = {
    title: '',
    kind: 'scholarship',
    organisation: '',
    location: '',
    summary: '',
    description: '',
    apply_url: '',
    apply_note: '',
    closes_on: '',
};

/**
 * The fields of an opportunity, shared by the editors' form and the
 * members' suggestion form (phase 4, P4-1).
 */
export function OpportunityFields({
    data,
    errors,
    onChange,
    kinds,
    today,
}: {
    data: OpportunityValues;
    errors: Partial<Record<string, string>>;
    onChange: (key: keyof OpportunityValues, value: string) => void;
    kinds: Option[];
    today?: string;
}) {
    const set = onChange;
    const error = (key: keyof OpportunityValues) => errors[key];
    const invalid = (key: keyof OpportunityValues) =>
        error(key) ? true : undefined;

    return (
        <>
            <Field id="title" label="Title" error={error('title')}>
                <Input
                    id="title"
                    maxLength={160}
                    value={data.title}
                    aria-invalid={invalid('title')}
                    onChange={(e) => set('title', e.target.value)}
                />
            </Field>
            <div className="grid gap-6 @lg:grid-cols-2">
                <Field id="kind" label="Kind" error={error('kind')}>
                    <select
                        id="kind"
                        value={data.kind}
                        onChange={(e) => set('kind', e.target.value)}
                        className={selectClass}
                    >
                        {kinds.map((kind) => (
                            <option key={kind.value} value={kind.value}>
                                {kind.label}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    id="closes_on"
                    label="Closing date"
                    hint="It leaves the list after this day."
                    error={error('closes_on')}
                >
                    <Input
                        id="closes_on"
                        type="date"
                        min={today}
                        value={data.closes_on}
                        aria-invalid={invalid('closes_on')}
                        onChange={(e) => set('closes_on', e.target.value)}
                    />
                </Field>
            </div>
            <div className="grid gap-6 @lg:grid-cols-2">
                <Field
                    id="organisation"
                    label="Offered by"
                    hint="The university, funder or employer."
                    error={error('organisation')}
                >
                    <Input
                        id="organisation"
                        maxLength={160}
                        value={data.organisation}
                        aria-invalid={invalid('organisation')}
                        onChange={(e) => set('organisation', e.target.value)}
                    />
                </Field>
                <Field
                    id="location"
                    label="Where"
                    hint="A city, a country, or Remote."
                    error={error('location')}
                    optional
                >
                    <Input
                        id="location"
                        maxLength={120}
                        value={data.location}
                        onChange={(e) => set('location', e.target.value)}
                    />
                </Field>
            </div>
            <Field
                id="summary"
                label="Summary"
                hint="One or two sentences for the list: what it is and who it is for."
                error={error('summary')}
            >
                <textarea
                    id="summary"
                    rows={2}
                    maxLength={300}
                    value={data.summary}
                    aria-invalid={invalid('summary')}
                    onChange={(e) => set('summary', e.target.value)}
                    className={fieldClass}
                />
            </Field>
            <Field
                id="description"
                label="Details"
                hint="Eligibility, what it covers, how much. Leave a blank line between paragraphs."
                error={error('description')}
                optional
            >
                <textarea
                    id="description"
                    rows={6}
                    maxLength={6000}
                    value={data.description}
                    onChange={(e) => set('description', e.target.value)}
                    className={fieldClass}
                />
            </Field>
            <div className="grid gap-6 @lg:grid-cols-2">
                <Field
                    id="apply_url"
                    label="Link to apply"
                    hint="The official page. Give this, how to apply, or both."
                    error={error('apply_url')}
                    optional
                >
                    <Input
                        id="apply_url"
                        type="url"
                        maxLength={500}
                        placeholder="https://"
                        value={data.apply_url}
                        aria-invalid={invalid('apply_url')}
                        onChange={(e) => set('apply_url', e.target.value)}
                    />
                </Field>
                <Field
                    id="apply_note"
                    label="How to apply"
                    hint="For example: send a CV and cover letter to the email address in the call."
                    error={error('apply_note')}
                    optional
                >
                    <textarea
                        id="apply_note"
                        rows={2}
                        maxLength={300}
                        value={data.apply_note}
                        aria-invalid={invalid('apply_note')}
                        onChange={(e) => set('apply_note', e.target.value)}
                        className={fieldClass}
                    />
                </Field>
            </div>
        </>
    );
}
