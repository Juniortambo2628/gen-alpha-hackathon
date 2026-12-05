import { useEffect, useState } from 'react';
import { CloudOff, RefreshCw } from 'lucide-react';
import { flush, onQueue, readQueue, startSync } from './offline';

/** "Saved offline, will sync": how many saves are waiting on this device, and whether there is a signal. */
export default function OfflineChip({ onSynced, dark = false }) {
    const [count, setCount] = useState(0);
    const [online, setOnline] = useState(true);
    const [note, setNote] = useState('');

    useEffect(() => {
        startSync();
        setCount(readQueue().length);
        setOnline(navigator.onLine);
        const up = () => setOnline(true);
        const down = () => setOnline(false);
        window.addEventListener('online', up);
        window.addEventListener('offline', down);
        const off = onQueue((d) => {
            setCount(d.count);
            if (d.synced?.length || d.dropped) {
                setNote(d.dropped ? `${d.dropped} ${d.dropped === 1 ? 'change' : 'changes'} could not sync because someone else changed the same box. Check it.` : 'Everything saved offline has synced.');
                onSynced?.(d);
            }
        });
        return () => {
            off();
            window.removeEventListener('online', up);
            window.removeEventListener('offline', down);
        };
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    if (!count && online && !note) return null;
    const tone = dark ? 'bg-white/15 text-white' : 'bg-warm-bg text-warm-ink';
    return (
        <div role="status" className={`inline-flex flex-wrap items-center gap-2 rounded-full px-3 min-h-11 text-[14px] font-semibold ${tone}`}>
            {count > 0 ? (
                <>
                    <CloudOff size={16} aria-hidden="true" />
                    {count} {count === 1 ? 'save' : 'saves'} on this device, will sync
                    {online && <button type="button" className="inline-flex items-center gap-1 underline min-h-11" onClick={() => flush()}><RefreshCw size={14} aria-hidden="true" /> Sync now</button>}
                </>
            ) : !online ? (
                <><CloudOff size={16} aria-hidden="true" /> No signal</>
            ) : (
                <span>{note} <button type="button" className="underline min-h-11 ml-1" onClick={() => setNote('')}>OK</button></span>
            )}
        </div>
    );
}
