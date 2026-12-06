import { useForm } from '@inertiajs/react';
import { CalendarCheck, Send, UserCheck, Users } from 'lucide-react';
import useViewPanel from '../../Components/useViewPanel';
import AdminLayout from '../../Layouts/AdminLayout';
import { ListPanel, Panel, ResponsiveTable } from '../../Components/admin';
import { Checkbox, Field } from '../../Components/ui';

export default function Briefing({ label, stats, teens, adults, lastSent, prefix }) {
    const { data, setData, post, processing, errors } = useForm({ details: '', guardians: true, adults: true });
    const [view, panel] = useViewPanel('Day 0 briefing', [
        { id: 'send', label: 'Send a reminder', description: lastSent ? `Last sent ${lastSent.at}` : 'None sent yet', icon: Send },
        { id: 'parents', label: "Teens' parents", description: `${teens.length} confirmed · ${stats.booked} booked`, icon: CalendarCheck },
        { id: 'adults', label: 'Adults', description: `${adults.length} registered · ${stats.adultsCleared} cleared`, icon: UserCheck },
    ]);
    const recipients = (data.guardians ? stats.booked : 0) + (data.adults ? stats.adults : 0);

    const submit = (e) => {
        e.preventDefault();
        if (!confirm(`Send this reminder by email to about ${recipients} ${recipients === 1 ? 'person' : 'people'}?`)) return;
        post('/admin/briefing/remind', { preserveScroll: true, onSuccess: () => setData('details', '') });
    };

    return (
        <AdminLayout title="Day 0 briefing" eyebrow={`Online briefing for parents and every adult on the day · ${label}`}
            panel={panel}
            fill={view !== 'send'}
            search={view === 'send' ? undefined : 'Search by code, county or role'}
            toolbar={view === 'send' ? [{ id: 'send', label: 'Send reminder', icon: Send, variant: 'primary', disabled: processing || !recipients || !data.details.trim(), onClick: () => submit({ preventDefault() {} }) }] : undefined}
            summary={[
                { label: 'Parents booked', hint: `of ${stats.teens} confirmed teens`, value: stats.booked, icon: CalendarCheck, color: '#006D99' },
                { label: 'Confirmed teens', value: stats.teens, icon: Users, color: '#00506F' },
                { label: 'Adults registered', value: stats.adults, icon: Users, color: '#7A5200' },
                { label: 'Adults cleared', hint: `of ${stats.adults}`, value: stats.adultsCleared, icon: UserCheck, color: '#187A4F' },
            ]}>
            {view === 'send' && <Panel title="Send a reminder" aside={lastSent ? `Last sent ${lastSent.at} to ${lastSent.count}` : 'None sent yet'}>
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
                    <p className="text-sm text-soft">Send it with <strong>Send reminder</strong> in the toolbar below.</p>
                </form>
            </Panel>}

            {view === 'parents' && (
                <ListPanel title="Teens' parents" aside="Booked when they gave consent">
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
                </ListPanel>
            )}
            {view === 'adults' && (
                <ListPanel title="Adults" aside="Mark them cleared in Registrations after the briefing">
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
                </ListPanel>
            )}
        </AdminLayout>
    );
}
