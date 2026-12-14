import { Globe, KeyRound, ShieldCheck } from 'lucide-react';
import { usePage } from '@inertiajs/react';

/*
 * Hatua's settings for its product page (@okjt/site, ROADMAP-V5 D1, DECISIONS 127): the words, links, pictures and
 * screens the kit's layout and sections show. Colours come from the Hatua site's brand (config/hatua.php).
 */

/** The festival's photographs (public/images), which show any school hackathon. */
export const PHOTOS = {
    img01: 'Teens around a table holding up green, amber and red cards',
    img02: 'Hands placing coloured notes on printed pages',
    img03: 'Students and a mentor talking it through at a laptop',
    img04: 'Teens adding coloured notes to an ideas wall',
    img06: 'A volunteer scanning a pass on a parent’s phone at the welcome desk',
    img07: 'Teens in a classroom joining on a big screen',
    img09: 'A parent and teen looking at a phone together on a sofa',
    img10: 'A volunteer welcoming a parent and teen at the event',
    img11: 'A bright hall full of teen teams at round tables, mentors moving between them',
    img12: 'Teens on stage handing a bound document to officials',
    img13: 'A mentor and students working on a tablet in a library',
};

/** Where each picture goes: the explorer's group-<id> cards and the page's own places. */
const PLACES = {
    hero: ['img11', 'img01'],
    heroPhone: 'img04',
    'group-register': 'img06',
    'group-teams': 'img03',
    'group-build': 'img13',
    'group-judge': 'img12',
    'group-run': 'img11',
    'group-after': 'img07',
    caseStudy: 'img12',
    safety: 'img09',
    schools: 'img01',
    organisers: 'img04',
};

const SCREENS = '/hatua/screens';

/** Screens recorded from Hatua itself with sample data (scripts/hatua-screens.mjs). */
export const MEDIA = {
    builder: { src: `${SCREENS}/builder.webp`, alt: 'The challenge page: tracks, background and the public wording', url: 'hatua.okjtech.co.ke/admin/event/challenge' },
    registrations: { src: `${SCREENS}/registrations.webp`, alt: 'Registrations, with who has consent and who still needs it', url: 'hatua.okjtech.co.ke/admin/registrations' },
    teams: { src: `${SCREENS}/teams.webp`, alt: 'Teams and the draw', url: 'hatua.okjtech.co.ke/admin/teams' },
    workspace: { src: `${SCREENS}/workspace.webp`, alt: 'The mentor’s team session on a phone: what the team needs now', url: 'hatua.okjtech.co.ke/mentor', phone: true },
    judge: { src: `${SCREENS}/judge.webp`, alt: 'A judge scoring a team on a phone', url: 'hatua.okjtech.co.ke/judge', phone: true },
    wall: { src: `${SCREENS}/wall.webp`, alt: 'The live wall projected in the hall', url: 'hatua.okjtech.co.ke/wall' },
    overview: { src: `${SCREENS}/overview.webp`, alt: 'The organisers’ overview on the day', url: 'hatua.okjtech.co.ke/admin' },
};

const photoUrl = (key, width) => `/images/${key}-${width <= 900 ? 800 : 1600}.webp`;

export const site = {
    brand: { name: 'Hatua', logo: { light: '/brand/hatua-logo-white.png', dark: '/brand/hatua-logo.png' } },
    linkHover: 'dot',
    nav: [
        { to: '/#steps', label: 'How it works' },
        { to: '/#features', label: 'Features' },
        { to: '/#case-study', label: 'GenAlpha' },
        { to: '/#pricing', label: 'Pricing' },
        { to: '/#faq', label: 'Questions' },
    ],
    useAccount: () => ({ signedIn: Boolean(usePage().props.auth?.user) }),
    accountLinks: {
        signIn: { to: '/login', label: 'Sign in' },
        signUp: { to: '/#pricing', label: 'Start a hackathon' },
        home: { to: '/my-day', label: 'My day' },
    },
    usePhotos: () => ({ url: photoUrl, alt: (key) => PHOTOS[key] }),
    usePlaces: () => (place) => PLACES[place],
    media: MEDIA,
    footer: {
        about: 'Hatua runs a hackathon from sign-up to stage: registration and consent, teams, the challenge, judging and the pitches. Built in Kenya, first for the GenAlpha Hackathon.',
        columns: [
            { title: 'Hatua', links: [{ to: '/#steps', label: 'How it works' }, { to: '/#features', label: 'Features' }, { to: '/#pricing', label: 'Pricing' }, { to: '/#faq', label: 'Questions' }] },
            { title: 'For', links: [{ to: '/#schools', label: 'Schools and clubs' }, { to: '/#schools', label: 'Programmes and networks' }, { to: '/#case-study', label: 'The GenAlpha Hackathon' }] },
            { title: 'Account', links: [{ to: '/login', label: 'Sign in', signedIn: false }, { to: '/my-day', label: 'My day', signedIn: true }, { to: '/privacy', label: 'Privacy' }] },
        ],
        promises: [
            { icon: ShieldCheck, text: 'Consent before any child takes part' },
            { icon: KeyRound, text: 'Two-step sign-in for every staff account' },
            { icon: Globe, text: 'English, Kiswahili and French' },
        ],
        cta: {
            place: 'organisers',
            eyebrow: 'Hatua kwa hatua · step by step',
            title: 'Your next hackathon, every step ready.',
            text: 'Start from the GenAlpha template, put in your challenge and your date, and publish when it’s ready.',
            primary: { to: '/#pricing', label: 'See the plans' },
            secondary: { to: '/#features', label: 'Everything inside' },
        },
        watermark: 'hatua.',
        copyright: 'Hatua',
        madeBy: { label: 'Built by', name: 'OKJ Technologies', href: 'https://okjtech.co.ke', logo: '/brand/okjt-mark.png' },
    },
    legal: { documents: [], contact: 'Contact OKJ Technologies through okjtech.co.ke.', lastUpdated: '2026-12-14', seeAlso: [] },
    seo: {
        origin: 'https://hatua.okjtech.co.ke',
        siteName: 'Hatua',
        locale: 'en_KE',
        defaultTitle: 'Hatua · every step of your hackathon',
        defaultDescription: 'Run a hackathon for schools from sign-up to stage: registration and consent, teams, the challenge, judging, pitches and certificates.',
        pages: {
            '/': { title: 'Hatua · every step of your hackathon', description: 'Run a hackathon for schools from sign-up to stage: registration and consent, teams, the challenge, judging, pitches and certificates. Plans from free.' },
            '/hatua': { title: 'Hatua · every step of your hackathon', description: 'Run a hackathon for schools from sign-up to stage: registration and consent, teams, the challenge, judging, pitches and certificates. Plans from free.' },
        },
    },
};
