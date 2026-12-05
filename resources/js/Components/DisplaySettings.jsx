import { useEffect, useRef, useState } from 'react';
import { Contrast, Type } from 'lucide-react';

const KEY = 'ga-display';

function read() {
    try {
        return JSON.parse(localStorage.getItem(KEY) || '{}');
    } catch {
        return {};
    }
}

/** Large text and high contrast, remembered on this device (no account needed). */
export default function DisplaySettings({ dark = false }) {
    const [prefs, setPrefs] = useState({ large: false, contrast: false });
    const ready = useRef(false);
    useEffect(() => {
        setPrefs(read());
        ready.current = true;
    }, []);
    useEffect(() => {
        if (!ready.current) return;
        document.documentElement.classList.toggle('large-text', !!prefs.large);
        document.documentElement.classList.toggle('high-contrast', !!prefs.contrast);
        try {
            localStorage.setItem(KEY, JSON.stringify(prefs));
        } catch {
            /* private mode: still applies for this visit */
        }
    }, [prefs]);

    const btn = `inline-flex items-center gap-1.5 min-h-11 px-3 rounded-full text-[14px] font-semibold border ${dark ? 'border-white/40 text-white' : 'border-line-strong text-ink bg-white'}`;
    const on = dark ? 'bg-white !text-ink' : 'bg-ink !text-white !border-ink';
    return (
        <div className="flex flex-wrap gap-2" role="group" aria-label="Display settings">
            <button type="button" aria-pressed={!!prefs.large} className={`${btn} ${prefs.large ? on : ''}`} onClick={() => setPrefs((p) => ({ ...p, large: !p.large }))}>
                <Type size={16} aria-hidden="true" /> Large Text
            </button>
            <button type="button" aria-pressed={!!prefs.contrast} className={`${btn} ${prefs.contrast ? on : ''}`} onClick={() => setPrefs((p) => ({ ...p, contrast: !p.contrast }))}>
                <Contrast size={16} aria-hidden="true" /> High Contrast
            </button>
        </div>
    );
}
