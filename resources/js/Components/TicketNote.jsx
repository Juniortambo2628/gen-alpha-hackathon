/** The ticket wording is one config value (event.ticket_note); the domain in it becomes a link. */
export default function TicketNote({ event, after }) {
    const note = event.ticket_note || '';
    const parts = note.split('africalawtech.com');
    return (
        <>
            {parts.length > 1 ? (
                <>
                    {parts[0]}
                    <a href={event.ticket_url} className="underline">africalawtech.com</a>
                    {parts.slice(1).join('africalawtech.com')}
                </>
            ) : note}
            {after ? ` ${after}` : null}
        </>
    );
}
