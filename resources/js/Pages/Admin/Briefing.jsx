import { useForm } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { CalendarCheck, Send, UserCheck, Users } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { ResponsiveTable } from '../../Components/admin';
import { Checkbox, Field } from '../../Components/ui';

export default function Briefing({ label, stats, teens, adults, lastSent, prefix }) {
    const { data, setData, post, processing, errors } = useForm({ details: '', guardians: true, adults: true });
    const recipients = (data.guardians ? stats.booked : 0) + (data.adults ? stats.adults : 0);

    const submit = async (e) => {
        e.preventDefault();
        if (!(await confirmAction({ title: 'Send this reminder?', message: `It goes by email to about ${recipients} ${recipients === 1 ? 'person' : 'people'}.`, confirmLabel: 'Send' }))) return;
        post('/admin/briefing/remind', { preserveScroll: true, onSuccess: () => setData('details', '') });
    };

    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        { id: 'send', label: 'Send a reminder', icon: Send, title: 'Send a reminder', description: lastSent ? `Last sent ${lastSent.at} to ${lastSent.count}` : 'None sent yet',
            render: () => (
                <form onSubmit={submit} className="flex flex-col gap-4 max-w-[720px]">
                    <Field label="Time and how to join" id="details" error={errors.details} hint={`${data.details.length} / 240. Guardians and adults get the same text. No names are added.`}>
                        <textarea
                            id="details"
                            name="details"
                            rows={3}
                            maxLength={240}
                            className="field-input !h-auto py-3"
                            value={data.details}
                            onChange={(e) => setData('details', e.target.value)}
                            placeholder="e.g. Starts 18:00. Join here: (meeting link)"
                            aria-invalid={errors.details ? 'true' : undefined}
                            aria-describedby={errors.details ? 'details-error' : 'details-hint'}
                        />
                    </Field>
                    <div className="bg-page rounded-2xl p-4 text-[15px]">
                        <div className="text-sm font-semibold text-soft">Message preview</div>
                        <p className="mt-1 break-words">{prefix}{data.details || '…'}</p>
                    </div>
                    <fieldset className="border-0 p-0 m-0">
                        <legend className="field-label">Send to</legend>
                        <Checkbox id="guardians" label={`Parents and guardians who booked (${stats.booked})`} checked={data.guardians} error={errors.guardians} onChange={(e) => setData('guardians', e.target.checked)} />
                        <Checkbox id="adults" label={`Mentors, children officers, lawyers and judges (${stats.adults})`} checked={data.adults} onChange={(e) => setData('adults', e.target.checked)} />
                    </fieldset>
                    <button type="submit" className="pill pill-navy self-start" disabled={processing || !recipients || !data.details.trim()}>
                        <Send size={16} aria-hidden="true" /> Send Reminder
                    </button>
                </form>
            ) },
        { id: 'parents', label: "Teens' parents", icon: CalendarCheck, badge: teens.length - stats.booked || undefined, title: "Teens' parents", description: 'Booked when they gave consent',
            render: () => (
                    <ResponsiveTable
                        caption="Parent briefing bookings by teen code"
                        columns={[
                            { key: 'code', label: 'Teen' },
                            { key: 'county', label: 'County' },
                            { key: 'booked', label: 'Day 0', render: (r) => <span className={`badge ${r.booked ? 'badge-in' : 'badge-wait'}`}>{r.booked ? 'Booked' : 'Not yet'}</span> },
                        ]}
                        rows={teens}
                        empty="No confirmed teens yet."
                    />
            ) },
        { id: 'adults', label: 'Adults', icon: UserCheck, title: 'Adults', description: 'Mark them cleared in Registrations after the briefing',
            render: () => (
                    <ResponsiveTable
                        caption="Adults by code"
                        columns={[
                            { key: 'code', label: 'Code' },
                            { key: 'role', label: 'Role' },
                            { key: 'cleared', label: 'Cleared', render: (r) => <span className={`badge ${r.cleared ? 'badge-in' : 'badge-wait'}`}>{r.cleared ? 'Cleared' : 'Not yet'}</span> },
                        ]}
                        rows={adults}
                        empty="No adults registered yet."
                    />
            ) },
    ];

    return (
        <AdminLayout title="Day 0 briefing" eyebrow={`Online briefing for parents and every adult on the day · ${label}`}
            sections={sections}
            sectionsTitle="Briefing"
            summary={[
                { label: 'Parents booked', hint: `of ${stats.teens} confirmed teens`, value: stats.booked, icon: CalendarCheck, color: '#0563C0' },
                { label: 'Confirmed teens', value: stats.teens, icon: Users, color: '#04478F' },
                { label: 'Adults registered', value: stats.adults, icon: Users, color: '#7A5200' },
                { label: 'Adults cleared', hint: `of ${stats.adults}`, value: stats.adultsCleared, icon: UserCheck, color: '#187A4F' },
            ]} />
    );
}
