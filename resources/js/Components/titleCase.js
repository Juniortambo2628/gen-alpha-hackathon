// Title case for eyebrows, buttons and table headers (replaces the old all-caps styling).
// Chicago-style: small words stay lower case unless first or last in a segment; words that
// already contain capitals or digits (AI, T-0042, Day 0, CSV) are left as written.
const SMALL = new Set([
    'a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'from', 'in', 'into', 'nor', 'of', 'on', 'or', 'per', 'the', 'to', 'vs', 'via', 'with',
]);

function capWord(word) {
    if (/[A-Z]/.test(word.replace(/^[^A-Za-z]*[A-Za-z]/, '')) || /\d/.test(word)) return word; // AI, CSV, T-0042, 13–17
    return word
        .split('-')
        .map((part) => part.replace(/[A-Za-z]/, (c) => c.toUpperCase()))
        .join('-');
}

function segment(text) {
    const words = text.split(/(\s+)/);
    const real = words.map((w, i) => (/\S/.test(w) ? i : -1)).filter((i) => i >= 0);
    const first = real[0];
    const last = real[real.length - 1];
    return words
        .map((w, i) => {
            if (!/\S/.test(w)) return w;
            const bare = w.toLowerCase().replace(/[^a-z']/g, '');
            if (i !== first && i !== last && SMALL.has(bare) && w === w.toLowerCase()) return w;
            return capWord(w);
        })
        .join('');
}

export default function titleCase(text) {
    if (typeof text !== 'string') return text;
    // Each part between separators ( · , : , … ) starts with a capital.
    return text
        .split(/(\s[·|]\s|:\s|…)/)
        .map((part, i) => (i % 2 === 1 ? part : segment(part)))
        .join('');
}
