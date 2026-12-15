import { Form } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { ClientMetaAvatars } from '@/components/client-account-avatars';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import type { MetaPairChoice } from '@/types/client-content';

export function ClientMetaPairPicker({
    action,
    choices,
    submitLabel,
}: {
    action: string;
    choices: MetaPairChoice[];
    submitLabel: string;
}) {
    const [pageId, setPageId] = useState('');
    const selected = choices.some((pair) => pair.facebook_page_id === pageId);

    return (
        <section
            aria-labelledby="choose-accounts"
            className="w-full max-w-2xl min-w-0 rounded-lg border bg-card p-4 sm:p-5"
        >
            <h2 id="choose-accounts" className="font-semibold">
                Choose accounts to connect
            </h2>
            <Form action={action} method="post" className="mt-4 grid gap-4">
                {({ errors, processing }) => (
                    <>
                        <fieldset
                            aria-describedby="meta-page-help"
                            disabled={processing}
                            className="grid min-w-0 gap-2"
                        >
                            <legend className="mb-1 text-sm font-medium">
                                Facebook Page and Instagram account
                            </legend>
                            <p
                                id="meta-page-help"
                                className="mb-1 text-xs text-muted-foreground"
                            >
                                Choose the accounts Mixasian will publish to for
                                this client.
                            </p>
                            {choices.map((pair) => (
                                <label
                                    key={pair.facebook_page_id}
                                    className="flex min-w-0 cursor-pointer items-center justify-between gap-3 rounded-md border p-3 text-sm hover:bg-hover-surface has-checked:border-primary/60 has-checked:bg-primary/5 has-disabled:cursor-not-allowed has-disabled:opacity-70 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring/50"
                                >
                                    <input
                                        className="peer sr-only"
                                        type="radio"
                                        name="page_id"
                                        value={pair.facebook_page_id}
                                        checked={
                                            pair.facebook_page_id === pageId
                                        }
                                        onChange={() =>
                                            setPageId(pair.facebook_page_id)
                                        }
                                        aria-invalid={Boolean(errors.page_id)}
                                        aria-describedby={
                                            errors.page_id
                                                ? 'meta-page-error'
                                                : undefined
                                        }
                                        required
                                    />
                                    <MetaPairLabel pair={pair} />
                                    <span
                                        aria-hidden="true"
                                        className="grid size-5 shrink-0 place-items-center rounded-full border border-input text-transparent peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-foreground"
                                    >
                                        <Check className="size-3.5" />
                                    </span>
                                </label>
                            ))}
                            <InputError
                                id="meta-page-error"
                                message={errors.page_id}
                                role="alert"
                            />
                        </fieldset>
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={processing || !selected}
                        >
                            {submitLabel}
                        </Button>
                    </>
                )}
            </Form>
        </section>
    );
}

function MetaPairLabel({ pair }: { pair: MetaPairChoice }) {
    return (
        <span className="flex min-w-0 items-center gap-2.5 whitespace-normal">
            <ClientMetaAvatars connection={pair} pictures={pair} compact />
            <span className="grid min-w-0 gap-0.5 text-left leading-tight wrap-anywhere">
                <span className="font-medium">{pair.facebook_page_name}</span>
                <span className="text-xs text-muted-foreground">
                    @{pair.instagram_username}
                </span>
            </span>
        </span>
    );
}
