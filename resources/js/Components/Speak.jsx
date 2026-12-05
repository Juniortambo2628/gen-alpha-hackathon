import { useEffect, useState } from 'react';
import { Square, Volume2 } from 'lucide-react';

/**
 * Read aloud with the browser's own speech synthesis: free, nothing sent to a server.
 * Hidden on browsers without it. One voice at a time across the page.
 */
export default function Speak({ text, label = 'Read aloud', className = '' }) {
    const [supported, setSupported] = useState(false);
    const [speaking, setSpeaking] = useState(false);
    useEffect(() => {
        setSupported(typeof window !== 'undefined' && 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window);
    }, []);
    useEffect(() => () => speaking && window.speechSynthesis.cancel(), [speaking]);
    if (!supported || !text) return null;

    const toggle = () => {
        const synth = window.speechSynthesis;
        if (speaking) {
            synth.cancel();
            setSpeaking(false);
            return;
        }
        synth.cancel();
        const u = new SpeechSynthesisUtterance(text);
        const lang = document.documentElement.lang?.startsWith('sw') ? 'sw' : 'en';
        u.lang = lang === 'sw' ? 'sw-KE' : 'en-GB';
        u.rate = 0.95;
        u.onend = () => setSpeaking(false);
        u.onerror = () => setSpeaking(false);
        setSpeaking(true);
        synth.speak(u);
    };

    return (
        <button type="button" onClick={toggle} aria-pressed={speaking}
            className={`inline-flex items-center justify-center gap-1 min-h-11 min-w-11 px-2 rounded-full text-accent font-semibold text-[14px] hover:bg-tint ${className}`}>
            {speaking ? <Square size={16} aria-hidden="true" /> : <Volume2 size={18} aria-hidden="true" />}
            <span className="sr-only">{speaking ? 'Stop reading' : label}</span>
        </button>
    );
}
