/** The builder's quiet signature (DECISIONS 100): "Powered by OKJTechnologies", with the OKJT mark. */
export default function PoweredBy({ dark = false, className = '' }) {
    return (
        <p className={`m-0 text-xs flex items-center justify-center gap-1.5 ${dark ? 'text-[#B9CED7]' : 'text-muted'} ${className}`}>
            Powered by
            <a href="https://okjtech.co.ke" target="_blank" rel="noopener"
                className={`inline-flex items-center gap-1.5 min-h-11 font-semibold no-underline ${dark ? '!text-white hover:!text-white' : '!text-ink hover:!text-ink'}`}>
                <img src="/brand/okjt-mark.png" alt="" width="18" height="18" className={`h-[18px] w-[18px] ${dark ? 'invert' : ''}`} />
                OKJTechnologies<span className="sr-only"> (opens in a new tab)</span>
            </a>
        </p>
    );
}
