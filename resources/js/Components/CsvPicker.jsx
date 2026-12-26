import { useId, useRef, useState } from 'react';
import { FileSpreadsheet } from 'lucide-react';

/*
 * A spreadsheet saved as CSV, read in the browser and turned into the same lines a paste gives (ROADMAP-V5 A2,
 * DECISIONS 115). The file never leaves the device: nothing is uploaded, only the lines the person checks and puts in
 * the box are sent, when they send the form. Commas, semicolons or tabs; quoted cells; a byte-order mark; first and
 * last names in two columns; an age or a date of birth (age worked out on the event day).
 */

export const MAX_BYTES = 1024 * 1024;

/** RFC 4180 rows, with the delimiter guessed from the first line. */
export function parseCsv(text) {
    const src = text.replace(/^﻿/, '');
    const first = src.split(/\r\n|\r|\n/, 1)[0] ?? '';
    const count = (ch) => first.split(ch).length - 1;
    const delim = ['\t', ';', ','].reduce((best, ch) => (count(ch) > count(best) ? ch : best), ',');
    const rows = [];
    let row = [];
    let cell = '';
    let quoted = false;
    for (let i = 0; i < src.length; i += 1) {
        const c = src[i];
        if (quoted) {
            if (c === '"' && src[i + 1] === '"') { cell += '"'; i += 1; }
            else if (c === '"') quoted = false;
            else cell += c;
        } else if (c === '"' && cell === '') quoted = true;
        else if (c === delim) { row.push(cell); cell = ''; }
        else if (c === '\n' || c === '\r') {
            if (c === '\r' && src[i + 1] === '\n') i += 1;
            row.push(cell); rows.push(row); row = []; cell = '';
        } else cell += c;
    }
    if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
    return rows.map((r) => r.map((x) => x.replace(/\s+/g, ' ').trim())).filter((r) => r.some((x) => x !== ''));
}

/** Age on a given day from "2012-03-04", "04/03/2012" or "4.3.2012" (day first, as in Kenya); null if not a date. */
export function ageFrom(value, on) {
    const v = String(value ?? '').trim();
    if (/^\d{1,2}$/.test(v)) return Number(v);
    let y; let m; let d;
    let hit = v.match(/^(\d{4})[-/.](\d{1,2})[-/.](\d{1,2})$/);
    if (hit) [, y, m, d] = hit.map(Number);
    else if ((hit = v.match(/^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$/))) [, d, m, y] = hit.map(Number);
    else return null;
    if (m < 1 || m > 12 || d < 1 || d > 31) return null;
    const day = on ? new Date(`${on}T12:00:00`) : new Date();
    let age = day.getFullYear() - y;
    if (day.getMonth() + 1 < m || (day.getMonth() + 1 === m && day.getDate() < d)) age -= 1;
    return age >= 0 && age < 120 ? age : null;
}

const norm = (s) => String(s ?? '').toLowerCase().replace(/[^a-z]/g, '');

/** The column whose header matches one of the words, or -1. */
function guess(header, words, not = -1) {
    const h = header.map(norm);
    for (const w of words) {
        const i = h.findIndex((x, k) => k !== not && x === w);
        if (i >= 0) return i;
    }
    for (const w of words) {
        const i = h.findIndex((x, k) => k !== not && x.includes(w));
        if (i >= 0) return i;
    }
    return -1;
}

/**
 * The button, the column choice and a preview. `fields` says what each line is made of, for example
 * [{ key: 'name', label: 'Name', words: ['name', 'student'], name: true, required: true }, { key: 'age', label: 'Age or date of birth', age: true }].
 * A field with `name` can add a second column (a surname). `onUse(text, count)` gets the lines, joined by tabs.
 */
export default function CsvPicker({ fields, onUse, eventDate, label = 'Choose a CSV File', max = 500, className = '' }) {
    const id = useId();
    const input = useRef(null);
    const [file, setFile] = useState(null);
    const [error, setError] = useState('');
    const [map, setMap] = useState({});
    const [header, setHeader] = useState(true);

    const read = async (f) => {
        setError('');
        setFile(null);
        if (!f) return;
        if (f.size > MAX_BYTES) { setError('That file is over 1 MB. Save just the list as CSV and try again.'); return; }
        const text = await f.text();
        if (/\u0000/.test(text.slice(0, 2000))) { setError('That is not a CSV file. In your spreadsheet choose File → Save As (or Download) → CSV.'); return; }
        const rows = parseCsv(text);
        if (!rows.length) { setError('That file is empty.'); return; }
        const cols = Math.max(...rows.map((r) => r.length));
        const head = rows[0];
        const next = {};
        fields.forEach((fd) => {
            next[fd.key] = guess(head, fd.words ?? [norm(fd.label)]);
            if (fd.name) {
                const first = guess(head, ['firstname', 'forename', 'givenname', 'first']);
                const last = guess(head, ['lastname', 'surname', 'familyname', 'last'], first);
                if (first >= 0 && last >= 0) { next[fd.key] = first; next[`${fd.key}_2`] = last; }
            }
        });
        const known = Object.values(next).some((i) => i >= 0);
        fields.forEach((fd, k) => { if (next[fd.key] < 0 && !known) next[fd.key] = k < cols ? k : -1; });
        setMap(next);
        setHeader(known || rows[0].every((x) => !/\d/.test(x)));
        setFile({ name: f.name, rows, cols });
    };

    const body = file ? file.rows.slice(header ? 1 : 0) : [];
    const cell = (r, i) => (i >= 0 ? r[i] ?? '' : '');
    const lines = body.map((r) => fields.map((fd) => {
        let v = cell(r, map[fd.key]);
        if (fd.name && map[`${fd.key}_2`] >= 0) v = `${v} ${cell(r, map[`${fd.key}_2`])}`.trim();
        if (fd.age && v !== '') { const a = ageFrom(v, eventDate); v = a == null ? v : String(a); }
        return v.replace(/\t/g, ' ');
    }));
    const usable = lines.filter((l) => fields.every((fd, k) => !fd.required || l[k] !== ''));
    const skipped = lines.length - usable.length;
    const columns = file ? Array.from({ length: file.cols }, (_, i) => ({ value: i, label: header && file.rows[0][i] ? `${String.fromCharCode(65 + (i % 26))}: ${file.rows[0][i]}` : `Column ${String.fromCharCode(65 + (i % 26))}` })) : [];

    const use = () => {
        onUse(usable.slice(0, max).map((l) => l.join('\t').replace(/\t+$/, '')).join('\n'), Math.min(usable.length, max));
        setFile(null);
        if (input.current) input.current.value = '';
    };

    return (
        <div className={className} data-csv-picker>
            {/* Read here, never uploaded: see the note above. */}
            <input ref={input} id={id} type="file" accept=".csv,.tsv,.txt,text/csv,text/plain,text/tab-separated-values" className="sr-only" data-reads-locally
                onChange={(e) => read(e.target.files?.[0])} />
            <label htmlFor={id} className="inline-flex items-center gap-2 min-h-11 px-4 rounded-full border border-line bg-white text-ink text-[15px] font-semibold cursor-pointer hover:bg-page focus-within:outline focus-within:outline-3 focus-within:outline-accent">
                <FileSpreadsheet size={18} aria-hidden="true" /> {label}
            </label>
            <span className="ml-3 text-sm text-soft">Saved from Excel or Google Sheets. It stays on this device until you send the form.</span>
            {error && <p className="field-error" role="alert">{error}</p>}
            {file && (
                <div className="mt-3 rounded-2xl border border-line bg-page p-4 flex flex-col gap-3" role="group" aria-label={`Columns in ${file.name}`}>
                    <p className="m-0 text-[15px] text-ink"><strong>{file.name}</strong>: {body.length} {body.length === 1 ? 'row' : 'rows'}. Check which column is which.</p>
                    <label className="flex items-center gap-2.5 min-h-11 text-[15px] cursor-pointer">
                        <input type="checkbox" className="h-5 w-5 accent-accent" checked={header} onChange={(e) => setHeader(e.target.checked)} />
                        The first row is column names
                    </label>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {fields.flatMap((fd) => [fd, ...(fd.name ? [{ ...fd, key: `${fd.key}_2`, label: `${fd.label}: surname column (optional)`, required: false, second: true }] : [])]).map((fd) => (
                            <div key={fd.key}>
                                <label htmlFor={`${id}-${fd.key}`} className="field-label">{fd.label}{fd.required ? ' *' : ''}</label>
                                <select id={`${id}-${fd.key}`} className="field-input" value={map[fd.key] ?? -1} onChange={(e) => setMap((m) => ({ ...m, [fd.key]: Number(e.target.value) }))}>
                                    <option value={-1}>{fd.second ? 'None: the name is in one column' : 'Not in this file'}</option>
                                    {columns.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                                </select>
                            </div>
                        ))}
                    </div>
                    {usable.length > 0 && (
                        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="First rows, as they will be added">
                            <table className="text-sm w-full">
                                <caption className="sr-only">First rows, as they will be added</caption>
                                <thead><tr>{fields.map((fd) => <th key={fd.key} scope="col" className="text-left font-semibold text-soft pr-4 pb-1">{fd.age ? "Age" : fd.label}</th>)}</tr></thead>
                                <tbody>{usable.slice(0, 5).map((l, i) => <tr key={i}>{l.map((v, k) => <td key={k} className="pr-4 py-0.5 text-ink">{v}</td>)}</tr>)}</tbody>
                            </table>
                        </div>
                    )}
                    <p className="m-0 text-sm text-soft">
                        {usable.length > max ? `Only the first ${max} rows are added; send the rest in a second batch. ` : ''}
                        {skipped > 0 ? `${skipped} ${skipped === 1 ? 'row' : 'rows'} left out: no ${fields.filter((f) => f.required).map((f) => f.label.toLowerCase()).join(', or no ')}.` : ''}
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className="pill pill-navy !normal-case !tracking-normal !text-[15px]" disabled={!usable.length} onClick={use}>
                            Add {Math.min(usable.length, max)} {Math.min(usable.length, max) === 1 ? 'Row' : 'Rows'} to the Box
                        </button>
                        <button type="button" className="pill pill-outline !normal-case !tracking-normal !text-[15px]" onClick={() => { setFile(null); if (input.current) input.current.value = ''; }}>Cancel</button>
                    </div>
                </div>
            )}
        </div>
    );
}
