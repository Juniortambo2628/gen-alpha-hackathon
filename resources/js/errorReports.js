import { installErrorReporter } from '@okjt/ui/helpers';

// Errors in the browser go to our own server for 7 days, without names or emails (DECISIONS 155). Only from these pages,
// by the first part of their address: nothing is sent from consent forms, passes, team screens, kiosks or walls. The
// server holds to the same list (ClientErrorController::PAGES).
export const PAGES = ['', 'hatua', 'how-it-works', 'parents', 'privacy', 'ideas', 'login', 'my-day', 'account', 'admin', 'judge', 'mentor', 'present'];

export const reportErrors = () => installErrorReporter({ skipPages: [{ test: (path) => !PAGES.includes(path.split('/')[1]) }] });
