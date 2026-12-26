import { useState } from 'react';
import { Shuffle } from 'lucide-react';
import { api } from './api';

const MAX = 200;

/** Build on another team's approved line: what we keep, what we add. Credited to both team codes. */
export default function RemixPanel({ remix, onSaved }) {
    const [lineId, setLineId] = useState(remix.sources[0]?.lineId ?? '');
    const existing = remix.mine.find((m) => m.sourceTeamId === remix.sources.find((s) => s.lineId === Number(lineId))?.teamId);
    const [keep, setKeep] = useState('');
    const [add, setAdd] = useState('');
    const [msg, setMsg] = useState('');
    const [busy, setBusy] = useState(false);

    if (!remix.open) {
        return <p className="text-[15px] text-soft">Remix opens when the pitches start. Then you can build on another team's idea.</p>;
    }
    if (!remix.sources.length) {
        return <p className="text-[15px] text-soft">No other team has an approved declaration line yet. Check back soon.</p>;
    }
    const source = remix.sources.find((s) => s.lineId === Number(lineId));

    const save = async (e) => {
        e.preventDefault();
        setBusy(true);
        setMsg('');
        try {
            onSaved(await api('POST', '/team/remix', { line_id: Number(lineId), keep, add }));
            setMsg(`Saved. Your remix credits ${source.team} and your team.`);
            setKeep('');
            setAdd('');
        } catch (err) {
            setMsg(err.message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 items-start">
            <form onSubmit={save} className="bg-white rounded-2xl border border-line p-5">
                <h2 className="font-display font-semibold text-ink text-[22px] flex items-center gap-2"><Shuffle size={20} aria-hidden="true" /> Remix another team's idea</h2>
                <p className="mt-1 text-[15px] text-soft">Pick a line you like, say what you would keep and what you would add. Earns the Remix badge.</p>
                <label htmlFor="remix-line" className="field-label mt-4">Their line</label>
                <select id="remix-line" className="field-input" value={lineId} onChange={(e) => setLineId(e.target.value)}>
                    {remix.sources.map((s) => <option key={s.lineId} value={s.lineId}>{s.team}: {s.text}</option>)}
                </select>
                {existing && <p className="mt-2 text-sm text-soft">You already remixed {source.team}. Saving again replaces it.</p>}
                <label htmlFor="remix-keep" className="field-label mt-4">What we keep</label>
                <textarea id="remix-keep" className="field-input min-h-20" maxLength={MAX} required value={keep} onChange={(e) => setKeep(e.target.value)} placeholder="The part of their idea that works" />
                <label htmlFor="remix-add" className="field-label mt-4">What we add</label>
                <textarea id="remix-add" className="field-input min-h-20" maxLength={MAX} required value={add} onChange={(e) => setAdd(e.target.value)} placeholder="How we would make it even better" />
                <p className="mt-1 text-sm text-soft">No names, phone numbers or school names.</p>
                <button type="submit" className="mt-4 pill pill-navy" disabled={busy || keep.trim().length < 3 || add.trim().length < 3}>Save Remix</button>
                <p className="mt-2 text-[15px]" role="status">{msg}</p>
            </form>
            <section aria-labelledby="my-remixes" className="bg-white rounded-2xl border border-line p-5">
                <h2 id="my-remixes" className="font-semibold text-ink text-[17px]">Our remixes</h2>
                {remix.mine.length ? (
                    <ul className="mt-2 flex flex-col gap-3 list-none p-0 text-[15px]">
                        {remix.mine.map((m) => (
                            <li key={m.id}><strong className="text-ink">Builds on {m.source}</strong><br />Keep: {m.keep}<br />Add: {m.add}</li>
                        ))}
                    </ul>
                ) : <p className="mt-2 text-[15px] text-soft">None yet.</p>}
            </section>
        </div>
    );
}
