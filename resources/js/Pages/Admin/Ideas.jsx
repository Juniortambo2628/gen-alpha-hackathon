import { router, useForm } from '@inertiajs/react';
import { Eye, ExternalLink, Lightbulb } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';

function Response({ team }) {
    const { data, setData, post, processing, isDirty } = useForm({ response: team.response || '' });
    const id = `response-${team.id}`;
    return (
        <>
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
        </>
    );
}

/** Lawyers Hub fills in each team's response, then publishes /ideas. */
export default function Ideas({ teams, published, feedbackDate }) {
    const toggle = () => router.post('/admin/ideas/publish', { published: !published }, { preserveScroll: true });
    const answered = teams.filter((t) => t.response).length;
    // One shared card; the side panel switches between publishing and each team (owner, 7 Dec).
    const sections = [
        {
            id: 'publish', label: 'Publish', icon: Eye, title: published ? 'The ideas page is public' : 'The ideas page is hidden',
            description: `${answered} of ${teams.length} teams have a response`,
            render: () => (
                <>
                    <p className="text-[15px]">
                        The page shows each team's deck title, better rule, approved lines and the response, by team number only.
                        Write responses for teens, without names of children.
                    </p>
                    <button type="button" className={`mt-4 pill ${published ? 'pill-outline' : 'pill-gold'}`} onClick={toggle}>
                        {published ? 'Hide the Ideas Page' : 'Publish the Ideas Page'}
                    </button>
                    {!teams.length && <p className="mt-6 text-soft">No teams yet.</p>}
                </>
            ),
        },
        ...teams.map((t) => ({
            id: `team-${t.id}`, label: t.label, icon: Lightbulb, description: t.response ? 'Answered' : 'No response yet',
            title: t.title ? `${t.title} · ${t.label}` : t.label,
            render: () => <Response key={t.id} team={t} />,
        })),
    ];
    return (
        <AdminLayout title="Ideas page" eyebrow={`What happened to the teams' ideas. Promised by ${feedbackDate}.`}
            sections={sections} sectionsTitle="Ideas page"
            toolbar={[linkAction('open', 'Open /ideas', '/ideas', ExternalLink)]} />
    );
}
