import { router, useForm } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Panel } from '../../Components/admin';

function Response({ team }) {
    const { data, setData, post, processing, isDirty } = useForm({ response: team.response || '' });
    const id = `response-${team.id}`;
    return (
        <Panel title={team.title ? `${team.title} · ${team.label}` : team.label}>
            {team.rule && <p className="text-[15px]"><strong className="text-ink">Their better rule: </strong>{team.rule}</p>}
            {team.lines.map((l) => <p key={l} className="mt-1 text-[15px] text-soft">“{l}”</p>)}
            <form className="mt-4" onSubmit={(e) => { e.preventDefault(); post(`/admin/ideas/${team.id}`, { preserveScroll: true }); }}>
                <label htmlFor={id} className="field-label">The State Department's response</label>
                <textarea id={id} rows={4} maxLength={1500} className="field-input !h-auto py-3" value={data.response} onChange={(e) => setData('response', e.target.value)}
                    placeholder="What happened to this idea, in plain words a teen understands." />
                <div className="mt-2 flex items-center gap-3">
                    <button type="submit" className="pill pill-navy !text-[15px]" disabled={processing || !isDirty}>Save Response</button>
                    {team.respondedOn && <span className="text-sm text-soft">First posted {team.respondedOn}</span>}
                </div>
            </form>
        </Panel>
    );
}

/** Lawyers Hub fills in each team's response, then publishes /ideas. */
export default function Ideas({ teams, published, feedbackDate }) {
    const toggle = () => router.post('/admin/ideas/publish', { published: !published }, { preserveScroll: true });
    const answered = teams.filter((t) => t.response).length;
    return (
        <AdminLayout title="Ideas page" eyebrow={`What happened to the teams' ideas. Promised by ${feedbackDate}.`}
            actions={<a href="/ideas" className="pill pill-outline !text-[15px]"><ExternalLink size={18} aria-hidden="true" /> Open /ideas</a>}>
            <Panel title={published ? 'The ideas page is public' : 'The ideas page is hidden'}>
                <p className="text-[15px]">
                    {answered} of {teams.length} teams have a response. The page shows each team's deck title, better rule, approved lines and
                    the response, by team number only. Write responses for teens, without names of children.
                </p>
                <button type="button" className={`mt-4 pill ${published ? 'pill-outline' : 'pill-gold'}`} onClick={toggle}>
                    {published ? 'Hide the Ideas Page' : 'Publish the Ideas Page'}
                </button>
            </Panel>
            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                {teams.map((t) => <Response key={t.id} team={t} />)}
            </div>
            {!teams.length && <p className="mt-6 text-soft">No teams yet.</p>}
        </AdminLayout>
    );
}
