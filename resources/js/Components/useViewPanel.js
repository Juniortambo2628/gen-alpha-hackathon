import { useState } from 'react';

/**
 * Side-panel views for a long staff page (roadmap v3, I4), in the kit's `panel` shape for
 * AdminPageLayout: a list beside the page on laptops, chips under the hero on phones.
 * The view is kept in `?view=` so a refresh or a shared link opens the same one.
 */
export default function useViewPanel(title, views) {
    const read = () => {
        const v = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('view');
        return views.some((x) => x.id === v) ? v : views[0].id;
    };
    const [active, setActive] = useState(read);
    const onChange = (id) => {
        setActive(id);
        const url = new URL(window.location.href);
        if (id === views[0].id) url.searchParams.delete('view');
        else url.searchParams.set('view', id);
        window.history.replaceState(window.history.state, '', url);
        window.scrollTo({ top: 0 });
    };
    return [active, { id: `views-${title}`, title, items: views, activeId: active, onChange }];
}
