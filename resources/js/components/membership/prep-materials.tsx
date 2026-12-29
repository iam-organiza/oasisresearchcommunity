import { Clock, ExternalLink, FileText } from 'lucide-react';

export type PrepMaterial = {
    id: number;
    title: string;
    area: string;
    description: string | null;
    url: string;
    is_file: boolean;
};

/**
 * Prep materials grouped by area; areas found hard in the last attempt come
 * first. On the exam page (null until the exam fee is paid) and on the
 * members' Study materials page.
 */
export function PrepMaterials({
    materials,
    weakAreas = [],
    title = 'Prep materials',
}: {
    materials: PrepMaterial[] | null;
    weakAreas?: string[];
    title?: string;
}) {
    const groups = new Map<string, PrepMaterial[]>();
    for (const material of materials ?? []) {
        groups.set(material.area, [
            ...(groups.get(material.area) ?? []),
            material,
        ]);
    }
    const ordered = [...groups.entries()].sort(
        ([a], [b]) =>
            Number(weakAreas.includes(b)) - Number(weakAreas.includes(a)),
    );

    return (
        <section
            aria-labelledby="prep-heading"
            className="rounded-card border border-border bg-background"
        >
            <h2
                id="prep-heading"
                className="border-b border-border p-5 text-heading03 font-semibold md:px-6"
            >
                {title}
            </h2>
            {materials === null ? (
                <p className="flex items-center gap-2 p-5 text-muted-foreground md:px-6">
                    <Clock aria-hidden className="size-4" />
                    They open once your exam fee is paid.
                </p>
            ) : materials.length === 0 ? (
                <p className="p-5 text-muted-foreground md:px-6">
                    OASIS is adding the prep materials. Check back soon.
                </p>
            ) : (
                <div className="divide-y divide-border">
                    {ordered.map(([area, items]) => (
                        <div key={area} className="p-5 md:px-6">
                            <h3 className="flex flex-wrap items-center gap-2 text-sm font-semibold">
                                {area}
                                {weakAreas.includes(area) && (
                                    <span className="rounded-full bg-brand-crimson-strong px-2 py-0.5 text-xs text-white dark:bg-brand-crimson">
                                        Work on this
                                    </span>
                                )}
                            </h3>
                            <ul className="mt-3 grid gap-3">
                                {items.map((material) => (
                                    <li
                                        key={material.id}
                                        className="flex items-start gap-3"
                                    >
                                        {material.is_file ? (
                                            <FileText
                                                aria-hidden
                                                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                            />
                                        ) : (
                                            <ExternalLink
                                                aria-hidden
                                                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                            />
                                        )}
                                        <div className="min-w-0">
                                            <a
                                                href={material.url}
                                                target="_blank"
                                                rel="noopener"
                                                className="font-semibold underline decoration-border underline-offset-4 hover:decoration-current"
                                            >
                                                {material.title}
                                                <span className="sr-only">
                                                    {' '}
                                                    (opens in a new tab)
                                                </span>
                                            </a>
                                            {material.description && (
                                                <p className="mt-0.5 max-w-prose text-sm text-muted-foreground">
                                                    {material.description}
                                                </p>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}
