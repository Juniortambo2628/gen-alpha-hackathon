import { router, useForm, usePage } from '@inertiajs/react';
import { api } from '../../Components/api';
import OfflineChip from '../../Components/OfflineChip';
import { useEffect, useRef, useState } from 'react';
import { Camera, CameraOff, CheckCircle2, FileDown, Gauge, History, MonitorSmartphone, RefreshCw, ScanLine, UserPlus, XCircle } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';

/**
 * Students signed up with Lawyers Hub, not on this site (owner's request, 12 Dec): added here, checked in,
 * optionally straight into a team. Codes on screen, never names.
 */
function AddStudents({ teams, added }) {
    const { org, event } = usePage().props; // who signed the students up (DECISIONS 122)
    const orgName = org?.name || 'the organisers';
    const childAges = event?.child_ages ?? [5, 17];
    const form = useForm({ names: '', count: '', age: '', team_id: '', form_ref: '', consent: false });
    const submit = (e) => {
        e.preventDefault();
        form.post('/admin/check-in/students', { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const lines = form.data.names.split('\n').filter((l) => l.trim()).length;
    return (
        <>
            {added && (
                <div className="mb-5 rounded-[20px] bg-[#DFF3E9] text-positive-dark p-5" role="status">
                    <p className="font-semibold text-[17px]">Added {added.codes.length} {added.codes.length === 1 ? 'student' : 'students'}{added.team ? ` to ${added.team}` : ''}. Write each code on their name badge:</p>
                    <p className="mt-2 font-mono text-[17px] text-ink">{added.codes.join(' · ')}</p>
                    <a href={`/admin/check-in/pass-cards.pdf?codes=${added.codes.join(',')}`} className="pill pill-navy mt-3 inline-flex no-underline">Print Their Pass Cards</a>
                    <p className="mt-2 text-sm">Each card has the code and a QR that opens the student's pass, so they can join their team from a phone, vote and give feedback.</p>
                </div>
            )}
            <p className="text-[15px] leading-relaxed mb-4">
                Students register with {orgName}, not on this site. Add them here when they arrive: each gets a code, is checked in,
                and joins a team now or in the team draw. Print their pass cards so they can join their team from a phone.{' '}
                <a href="/admin/check-in/pass-cards.pdf" className="font-semibold text-accent underline">Pass cards for every student added here (PDF)</a>
            </p>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <div>
                    <label htmlFor="names" className="field-label">First names, one per line (optional)</label>
                    <textarea id="names" rows={4} className="field-input !h-auto py-3" value={form.data.names} onChange={(e) => form.setData('names', e.target.value)}
                        aria-describedby="names-hint" />
                    <p id="names-hint" className="mt-1 text-sm text-soft">Only the Safeguarding Lead sees names. Screens show the code.</p>
                </div>
                <div className="flex flex-wrap gap-4">
                    <div className="w-40">
                        <label htmlFor="count" className="field-label">Or how many</label>
                        <input id="count" type="number" min={1} max={40} className="field-input" value={lines ? lines : form.data.count} disabled={lines > 0}
                            onChange={(e) => form.setData('count', e.target.value)} aria-invalid={form.errors.count ? 'true' : undefined} aria-describedby={form.errors.count ? 'count-error' : undefined} />
                    </div>
                    <div className="w-32">
                        <label htmlFor="age" className="field-label">Age (optional)</label>
                        <input id="age" type="number" min={childAges[0]} max={childAges[1]} className="field-input" value={form.data.age} onChange={(e) => form.setData('age', e.target.value)} />
                    </div>
                    <div className="flex-1 min-w-[200px]">
                        <label htmlFor="team_id" className="field-label">Team</label>
                        <select id="team_id" className="field-input" value={form.data.team_id} onChange={(e) => form.setData('team_id', e.target.value)}>
                            <option value="">No team yet: the team draw places them</option>
                            {teams.map((t) => <option key={t.id} value={t.id}>{t.label} ({t.teens} {t.teens === 1 ? 'student' : 'students'})</option>)}
                        </select>
                    </div>
                </div>
                {form.errors.count && <p id="count-error" className="field-error">{form.errors.count}</p>}
                <div className="max-w-[320px]">
                    <label htmlFor="form_ref" className="field-label">Signed paper form number (optional)</label>
                    <input id="form_ref" className="field-input" maxLength={40} value={form.data.form_ref} onChange={(e) => form.setData('form_ref', e.target.value)} aria-describedby="form_ref-hint" />
                    <p id="form_ref-hint" className="mt-1 text-sm text-soft">The fast path for a queue: the number on the signed form now, the details later.</p>
                </div>
                <label className="flex items-start gap-3 text-[15px]">
                    <input type="checkbox" className="w-5 h-5 mt-0.5" checked={form.data.consent} onChange={(e) => form.setData('consent', e.target.checked)}
                        aria-invalid={form.errors.consent ? 'true' : undefined} aria-describedby={form.errors.consent ? 'consent-error' : undefined} />
                    <span>{form.data.form_ref ? 'We hold the signed paper form for these students.' : `${orgName} has the parent or guardian consent for these students.`}</span>
                </label>
                {form.errors.consent && <p id="consent-error" className="field-error">{form.errors.consent}</p>}
                <div>
                    <button type="submit" className="pill pill-navy" disabled={form.processing}>
                        <UserPlus size={18} aria-hidden="true" /> Add {lines || form.data.count || ''} {(lines || Number(form.data.count)) === 1 ? 'Student' : 'Students'}
                    </button>
                </div>
            </form>
        </>
    );
}

export default function CheckIn({ recent, result: flashed, teams = [], added = null, pace = null }) {
    const { org } = usePage().props;
    const { data, setData, processing, reset } = useForm({ value: '' });
    const [result, setResult] = useState(flashed);
    const [synced, setSynced] = useState([]);
    const [scanning, setScanning] = useState(false);
    const [camError, setCamError] = useState(null);
    const videoRef = useRef(null);
    const canvasRef = useRef(null);
    const streamRef = useRef(null);
    const busy = useRef(false);
    const inputRef = useRef(null);

    const submit = (value) => {
        if (busy.current) return;
        busy.current = true;
        api('POST', '/admin/check-in', { value })
            .then((r) => {
                setResult(r);
                router.reload({ only: ['recent', 'pace'] });
            })
            .catch((e) => setResult(e.queued
                ? { ok: false, offline: true, message: `No signal: ${value.slice(0, 40)} is saved on this device and will check in when the signal returns. Check the code on the paper backup sheet before you admit them.` }
                : { ok: false, message: e.message }))
            .finally(() => {
                reset();
                setTimeout(() => (busy.current = false), 1500);
                inputRef.current?.focus();
            });
    };

    const stop = () => {
        streamRef.current?.getTracks().forEach((t) => t.stop());
        streamRef.current = null;
        setScanning(false);
    };

    const start = async () => {
        setCamError(null);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false });
            streamRef.current = stream;
            setScanning(true);
        } catch (e) {
            setCamError('The camera is not available. Type the code instead.');
        }
    };

    useEffect(() => {
        if (!scanning || !streamRef.current) return;
        let raf;
        let jsQR;
        const video = videoRef.current;
        video.srcObject = streamRef.current;
        video.play().catch(() => {});
        import('jsqr').then((m) => (jsQR = m.default));
        const tick = () => {
            if (video.readyState === video.HAVE_ENOUGH_DATA && jsQR && !busy.current) {
                const canvas = canvasRef.current;
                const w = Math.min(640, video.videoWidth);
                const h = Math.round((video.videoHeight / video.videoWidth) * w);
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(video, 0, 0, w, h);
                const img = ctx.getImageData(0, 0, w, h);
                const code = jsQR(img.data, w, h, { inversionAttempts: 'dontInvert' });
                if (code?.data) submit(code.data);
            }
            raf = requestAnimationFrame(tick);
        };
        raf = requestAnimationFrame(tick);
        return () => cancelAnimationFrame(raf);
    }, [scanning]);

    useEffect(() => stop, []);

    const resultBox = (
        <div aria-live="assertive" aria-atomic="true">
            {result && (
                <div className={`mb-5 flex gap-3 items-start rounded-[20px] p-5 text-[17px] font-semibold ${result.ok ? 'bg-[#DFF3E9] text-positive-dark' : result.offline ? 'bg-warm-bg text-warm-ink' : 'bg-[#FBE4E1] text-[#8E2318]'}`}>
                    {result.ok ? <CheckCircle2 size={26} aria-hidden="true" className="shrink-0" /> : <XCircle size={26} aria-hidden="true" className="shrink-0" />}
                    <span>{result.message}</span>
                </div>
            )}
        </div>
    );

    // One shared card; the side panel switches between these (owner, 7 Dec).
    const sections = [
        {
            id: 'checkin', label: 'Check in', icon: ScanLine, title: 'Check in', description: 'Type the code, or scan the QR pass',
            render: () => (
                <>
                    <StopOnLeave onLeave={stop} />
                    {resultBox}
                    <form onSubmit={(e) => { e.preventDefault(); if (data.value.trim()) submit(data.value); }} className="flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-[200px]">
                            <label htmlFor="value" className="field-label">Code on the pass</label>
                            <input ref={inputRef} id="value" className="field-input !text-xl uppercase tracking-wider" value={data.value}
                                onChange={(e) => setData('value', e.target.value)} placeholder="T-0042" autoComplete="off" autoCapitalize="characters" />
                        </div>
                        <button type="submit" className="pill pill-gold" disabled={processing}>Check In</button>
                    </form>
                    <h3 className="mt-6 font-semibold text-ink">Scan a pass</h3>
                    {scanning ? (
                        <div className="mt-2 relative rounded-2xl overflow-hidden bg-black aspect-[4/3] max-w-[520px]">
                            <video ref={videoRef} className="w-full h-full object-cover" playsInline muted aria-label="Camera preview" />
                            <div className="absolute inset-[18%] border-4 border-gold rounded-2xl pointer-events-none" aria-hidden="true" />
                        </div>
                    ) : (
                        <p className="mt-1 text-soft text-[15px]">Uses the phone's back camera. Nothing is recorded.</p>
                    )}
                    <canvas ref={canvasRef} className="hidden" />
                    <button type="button" onClick={scanning ? stop : start} className={`mt-4 pill ${scanning ? 'pill-outline' : 'pill-navy'} !normal-case !tracking-normal !text-[15px]`}>
                        {scanning ? <><CameraOff size={18} aria-hidden="true" /> Stop camera</> : <><Camera size={18} aria-hidden="true" /> Start camera</>}
                    </button>
                    {camError && <p className="field-error">{camError}</p>}
                </>
            ),
        },
        {
            id: 'students', label: 'Add students', icon: UserPlus, title: `Add students signed up with ${org?.name || 'the organisers'}`,
            description: 'A code each, checked in, into a team',
            render: () => <AddStudents teams={teams} added={added} />,
        },
        {
            id: 'recent', label: 'Just checked in', icon: History, badge: recent.length || undefined, title: 'Just checked in',
            render: () => (recent.length ? (
                <ul className="flex flex-col divide-y divide-line list-none p-0">
                    {recent.map((r) => (
                        <li key={r.code} className="flex justify-between py-2.5 text-[15px]">
                            <span><strong className="text-ink">{r.code}</strong> <span className="text-soft">{r.role}</span></span>
                            <span className="text-soft">{r.at}</span>
                        </li>
                    ))}
                </ul>
            ) : <p className="text-soft">Nobody yet.</p>),
        },
        ...(synced.length ? [{
            id: 'synced', label: 'Synced from this device', icon: RefreshCw, badge: synced.length, title: 'Synced from this device',
            description: 'Check-ins saved while there was no signal',
            footer: <button type="button" className="text-sm font-semibold underline min-h-11" onClick={() => setSynced([])}>Clear this list</button>,
            render: () => (
                <ul className="flex flex-col gap-2 list-none p-0 text-[15px]">
                    {synced.map((r, i) => (
                        <li key={i} className={`flex gap-2 items-start font-semibold ${r.ok ? 'text-positive-dark' : 'text-[#8E2318]'}`}>
                            {r.ok ? <CheckCircle2 size={18} aria-hidden="true" className="shrink-0 mt-0.5" /> : <XCircle size={18} aria-hidden="true" className="shrink-0 mt-0.5" />}{r.message}
                        </li>
                    ))}
                </ul>
            ),
        }] : []),
    ];

    return (
        <AdminLayout title="Check-in" eyebrow="Scan a QR pass, or type the code (for example T-0042)"
            sections={sections} sectionsTitle="Check-in"
            summary={pace ? [
                { label: 'Per minute', hint: 'over the last 10 minutes', value: pace.perMinute, icon: Gauge, color: '#0563C0' },
                { label: 'Checked in', hint: `of ${pace.expected} confirmed`, value: pace.in, icon: CheckCircle2, color: '#04478F' },
            ] : undefined}
            toolbar={[
                linkAction('sheet', 'Paper backup (PDF)', '/admin/check-in/sheet.pdf', FileDown),
                linkAction('kiosk', 'Walk-in kiosk (adults)', '/participant?kiosk=1', MonitorSmartphone),
            ]}>
            {/* Runs the offline sync; shows only while something is waiting or has just synced. */}
            <OfflineChip onSynced={(d) => { if (d.synced?.length) { setSynced(d.synced); setResult(null); router.reload({ only: ['recent', 'pace'] }); } }} />
        </AdminLayout>
    );
}

/** Stops the camera when the person switches to another section. */
function StopOnLeave({ onLeave }) {
    useEffect(() => () => onLeave(), []); // eslint-disable-line react-hooks/exhaustive-deps
    return null;
}
