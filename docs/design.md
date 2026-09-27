# Design

Editorial, light and image-led, like the websites of the big photography awards (Sony World
Photography Awards, World Press Photo). Photographs carry the page; the UI stays quiet:
serif display type, thin rules, generous whitespace and square corners.

## Colours
Brand colours (`accent`, `accent-dark`, `ink`) are set in admin → Settings → Branding and override
the tokens below at runtime.

| Token | Value | Use |
|---|---|---|
| `ink` | `#1A1A1A` | text, rules, primary buttons |
| `paper` | `#FAF9F6` | page background (warm off-white) |
| `stone` | `#F1EFEA` | alternate section background, image placeholders |
| `white` | `#FFFFFF` | alternate sections, cards, forms |
| `accent` | `#B3261E` | eyebrows, highlights, hover, current phase |
| `accent-dark` | `#8C1D18` | accent hover |
| `muted` | `#6B6760` | secondary text |
| `line` | `#E4E0D8` | hairlines and borders |
| `judge-bg` | `#2B2B2B` | judging interface (neutral grey) |

Every text/background pair must meet WCAG AA contrast. Text on photos always sits on a black
gradient (`from-black/75`).

## Typography
Self-hosted with Fontsource (no third-party font requests):
- Display: **Playfair Display** (variable), weight 500, tight tracking — page titles 5xl–8xl,
  section titles 4xl–5xl, card titles xl–3xl.
- Body/UI: **Inter** (variable), 16px base.
- `eyebrow` utility: 11px, 600, `tracking 0.2em`, uppercase — labels above headings (often with a
  32px rule in `accent`), table headers, meta lines.
- Numbers (prizes, countdown, stats): serif, `tabular-nums`.

## Layout
- `container-page` utility: max width 1280px, 20px gutter on phones, 40px from `md`.
- Section rhythm: `py-20` mobile, `py-32` desktop; sections alternate `paper` / `white` / `stone`,
  separated by `line` hairlines.
- Headings left-aligned; two-column editorial splits (`lg:grid-cols-12`, title in 4 columns,
  content in 7–8) for FAQ, about, prizes and fees.
- Breakpoints checked: 360px, 768px, 1440px (no horizontal scroll).

## Components (resources/js/Components/Site)
- **Header** — sticky, translucent `paper`, serif wordmark, uppercase tracked nav with an underline
  for the current page, black CTA (`btn`). Below `xl` a full-screen menu with large serif links.
- **Hero** — full-bleed photo (Branding → hero photo, else the first category cover) with gradient,
  eyebrow, 8xl serif title, white + outline buttons and a key-figures strip.
- **PageHeader** — eyebrow + large serif title + lead on a hairline; optional photo variant.
- **CategoryCard** — photo tile (4:5 on the home mosaic, 4:3 on the index) with number, type
  labels and title on a gradient; zooms slightly on hover.
- **PrizeList** — numbered rows (`01`, `02`) with serif amounts; grand prizes are typographic
  (currency small, amount large).
- **JuryCard** — 4:5 portrait, grayscale until hover, serif name, eyebrow country.
- **TimelineTable** — ruled table, dot per phase (accent ring = now), stacked dates on phones.
- **FaqList** — native `<details>` with a plus/minus drawn in CSS, serif questions.
- **Buttons** — `btn` utility: square, uppercase, tracked; primary `bg-ink` → `accent` on hover.
- **Forms** — square inputs with a `line` border that turns `ink` on focus.

## Imagery
Photos are the hero: no rounded corners or shadows on images, lazy loading with `srcset`, slow
(700ms) hover zoom. Demo photos come from Lorem Picsum (curated per category) and Pravatar.

## Admin
Separate, neutral look for daily work (Blade, `resources/css/admin.css`): Inter, `canvas` grey
background, white rounded cards, light icon sidebar (collapsible, off-canvas on phones), top bar
with user menu, stat cards, badges, empty states, toasts and SweetAlert2 confirmations
(`data-confirm="…"` on a form or button). Icons: Heroicons outline via `<x-admin::icon>`.

## References
- Sony World Photography Awards — worldphoto.org
- World Press Photo — worldpressphoto.org
