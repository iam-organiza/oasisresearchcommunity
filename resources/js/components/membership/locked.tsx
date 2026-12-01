import { Link, usePage } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Auth, MemberAccess } from '@/types/auth';

/** The signed-in person's access to the member features. */
export function useMemberAccess(): MemberAccess | null {
    return usePage<{ auth: Auth }>().props.auth.access;
}

/**
 * The "what you need" panel at the top of a member page someone cannot
 * use yet. The page still shows what the feature does underneath; only the
 * actions are switched off.
 */
export function LockedPanel({
    access,
    need,
    className,
    children,
}: {
    access: MemberAccess;
    /** Overrides the general sentence, for pages with their own condition. */
    need?: string;
    className?: string;
    children?: ReactNode;
}) {
    return (
        <section
            aria-labelledby="locked-title"
            className={cn(
                'mb-8 flex flex-wrap items-center gap-x-6 gap-y-4 rounded-card bg-brand-navy p-5 text-white md:p-6 dark:bg-white/10',
                className,
            )}
        >
            <span
                aria-hidden
                className="flex size-11 shrink-0 items-center justify-center rounded-full bg-white/15"
            >
                <Lock className="size-5" />
            </span>
            <div className="grid min-w-0 flex-1 basis-64 gap-1">
                <h2 id="locked-title" className="font-semibold">
                    What you need first
                </h2>
                <p className="text-white/85">{need ?? access.need}</p>
                {children}
            </div>
            {access.action && (
                <Button
                    asChild
                    className="bg-white text-brand-navy hover:bg-white/90"
                >
                    <Link href={access.action.url}>{access.action.label}</Link>
                </Button>
            )}
        </section>
    );
}

/** A short "for members" line beside a switched-off action. */
export function LockedHint({ children }: { children: ReactNode }) {
    return (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Lock className="size-3.5 shrink-0" aria-hidden />
            {children}
        </p>
    );
}
