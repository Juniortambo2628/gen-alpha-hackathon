import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Modal, confirmAction } from '@okjt/ui';
import { CheckCircle2, ClipboardList, ClipboardPen, ExternalLink, Hourglass, ListChecks, School, Upload } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';
import { FamilyForm } from './Families';
import PartsDialog from '../../Components/PartsDialog';
import SchoolConsentFields, { blankSchool, SCHOOL_PARTS } from '../../Components/SchoolConsentFields';
import CsvPicker from '../../Components/CsvPicker';

/**
 * Pre-registered children (DECISIONS 105): names from school lists and partial paper forms, pasted from the
 * spreadsheet. Nobody here has a pass or consent yet. At the desk, the organiser searches the child's name and
 * presses Register, which opens the family form with the name filled in; the parent completes the rest.
 * Organisers see E- codes and initials; a full name shows only for the name they searched. The Lead sees all.
 */
function ImportForm({ onClose }) {
    const { data, setData, post, processing, errors } = useForm({ rows: '' });
    const markFirst = (el) => el?.setAttribute('autofocus', '');
    const submit = (e) => {
        e.preventDefault();
        post('/admin/families/expected', { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <Modal
            open
            onClose={onClose}
            sheet
            maxWidth="lg"
            title="Add children from a list"
            description="Paste the rows from the spreadsheet, or choose the sheet saved as CSV: child’s name, parent or teacher, source (the school or list). A header row is skipped, and so are rows with no child’s name. Nobody is emailed or texted."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="expected-form" className="pill pill-navy !text-[15px]" disabled={processing}>
                        {processing ? 'Adding…' : 'Add to the List'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="expected-form" onSubmit={submit} className="grid gap-5" noValidate>
                <CsvPicker max={500} onUse={(text) => setData('rows', data.rows.trim() ? `${data.rows.trim()}\n${text}` : text)}
                    fields={[
                        { key: 'child', label: 'Child’s name', name: true, required: true, words: ['child', 'childname', 'student', 'studentname', 'learner', 'fullname', 'name'] },
                        { key: 'contact', label: 'Parent or teacher', words: ['parent', 'guardian', 'parentname', 'teacher', 'contact'] },
                        { key: 'source', label: 'Source', words: ['source', 'school', 'list', 'note'] },
                    ]} />
                <div>
                    <label htmlFor="expected-rows" className="text-sm font-semibold text-ink">Rows from the spreadsheet</label>
                    <textarea ref={markFirst} id="expected-rows" rows={10} className="field-input !h-auto py-3 font-mono text-sm" value={data.rows}
                        onChange={(e) => setData('rows', e.target.value)} aria-describedby="expected-hint" aria-invalid={errors.rows ? 'true' : undefined}
                        placeholder={'Zawadi Example\tJuma Example (teacher)\tSample School list\nBaraka Example\tAmina Example\tParent form'} />
                    <p id="expected-hint" className="mt-1 text-sm text-soft">Children already on the list are left as they are. Pasting the same sheet again adds only the new rows.</p>
                    {errors.rows && <p className="mt-1 text-sm font-semibold text-[#A3271B]" role="alert">{errors.rows}</p>}
                </div>
            </form>
        </Modal>
    );
}

/**
 * A school representative's consent, recorded at the desk (DECISIONS 109): for everyone waiting on one of the pasted
 * lists, or for students typed in. They are confirmed with T- codes straight away.
 */
function SchoolConsentForm({ school, tracks, onClose }) {
    const form = useForm(blankSchool(school.options.today, true));
    const submit = (e) => {
        e.preventDefault();
        form.post('/admin/families/school-consent', { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <PartsDialog
            parts={SCHOOL_PARTS}
            errors={form.errors}
            onClose={onClose}
            title="Record school consent"
            description="A teacher or head consents once for a list of their students. Every student is confirmed with a code and a pass. Nobody else is emailed or texted."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="school-form" className="pill pill-navy !text-[15px]" disabled={form.processing}>
                        {form.processing ? 'Saving…' : 'Confirm Students'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="school-form" onSubmit={submit} className="grid gap-6" noValidate>
                <SchoolConsentFields form={form} options={school.options} staff lists={school.lists} tracks={tracks} />
            </form>
        </PartsDialog>
    );
}

function GrantsDialog({ grants, canSeeNames, onClose }) {
    return (
        <Modal open onClose={onClose} sheet maxWidth="3xl" title="School consents" description="Each school representative’s consent, newest first. Only the Safeguarding Lead sees who signed.">
            {/* Focusable, so a keyboard can scroll the list on a phone (axe: scrollable-region-focusable). */}
            <div tabIndex={0} role="region" aria-label="School consents list" className="outline-none focus-visible:ring-2 focus-visible:ring-accent rounded-xl">
            <ResponsiveTable caption="School consents recorded, newest first" rows={grants.map((g) => ({ ...g, id: g.code }))} columns={[
                { key: 'code', label: 'Code' },
                { key: 'school', label: 'School', wrap: true },
                { key: 'students', label: 'Students' },
                { key: 'photos', label: 'Photos' },
                { key: 'source', label: 'From' },
                ...(canSeeNames ? [{ key: 'rep', label: 'Representative', wrap: true }] : []),
                { key: 'entered', label: 'When' },
            ]} />
            </div>
        </Modal>
    );
}

export default function Expected({ rows, summary, options, q, searching, canSeeNames, school }) {
    const [consenting, setConsenting] = useState(false);
    const [showGrants, setShowGrants] = useState(false);
    const [importing, setImporting] = useState(false);
    const [registering, setRegistering] = useState(null);
    const [query, setQuery] = useState(q);
    const search = (e) => {
        e.preventDefault();
        router.get('/admin/families/expected', query.trim() ? { q: query.trim() } : {}, { preserveState: true, preserveScroll: true, replace: true });
    };
    const clear = () => { setQuery(''); router.get('/admin/families/expected', {}, { preserveState: true, replace: true }); };
    const link = 'min-h-11 text-sm font-semibold text-accent underline text-left';
    const columns = [
        { key: 'code', label: 'Code' },
        { key: 'child', label: 'Child' },
        { key: 'contact', label: 'Parent or teacher' },
        { key: 'note', label: 'Source', wrap: true },
        { key: 'status', label: 'Status', render: (r) => (r.waiting ? <span className="badge badge-no">Waiting</span> : <span className="badge badge-ok">{r.status}</span>) },
        {
            key: 'actions', label: 'Actions', render: (r) => (r.waiting ? (
                <div className="flex items-center gap-x-4">
                    {r.prefill
                        ? <button type="button" className={link} onClick={() => setRegistering(r.prefill)}>Register<span className="sr-only"> {r.code}</span></button>
                        : <span className="text-sm text-soft">Search the name to register</span>}
                    <button type="button" className={link} onClick={async () => (await confirmAction({ title: `Take ${r.code} off the pre-registered list?`, confirmLabel: 'Take Off', tone: 'danger' })) && router.delete(`/admin/families/expected/${r.id}`, { preserveScroll: true })}>
                        Take off<span className="sr-only"> {r.code}</span>
                    </button>
                </div>
            ) : '—'),
        },
    ];
    return (
        <AdminLayout
            fill
            title="Pre-registered children"
            eyebrow="Children named on school lists and partial paper forms. They have no pass and no consent yet. When the family arrives, search the child’s name and press Register: the parent completes the form and the child gets a T- code."
            summary={[
                { label: 'Waiting', hint: 'not registered yet', value: summary.waiting, icon: Hourglass, color: '#9A3412' },
                { label: 'Registered', hint: 'family form done', value: summary.registered, icon: CheckCircle2, color: '#0563C0' },
                { label: 'On the list', hint: `${summary.lists} school ${summary.lists === 1 ? 'list' : 'lists'}`, value: summary.total, icon: ClipboardList, color: '#04478F' },
            ]}
            toolbar={[
                { id: 'import', label: 'Add from a list', icon: Upload, onClick: () => setImporting(true) },
                ...(school ? [
                    { id: 'school', label: 'Record school consent', icon: School, onClick: () => setConsenting(true) },
                    ...(school.grants.length ? [{ id: 'grants', label: `School consents (${school.grants.length})`, icon: ListChecks, onClick: () => setShowGrants(true) }] : []),
                    linkAction('school-public', 'Public form for schools', '/school', ExternalLink),
                ] : []),
                linkAction('families', 'Family registration', '/admin/families', ClipboardPen),
            ]}
        >
            {importing && <ImportForm onClose={() => setImporting(false)} />}
            {showGrants && <GrantsDialog grants={school.grants} canSeeNames={canSeeNames} onClose={() => setShowGrants(false)} />}
            {consenting && <SchoolConsentForm school={school} tracks={options.tracks} onClose={() => setConsenting(false)} />}
            {registering && <FamilyForm options={options} from={registering} onClose={() => setRegistering(null)} />}
            <ListPanel title="Pre-registered">
                <form onSubmit={search} role="search" aria-label="Find a pre-registered child" className="mb-3 flex flex-wrap items-end gap-3 shrink-0">
                    <div className="flex-1 min-w-[220px]">
                        <label htmlFor="expected-q" className="field-label">Child’s name</label>
                        <input id="expected-q" className="field-input" value={query} onChange={(e) => setQuery(e.target.value)}
                            placeholder="First or last name, at least 3 letters" autoComplete="off" aria-describedby="expected-q-hint" />
                        <p id="expected-q-hint" className="mt-1 text-sm text-soft">
                            {canSeeNames ? 'You see every name.' : 'The list shows initials. A full name shows only when you search for it.'}
                        </p>
                    </div>
                    <button type="submit" className="pill pill-navy !text-[15px]">Find</button>
                    {searching && <button type="button" className="pill pill-outline !text-[15px]" onClick={clear}>Show All</button>}
                </form>
                {searching && (
                    <p role="status" className="mb-2 text-[15px] text-ink shrink-0">
                        {rows.length ? `${rows.length} ${rows.length === 1 ? 'child matches' : 'children match'} “${q}”.` : `Nobody on the list matches “${q}”. Register the family from Family registration instead.`}
                    </p>
                )}
                <ResponsiveTable caption="Pre-registered children, in the order they were added" columns={columns} rows={rows}
                    empty={searching ? 'No match.' : 'Nobody yet. Press Add from a list on the toolbar and paste the rows from the spreadsheet.'} />
            </ListPanel>
        </AdminLayout>
    );
}
