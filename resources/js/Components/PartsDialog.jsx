import { useEffect, useState } from 'react';
import { CircleAlert } from 'lucide-react';
import { TwoPaneDialog } from '@okjt/dashboard';
import { PartContext } from './formParts';

/**
 * A long form in the kit's two-sided dialog (DECISIONS 152): its parts on the left, one at a time on the right, in a
 * row at the top on a phone. Every part stays on the page, only hidden, so nothing typed is lost when somebody moves
 * between them. When the server turns the form down, the first part that needs a look opens and says so.
 *
 * - parts: [{ id, label, icon, fields }]; `fields` are the names the server can turn down ('children' covers 'children.0.age').
 * - The form inside uses `Section` with the same ids (FamilyFields.jsx).
 */
export default function PartsDialog({ title, description, parts, errors = {}, onClose, footer, children }) {
    const [active, setActive] = useState(parts[0].id);
    const wrong = (part) => Object.keys(errors).some((key) => part.fields.includes(key.split('.')[0]));

    useEffect(() => {
        const first = parts.find(wrong);
        if (first) setActive(first.id);
    }, [errors]); // eslint-disable-line react-hooks/exhaustive-deps

    // The kit draws the title and the buttons as <header> and <footer> straight on the body, which a screen reader
    // takes for the page's own (axe: landmark-no-duplicate-banner). Kit candidate; take this out once it is fixed there.
    useEffect(() => {
        document.querySelectorAll('.okjt-dialog[role="dialog"] > :is(header, footer)').forEach((el) => el.setAttribute('role', 'presentation'));
    }, []);

    return (
        <TwoPaneDialog open title={title} subtitle={description} active={active} onSelect={setActive} onClose={onClose} footer={footer}
            sections={parts.map((p) => ({ id: p.id, label: p.label, icon: wrong(p) ? CircleAlert : p.icon, hint: wrong(p) ? 'Needs a look' : undefined }))}>
            <PartContext.Provider value={active}>{children}</PartContext.Provider>
        </TwoPaneDialog>
    );
}
