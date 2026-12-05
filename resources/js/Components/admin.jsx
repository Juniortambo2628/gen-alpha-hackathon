import { useEffect, useRef } from 'react';
import { AdminListPanel } from '@okjt/dashboard';
import titleCase from './titleCase';

export const CONSENT_BADGE = {
    given: ['badge-ok', 'Confirmed'],
    pending: ['badge-wait', 'Waiting'],
    declined: ['badge-no', 'Declined'],
};

export const STATUS_BADGE = {
    pending_consent: ['badge-wait', 'Waiting for consent'],
    confirmed: ['badge-ok', 'Confirmed'],
    checked_in: ['badge-in', 'Checked in'],
    withdrawn: ['badge-no', 'Withdrawn'],
};

export function Badge({ map, value }) {
    const [cls, label] = map[value] || ['badge-ok', value];
    return <span className={`badge ${cls}`}>{label}</span>;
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
 * A panel for a long list on a `fill` page (roadmap v3, I3): on a laptop the page fits the window and
 * only this list scrolls, so the hero, filters and toolbar stay in view. On phones it flows as normal.
 */
export function ListPanel({ title, aside, header, label, children }) {
    // The kit's scroll region takes no attributes; make it reachable by keyboard (axe: scrollable-region-focusable).
    const marker = useRef(null);
    useEffect(() => {
        const region = marker.current?.closest('[data-scroll-region]');
        if (region) {
            region.tabIndex = 0;
            region.setAttribute('role', 'region');
            region.setAttribute('aria-label', `${label || title || 'List'} (scrolls)`);
        }
    }, [label, title]);
    const head = header || ((title || aside) && (
        <div className="flex flex-wrap justify-between items-baseline gap-3 mb-4">
            {title && <h2 className="font-display font-semibold text-ink text-[22px] sm:text-[26px]">{title}</h2>}
            {aside && <span className="text-[15px] text-soft">{aside}</span>}
        </div>
    ));
    return (
        <AdminListPanel plain header={head} className="bg-white border border-line rounded-[24px] p-5 sm:p-7">
            <span ref={marker} hidden />
            {children}
        </AdminListPanel>
    );
}

/** A table that becomes stacked cards on phones (no squeezed columns). */
export function ResponsiveTable({ columns, rows, rowKey = 'id', caption, empty = 'Nothing here yet.' }) {
    if (!rows.length) return <p className="text-soft">{empty}</p>;
    return (
        <>
            <div className="hidden md:block overflow-x-auto" tabIndex={0} role="region" aria-label={caption || "Table"}>
                <table className="admin-table">
                    {caption && <caption className="sr-only">{caption}</caption>}
                    <thead>
                        <tr>{columns.map((c) => <th key={c.key} scope="col">{titleCase(c.label)}</th>)}</tr>
                    </thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r[rowKey]}>{columns.map((c) => <td key={c.key}>{c.render ? c.render(r) : r[c.key] ?? '—'}</td>)}</tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <ul className="md:hidden flex flex-col gap-3 list-none p-0" aria-label={caption}>
                {rows.map((r) => (
                    <li key={r[rowKey]} className="border border-line rounded-2xl p-4">
                        <dl className="grid grid-cols-[110px_1fr] gap-x-3 gap-y-1.5 text-[15px]">
                            {columns.map((c, i) => (
                                <div key={c.key} className="contents">
                                    <dt className={`text-soft ${i === 0 ? 'sr-only' : ''}`}>{c.label}</dt>
                                    <dd className={`m-0 ${i === 0 ? 'col-span-2 font-bold text-ink text-lg' : ''}`}>{c.render ? c.render(r) : r[c.key] ?? '—'}</dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                ))}
            </ul>
        </>
    );
}
