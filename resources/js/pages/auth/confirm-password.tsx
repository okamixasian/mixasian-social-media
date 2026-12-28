import { Head, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import PasskeyVerify from '@/components/passkey-verify';

export default function ConfirmPassword() {
    const form = useForm({
        password: '',
    });

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        form.post('/user/confirm-password', {
            onError: () => form.reset('password'),
            onSuccess: () => form.reset('password'),
        });
    }

    return (
        <>
            <Head title="Konfirmasi kata sandi" />

            <PasskeyVerify
                routes={{
                    options: confirmOptions(),
                    submit: confirmStore(),
                }}
                label="Konfirmasi dengan passkey"
                loadingLabel="Mengonfirmasi..."
                separator="Atau konfirmasi dengan kata sandi"
            />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-2">
                    <Label htmlFor="password">Kata sandi</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        required
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.currentTarget.value)
                        }
                        placeholder="Masukkan kata sandi"
                        autoComplete="current-password"
                        autoFocus
                        aria-invalid={Boolean(form.errors.password)}
                        aria-describedby={
                            form.errors.password
                                ? 'confirm-password-error'
                                : undefined
                        }
                    />

                    <InputError
                        id="confirm-password-error"
                        message={form.errors.password}
                        role="alert"
                    />
                </div>

                <div className="flex items-center">
                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                        data-test="confirm-password-button"
                    >
                        {form.processing && <Spinner />}
                        {form.processing
                            ? 'Memverifikasi...'
                            : 'Konfirmasi kata sandi'}
                    </Button>
                </div>
            </form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Konfirmasi kata sandi',
    description:
        'Ini adalah area aman aplikasi. Silakan konfirmasi kata sandi Anda sebelum melanjutkan.',
};
