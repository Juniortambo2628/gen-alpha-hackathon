import { Link } from '@inertiajs/react';
import titleCase from './titleCase';

/** Renders a headline where *text* becomes the gold accent word(s). */
export function Accent({ text, accentClass = 'text-gold font-semibold' }) {
    if (!text) return null;
    const parts = text.split(/\*(.+?)\*/g);
    return parts.map((p, i) => (i % 2 === 1 ? <span key={i} className={accentClass}>{p}</span> : p));
}

export function Photo({ name, alt, className = '', sizes = '100vw', eager = false }) {
    return (
        <picture>
            <source type="image/webp" srcSet={`/images/${name}-800.webp 800w, /images/${name}-1600.webp 1456w`} sizes={sizes} />
            <img
                src={`/images/${name}.jpg`}
                alt={alt}
                className={className}
                loading={eager ? 'eager' : 'lazy'}
                decoding="async"
                fetchPriority={eager ? 'high' : undefined}
                width="1456"
                height="1088"
            />
        </picture>
    );
}

export function PillLink({ href, children, variant = 'gold', className = '', ...rest }) {
    const isExternal = /^(https?:|mailto:|tel:)/.test(href) || href.includes('#');
    const cls = `pill pill-${variant} ${className}`;
    children = titleCase(children);
    if (isExternal) {
        return <a href={href} className={cls} {...rest}>{children}</a>;
    }
    return <Link href={href} className={cls} {...rest}>{children}</Link>;
}

export function Eyebrow({ children, className = '' }) {
    return <div className={`eyebrow ${className}`}>{titleCase(children)}</div>;
}

export function Field({ label, error, id, children, hint }) {
    return (
        <div>
            <label htmlFor={id} className="field-label">{label}</label>
            {children}
            {hint && !error && <p id={`${id}-hint`} className="mt-1.5 text-sm text-muted">{hint}</p>}
            {error && <p id={`${id}-error`} className="field-error" role="alert">{error}</p>}
        </div>
    );
}

export function TextInput({ id, error, ...props }) {
    return (
        <input
            id={id}
            name={id}
            className="field-input"
            aria-invalid={error ? 'true' : undefined}
            aria-describedby={error ? `${id}-error` : undefined}
            {...props}
        />
    );
}

export function Select({ id, error, options, ...props }) {
    return (
        <select
            id={id}
            name={id}
            className="field-input"
            aria-invalid={error ? 'true' : undefined}
            aria-describedby={error ? `${id}-error` : undefined}
            {...props}
        >
            {options.map((o) => (
                <option key={o.value} value={o.value}>{o.label}</option>
            ))}
        </select>
    );
}

export function Checkbox({ id, label, error, ...props }) {
    return (
        <div>
            <label htmlFor={id} className="flex gap-3 items-start cursor-pointer text-[15px] leading-relaxed text-body min-h-11 py-1">
                <input
                    id={id}
                    name={id}
                    type="checkbox"
                    className="mt-1 h-5 w-5 shrink-0 accent-[#006D99]"
                    aria-invalid={error ? 'true' : undefined}
                    aria-describedby={error ? `${id}-error` : undefined}
                    {...props}
                />
                <span>{label}</span>
            </label>
            {error && <p id={`${id}-error`} className="field-error" role="alert">{error}</p>}
        </div>
    );
}

export function Flash({ flash }) {
    if (!flash?.success && !flash?.error) return null;
    return (
        <div
            role="status"
            className={`rounded-2xl px-4 py-3 text-[15px] font-medium ${flash.error ? 'bg-[#FBE4E1] text-[#8E2318]' : 'bg-[#DFF3E9] text-positive-dark'}`}
        >
            {flash.error || flash.success}
        </div>
    );
}

export const RATE_LABEL = { green: 'Green', amber: 'Amber', red: 'Red' };
