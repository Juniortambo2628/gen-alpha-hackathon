import { usePage } from '@inertiajs/react';

/**
 * The organisation's logo (ROADMAP-V5 B2, DECISIONS 121). `dark` is for dark backgrounds: the organisation's dark
 * logo, or its light one on a white plate when it gave only one.
 */
export default function BrandLogo({ dark = false, className = '', alt }) {
    const { brand } = usePage().props;
    const src = dark ? brand?.logoDark : brand?.logo;
    if (!src) return null;
    const label = alt ?? brand?.logoAlt ?? brand?.name ?? '';
    if (dark && brand?.logoDarkPlate) {
        return (
            <span className="inline-flex rounded-lg bg-white p-1.5">
                <img src={src} alt={label} className={className} />
            </span>
        );
    }
    return <img src={src} alt={label} className={className} />;
}
