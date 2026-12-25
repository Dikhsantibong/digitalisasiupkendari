import * as DialogPrimitive from '@radix-ui/react-dialog';
import { useEffect, useRef, useSyncExternalStore } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogOverlay,
    DialogPortal,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    answerQuestion,
    askedFromElement,
    askedQuestion,
    noQuestion,
    subscribeQuestion,
} from '@/lib/confirm-dialog';

/**
 * The one dialog behind confirmAction(), confirmDelete(), confirmDiscard() and
 * promptText() of lib/confirm-dialog.ts, in place of the browser's own window.
 * It lies above sheets and other dialogs, and a tap beside it does nothing.
 */
export function ConfirmDialog() {
    const { open, question } = useSyncExternalStore(
        subscribeQuestion,
        askedQuestion,
        noQuestion,
    );
    const cancelRef = useRef<HTMLButtonElement>(null);
    const confirmRef = useRef<HTMLButtonElement>(null);
    const fieldRef = useRef<HTMLInputElement>(null);

    // Another page by the browser's back button: its question goes with it.
    useEffect(() => {
        const cancel = () => answerQuestion(null);

        window.addEventListener('popstate', cancel);

        return () => window.removeEventListener('popstate', cancel);
    }, []);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        answerQuestion(fieldRef.current?.value ?? '');
    };

    const focusFirst = (event: Event) => {
        event.preventDefault();

        if (question?.field) {
            fieldRef.current?.focus();
            fieldRef.current?.select();
        } else if (question?.destructive) {
            cancelRef.current?.focus();
        } else {
            confirmRef.current?.focus();
        }
    };

    const focusBack = (event: Event) => {
        const element = askedFromElement();

        if (element instanceof HTMLElement && element.isConnected) {
            event.preventDefault();
            element.focus({ preventScroll: true });
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => !next && answerQuestion(null)}
        >
            <DialogPortal>
                <DialogOverlay className="z-[80]" />
                <DialogPrimitive.Content
                    role="alertdialog"
                    data-slot="confirm-dialog"
                    // Without a description there is nothing to refer to.
                    {...(question?.description
                        ? {}
                        : { 'aria-describedby': undefined })}
                    onOpenAutoFocus={focusFirst}
                    onCloseAutoFocus={focusBack}
                    onInteractOutside={(event) => event.preventDefault()}
                    // The page under it may close something on Escape too.
                    onEscapeKeyDown={(event) => event.stopPropagation()}
                    className="fixed top-[50%] left-[50%] z-[80] w-full max-w-[calc(100%-2rem)] translate-x-[-50%] translate-y-[-50%] rounded-lg border bg-background p-5 shadow-lg duration-200 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95 sm:max-w-md sm:p-6"
                >
                    {question && (
                        <form
                            key={question.id}
                            onSubmit={submit}
                            className="grid gap-5"
                        >
                            <DialogHeader className="text-left">
                                <DialogTitle className="text-base leading-snug break-words">
                                    {question.title}
                                </DialogTitle>
                                {question.description && (
                                    <DialogDescription className="break-words whitespace-pre-line">
                                        {question.description}
                                    </DialogDescription>
                                )}
                            </DialogHeader>
                            {question.field && (
                                <div className="grid gap-2">
                                    <Label htmlFor="confirm-dialog-field">
                                        {question.field.label}
                                    </Label>
                                    <Input
                                        ref={fieldRef}
                                        id="confirm-dialog-field"
                                        defaultValue={question.field.value}
                                        placeholder={question.field.placeholder}
                                        readOnly={question.field.readOnly}
                                        autoComplete="off"
                                    />
                                </div>
                            )}
                            <DialogFooter className="grid grid-cols-2 sm:flex">
                                {!question.field?.readOnly && (
                                    <Button
                                        ref={cancelRef}
                                        type="button"
                                        variant="outline"
                                        onClick={() => answerQuestion(null)}
                                        className="max-md:h-11"
                                    >
                                        {question.cancelLabel ?? 'Batal'}
                                    </Button>
                                )}
                                <Button
                                    ref={confirmRef}
                                    type="submit"
                                    variant={
                                        question.destructive
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    className="only:col-span-2 max-md:h-11"
                                >
                                    {question.confirmLabel ?? 'Lanjutkan'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogPrimitive.Content>
            </DialogPortal>
        </Dialog>
    );
}
