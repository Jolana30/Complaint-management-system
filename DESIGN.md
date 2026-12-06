---
name: Ambo CMS
description: The Ambo University complaint system, kept like an official ledger.
colors:
  ambo-navy: "#0B427A"
  ambo-navy-deep: "#08305A"
  ambo-navy-tint: "#E9EFF6"
  ambo-gold: "#F7BE68"
  paper: "#FAF8F3"
  surface: "#FFFFFF"
  rule: "#E4DED1"
  ink: "#1A1F2B"
  ink-muted: "#5C6270"
  misconduct: "#7A2B26"
  misconduct-tint: "#F6E9E7"
  success: "#1F6B46"
  success-tint: "#E6F1EA"
  warning: "#9A4D07"
  warning-tint: "#FBEEDD"
  danger: "#A8261D"
  danger-tint: "#F8E6E4"
  dark-ground: "#0E1622"
  dark-surface: "#152233"
  dark-ink: "#EDEAE3"
  dark-ink-muted: "#A3ABB8"
  dark-navy-text: "#7FB0E6"
  dark-misconduct: "#E8B7B2"
  dark-success: "#6FCB9A"
  dark-warning: "#F0A35E"
  dark-danger: "#F08A80"
typography:
  display:
    fontFamily: "'Noto Serif', 'Noto Serif Ethiopic', Georgia, serif"
    fontSize: "2.25rem"
    fontWeight: 600
    lineHeight: 1.15
    letterSpacing: "-0.01em"
  headline:
    fontFamily: "'Noto Serif', 'Noto Serif Ethiopic', Georgia, serif"
    fontSize: "1.75rem"
    fontWeight: 600
    lineHeight: 1.2
  title:
    fontFamily: "'Noto Serif', 'Noto Serif Ethiopic', Georgia, serif"
    fontSize: "1.375rem"
    fontWeight: 600
    lineHeight: 1.3
  subtitle:
    fontFamily: "'Inter', 'Noto Sans Ethiopic', system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: 1.4
  body:
    fontFamily: "'Inter', 'Noto Sans Ethiopic', system-ui, sans-serif"
    fontSize: "1rem"
    fontWeight: 400
    lineHeight: 1.6
  label:
    fontFamily: "'Inter', 'Noto Sans Ethiopic', system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 600
    lineHeight: 1.4
  caption:
    fontFamily: "'Inter', 'Noto Sans Ethiopic', system-ui, sans-serif"
    fontSize: "0.75rem"
    fontWeight: 500
    lineHeight: 1.4
    letterSpacing: "0.02em"
  case-code:
    fontFamily: "'JetBrains Mono', ui-monospace, monospace"
    fontSize: "0.875rem"
    fontWeight: 500
rounded:
  sm: "4px"
  md: "6px"
  lg: "10px"
  pill: "999px"
spacing:
  "1": "4px"
  "2": "8px"
  "3": "12px"
  "4": "16px"
  "6": "24px"
  "8": "32px"
  "12": "48px"
  "16": "64px"
components:
  button-primary:
    backgroundColor: "{colors.ambo-navy}"
    textColor: "{colors.surface}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "10px 18px"
    height: "44px"
  button-primary-hover:
    backgroundColor: "{colors.ambo-navy-deep}"
  button-secondary:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ambo-navy}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "10px 18px"
    height: "44px"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "{colors.surface}"
    typography: "{typography.label}"
    rounded: "{rounded.md}"
    padding: "10px 18px"
    height: "44px"
  authority-mark:
    backgroundColor: "{colors.ambo-gold}"
    textColor: "{colors.ambo-navy}"
    typography: "{typography.caption}"
    rounded: "{rounded.sm}"
    padding: "4px 10px"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    typography: "{typography.body}"
    rounded: "{rounded.sm}"
    padding: "10px 12px"
    height: "44px"
  status-badge:
    typography: "{typography.caption}"
    rounded: "{rounded.pill}"
    padding: "3px 10px"
  badge-sealed:
    backgroundColor: "{colors.ambo-navy-tint}"
    textColor: "{colors.ambo-navy}"
    typography: "{typography.caption}"
    rounded: "{rounded.pill}"
    padding: "3px 10px"
  card:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.lg}"
    padding: "24px"
  app-header:
    backgroundColor: "{colors.ambo-navy}"
    textColor: "{colors.surface}"
    height: "64px"
---

# Design System: Ambo CMS

## Overview

**Creative North Star: "The Registrar's Ledger"**

Ambo CMS should feel like an official record you can trust: calm, exact and documentary. A student filing a complaint about a grade, or about harassment, is often anxious. The interface earns their trust by being steady. Nothing moves without a reason, nothing shouts, and every case reads like a clean page in a well-kept register.

The page is warm paper, not cool grey. Structure comes from Ambo navy, the colour of the emblem's shield. Gold, the emblem's border, is held back for one meaning only: **institutional authority**. It marks a sign-off, an endorsement or a decree. Status colours appear only where a case's state needs attention. Headings are set in a serif to give the institution a voice. Everything people read and type is set in Inter.

**Key Characteristics:**
- Warm paper ground, white working surfaces, hairline rules instead of shadows.
- Navy for structure and primary actions; gold only for marks of authority.
- Serif headings, sans-serif interface, monospace case codes (`CMP-104`).
- Colour carries meaning (status, track, authority) and is never decoration.
- Dense where people work (tables, queues), generous where people read (case files).

## Colors

Two colours from the Ambo emblem, on warm paper, with a small set of status colours that all pass WCAG AA.

**Sources.** Navy `#0B427A` and gold `#F7BE68` are the colours Brandfetch lists for ambou.edu.et. That profile is marked "unclaimed", so the university has not confirmed it. They agree with the emblem in `assets/images/logo.png`, which is a navy shield with a gold border. Confirm them with the university's communications office before anything is printed.

| Role | Token | Light | Dark | Use |
| --- | --- | --- | --- | --- |
| Structure | `ambo-navy` | `#0B427A` | `dark-navy-text` `#7FB0E6` (as text) | Header, primary buttons, links, academic track |
| Structure, pressed | `ambo-navy-deep` | `#08305A` | (n/a) | Hover and active on navy |
| Authority | `ambo-gold` | `#F7BE68` | `#F7BE68` | Fills and rules only: endorsement, decree, seal marks |
| Ground | `paper` | `#FAF8F3` | `dark-ground` `#0E1622` | Page background |
| Surface | `surface` | `#FFFFFF` | `dark-surface` `#152233` | Cards, tables, inputs |
| Rule | `rule` | `#E4DED1` | `#2A3A50` | Borders and dividers |
| Text | `ink` / `ink-muted` | `#1A1F2B` / `#5C6270` | `#EDEAE3` / `#A3ABB8` | Body text and secondary text |
| Misconduct track | `misconduct` | `#7A2B26` on `#F6E9E7` | `#E8B7B2` | Track marker for misconduct cases |
| Success | `success` | `#1F6B46` on `#E6F1EA` | `#6FCB9A` | Resolved, closed in favour |
| Warning | `warning` | `#9A4D07` on `#FBEEDD` | `#F0A35E` | SLA at risk, action needed |
| Danger | `danger` | `#A8261D` on `#F8E6E4` | `#F08A80` | Errors, destructive actions, SLA breached |

**Measured contrast** (WCAG; 4.5:1 is the minimum for body text):

| Pair | Ratio |
| --- | --- |
| Navy on white | 10.12 |
| Navy on gold | 6.04 |
| Gold on white | **1.68 (fails, never use gold as text on light)** |
| Ink on paper | 15.52 |
| Muted ink on white | 6.11 |
| Misconduct on its tint | 8.05 |
| Success / warning / danger on their tints | 5.58 / 5.34 / 5.89 |
| Gold on dark surface | 9.57 |

**The gold rule.** Gold always appears as a fill or a rule with navy text on it, or as text on the dark theme. It means "an authority signed this". Don't use it for warnings, hovers, icons or decoration.

## Typography

Three families, seven sizes. The serif speaks for the institution; Inter does the work.

- **Noto Serif** (with **Noto Serif Ethiopic**) for page titles, section headings and case-file headings. Its Ethiopic sibling means Amharic and Afaan Oromo headings keep the same voice instead of falling back to a system font.
- **Inter** (with **Noto Sans Ethiopic**) for everything people read in bulk or type: body, forms, tables, buttons, labels.
- **JetBrains Mono** for case codes and student IDs only (`CMP-104`, `ugr/12345/16`).

| Role | Size | Family | Use |
| --- | --- | --- | --- |
| display | 2.25rem / 36px | Serif 600 | One per page: the page title |
| headline | 1.75rem / 28px | Serif 600 | Major sections, case-file title |
| title | 1.375rem / 22px | Serif 600 | Card and panel headings |
| subtitle | 1.125rem / 18px | Inter 600 | Table group headings, dialog titles |
| body | 1rem / 16px | Inter 400, line height 1.6 | All running text and all inputs |
| label | 0.875rem / 14px | Inter 600 | Buttons, form labels, table headers |
| caption | 0.75rem / 12px | Inter 500, +0.02em | Badges, timestamps, helper text |

Inputs are never smaller than 16px; smaller text makes iOS Safari zoom in on focus. There are no other sizes. Today's ~25 sizes collapse onto these seven (see the migration table below).

## Layout

- **Container:** max width 1140px with 20px side padding on phones and 32px from 768px up.
- **Spacing:** a 4px base. Use only 4, 8, 12, 16, 24, 32, 48 and 64px. Use 24px inside cards, 32px between sections, and 48px between page regions.
- **Breakpoints:** 640px (phone to tablet) and 1024px (tablet to desktop). Design at 375px first.
- **Density:** queues and registries (`admin_all_complaints`, the dashboards) use compact table rows (12px vertical padding). Case files and forms use a single reading column of at most 720px.
- **Touch:** every interactive target is at least 44 × 44px.

## Elevation & Depth

Flat and tonal. Depth comes from paper versus surface and from hairline `rule` borders, not shadows.

- Cards, tables and panels: `surface` on `paper` with a 1px `rule` border, and no shadow.
- One shadow exists, for things that float above the page (menus, dialogs, toasts): `0 8px 24px rgba(16, 24, 40, 0.12)`.
- The dark theme uses no shadows; floating layers get a 1px `#2A3A50` border.

## Shapes

- Corners: 4px for inputs and authority marks, 6px for buttons, 10px for cards and dialogs. Pills (999px) are only for status and sealed badges.
- Borders: 1px `rule`. A selected or current item gets a 3px navy left border, like a ruled margin in a ledger.
- Focus: a 2px `ambo-navy` outline with a 2px offset, using `:focus-visible`, on every interactive element. In the dark theme the outline is `ambo-gold`.

## Components

- **Buttons.** The primary button is navy with white text, 44px tall. The secondary button is white with a navy 1px border and navy text. The danger button is reserved for irreversible actions like declining a case. Each button names its action in university terms ("Assign reviewer", "Refer to ASDC", "Endorse grade"), never helpdesk terms ("Close ticket"). Hover darkens the colour; nothing scales, lifts or glows.
- **Authority mark.** A small gold block with navy caption text that stamps an institutional act: "Endorsed by HoD", "Decree issued", "Panel ruling". It replaces today's violet buttons and badges.
- **Status badge.** A pill with a 6px dot and a caption-size label in the status's own colour on its tint. Pending, withdrawn and closed are neutral (`ink-muted` on `paper`). In-review states are navy. SLA risk is warning. Errors are danger. Resolved is success. Students see the student-facing label from `getStatusLabel`, never the internal key.
- **Sealed-identity badge.** Always the same everywhere: a navy-tint pill with a lock icon reading "Sealed identity", and "Verified enrolled student" in place of the name. Never a different colour on a different page.
- **Track marker.** A 3px left border on case cards: navy for academic, `misconduct` oxblood for misconduct.
- **Inputs.** White, 1px `rule` border, 4px corners, 44px tall, 16px text. Labels sit above in `label` style. Errors show beneath the field in `danger` caption text, with the border in `danger`.
- **Cards.** White, 1px rule, 10px corners, 24px padding, a `title` heading in serif.
- **App header.** Navy, 64px tall, with the emblem at 32px and the role switcher on the right. The current page is marked with a gold 2px underline, the only decorative use of gold, because the header carries the institution's authority.
- **Timeline (case history).** A vertical hairline with 8px dots; each entry shows actor role, action and time in caption style. The verified audit chain shows as a small "Record verified" authority mark at the top.

## Do's and Don'ts

**Do**
- Use tokens only: every colour, size, space and radius comes from this file through `style.css` custom properties.
- Let colour mean something: status, track or authority.
- Write in the institution's language and keep student-facing text plain and kind.
- Check every screen at 375px, in dark mode, and with a 40-character Ethiopian name.

**Don't**
- Use gold as text on light backgrounds (1.68:1), or for anything other than authority.
- Use violet or purple anywhere. That includes today's `--purple` tokens and `btn-purple`.
- Use gradients, glass panels, glows, or decorative shadows on cards.
- Animate on scroll, add entrance animations to dashboards, or add motion that doesn't explain a change of state. Transitions are 150ms colour and opacity changes only.
- Write a `<style>` block or `style=""` attribute in a page. New styles go in `style.css` or `nav.css`.
- Add a new font size, colour or radius without changing this file first.

## Migration from current CSS

| Today (`style.css` and pages) | Becomes |
| --- | --- |
| `--primary #2563eb`, `--ambo-brand-blue`, `--ambo-brand-cobalt` | `ambo-navy #0B427A` |
| `--primary-header #1e3a8a`, `--ambo-brand-navy` | `ambo-navy` (header) / `ambo-navy-deep` (pressed) |
| `--ambo-brand-amber #f59e0b`, `--ambo-brand-amber-hover` | `ambo-gold` for authority only; for warnings use `warning` |
| `--purple`, `--purple-subtle`, `.btn-purple`, `#7c3aed` | `authority-mark` (gold) |
| `--bg #f1f5f9` (cool slate) | `paper #FAF8F3` |
| `--text-main #0f172a` / `--text-muted #64748b` | `ink` / `ink-muted` |
| `--border-color #e2e8f0` | `rule #E4DED1` |
| `.badge-sealed` sky blue `#0284c7` | `badge-sealed` navy on navy-tint |
| `--radius-sm/md/lg` 6 / 10 / 14px | 4 / 6 / 10px |
| `--shadow-sm/md` on cards | none; 1px `rule` border |
| Font sizes 0.72–0.95rem (~25 values) | `caption` 0.75, `label` 0.875, `body` 1rem |

## Drift to fix

Counted in the repo on 29 Nov 2026, excluding the `index_option_*` and `preview_option_*` prototypes:

1. **Inline `<style>` blocks:** `index.html` 1,114 lines, `student_dashboard.html` 514, `submit_complaint.html` 180, `workflow_visual.html` 104, `my_complaints.html` 99, `complaint_details.html` 75, `login.html` 58. Move into `style.css` as components.
2. **354 `style=""` attributes** across the pages. Replace with classes.
3. **349 hard-coded hex colours** in the pages. Replace with tokens.
4. **A second brand palette** (`--ambo-brand-*`) is copied into `index.html`, `my_complaints.html` and `submit_complaint.html`. Delete it once `style.css` carries the navy and gold tokens.
5. **Violet** in `admin_confirm.html`, `admin_dashboard.html`, `committee_dashboard.html`, `complaint_details.html` and `index.html`. Replace with the authority mark.
6. **Fonts:** add Noto Serif, Noto Serif Ethiopic and Noto Sans Ethiopic to the single font request, and load Inter once rather than through both `@import` and `<link>`.
