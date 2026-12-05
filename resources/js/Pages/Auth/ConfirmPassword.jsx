import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, LockKeyhole } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';
import { Field, TextInput } from '../../Components/ui';

export default function ConfirmPassword({ back }) {
    const { data, setData, post, processing, errors } = useForm({ password: '' });
    const submit = (e) => {
        e.preventDefault();
        post('/confirm-password', { onFinish: () => setData('password', '') });
    };
    return (
        <AdminLayout panel={false} toolbar={back ? [{ id: 'cancel', label: 'Cancel', icon: ArrowLeft, onClick: () => router.visit(back) }] : undefined} title="Confirm your password" eyebrow="This action exports or sends data, so we check it is still you. You will not be asked again for 15 minutes.">
            <Panel className="max-w-[520px]">
                <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                    <Field label="Password" id="password" error={errors.password}>
                        <TextInput id="password" type="password" autoComplete="current-password" autoFocus required
                            value={data.password} error={errors.password} onChange={(e) => setData('password', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap items-center gap-4">
                        <button type="submit" className="pill pill-navy" disabled={processing}>
                            <LockKeyhole size={18} aria-hidden="true" /> {processing ? 'Checking…' : 'Confirm'}
                        </button>
                        {back && <Link href={back} className="text-sm font-semibold underline min-h-11 inline-flex items-center">Cancel</Link>}
                    </div>
                </form>
            </Panel>
        </AdminLayout>
    );
}
