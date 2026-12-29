# Visual design specification — ZendaMu HolyKnight

## Concept
A revered holy knight who protects the realm and becomes a royal champion in a majestic cathedral setting, accompanied by an elegant adult princess and courtly entourage. The storyline is only visual flavor; do not invent gameplay lore or actual events. The identity is **royal, heroic, golden and sapphire**, not demonic or neon cyberpunk.

## Reference priorities
- First image: exact desired look for hero, border ornamentation, section density and dark readable UI against a luminous environment.
- Second image: optional secondary differences in spacing and footer.
- Third image: existing content/navigation and actual module names.

## Visual hierarchy
1. Full-bleed majestic cathedral background (whites, warm gold, soft blue sky) extending behind the site.
2. Wide header dominated by an ornate shining knight at left, adult princess and court at right, and a strong center brand + download call to action.
3. Deep navy navigation and content panels, edged with realistic metallic gold borders, gold diamond/crown corner flourishes and limited cyan active glows.
4. Content blocks: quick actions, latest news, server info, featured existing event or Discord, events, ranked players/guilds, feature shortcuts, branded footer.
5. Visual detail: a few rose petals, doves, banners and sparkling light points, used sparingly and not covering content.

## Palette and typography
Use `#061423` darkest, `#0A1C31` surfaces, `#102944` secondary, `#A97729` aged gold, `#D7AC54` primary gold, `#F6D790` bright edges, `#12B9F7` cyan glow, `#F5F7FB` white, `#A4B9CD` muted. Optional ivory warmth in illustrations only. Headers may use refined serif fantasy display lettering (logo/section accents), with readable sans-serif for all controls, labels and tables. Reuse existing fonts; don't package or redistribute font files.

## Layout guidance
Use content max width based on existing site and screenshot comparisons (roughly 1200–1350 CSS px as an initial hypothesis, adjust after inspection). On wide desktop allow the cathedral and characters to fill side gutters. Use 12-column or CSS grid layout; main news section and server info side by side, optional featured event panel only when a real item exists. Events must remain dynamic. Gold ornaments should be distinct but not huge, and code must remain readable at narrow mobile widths.

## Safety and fidelity
Generated concept text and numbers are not authoritative data. The 'ROYAL WEDDING' event in the reference is fictional: do not build it as a live event without an existing real backend entity. Distinct artworks needed for production are separately specified. The illustrated full-page concept must never become the page's one giant background. Build the real UI and layer art behind it.

## Contrast and interaction
Buttons must be high-contrast, with visible focus rings; gold indicates royal decoration and premium interactions, cyan indicates current/active actions. Bright art must be masked behind readable dark content. Use consistent card corner treatments and avoid extreme repetitive gradients.
