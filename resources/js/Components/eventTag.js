/**
 * The event this page was loaded for (ROADMAP-V5 B1, DECISIONS 118). Every save carries it, so a tab left open on
 * one event cannot write into another that the same browser opened since: the server refuses, and the page reloads.
 */
let slug = null;

export function setEventSlug(value) {
    slug = value || null;
}

export function eventSlug() {
    return slug;
}

export const EVENT_HEADER = 'X-Hatua-Event';
