import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';

/** English or Kiswahili. Shown only once an organiser has switched Kiswahili on (after review). */
export default function LanguageSwitch({ dark = false, className = '' }) {
    const { languages, locale = 'en' } = usePage().props;
    if (!languages) return null;
    const other = locale === 'sw' ? 'en' : 'sw';
    return (
        <button type="button" lang={other === 'sw' ? 'sw' : 'en'} onClick={() => router.post(`/language/${other}`, {}, { preserveScroll: true })}
            className={`inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full text-[14px] font-semibold border ${dark ? 'border-white/40 text-white' : 'border-line-strong text-ink bg-white'} ${className}`}>
            <Languages size={16} aria-hidden="true" /> {languages[other]}
        </button>
    );
}
