/**
 * The staff toolkit's guided tour (the kit's AdminTutorial, through DashboardShell's tutorialSteps).
 * It opens once on a device's first visit; the (i) button in the header runs it again. Steps for the
 * person's role, and for phones (no sidebar; the tab bar and menu instead). Codes, never names.
 */
const welcome = (name) => ({
    title: `Welcome to the ${name} toolkit`,
    content: 'A one-minute look round. Use the arrow keys or Next; Escape closes the tour. Teens appear as codes such as T-0042 here, never by name: only the Safeguarding Lead sees names.',
});

export function tourSteps(user, wide, name) {
    if (!user) return [];
    const WELCOME = welcome(name);
    const nav = wide
        ? { selector: '.admin-sidebar nav', position: 'right' }
        : { selector: 'nav[aria-label="Toolkit"]' };
    const account = { target: 'header-account', title: 'Your account', content: 'Passkeys, two-step sign-in, signed-in devices and Log out are here.' };
    const again = wide
        ? [{ target: 'header-restart', title: 'Take the tour again', content: 'This button runs the tour again whenever you like.' }]
        : [];
    // On My day (where everyone lands), its tasks first. The team picker exists only on the team session.
    const here = typeof window === 'undefined' ? '' : window.location.pathname;
    const myDay = here === '/my-day'
        ? [{ selector: '[data-companion="tasks"]', title: 'My day', content: 'Your tasks, from what is waiting right now. Each one opens the page to do it. Step by step walks you through your whole day in order; notices and the rules are further down.' }]
        : [];

    if (user.role === 'judge') {
        return [WELCOME, ...myDay,
            { ...nav, title: 'Score decks, then pitches', content: 'Your scoring screen. First every team\'s deck, on your panel\'s criteria (each has a hint); then the top 5 pitches. Organisers see where judges are far apart and may ask you to look again.' },
            account, ...again];
    }
    if (user.role === 'mentor') {
        return [WELCOME, ...myDay,
            { ...nav, title: 'Your team session', content: 'After the draw your team is here. Open Team Workspace to run the team\'s screen: you type the team\'s answers, and hand the screen to a teen for their own dots and votes. Ratings, bonus ticks and fixed nudges are here too; there is no chat with teens.' },
            ...(here.startsWith('/mentor') ? [{ selector: '[data-toolbar-picker]', title: 'Switch team', content: 'Choose the team in the bar at the bottom. It stays in reach on every section, and you stay on the section you were looking at.' }] : []),
            account, ...again];
    }

    return [WELCOME, ...myDay,
        { ...nav, title: wide ? 'Every tool, in event order' : 'Your main tools', content: wide
            ? 'Before the day, On the day and After. The Consent and safeguarding pages are for the Safeguarding Lead.'
            : 'Overview, Check-in, Run of show and Teams are one tap away. Menu opens every other tool.' },
        { selector: '.admin-floating-toolbar', title: 'Page actions', content: 'Each page\'s actions and search live in this bar at the bottom. The arrow tucks it away; on phones it hides while the menu is open.' },
        { target: 'header-search', title: 'Find anything', content: 'Pages, registration codes, teams, staff and your events, from any page. On a computer, Ctrl K (⌘ K on a Mac) opens it.' },
        { target: 'staff-bell', title: 'Alerts', content: 'Safeguarding flags, consent waiting too long, judges far apart, failed messages and backups. They carry codes, never names, and nobody can reply to them.' },
        ...(wide && user.runsSite ? [{ selector: '.admin-sidebar a[href="/admin/health"]', position: 'right', title: 'System health', content: 'Run it before the day and on the morning: red means fix it, amber means look at it.' }] : []),
        account, ...again];
}
