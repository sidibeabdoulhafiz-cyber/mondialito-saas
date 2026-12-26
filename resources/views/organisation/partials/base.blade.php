{{-- Socle des pages publiques, en attendant la charte : cahier des charges, « Téléphone d'abord » (360 px, 44 px) et « Accessibilité » (WCAG 2.2 AA). --}}
<style>
    *, ::before, ::after { box-sizing: border-box; }
    html { -webkit-text-size-adjust: 100%; }
    body { margin: 0; font: 1rem/1.5 system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #111827; background: #fff; overflow-wrap: break-word; }
    body > header, body > main, body > footer { max-width: 60rem; margin-inline: auto; padding: .5rem 1rem; }
    img, svg, video { max-width: 100%; }
    img { height: auto; }
    .image-tete { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; margin-bottom: 1rem; }
    .vignette { display: block; width: 100%; max-width: 22rem; aspect-ratio: 16 / 9; object-fit: cover; border-radius: .5rem; }
    .logo-equipe { width: 28px; height: 28px; object-fit: contain; vertical-align: middle; }
    .portrait { width: 64px; height: 64px; object-fit: cover; border-radius: .75rem; vertical-align: middle; margin-right: .75rem; }
    .tableau-score { display: grid; grid-template-columns: 1fr auto 1fr; gap: .5rem; align-items: start; text-align: center; }
    .tableau-score .score { font-size: 1.75rem; white-space: nowrap; }
    .logo-match { width: 72px; height: 72px; object-fit: contain; }
    .chiffres { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: .75rem; }
    .chiffres dd { margin: 0; font-size: 1.5rem; font-weight: 700; }
    a[aria-current] { font-weight: 700; }
    h1, h2, h3 { line-height: 1.25; }
    a { color: #1d4ed8; }
    /* Cibles d'au moins 44 px : menus, listes de liens et titres ; un lien au milieu d'une phrase garde sa taille. */
    header a, nav a, li > a, h2 > a, h3 > a, td > a, p > a:only-child, .evitement { display: inline-flex; align-items: center; min-height: 44px; min-width: 24px; }
    button, input:not([type=checkbox], [type=radio], [type=hidden]), select { min-height: 44px; }
    button, input, select, textarea { font: inherit; max-width: 100%; }
    button { padding: 0 1rem; }
    label:has(> input[type=checkbox]) { display: flex; align-items: center; gap: .5rem; min-height: 44px; }
    input[type=checkbox] { width: 1.5rem; height: 1.5rem; flex: none; }
    summary { min-height: 44px; padding-block: .6rem; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: .35rem .25rem; text-align: left; vertical-align: top; border-bottom: 1px solid #d1d5db; }
    abbr[title] { text-decoration: none; }
    :focus-visible { outline: 3px solid #1d4ed8; outline-offset: 2px; }
    .evitement { position: absolute; left: 1rem; top: -100px; z-index: 50; padding: 0 1rem; background: #fff; }
    .evitement:focus { top: .5rem; }
</style>
