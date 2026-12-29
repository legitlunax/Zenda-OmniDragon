# Golden template

The `templates/golden/` copy uses antique gold, warm charcoal and ivory, with gold selected on the initial HTML render and as the visitor preference fallback. Previously saved visitor color choices remain supported; choose Gold in the palette picker if a different preference is already saved. Account storage and authentication behavior are unchanged.

The existing `img/logo.png` and `img/zenda-blue-citadel.webp` were edited with the built-in image-generation tool. The original logo lettering and citadel scene were used as edit targets. The legacy filenames remain for existing references. No newly invented scene or ornament is used. SVG account emblems and the SVG/PNG/ICO favicons retain their original shapes with gold colors. Other decorative backgrounds, news/event artwork and template icons receive gold treatments through CSS; their source bitmap files remain intact. Flags, player portraits and semantic status/danger/success colors retain their identities.

`css/golden-theme.css` loads after all page styles. Existing route styles use the generated palette tokens, including newly covered literal colors. To rebuild those tokens from the website source root:

```powershell
& C:\xampp\php\php.exe dev/tools/template-palettes.php golden
```

Generate a local synthetic preview of the real header, navigation and homepage partials:

```powershell
& C:\xampp\php\php.exe dev/tools/golden-preview.php
```

Open the printed `dev/tools/runtime-golden-preview.html` directly in a browser. It uses fixed sample news/events/counts and local template assets, without the installed CMS bootstrap, SQL, scheduler or real accounts. Its additional account-control block is only a visual sample. Preview HTML and screenshots are local generated artifacts and should not be staged or packaged. No installed template selection or release manifest was changed for this redesign.

Validation: 36 PHP and 12 JavaScript offline suites, plus 14 release version/lock checks, passed. Template PHP and the preview generator passed PHP syntax checks; preferences passed Node syntax checking. Synthetic Chrome review at 1440, 1024, 768, 390 and 360 pixels found no horizontal overflow or broken inline images. Mobile navigation opened and closed with Escape; the palette picker switched between Silver and Gold. This does not establish live CMS, database or payment behavior.

## Image edit prompts

Logo, saved as `templates/golden/img/logo.png`: edit the supplied transparent YourLogo image; preserve lettering, letterforms, layout, dimensions and transparency; change blue/cyan glow, gems and metal accents to antique gold, amber and champagne; warm silver metal to ivory gold; retain beveled detail; add no background or text.

Citadel, saved as `templates/golden/img/zenda-blue-citadel.webp`: edit the supplied citadel artwork; preserve composition, buildings, moon, clouds, waterfalls, mountains, armored knight, crop and dark left space; recolor blue/cyan light to antique gold and amber, with warm charcoal shadows and an ivory moon; add no subjects, structures, lettering or logos.
