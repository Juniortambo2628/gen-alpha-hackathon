import { useState } from 'react';
import { MessageSquareHeart } from 'lucide-react';

/**
 * Anonymous feedback: the same fixed questions on one 1-5 scale, plus one optional comment.
 * onSubmit({ answers, comment }) returns a promise; a rejection with a message is shown.
 */
export default function FeedbackForm({ form, open, sent, onSubmit, where = 'this pass' }) {
    const [answers, setAnswers] = useState({});
    const [comment, setComment] = useState('');
    const [msg, setMsg] = useState('');
    const [busy, setBusy] = useState(false);

    if (sent) {
        return <p className="bg-white rounded-2xl border border-line p-5 text-[17px]" role="status">Thank you! Feedback from {where} is in. It carries no name or code.</p>;
    }
    if (!open) {
        return <p className="bg-white rounded-2xl border border-line p-5 text-[17px]">Feedback opens at the end of the session. Keep this page: it is quick and anonymous.</p>;
    }
    const done = form.questions.every((q) => answers[q.key]);

    const submit = async (e) => {
        e.preventDefault();
        setBusy(true);
        setMsg('');
        try {
            await onSubmit({ answers, comment });
        } catch (err) {
            setMsg(err.message || 'Could not send. Please try again.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="bg-white rounded-2xl border border-line p-5 flex flex-col gap-5">
            <div>
                <h2 className="font-display font-semibold text-ink text-[22px] flex items-center gap-2"><MessageSquareHeart size={22} aria-hidden="true" /> How was today?</h2>
                <p className="mt-1 text-[15px] text-soft">Anonymous: your name, code and team are not saved with your answers. It can be sent once from {where}.</p>
            </div>
            {form.questions.map((q) => (
                <fieldset key={q.key}>
                    <legend className="font-semibold text-ink text-[17px]">{q.text}</legend>
                    <div className="mt-2 grid grid-cols-1 sm:grid-cols-5 gap-2">
                        {form.scale.map((label, i) => {
                            const value = i + 1;
                            const on = answers[q.key] === value;
                            return (
                                <label key={value} className={`min-h-12 px-3 rounded-xl border flex items-center gap-2 cursor-pointer text-[15px] font-semibold ${on ? 'bg-accent text-white border-accent' : 'bg-white text-ink border-[#B9CAD3]'}`}>
                                    <input type="radio" name={`fb-${q.key}`} value={value} checked={on} required
                                        onChange={() => setAnswers((a) => ({ ...a, [q.key]: value }))} className="accent-current" />
                                    {label}
                                </label>
                            );
                        })}
                    </div>
                </fieldset>
            ))}
            <div>
                <label htmlFor="fb-comment" className="field-label">Anything else? (optional)</label>
                <textarea id="fb-comment" className="field-input min-h-24" maxLength={form.commentMax} value={comment} onChange={(e) => setComment(e.target.value)}
                    aria-describedby="fb-comment-help" placeholder="What worked, what we should change" />
                <p id="fb-comment-help" className="mt-1 text-sm text-soft">{comment.length} / {form.commentMax}. No names, phone numbers or school names. An organiser reads it first; it is not shown to anyone else and nobody replies.</p>
            </div>
            <div>
                <button type="submit" className="pill pill-navy" disabled={busy || !done}>Send Feedback</button>
                <p className="mt-2 text-[15px]" role="status">{msg || (!done ? 'Answer every question to send.' : '')}</p>
            </div>
        </form>
    );
}
