import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Baby, CameraOff, ClipboardList, ClipboardPen, ExternalLink, Home } from 'lucide-react';
import AdminLayout, { linkAction } from '../../Layouts/AdminLayout';
import { ListPanel, ResponsiveTable } from '../../Components/admin';
import FamilyFields, { blankFamily, FAMILY_PARTS } from '../../Components/FamilyFields';
import PartsDialog from '../../Components/PartsDialog';

/**
 * Toto Tech Festival family registration (DECISIONS 103): organisers type in the signed paper form,
 * one per household, section by section as on the paper. Each child gets a T- code to write on the form.
 * Organisers see codes only; the Safeguarding Lead also sees names and the parent's phone.
 */
export function FamilyForm({ options, onClose, from = null }) {
    // Started from the pre-registered list (DECISIONS 105): the child's name and the school are filled in.
    const start = blankFamily(options.today, true);
    const form = useForm(from ? {
        ...start,
        mobilising_partner: from.partner || '',
        mobilised_by: from.contact || '',
        children: [{ ...start.children[0], name: from.name, expected_id: from.id }],
    } : start);
    const { post, processing, errors } = form;
    const linkError = Object.entries(errors).find(([k]) => k.endsWith('expected_id'))?.[1];
    // After the dialog has taken the focus: typing starts in the first field.
    useEffect(() => { document.getElementById('f-parent_first_name')?.focus(); }, []);
    const submit = (e) => {
        e.preventDefault();
        post('/admin/families', { preserveScroll: true, onSuccess: onClose });
    };
    return (
        <PartsDialog
            parts={FAMILY_PARTS}
            errors={errors}
            onClose={onClose}
            title="Register a family"
            description="Type in the signed paper form, section by section. Fields marked * are needed, as on the paper. Nobody is emailed or texted."
            footer={(
                <div className="flex flex-wrap gap-3">
                    <button type="submit" form="family-form" className="pill pill-navy !text-[15px]" disabled={processing}>
                        {processing ? 'Saving…' : 'Save and Give Codes'}
                    </button>
                    <button type="button" className="pill pill-outline !text-[15px]" onClick={onClose}>Cancel</button>
                </div>
            )}
        >
            <form id="family-form" onSubmit={submit} className="grid gap-6" noValidate>
                {from && (
                    <p className="rounded-2xl bg-tint px-4 py-3 text-[15px] text-ink">
                        From the pre-registered list, <strong>{from.code}</strong>. Check the child&rsquo;s name with the parent, then fill in the rest from them.
                    </p>
                )}
                {linkError && <p className="field-error !mt-0" role="alert">{linkError}</p>}
                <FamilyFields form={form} options={options} staff />
            </form>
        </PartsDialog>
    );
}

export default function Families({ rows, summary, options, added, canSeeNames }) {
    const [open, setOpen] = useState(false);
    const columns = [
        { key: 'code', label: 'Family' },
        { key: 'source', label: 'From' },
        { key: 'children', label: 'Children (age)' },
        { key: 'tracks', label: 'Tracks' },
        { key: 'media', label: 'Photos', render: (r) => (r.media === 'opt_out' ? <span className="badge badge-no">No photos</span> : <span className="badge badge-ok">Opt in</span>) },
        { key: 'accompanied', label: 'Comes with' },
        { key: 'residence', label: 'Residence' },
        { key: 'partner', label: 'Partner' },
        { key: 'entered', label: 'Entered' },
        ...(canSeeNames ? [{ key: 'parent', label: 'Parent' }, { key: 'names', label: 'Children', wrap: true }, { key: 'contacts', label: 'Emergency and companion', wrap: true }] : []),
    ];
    return (
        <AdminLayout
            fill
            title="Family registration"
            search="Search by code, residence or partner"
            eyebrow="Type in each signed paper form, or send parents and volunteers to the public form at /family. Children get T- codes. Codes only here; the Safeguarding Lead also sees names."
            summary={[
                { label: 'Families', hint: `${summary.online} online, ${summary.families - summary.online} at the desk`, value: summary.families, icon: Home, color: '#0563C0' },
                { label: 'Children', hint: `${summary.tracks['5-8']} · ${summary.tracks['9-12']} · ${summary.tracks['13-17']} by track`, value: summary.children, icon: Baby, color: '#04478F' },
                { label: 'No-Photo', hint: 'children who need the wristband', value: summary.noPhoto, icon: CameraOff, color: '#9A3412' },
            ]}
            toolbar={[
                { id: 'family', label: 'Register a family', icon: ClipboardPen, onClick: () => setOpen(true) },
                linkAction('expected', 'Pre-registered list', '/admin/families/expected', ClipboardList),
                linkAction('public', 'Public form for parents', '/family', ExternalLink),
            ]}
        >
            {open && <FamilyForm options={options} onClose={() => setOpen(false)} />}
            <ListPanel title="Families">
                {added && (
                    <div role="status" className="mb-3 rounded-2xl bg-tint px-4 py-3 text-[15px] text-ink shrink-0">
                        <strong>{added.code}</strong>: {added.codes.join(', ')}. Write these codes on the paper form.
                        {added.noPhoto && <> <strong>No-Photo wristband</strong> for each child.</>}
                    </div>
                )}
                <ResponsiveTable caption="Families registered, newest first" columns={columns} rows={rows} empty="No families yet. Press Register a family on the toolbar to type in the first paper form." />
            </ListPanel>
        </AdminLayout>
    );
}
