/**
 * The staff toolkit's guided tour (the kit's AdminTutorial, through DashboardShell's tutorialSteps).
 * It opens once on a device's first visit; the (i) button in the header runs it again. Steps for the
 * person's role, and for phones (no sidebar; the tab bar and menu instead). Codes, never names.
 */
const WELCOME = {
    title: 'Welcome to the Toto Tech Fest toolkit',
    content: 'A one-minute look round. Use the arrow keys or Next; Escape closes the tour. Teens appear as codes such as T-0042 here, never by name: only the Safeguarding Lead sees names.',
};

export function tourSteps(user, wide) {
    if (!user) return [];
    const nav = wide
        ? { selector: '.admin-sidebar nav', position: 'right' }
        : { selector: 'nav[aria-label="Toolkit"]' };
    const account = { target: 'header-account', title: 'Your account', content: 'Passkeys, two-step sign-in, signed-in devices and Sign out are here.' };
    const again = wide
        ? [{ target: 'header-restart', title: 'Take the tour again', content: 'This button runs the tour again whenever you like.' }]
        : [];
    // On My day (where everyone lands), its tasks first. The team picker exists only on the team session.
    const here = typeof window === 'undefined' ? '' : window.location.pathname;
    const myDay = here === '/my-day'
        ? [{ selector: '[data-companion="tasks"]', title: 'My day', content: 'Your tasks, from what is waiting right now. Each one opens the page to do it. Notices from the organisers and the rules are further down.' }]
        : [];

    if (user.role === 'judge') {
        return [WELCOME, ...myDay,
            { ...nav, title: 'Score pitches', content: 'Your scoring screen. Score each team on the rubric; the organisers see where judges are far apart and may ask you to look again.' },
            account, ...again];
    }
    if (user.role === 'mentor') {
        return [WELCOME, ...myDay,
            { ...nav, title: 'Your team session', content: 'Rate the team\'s clauses, confirm their ratings and send fixed nudges. There is no chat with teens: every message to a team is one of the fixed ones.' },
            ...(here.startsWith('/mentor') ? [{ selector: '[data-toolbar-picker]', title: 'Switch team', content: 'Choose the team in the bar at the bottom. It stays in reach on every section, and you stay on the section you were looking at.' }] : []),
            account, ...again];
    }

    return [WELCOME, ...myDay,
        { ...nav, title: wide ? 'Every tool, in event order' : 'Your main tools', content: wide
            ? 'Before the day, On the day and After. The Consent and safeguarding pages are for the Safeguarding Lead.'
            : 'Overview, Check-in, Run of show and Teams are one tap away. Menu opens every other tool.' },
        { selector: '.admin-floating-toolbar', title: 'Page actions', content: 'Each page\'s actions and search live in this bar at the bottom. The arrow tucks it away; on phones it hides while the menu is open.' },
        { target: 'staff-bell', title: 'Alerts', content: 'Safeguarding flags, consent waiting too long, judges far apart, failed messages and backups. They carry codes, never names, and nobody can reply to them.' },
        ...(wide ? [{ selector: '.admin-sidebar a[href="/admin/health"]', position: 'right', title: 'System health', content: 'Run it before the day and on the morning: red means fix it, amber means look at it.' }] : []),
        account, ...again];
}
