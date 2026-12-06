# Claude Code instructions — Ambo CMS

The project rules live in AGENTS.md (shared with other agents). Follow them exactly:

@AGENTS.md

## Frontend craft (no AI slop)

This is an institutional system that students use under stress. Aim for calm, clear and trustworthy, not flashy.

Which skill, when:
- **design-taste-frontend**: the anti-slop authority. Before any new page, restyle or redesign, follow its house rules. `references/tells.md` lists the patterns that make a page look AI-generated; nothing on that list ships without a stated reason.
- **web-design-guidelines** (Vercel): the correctness gate. Run it on any page you changed before committing; it reports accessibility, focus, form, touch and i18n problems as `file:line`.
- **impeccable**: to critique, audit, polish, harden or simplify existing pages (hierarchy, typography, colour, accessibility, responsive behavior, UX copy).
- **emil-design-eng**: the last layer of polish on components and interactions.
- **break-ui**: run on any page that shows user data before calling it done (long names, empty lists, long text, Amharic or Afaan Oromo).
- **mobile-native**: for PWA and phone behavior (tap targets, input zoom, safe areas).
- **prototype**: only when explicitly asked to compare directions. Never commit preview folders.

House rules for this project:
- `DESIGN.md` is the design system: tokens, type scale, components and the gold rule. Read it before any UI work. Change it before adding a new colour, size or radius.
- Keep one design system: extend `assets/css/style.css` and `nav.css` with their existing tokens; never add a second palette or per-page styles.
- Motion only where it explains a change of state. No decorative animation on dashboards, forms or case files.
- Use the university's terms, not helpdesk language (see TEAM_WORKFLOW_GUIDE.md §5).
- A sealed identity always renders the same way on every page.
- Check every UI change at phone width before reporting it done.

`design-taste-frontend` is deliberately pinned to v2 because it covers app screens and has `references/tells.md`. Don't update it: v2.5.1 (in the archive) is built for marketing sites only.

Archived skills live in `.claude/skills-archive/` (not loaded). Restore one with `mv .claude/skills-archive/<name> .claude/skills/`.
