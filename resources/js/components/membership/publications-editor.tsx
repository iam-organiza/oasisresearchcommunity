import { Plus, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field } from './form-bits';
import type { Publication } from './types';

export const emptyPublication: Publication = {
    title: '',
    venue: '',
    year: '',
    link: '',
};

/**
 * A list of publications, one row each, added and removed freely: the
 * application's Experience step and the member's research profile.
 * Errors are looked up as publications.{index}.{field}.
 */
export function PublicationsEditor({
    publications,
    onChange,
    errorFor,
    max,
}: {
    publications: Publication[];
    onChange: (publications: Publication[]) => void;
    errorFor: (key: string) => string | undefined;
    max: number;
}) {
    const set = (index: number, key: keyof Publication, value: string) =>
        onChange(
            publications.map((item, i) =>
                i === index ? { ...item, [key]: value } : item,
            ),
        );

    return (
        <>
            {publications.map((publication, index) => (
                <div
                    key={index}
                    className="grid gap-4 rounded-control border border-border p-4 @2xl:grid-cols-[minmax(0,2fr)_minmax(0,1.4fr)_6rem]"
                >
                    <Field
                        id={`pub-title-${index}`}
                        label="Title"
                        error={errorFor(`publications.${index}.title`)}
                    >
                        <Input
                            id={`pub-title-${index}`}
                            value={publication.title}
                            onChange={(e) =>
                                set(index, 'title', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id={`pub-venue-${index}`}
                        label="Journal, publisher or book"
                        error={errorFor(`publications.${index}.venue`)}
                    >
                        <Input
                            id={`pub-venue-${index}`}
                            value={publication.venue}
                            onChange={(e) =>
                                set(index, 'venue', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        id={`pub-year-${index}`}
                        label="Year"
                        error={errorFor(`publications.${index}.year`)}
                    >
                        <Input
                            id={`pub-year-${index}`}
                            inputMode="numeric"
                            value={publication.year}
                            onChange={(e) => set(index, 'year', e.target.value)}
                        />
                    </Field>
                    <div className="flex items-end gap-3 @2xl:col-span-3">
                        <div className="min-w-0 flex-1">
                            <Field
                                id={`pub-link-${index}`}
                                label="Link or DOI address"
                                error={errorFor(`publications.${index}.link`)}
                                optional
                            >
                                <Input
                                    id={`pub-link-${index}`}
                                    type="url"
                                    placeholder="https://"
                                    value={publication.link}
                                    onChange={(e) =>
                                        set(index, 'link', e.target.value)
                                    }
                                />
                            </Field>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            onClick={() =>
                                onChange(
                                    publications.filter((_, i) => i !== index),
                                )
                            }
                        >
                            <Trash2 />
                            Remove
                        </Button>
                    </div>
                </div>
            ))}
            {publications.length < max && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            onChange([...publications, { ...emptyPublication }])
                        }
                    >
                        <Plus />
                        Add a publication
                    </Button>
                </div>
            )}
        </>
    );
}
