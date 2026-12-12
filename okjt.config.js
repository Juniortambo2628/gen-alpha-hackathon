// Toto Tech Fest Hackathon / Toto Tech Fest on the OKJT kit: brand from the Toto Tech Fest poster (DECISIONS 100).
// Only the theme, brand and content change; every component comes from @okjt/ui, @okjt/site and @okjt/dashboard.
export default {
  brand: {
    name: 'Toto Tech Fest Hackathon',
    logo: '/brand/altf-2026.png',      // ALTF 2026 logo (navy + gold)
    favicon: '/brand/favicon.png',
  },
  theme: {
    colorScheme: 'only light',
    colors: {
      ink: '#0A2B5C',          // Toto Tech Fest royal navy: headlines, dark buttons (poster, 12 Dec)
      inkDeep: '#061E44',      // footers, dark panels
      body: '#23343D',
      soft: '#4A5B66',
      muted: '#56666F',
      faint: '#66767F',
      accent: '#0563C0',       // the poster's royal blue, one step deeper so links and gold headings pass
      accentStrong: '#04478F',
      accentDark: '#043E7A',
      accentSoft: '#0670D6',   // the poster's royal blue as decoration (rings, icons, rules)
      line: '#E1EAF4',
      lineStrong: '#8FA5B0',   // input borders: 3:1 on white
      tint: '#E8F1FC',
      paper: '#FFFFFF',
      paperWarm: '#FFF8EA',    // warm gold-tinted panels
      positive: '#1E8A5A',
      positiveDark: '#145C3C',
      tone: 'slate',
      action: '#0A2B5C',       // solid action buttons stay navy (white text)
      panel: '#0A2B5C',
    },
    fonts: {
      sans: "'IBM Plex Sans', Arial, Helvetica, sans-serif",   // matches africalawtech.com
      display: "'IBM Plex Sans', Arial, Helvetica, sans-serif",
    },
    // The gold call-to-action is the project's own pair: navy text on ALTF gold.
    contrastPairs: [
      ['Gold call-to-action button', 'ink', '#FBB61A', 4.5, 'site'],
      ['Secondary text on the navy hero', '#B9CED7', 'ink', 4.5, 'site'],
      ['White text on the royal blue hero', '#FFFFFF', 'accent', 4.5, 'site'],
      ['Gold headline word on the royal blue hero (large text)', '#FBB61A', 'accent', 3, 'site'],
      ['Links on the tinted panels', 'accent', 'tint', 4.5],
      ['Hints and captions on the page', 'muted', 'paper', 4.5],
      ['Faintest text on the page', 'faint', 'paper', 4.5],
    ],
  },
};
