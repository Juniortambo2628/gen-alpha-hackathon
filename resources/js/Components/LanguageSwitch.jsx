import { router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';

const LANG = { en: 'en', sw: 'sw', fr: 'fr' };

/**
 * The public pages' language. Shown only once an organiser has switched Kiswahili or French on (after review).
 * With one other language it is a single button; with more, a picker (DECISIONS 102).
 */
export default function LanguageSwitch({ dark = false, className = '' }) {
    const { languages, locale = 'en' } = usePage().props;
    if (!languages) return null;
    const go = (code) => router.post(`/language/${code}`, {}, { preserveScroll: true });
    const others = Object.keys(languages).filter((code) => code !== locale);
    const look = `inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full text-[14px] font-semibold border ${dark ? 'border-white/40 text-white' : 'border-line-strong text-ink bg-white'} ${className}`;

    if (others.length === 1) {
        const other = others[0];
        return (
            <button type="button" lang={LANG[other]} onClick={() => go(other)} className={look}>
                <Languages size={16} aria-hidden="true" /> {languages[other]}
            </button>
        );
    }
    return (
        <label className={`${look} cursor-pointer ${dark ? 'bg-white/10' : ''}`}>
            <Languages size={16} aria-hidden="true" />
            <span className="sr-only">Language</span>
            <select value={locale} onChange={(e) => go(e.target.value)} className="bg-transparent font-semibold cursor-pointer [&>option]:text-ink">
                {Object.entries(languages).map(([code, name]) => <option key={code} value={code} lang={LANG[code]}>{name}</option>)}
            </select>
        </label>
    );
}
