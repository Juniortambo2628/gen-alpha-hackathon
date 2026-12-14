import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';

/**
 * The public pages' language: one button for each other language that is switched on (Kiswahili and French
 * only once an organiser has turned them on, after review). Buttons, not a picker, so nothing changes until
 * a person presses one (WCAG 3.2.2; DECISIONS 102).
 */
export default function LanguageSwitch({ dark = false, className = '' }) {
    const { languages, locale = 'en' } = usePage().props;
    if (!languages) return null;
    const others = Object.keys(languages).filter((code) => code !== locale);
    const look = `inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full text-[14px] font-semibold border ${dark ? 'border-white/40 text-white' : 'border-line-strong text-ink bg-white'}`;
    return (
        <span className={`inline-flex items-center gap-1.5 ${className}`}>
            {others.map((code, i) => (
                <button key={code} type="button" lang={code} onClick={() => router.post(`/language/${code}`, {}, { preserveScroll: true })} className={look}>
                    {i === 0 && <Languages size={16} aria-hidden="true" />} {languages[code]}
                </button>
            ))}
        </span>
    );
}
