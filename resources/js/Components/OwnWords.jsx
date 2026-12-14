/*
 * The organisers' own words on a consent page (DECISIONS 130), as they wrote them on Who may consent: plain text,
 * a blank line between paragraphs. Saved with each consent, so what is shown here is what the person agreed to.
 */
export default function OwnWords({ words, className = '' }) {
    if (!words) return null;
    return (
        <section aria-labelledby="own-words-title" className={`rounded-2xl bg-tint p-5 ${className}`}>
            <h2 id="own-words-title" className="font-semibold text-ink text-[17px] m-0">From the organisers</h2>
            {words.split(/\n{2,}/).map((p, i) => (
                <p key={i} className="mt-2 mb-0 text-[15px] leading-relaxed whitespace-pre-line">{p}</p>
            ))}
        </section>
    );
}
