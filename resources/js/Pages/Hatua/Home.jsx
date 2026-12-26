import { Link } from 'react-router-dom';
import { ArrowUpRight, Building2, Check, School } from 'lucide-react';
import { InertiaRouter } from '@okjt/inertia';
import {
    Container, Eyebrow, FaqSection, FeatureExplorer, ImageCard, MediaFrame, Photo, PhotoHero, PillLink, PricingSection,
    SECTION_OFFSET, SectionHeading, SectionNav, ShowcaseCarousel, SiteLayout, SiteProvider,
} from '@okjt/site';
import { site } from '../../Hatua/site';

/*
 * Hatua's product page (ROADMAP-V5 D1, DECISIONS 127), built like the other OKJT flagships' (Naoa, Najenga) from
 * @okjt/site's sections. The words are here; the plans and prices come from config/hatua.php.
 */

/** From the GenAlpha Hackathon, 13 December 2026 (ROADMAP-V5, the retrospective). */
const FACTS = [
    ['60+', 'students took part in the GenAlpha Hackathon'],
    ['3 hours', 'for the whole challenge, from the draw to the pitches'],
    ['5', 'teams pitched their prototypes on the main stage'],
    ['3', 'languages on every public page: English, Kiswahili, French'],
];

const SECTIONS = [
    { id: 'steps', label: 'Step by step' },
    { id: 'features', label: 'Inside Hatua' },
    { id: 'in-motion', label: 'The screens' },
    { id: 'case-study', label: 'GenAlpha' },
    { id: 'safety', label: 'Safe for children' },
    { id: 'schools', label: 'Who it’s for' },
    { id: 'pricing', label: 'Pricing' },
    { id: 'faq', label: 'Questions' },
];

/** Hatua kwa hatua: the steps of a hackathon, each one a part of Hatua. */
const STEPS = [
    { title: 'Set it up', text: 'Start from a template, put in your challenge, its tracks, the date and the hall, and publish when it’s ready.' },
    { title: 'Sign up, with consent', text: 'Teens, mentors and judges register online. A parent, the school or the adult themselves gives consent, and everyone gets a pass.' },
    { title: 'Teams', text: 'Draw teams at random, keep school groups together, or make them by hand, with a mentor for each.' },
    { title: 'Build', text: 'Each team works through the questions with its mentor: the problem, the idea, and a clickable phone prototype.' },
    { title: 'Judge and pitch', text: 'Judges score on their phones, the top teams pitch on stage, and the whole room votes.' },
    { title: 'After the day', text: 'Certificates for everyone, a report for the people who asked the question, and the data deleted on time.' },
];

/** Inside Hatua: what each part does (kit's FeatureExplorer). Everything here is in the app today. */
const GROUPS = [
    {
        id: 'register',
        eyebrow: 'Registration & consent',
        title: 'Sign-up and consent, before anyone reaches the door',
        summary: 'Teens, parents, mentors and judges register online or at a walk-in kiosk. Consent comes from a parent’s link, a school representative or the adult themselves, and every pass carries a code.',
        media: 'registrations',
        stats: [['3', 'ways to give consent'], ['CSV', 'school lists in one step'], ['QR', 'passes and check-in']],
        features: ['Parent, school and adult consent', 'School lists by CSV upload', 'Walk-in kiosks on any tablet', 'Check-in by pass, code or paper form number', 'Day 0 briefing and reminders by email and SMS'],
    },
    {
        id: 'teams',
        eyebrow: 'Teams',
        title: 'Teams in minutes, the way you want them',
        summary: 'A fair draw that spreads schools out, groups kept together, or teams made by hand. Mentors, children officers and lawyers are shared out too, and a team can be locked before a redraw.',
        media: 'teams',
        stats: [['1 tap', 'to draw every team'], ['Groups', 'kept together if you like'], ['Tracks', 'shared out in turn']],
        features: ['Random draw, groups as teams, or by hand', 'Spread schools across teams', 'Adults mixed across teams', 'Lock a team before a redraw', 'Several tracks, taken in turn'],
    },
    {
        id: 'build',
        eyebrow: 'The challenge',
        title: 'One question at a time, with a mentor beside them',
        summary: 'Your challenge, your tracks and your questions. The mentor reads each step to the team and types what it decides; teens keep their own votes and dots. A prototype builder turns the idea into phone screens.',
        media: 'workspace',
        stats: [['Steps', 'unlocked phase by phase'], ['0', 'coding needed for the prototype'], ['PDF', 'pitch deck for every team']],
        features: ['Your own challenge, tracks and questions', 'A mentor-led team screen', 'A clickable phone prototype from blocks', 'Pitch slides made from the answers', 'Names, numbers and links flagged in what teens write'],
    },
    {
        id: 'judge',
        eyebrow: 'Judging & pitches',
        title: 'Fair scores, and a room that has its say',
        summary: 'Judges score on their phones against weighted criteria, with a calibration round first. The shortlist pitches on stage, then everyone in the room votes for their favourite.',
        media: 'judge',
        stats: [['Weighted', 'criteria you set'], ['Top 5', 'shortlist, or your number'], ['Live', 'room vote']],
        features: ['Criteria and weights per event', 'Calibration before the real scores', 'A shortlist in one click', 'Present mode for the pitches', 'A room vote for People’s Choice'],
    },
    {
        id: 'run',
        eyebrow: 'On the day',
        title: 'The run of show on every screen',
        summary: 'Move to the next phase from any organiser page, and every team screen follows with a countdown. The live wall on the big screen shows what’s happening in the room.',
        media: 'wall',
        stats: [['1', 'button for the next phase'], ['Every', 'team screen follows'], ['Wall', 'for the projector']],
        features: ['The run of show on the toolbar', 'Countdowns on team screens', 'A live wall with scenes', 'An overview of the room', 'Present mode for the hall screen'],
    },
    {
        id: 'after',
        eyebrow: 'After the day',
        title: 'Certificates, the report, and nothing kept too long',
        summary: 'Every participant gets a certificate. The people who set the challenge get a report of every team’s answers, and personal details are deleted on the date you set.',
        media: 'overview',
        stats: [['PDF', 'certificates for all'], ['CSV', 'handover report'], ['Dated', 'data deletion']],
        features: ['Certificates by email', 'A report of every answer and score', 'Feedback from participants', 'Personal data deleted on your date', 'An audit trail of every change'],
    },
];

const CAROUSEL = [
    { media: 'builder', tags: ['Set up'], title: 'Your challenge, in your words', text: 'Tracks with their own questions, the background teams read first, and your wording on the public pages.' },
    { media: 'registrations', tags: ['Before the day'], title: 'Who’s coming, and who still needs consent', text: 'Every registration with its consent, and a reminder for those still waiting.' },
    { media: 'teams', tags: ['The draw'], title: 'Teams, drawn or made', text: 'Draw them, keep groups together, or move people by hand.' },
    { media: 'workspace', tags: ['Mentors', 'Phone'], title: 'The mentor’s screen', text: 'What the team needs now, one thing at a time, with the team’s workspace a tap away.' },
    { media: 'judge', tags: ['Judges', 'Phone'], title: 'Scoring on a phone', text: 'The team’s slides, then each criterion with its hint. A practice deck first, so the panel scores alike.' },
    { media: 'wall', tags: ['The hall'], title: 'The live wall', text: 'What the room is doing, on the big screen.' },
];

const FAQS = [
    { q: 'Who is Hatua for?', a: 'Schools and clubs running their own hackathon or innovation day, and programmes that run them for many schools: county programmes, networks of international schools, festivals and NGOs. It was built for teenagers, and works for university students and adults too.' },
    { q: 'Do teens need an account or a phone?', a: 'No. Teens register once, and on the day the team works on one screen with its mentor. A teen can open their team’s screen on their own phone by scanning their pass, but nobody has to.' },
    { q: 'How does consent work?', a: 'Three ways, and you choose which an event allows: a parent or guardian confirms through their own link, a school representative confirms for a list of students, or an adult participant confirms for themselves. Nobody joins a team without it.' },
    { q: 'Can we set our own challenge?', a: 'Yes. Start from the GenAlpha template or one of your past events, then set your own question, tracks, background reading, judging criteria and run of show. Your own wording goes on the public pages.' },
    { q: 'Can it carry our school’s name and colours?', a: 'Yes, from the School plan: your logo, your colours and your emails. On the Network plan your events can open at your own web address, without “Powered by Hatua”.' },
    { q: 'Can the event be online?', a: 'Yes. Mark the event as online and teams take part from where they are. Everything else works the same way.' },
    { q: 'What happens to the children’s data?', a: 'Only your staff see names; team screens and the live wall show codes. Personal details are deleted on the date you set after the event, and every change staff make is recorded.' },
    { q: 'How do we start?', a: 'Start free on the Starter plan: give your organisation’s name and your own, and your first event is ready as a draft for you to shape and publish. For a bigger plan, or to move from Starter, write to us.' },
];

const priceOf = (plan) => {
    if (plan.monthly === null) return 'Talk to us';
    if (plan.monthly === 0) return 'Free';
    return `KES ${plan.monthly.toLocaleString('en-KE')} a month`;
};

/** "About Hatua" panel under the hero, as on Naoa's front page. */
function HeroPanel() {
    return (
        <div className="grid grid-cols-1 gap-4 rounded-[2rem] bg-surface/80 p-4 shadow-[0_40px_90px_-40px_color-mix(in_srgb,var(--color-ink)_60%,transparent)] backdrop-blur-xl sm:p-5 lg:grid-cols-4">
            <div className="flex flex-col justify-between rounded-3xl bg-gradient-to-br from-surface to-tint p-6 sm:p-8 lg:col-span-2">
                <Eyebrow>About Hatua</Eyebrow>
                <h2 className="mt-6 !font-display text-4xl !font-light leading-[1.02] tracking-tight !text-ink sm:text-5xl">
                    The steps are ours.<br />The ideas are theirs.
                </h2>
                <p className="mt-6 max-w-md text-sm leading-relaxed text-soft">
                    “Hatua” is Kiswahili for steps. Hatua takes the organising off your hands: registration, consent, teams, timing,
                    judging and the screens on the day. Teams and their mentors spend the time on the challenge.
                </p>
            </div>
            {[
                { to: '#schools', icon: School, title: 'For schools', text: 'Your own hackathon or innovation day, set up in an afternoon.' },
                { to: '#schools', icon: Building2, title: 'For programmes', text: 'Run events for many schools, each with its own look and address.' },
            ].map(({ to, icon: Icon, title, text }) => (
                <Link key={title} to={to} className="group flex min-h-[14rem] flex-col justify-between rounded-3xl border border-line bg-surface p-6">
                    <div className="flex items-start justify-between">
                        <h3 className="!font-display text-2xl !font-normal leading-tight !text-ink">{title}</h3>
                        <ArrowUpRight className="h-5 w-5 text-accent transition-transform group-hover:-translate-y-0.5 group-hover:translate-x-0.5" aria-hidden="true" />
                    </div>
                    <div>
                        <Icon className="h-5 w-5 text-accent" aria-hidden="true" />
                        <p className="mt-3 text-sm leading-relaxed text-soft">{text}</p>
                    </div>
                </Link>
            ))}
            <ImageCard image="img11" title="A hall full of teams, every one on track" text="The run of show moves every team screen at once." to="#features" className="min-h-[18rem] lg:col-span-3" />
            <ImageCard image="img06" title="Through the door in seconds" text="Passes, kiosks and check-in." to="#features" className="min-h-[18rem]" />
        </div>
    );
}

function Page({ plans, plansNote, contact, signup }) {
    const talk = { to: contact.href, label: 'Talk to us' };

    return (
        <SiteLayout overlay>
            <PhotoHero
                tall
                image={['img11', 'img01']}
                phoneImage="img04"
                position="center 40%"
                eyebrow="Hatua kwa hatua · step by step"
                title={<>Every step of<br />your hackathon</>}
                text="From sign-up to stage: registration and consent, teams, the challenge, judging, pitches and certificates, in one place. Built in Kenya for the GenAlpha Hackathon, ready for yours."
                after={<HeroPanel />}
            >
                <PillLink to="#pricing" variant="light" size="lg">See the plans</PillLink>
                <PillLink to="#steps" variant="glass" size="lg" arrow>How it works</PillLink>
            </PhotoHero>

            <section className="py-24" aria-label="The GenAlpha Hackathon in numbers">
                <Container>
                    <dl className="grid grid-cols-2 gap-px overflow-hidden rounded-3xl bg-line lg:grid-cols-4">
                        {FACTS.map(([value, label]) => (
                            <div key={label} className="flex flex-col-reverse bg-surface p-6 sm:p-8">
                                <dt className="mt-2 text-sm text-soft">{label}</dt>
                                <dd className="font-display text-5xl font-extralight tracking-tight text-ink sm:text-6xl">{value}</dd>
                            </div>
                        ))}
                    </dl>
                </Container>
            </section>

            <SectionNav label="On this page" sections={SECTIONS} />

            <section id="steps" className={`${SECTION_OFFSET} pt-24`}>
                <Container>
                    <SectionHeading eyebrow="Hatua kwa hatua" title="Six steps, from the first sign-up to the last certificate" text="Each step of a hackathon is a part of Hatua, so nothing is done twice on paper and nobody waits at the door." />
                    <ol className="mt-14 grid grid-cols-1 gap-4 md:grid-cols-3 lg:grid-cols-6">
                        {STEPS.map((step, i) => (
                            <li key={step.title} className="flex flex-col rounded-3xl bg-surface p-6">
                                <div className="font-display text-4xl font-extralight text-accent" aria-hidden="true">{String(i + 1).padStart(2, '0')}</div>
                                <h3 className="mt-3 !font-sans text-base !font-semibold !text-ink">{step.title}</h3>
                                <p className="mt-2 flex-1 text-sm leading-relaxed text-soft">{step.text}</p>
                            </li>
                        ))}
                    </ol>
                </Container>
            </section>

            <section id="features" className={`${SECTION_OFFSET} py-24`}>
                <Container>
                    <SectionHeading eyebrow="Inside Hatua" title="Everything a hackathon needs" text="Pick a part to see what it does." />
                    <div className="mt-14">
                        <FeatureExplorer groups={GROUPS} href={() => '#pricing'} linkLabel="See the plans" countLabel="tools" />
                    </div>
                </Container>
            </section>

            <section id="in-motion" className={`${SECTION_OFFSET} py-24`}>
                <Container>
                    <ShowcaseCarousel eyebrow="The screens" title="No clipboards, no spreadsheets" text="Recorded in Hatua itself, with sample data: the same screens your staff, mentors, judges and teams use." items={CAROUSEL} />
                </Container>
            </section>

            <section id="case-study" className={`${SECTION_OFFSET} py-24`}>
                <Container>
                    <div className="grid grid-cols-1 items-center gap-10 lg:grid-cols-12">
                        <div className="lg:col-span-5">
                            <SectionHeading align="left" eyebrow="Case study · 13 December 2026" title="The GenAlpha Hackathon" text="Lawyers Hub’s challenge for teens at the Toto Tech Fest, Africa Law Tech Festival: how should the law keep children safe online, and how can children help shape it?" />
                            <ul className="mt-8 space-y-3 text-[15px] text-body">
                                {[
                                    'More than 60 students in teams, each with a mentor typing the team’s answers',
                                    'Five shortlisted teams pitched on the main stage, their prototypes projected from Hatua',
                                    'Every team’s answers went to the people writing the rules',
                                    'What slowed the door that day, registration and consent, is now three ways to consent, school lists and kiosks',
                                ].map((line) => (
                                    <li key={line} className="flex gap-3">
                                        <span className="mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full bg-tint text-accent"><Check className="h-3 w-3" aria-hidden="true" /></span>
                                        {line}
                                    </li>
                                ))}
                            </ul>
                        </div>
                        <div className="relative min-h-[28rem] overflow-hidden rounded-[2rem] lg:col-span-7">
                            <Photo image="img12" />
                        </div>
                    </div>
                </Container>
            </section>

            <section id="safety" className={`${SECTION_OFFSET} py-24`}>
                <Container>
                    <div className="overflow-hidden rounded-[2rem] bg-surface p-6 sm:p-10 lg:p-14">
                        <div className="grid grid-cols-1 gap-10 lg:grid-cols-2 lg:items-center">
                            <div>
                                <SectionHeading align="left" eyebrow="Safe for children" title="Built for events with under-18s" text="Hatua was made for teens first, so the safeguarding is in the platform, not on a form beside it." />
                                <PillLink to={talk.to} variant="outline" className="mt-8" arrow>Ask about safeguarding</PillLink>
                            </div>
                            <ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                {[
                                    ['Consent first', 'Nobody joins a team without a parent’s, school’s or their own adult consent.'],
                                    ['Codes, not names', 'Team screens, slides and the live wall show codes like T-0042.'],
                                    ['A safeguarding lead', 'A role with the organiser’s view, to step in when something’s wrong.'],
                                    ['Privacy flags', 'Names, phone numbers, links and unkind words are flagged in what teens write.'],
                                    ['Two-step sign-in', 'For every staff account: an email code, an app or a passkey.'],
                                    ['Deleted on time', 'Personal details go on the date you set after the event.'],
                                ].map(([title, text]) => (
                                    <li key={title} className="rounded-2xl border border-line p-5">
                                        <h3 className="!font-sans text-base !font-semibold !text-ink">{title}</h3>
                                        <p className="mt-1.5 text-sm leading-relaxed text-soft">{text}</p>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                </Container>
            </section>

            <section id="schools" className={`${SECTION_OFFSET} py-24`}>
                <Container>
                    <SectionHeading eyebrow="Who it’s for" title="For one school, or for a hundred" />
                    <div className="mt-14 grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <ImageCard to="#pricing" image="img01" tags={['Schools & clubs', 'Starter · School']} title="Your own hackathon" text="An innovation day, a club challenge or a whole-school hackathon: start from a template, in your school’s colours." className="min-h-[30rem]" titleClass="text-3xl sm:text-5xl" />
                        <ImageCard to="#pricing" image="img04" tags={['Programmes & networks', 'Network · Enterprise']} title="Hackathons for many schools" text="County programmes, international-school networks and festivals: several organisations under one account, each at its own address." className="min-h-[30rem]" titleClass="text-3xl sm:text-5xl" />
                    </div>
                </Container>
            </section>

            <PricingSection
                title="Plans for every size of event"
                text="Start free with your first hackathon. Prices are per organisation, in Kenyan shillings; ask us for US dollars."
                plans={plans.map((plan) => ({
                    id: plan.id,
                    name: plan.name,
                    price: priceOf(plan),
                    tagline: plan.yearly ? `${plan.tagline}. Or KES ${plan.yearly.toLocaleString('en-KE')} a year.` : plan.tagline,
                    lines: plan.lines,
                    cta: plan.monthly === 0 ? { to: signup ?? talk.to, label: 'Start free' } : { to: talk.to, label: talk.label },
                    highlight: plan.highlight,
                }))}
                footnote={<>{plansNote} Write to us at <a href={contact.href} className="font-semibold text-ink underline">{contact.label}</a>.</>}
            />

            <FaqSection items={FAQS} />
        </SiteLayout>
    );
}

export default function Home(props) {
    return (
        <InertiaRouter visitOptions={{ preserveScroll: false }}>
            <SiteProvider site={site}>
                <div className="hatua-site">
                    <Page {...props} />
                </div>
            </SiteProvider>
        </InertiaRouter>
    );
}
