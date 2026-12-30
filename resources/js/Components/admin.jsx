import { useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { confirmAction } from '@okjt/ui';
import { AdminPagination, useSearch } from '@okjt/dashboard';
import titleCase from './titleCase';

export const CONSENT_BADGE = {
    given: ['badge-ok', 'Confirmed'],
    pending: ['badge-wait', 'Waiting'],
    declined: ['badge-no', 'Declined'],
    lawyers_hub: ['badge-ok', (org) => org?.name || 'the organisers'], // held by the organisation running the event (DECISIONS 122)
    school: ['badge-ok', 'School'],
    self: ['badge-ok', 'Self (adult)'],
    paper: ['badge-ok', 'Paper form'],
};

export const STATUS_BADGE = {
    pending_consent: ['badge-wait', 'Waiting for consent'],
    confirmed: ['badge-ok', 'Confirmed'],
    checked_in: ['badge-in', 'Checked in'],
    withdrawn: ['badge-no', 'Withdrawn'],
};

export function Badge({ map, value }) {
    const { org } = usePage().props;
    if (value == null || value === '') return '—';
    const [cls, label] = map[value] || ['badge-ok', value];
    return <span className={`badge ${cls}`}>{typeof label === 'function' ? label(org) : label}</span>;
}

/** Deletes one person's details for good, at their request or their parent's (DECISIONS 137). Safeguarding Lead only. */
export function EraseButton({ id, code, adult = false }) {
    const ask = async () => (await confirmAction({
        title: `Delete the details of ${code} for good?`,
        message: `${adult
            ? 'Their name, email, phone and messages go. A staff login is separate: see Staff accounts.'
            : "The child's name and access needs, the parent's details and their messages go."} The code stays, with no name. This cannot be undone.`,
        confirmLabel: 'Delete Details',
    })) && router.post(`/admin/registrations/${id}/erase`, {}, { preserveScroll: true });
    return (
        <button type="button" className="min-h-11 px-3 rounded-lg border border-line text-sm whitespace-nowrap" onClick={ask}>
            Delete Details<span className="sr-only"> of {code}</span>
        </button>
    );
}

export function Panel({ title, aside, children, className = '' }) {
    return (
        <section className={`bg-white border border-line rounded-[24px] p-5 sm:p-7 ${className}`}>
            {(title || aside) && (
                <div className="flex flex-wrap justify-between items-baseline gap-3 mb-4">
                    {title && <h2 className="font-display font-semibold text-ink text-[22px] sm:text-[26px]">{title}</h2>}
                    {aside && <span className="text-[15px] text-soft">{aside}</span>}
                </div>
            )}
            {children}
        </section>
    );
}

/**
 * The card for a page's main list (roadmap v3, I3). On a laptop (`fit`) it takes the rest of the window:
 * its title and the table's pager stay put and only the rows scroll, under a header row that stays in view.
 * On phones it flows as normal.
 */
export function ListPanel({ title, aside, header, children, className = '' }) {
    const head = header || ((title || aside) && (
        <div className="flex flex-wrap justify-between items-baseline gap-3 mb-3 shrink-0">
            {title && <h2 className="font-display font-semibold text-ink text-[20px] sm:text-[22px]">{title}</h2>}
            {aside && <span className="text-[15px] text-soft">{aside}</span>}
        </div>
    ));
    return (
        <section className={`list-panel flex flex-col fit:flex-1 fit:min-h-0 bg-white border border-line rounded-[24px] p-4 sm:p-5 ${className}`}>
            {head}
            {children}
        </section>
    );
}

/** Rows whose shown values contain the toolbar search (case and accents ignored). */
const fold = (v) => String(v ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
export function matchesSearch(row, columns, query) {
    const q = fold(query).trim();
    if (!q) return true;
    return columns.some((c) => {
        const v = c.search ? c.search(row) : row[c.key];
        return (typeof v === 'string' || typeof v === 'number') && fold(v).includes(q);
    });
}

/**
 * A table that becomes stacked cards on phones (no squeezed columns).
 * - Its header row stays in view while the rows scroll (the table scrolls inside its own box).
 * - Long lists come in pages of `pageSize`; every page keeps the height of a full one, so the pager
 *   never jumps and tables side by side line up (`even`).
 * - Cells stay on one line; a column of sentences sets `wrap: true`.
 * - The floating toolbar's search narrows the rows (any text or number column, or `column.search(row)`).
 */
export function ResponsiveTable({ columns, rows, rowKey = 'id', caption, empty = 'Nothing here yet.', pageSize = 10, even = false }) {
    const { searchQuery } = useSearch();
    const shown = useMemo(() => rows.filter((r) => matchesSearch(r, columns, searchQuery)), [rows, columns, searchQuery]);
    const [page, setPage] = useState(1);
    const pages = Math.max(1, Math.ceil(shown.length / pageSize));
    useEffect(() => { setPage(1); }, [searchQuery]);
    useEffect(() => { if (page > pages) setPage(pages); }, [page, pages]);
    const slice = shown.slice((page - 1) * pageSize, page * pageSize);
    const scroller = useRef(null);
    const go = (p) => { setPage(p); scroller.current?.scrollTo({ top: 0 }); };
    // A full page's height, so short pages and short tables keep the same shape.
    const keepHeight = even || shown.length > pageSize;
    const minHeight = keepHeight ? `calc(var(--row-h) * ${pageSize} + var(--head-h))` : undefined;

    if (!rows.length) return <p className="text-soft">{empty}</p>;
    const cell = (c, r) => (c.render ? c.render(r) : r[c.key] ?? '—');
    return (
        <>
            {!shown.length && <p className="text-soft" role="status">Nothing matches “{searchQuery}”.</p>}
            {shown.length > 0 && (
                <div ref={scroller} className="table-scroll hidden md:block" style={{ minHeight }} tabIndex={0} role="region" aria-label={`${caption || 'Table'} (scrolls)`}>
                    <table className="admin-table">
                        {caption && <caption className="sr-only">{caption}</caption>}
                        <thead>
                            <tr>{columns.map((c) => <th key={c.key} scope="col">{titleCase(c.label)}</th>)}</tr>
                        </thead>
                        <tbody>
                            {slice.map((r) => (
                                <tr key={r[rowKey]}>{columns.map((c) => <td key={c.key} className={c.wrap ? 'cell-wrap' : undefined}>{cell(c, r)}</td>)}</tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <ul className="md:hidden flex flex-col gap-3 list-none p-0" aria-label={caption}>
                {slice.map((r) => (
                    <li key={r[rowKey]} className="border border-line rounded-2xl p-4">
                        <dl className="grid grid-cols-[110px_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-[15px]">
                            {columns.map((c, i) => (
                                <div key={c.key} className="contents">
                                    <dt className={`text-soft ${i === 0 ? 'sr-only' : ''}`}>{c.label}</dt>
                                    <dd className={`m-0 min-w-0 [overflow-wrap:anywhere] ${i === 0 ? 'col-span-2 font-bold text-ink text-lg' : ''}`}>{cell(c, r)}</dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>
            {(pages > 1 || keepHeight) && shown.length > 0 && (
                <div className="table-pager shrink-0 mt-3 -mx-2">
                    <AdminPagination currentPage={page} pageSize={pageSize} totalItems={shown.length} onPageChange={go} />
                </div>
            )}
        </>
    );
}
