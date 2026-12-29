# Codex visual + functional acceptance checklist

## Before code changes
- [ ] `git status` reviewed, existing edits preserved.
- [ ] Correct actual WebEngine root and PHP version confirmed.
- [ ] Real localhost URL confirmed; XAMPP services status checked.
- [ ] Primary/secondary HolyKnight concept PNGs inspected and existing site baseline captured.
- [ ] Image inventory, missing assets, copyright/rights and safety risks documented.

## Homepage appearance
- [ ] Hero composition recognizable: HolyKnight left; white/gold cathedral; adult princess and court right; ZendaMu logo and download CTA clear.
- [ ] Character/cathedral art is independently layered; screenshot not used as complete functional page background.
- [ ] Ornamental gold frames are consistent and scalable; dark content text readable.
- [ ] Navigation and status areas align; mobile reflows without covering controls.
- [ ] News, server stats, Discord, actual featured event (if any), events, rankings, and system cards styled consistently.
- [ ] No stock template/flat generic dark-blue look; actual original art sources present or clearly identified as blockers.

## Browser/device tests
- [ ] Playwright navigated real local site and produced screenshots (record actual files).
- [ ] Desktop 1920x1080 and 1440x900 checked.
- [ ] Tablet 768x1024 and phone 390x844 checked.
- [ ] No broken images/404s, console exceptions, inaccessible controls or unwanted overflow.
- [ ] Header menu, buttons, pagination and functional controls tested safely.
- [ ] Reduced-motion and keyboard focus reviewed.

## Server correctness
- [ ] Real PHP syntax tests on changed `.php` files passed (report commands).
- [ ] Dynamic server statistics, rankings and events remain sourced from CMS.
- [ ] Account/login permissions and CSRF/validation preserved.
- [ ] Payments and fulfillment not modified; no destructive operations or test purchases.

## Handoff
- [ ] `REDESIGN_PROGRESS.md`, `REDESIGN_PLAN.md`, `REDESIGN_DECISIONS.md`, `REDESIGN_ASSETS.md` updated with actual state.
- [ ] Missing artwork/limits clearly reported; no invented 100% design-match percentage.
- [ ] Homepage visual approval requested before work on other modules.
