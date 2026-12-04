// GenAlpha Hackathon / Toto Tech on the OKJT kit: brand from the ALTF 2026 and Lawyers Hub logos.
// Only the theme, brand and content change; every component comes from @okjt/ui, @okjt/site and @okjt/dashboard.
export default {
  brand: {
    name: 'GenAlpha Hackathon',
    logo: '/brand/altf-2026.png',      // ALTF 2026 logo (navy + gold)
    favicon: '/brand/favicon.png',
  },
  theme: {
    colorScheme: 'only light',
    colors: {
      ink: '#002C3E',          // ALTF navy: headlines, dark buttons
      inkDeep: '#001E2B',      // footers, dark panels
      body: '#23343D',
      soft: '#4A5B66',
      muted: '#56666F',
      faint: '#66767F',
      accent: '#006D99',       // Lawyers Hub blue, darkened so links pass 4.5:1 on white
      accentStrong: '#00506F',
      accentDark: '#004560',
      accentSoft: '#00A5E5',   // Lawyers Hub blue as brand decoration (icons, rules)
      line: '#E3EBEF',
      lineStrong: '#8FA5B0',   // input borders: 3:1 on white
      tint: '#E5F6FD',
      paper: '#FFFFFF',
      paperWarm: '#FFF8EA',    // warm gold-tinted panels
      positive: '#1E8A5A',
      positiveDark: '#145C3C',
      tone: 'slate',
      action: '#002C3E',       // solid action buttons stay navy (white text)
      panel: '#002C3E',
    },
    fonts: {
      sans: "'IBM Plex Sans', Arial, Helvetica, sans-serif",   // matches africalawtech.com
      display: "'IBM Plex Sans', Arial, Helvetica, sans-serif",
    },
    // The gold call-to-action is the project's own pair: navy text on ALTF gold.
    contrastPairs: [
      ['Gold call-to-action button', 'ink', '#FBB61A', 4.5, 'site'],
      ['Secondary text on the navy hero', '#B9CED7', 'ink', 4.5, 'site'],
      ['Hints and captions on the page', 'muted', 'paper', 4.5],
      ['Faintest text on the page', 'faint', 'paper', 4.5],
    ],
  },
};
