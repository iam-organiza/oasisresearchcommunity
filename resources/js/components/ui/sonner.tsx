import { router } from '@inertiajs/react';
import { Undo2, X } from 'lucide-react';
import type { CSSProperties } from 'react';
import { toast, Toaster as Sonner, type ToasterProps } from 'sonner';
import { NoticeBadge } from '@/components/notice';
import { Spinner } from '@/components/ui/spinner';
import type { NoticeTone } from '@/components/notice';
import { useAppearance } from '@/hooks/use-appearance';
import { useFlashToast } from '@/hooks/use-flash-toast';
import type { FlashToast } from '@/types/ui';

/** How long a toast stays: problems, and toasts with an Undo, longer, so there is time to act. */
const durationFor = (tone: NoticeTone, hasAction = false) =>
    tone === 'error' || tone === 'warning' || hasAction ? 8000 : 5000;

export type ToastAction = { label: string; onClick: () => void };

/** What Undo sends back to the server: a PATCH to this address with this data. */
export type UndoRequest = { url: string; data: Record<string, unknown> };

type SlipState = 'ready' | 'undoing' | 'undone' | 'failed';

type SlipProps = {
    tone: NoticeTone;
    message: string;
    action?: ToastAction;
    undo?: UndoRequest;
    state?: SlipState;
};

/**
 * The navy slip: the tone's badge, the message, its button, a close button,
 * and a thin line that shrinks as it times out (it pauses while the pointer
 * is over it, as the toast itself does). Undo keeps the same slip: it shows
 * "Undoing…", then says what was undone, so nothing jumps and there is no
 * Undo of the Undo.
 */
function ToastSlip({
    id,
    tone,
    message,
    action,
    undo,
    state = 'ready',
}: SlipProps & { id: string | number }) {
    const button =
        state === 'undoing' || (undo && state === 'ready')
            ? { label: 'Undo', run: () => runUndo(id, tone, message, undo) }
            : undo && state === 'failed'
              ? { label: 'Try again', run: () => runUndo(id, tone, message, undo) }
              : action && { label: action.label, run: () => { toast.dismiss(id); action.onClick(); } };

    return (
        <div
            // A fresh key per state restarts the timer line with the new length.
            key={state}
            className="relative w-[min(26rem,calc(100vw-2rem))] overflow-hidden rounded-card bg-brand-navy text-white shadow-lg ring-1 ring-white/10 dark:bg-brand-night-raised"
            style={
                {
                    '--toast-life': `${durationFor(tone, Boolean(button))}ms`,
                } as CSSProperties
            }
        >
            <div className="flex items-center gap-3 py-3 pr-2 pl-4">
                <div className="self-start pt-1">
                    {state === 'undone' ? (
                        <span
                            aria-hidden
                            className="flex size-6 items-center justify-center rounded-full bg-white/15 text-white"
                        >
                            <Undo2 className="size-3.5" strokeWidth={3} />
                        </span>
                    ) : (
                        <NoticeBadge tone={tone} onNavy />
                    )}
                </div>
                <p
                    role={state === 'failed' ? 'alert' : 'status'}
                    className="min-w-0 flex-1 py-1 text-sm leading-relaxed font-semibold break-words"
                >
                    {message}
                </p>
                {button && (
                    <button
                        type="button"
                        disabled={state === 'undoing'}
                        onClick={button.run}
                        className="flex h-8 shrink-0 items-center gap-1.5 rounded-control px-3 text-sm font-bold text-white ring-1 ring-white/40 transition-colors ring-inset hover:bg-white hover:text-brand-navy focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none disabled:pointer-events-none disabled:opacity-80"
                    >
                        {state === 'undoing' ? (
                            <>
                                <Spinner className="size-3.5" />
                                Undoing
                            </>
                        ) : (
                            button.label
                        )}
                    </button>
                )}
                <button
                    type="button"
                    onClick={() => toast.dismiss(id)}
                    className="flex size-8 shrink-0 items-center justify-center self-start rounded-control text-white/70 transition-colors hover:bg-white/10 hover:text-white focus-visible:ring-2 focus-visible:ring-white/60 focus-visible:outline-none"
                >
                    <X className="size-4" />
                    <span className="sr-only">Close</span>
                </button>
            </div>
            {state !== 'undoing' && (
                <span
                    aria-hidden
                    className={`toast-timer absolute inset-x-0 bottom-0 h-0.5 origin-left ${tone === 'error' || tone === 'warning' ? 'bg-brand-crimson' : 'bg-white/40'}`}
                />
            )}
        </div>
    );
}

/** Draws (or redraws, with the same id) one slip. */
function drawSlip(id: string | number, props: SlipProps, duration: number) {
    toast.custom((toastId) => <ToastSlip id={toastId} {...props} />, {
        id,
        duration,
    });
}

/**
 * Sends the Undo and keeps the slip open until the answer comes: then the
 * slip says what was undone, or why it could not be, with Try again.
 */
function runUndo(
    id: string | number,
    tone: NoticeTone,
    message: string,
    undo: UndoRequest | undefined,
) {
    if (!undo) {
        return;
    }

    drawSlip(id, { tone, message, undo, state: 'undoing' }, Infinity);

    let answer: FlashToast | undefined;
    // Gone for good (deleted meanwhile): say so, without a Try again that cannot work.
    const failed = (text?: string, retry = true) =>
        drawSlip(
            id,
            {
                tone: 'error',
                message: text ?? 'That could not be undone. Try again.',
                undo: retry ? undo : undefined,
                state: 'failed',
            },
            durationFor('error', true),
        );

    router.patch(
        undo.url,
        { ...undo.data, undoing: '1' } as Record<string, string>,
        {
            preserveScroll: true,
            onFlash: (flash) => {
                answer = (flash as { toast?: FlashToast } | undefined)?.toast;
            },
            onSuccess: () =>
                answer && answer.type !== 'success'
                    ? failed(answer.message)
                    : drawSlip(
                          id,
                          {
                              tone: 'success',
                              message: answer?.message ?? 'Undone.',
                              state: 'undone',
                          },
                          durationFor('success'),
                      ),
            onError: () => failed(),
            onHttpException: (response) => {
                if (response.status === 404) {
                    failed('That could not be undone: it has been deleted.', false);
                } else {
                    failed();
                }

                return false;
            },
            onNetworkError: () => {
                failed('No connection. Check it and try again.');

                return false;
            },
        },
    );
}

/** Shows a toast in the site's style; the flash toasts from the server come through here. */
export function showToast(
    tone: NoticeTone,
    message: string,
    action?: ToastAction,
    undo?: UndoRequest,
) {
    toast.custom(
        (id) => (
            <ToastSlip
                id={id}
                tone={tone}
                message={message}
                action={action}
                undo={undo}
            />
        ),
        { duration: durationFor(tone, Boolean(action ?? undo)) },
    );
}

function Toaster({ ...props }: ToasterProps) {
    const { appearance } = useAppearance();

    useFlashToast();

    return (
        <Sonner
            theme={appearance}
            className="toaster group"
            position="bottom-right"
            mobileOffset={16}
            {...props}
        />
    );
}

export { Toaster };
