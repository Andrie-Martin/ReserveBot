# ReserveBot frontend design contract (visual reference)

Design reference: https://www.figma.com/design/uQBdTVNhuXGV3q7sYlz1Br/ReserveBot---PUP-CEA-System-Design

This is an **unofficial PUP-inspired concept**, not verified official PUP branding. Use the approved Figma kit as visual guidance; use current Laravel code as the authority for functionality. Do not port its mock data into real Blade views.

## One palette
| Token | Hex | Purpose |
|---|---|---|
| brand / maroon | `#6B1932` | Primary actions, important emphasis |
| brand / deep | `#481021` | Header/strong brand surfaces |
| brand / accent | `#A2384E` | Restrained secondary brand accents |
| accent / gold | `#D6A451` | Small institutional highlights only |
| surface / canvas | `#F8F5EF` | Warm page background |
| surface / cream | `#F2EADF` | Muted panels |
| surface / white | `#FFFFFF` | Cards, forms, dialogs |
| text / primary | `#232022` | Main reading text |

Status colors must carry meaning (success, warning, danger, neutral) and never rely on color alone. Map them to ONE existing set of local styles or tokens after auditing current CSS and Figma; do not proliferate duplicates.

## One typography system
- Family: `Inter` with Regular, Medium, Semi Bold, Bold only.
- Heading hierarchy: display 40px, H1 30px, H2 22px, H3 18px; body 14–16px; labels 13–14px; captions 12px minimum for user-facing content when possible.
- Avoid applying tiny Figma 'micro' text (10px) as standard content. Prioritize readability and contrast.

## Layout, spacing, interaction
- Start with an 8px spacing rhythm (4px only for tight icon/label gaps); consistent max-width, radii and border weights.
- Shared header + responsive navigation + authenticated role-based sidebar; reuse common shell across screens.
- Reuse Blade components/partials for: brand/logo, primary/secondary button, form field and error, status badge, stat card, table patterns, empty state, page header, navigation and alerts.
- Prefer local assets or existing project asset convention. Do not download/use an unlicensed PUP logo or substitute a fabricated 'official' emblem. Current Figma uses a designed `PU` motif.
- Preserve semantic forms, focus indicators, mobile tables and error/empty/success states.
- Page frame numbers (`08 •`, `09 •`, etc.) belong in Figma labels, not on-page headings.

## Implementation rule
Map existing component paths and design tokens before creating anything; incrementally replace temporary CSS and Blade markup. Do NOT change backend contracts to match visual mockups. Maintain a reusable inventory in the phase PR description.

## Phase 01 implementation contract

Approved scope: isolated foundations on `feat/frontend-01-foundations`. Existing pages retain their legacy appearance until their assigned frontend phases. Phase 01 adds stylesheet links only to the shared layout; it does not migrate screen markup or legacy CSS.

**Figma access remains UNVERIFIED.** The planning MCP session and `get_design_context` requests for `uQBdTVNhuXGV3q7sYlz1Br`, node `0:1`, were denied for missing edit access. No live measurements, screenshot, component mapping, or `PU` asset were inspected. Values in the original sections above are repository design guidance. The 10px control radius and 16px card radius are user-approved **provisional design-kit references**, not independently measured Figma values. The defaults below are explicitly implementation choices.

### Assets and stylesheet order

`layouts.app` loads the existing `css/style.css`, followed by `css/foundations/fonts.css`, `tokens.css`, and `components.css`. Each URL has its own `filemtime` cache key. No bundler, CSS imports, framework, CDN, preload, or JavaScript is introduced.

Inter 4.1 static WOFF2 faces (400, 500, 600, 700) are hosted in `public/fonts/inter/`. See [provenance and checksums](../../public/fonts/inter/PROVENANCE.md) and [original license](../../public/fonts/inter/LICENSE.txt). `font-display: swap` and a system fallback stack apply. The CSS-only family alias `ReserveBot Inter` avoids affecting any existing font declarations; the binary font files are unmodified.

### Token inventory

All tokens live in `public/css/foundations/tokens.css`. Numeric spacing/type/radius values use rem, based on a normal 16px browser root; do not fix the root font size.

| Token family (`--rb-` prefix) | Values and intended use |
|---|---|
| `color-maroon`, `color-deep`, `color-accent`, `color-gold` | `#6B1932`, `#481021`, `#A2384E`, `#D6A451`; documented brand palette. Gold is restrained decorative emphasis. |
| `color-canvas`, `color-cream`, `color-white` | `#F8F5EF`, `#F2EADF`, `#FFFFFF`; documented surfaces. |
| `surface-canvas`, `surface-panel`, `surface-muted` | Semantic aliases to canvas, white, cream. |
| `text-primary`, `text-muted` | `#232022` documented primary; `#4B5563` proposed readable muted text, reused from existing local styles. |
| `action-primary-bg`, `action-primary-hover`, `action-primary-text` | Maroon, deep, white aliases. |
| `border-control`, `border-subtle` | `#6B7280`, `#E5E7EB`; proposed control vs decorative separator distinction. |
| `focus-color`, `focus-width`, `focus-offset` | Maroon, 2px, 2px; proposed visible keyboard focus. |
| `success-text/bg` | `#166534` / `#DCFCE7`, existing local status pair. |
| `warning-text/bg` | `#92400E` / `#FEF3C7`, existing local status pair. |
| `danger-text/bg` | `#991B1B` / `#FEE2E2`, existing local status pair. |
| `neutral-text/bg` | `#4B5563` / `#F3F4F6`, existing local status pair. |
| `font-family` | Local Inter, system-ui, Apple system, Segoe UI, sans-serif. |
| `weight-regular/medium/semibold/bold` | 400 / 500 / 600 / 700. |
| `text-caption/small/body/h3/h2/h1/display` | 12 / 14 / 16 / 18 / 22 / 30 / 40px equivalents. |
| `leading-heading/body` | 1.25 / 1.5; proposed defaults. |
| `space-0/1/2/4/6/8/10/12/16` | 0 / 4 / 8 / 16 / 24 / 32 / 40 / 48 / 64px equivalents. Four pixels is for tight gaps. |
| `radius-control/card/chip/pill` | 8px (buttons, inputs) / 12px (list containers) / 6px (status chips) / 999px (avatars and the nav count only). See "Avoid" below. |
| `border-width`, `control-height` | 1px / 44px equivalents; proposed defaults. |
| `grid-min` | 16rem preferred minimum for wrapping grid/header content, clamped to available width. |
| `tone-bg/text` | Private component aliases assigned by `.rb-tone-*`; not a second status palette. |

Cards use flat bordered surfaces. Layout remains fluid; Phase 01 does not redefine existing shell widths or breakpoints. New cards reduce padding at 40rem. No Figma-specific shadow, elevation, sidebar width, icon size, or motion system is asserted.

### Scoping and migration boundaries

- `.rb-ui` opts a subtree into the new text color and font. Components also declare their own font; adding stylesheet links alone changes no existing UI.
- `.rb-*` component selectors and `__element` / `--modifier` names avoid collisions with legacy `.card`, `.error`, `.small`, `.active`, and generic element rules.
- `.rb-stack`, `.rb-grid`, `.rb-actions`, `.rb-heading` with size modifiers, and `.rb-description` are the small shared layout/type vocabulary. Use these instead of duplicating inline styles.
- `--rb-*` variables are not aliases for legacy `--brand`, `--bg`, `--text`, etc. Future page phases migrate consumers deliberately: brand → action-primary, bg → surface-canvas, text → text-primary, muted → text-muted, line → border-subtle/control according to purpose, error → danger-text.
- `.rb-ui .avatar` opts the existing avatar into the new surface/color only; no duplicate avatar component or photo authorization exists.
- Existing global CSS is still present. Component defaults explicitly neutralize inherited button width, control margins, and heading/table presentation. A later adoption inside a highly specific legacy form must be checked in that phase; isolated examples do not prove every future CSS combination.
- Preserve legacy `:has()` selectors and their ancestor/descendant/name/value relationships. Hidden controls continue to submit; no JS, disabled attributes, or clearing behavior is added.

### Blade component API

Public components are under `resources/views/components/ui/`. All accept an attribute bag, merge classes, escape scalar props, and render Blade slots normally. Callers remain responsible for escaping dynamic values in slots; do not use raw HTML for untrusted content. These components do not query records, read session flashes, infer old input, authorize actions, or translate business statuses.

| Component | Props / slots / semantics |
|---|---|
| `x-ui.button` | `variant=primary` (primary/secondary/quiet/danger), `size=regular` (regular/compact), `type=button`; content slot. Explicit `type=submit` required for submission. Native disabled, name/value, form, formaction, formmethod and ARIA/data attributes pass through. Compact reduces horizontal padding, not target height. |
| `x-ui.link-button` | Required `href`; same variants/sizes and content slot. Always an anchor; no invented disabled-link behavior. |
| `x-ui.field` | Required `field-id`, `label`; optional `hint`, `error`; native control in default slot. Generates label and `<field-id>-hint/error` IDs. Provide globally unique IDs, including across multiple forms. For radio/checkbox groups, use native fieldset/legend and labels rather than this single-control wrapper. |
| `x-ui.input` | Native input; `type=text`, optional explicit `id`, `invalid=false`; other input attributes passed through. Inherits field ID/hint/error context. No implicit old input or value. |
| `x-ui.select` | Same ID/invalid/description contract; options/optgroups in slot. Caller renders selected/disabled state. |
| `x-ui.textarea` | Same ID/invalid/description contract; escaped caller value in slot, not a value attribute. |
| `x-ui.error-summary` | Required explicit `bag` (MessageBag); composes `manage._errors` without duplicating its loop. Empty bag emits nothing; exactly one existing role=alert is retained. |
| `x-ui.alert` | `tone=info` (info/success/warning/danger); optional `role`, content slot. Static messages have no live role by default; choose status or alert only when warranted. |
| `x-ui.badge` | Required escaped `label`, `tone=neutral` (neutral/success/warning/danger). Caller supplies the current model's label and appropriate presentation tone. |
| `x-ui.card` | Default content, optional `heading` and `actions` slots. Neutral div; heading slot provides semantic heading level. |
| `x-ui.page-header` | Required title, optional description/actions slot. Renders h1; use once for the page heading. |
| `x-ui.stat-card` | Required label/value; composes card with a definition list. Values are caller supplied, never calculated. |
| `x-ui.empty-state` | Required title/description, `level=2` (2–6), optional actions slot. No fabricated illustration or live metric. |
| `x-ui.table-container` | Required label; defaults to labelled region with tabindex=0 for keyboard scrolling. Native table/caption/th scope supplied in slot; no duplicated mobile table. |

`ui/_control.blade.php` is an internal shared renderer used by input/select/textarea. It combines caller `aria-describedby` with field hint/error IDs and marks actual field errors `aria-invalid=true`. An explicitly provided control ID wins; when nesting in a field, keep it equal to `field-id` so the label points to the control. Standalone controls need their own external label. Invalid variants fall back to documented defaults.

Example (caller owns old input, name and bag selection):

```blade
<x-ui.field field-id="edit-email" label="Email"
    hint="Use your account email." :error="$errors->getBag('details')->first('email')">
    <x-ui.input type="email" name="email" :value="old('email', $account->email)" required />
</x-ui.field>
```

Keep native forms, CSRF/method fields, signed action URLs, submitter attributes, multipart encoding, and permission conditionals at the calling view. Password/file controls receive no automatically restored values. Existing shared partials and backend validation remain the source of truth.

### Accessibility and examples

Components use native controls, explicit labels, visible focus, wrapped text/actions, 44px default targets, readable caption/body sizes, and text alongside status color. Default error summaries announce once; inline errors supply descriptions without additional alert roles. No custom interaction JS or animation is required. Horizontal scrolling is confined to labelled table containers where necessary.

See [Phase 01 evidence and reproduction](../codex/PHASE_01_FOUNDATIONS.md) for isolated fixtures, commands, verification limits, and complete file inventory. Examples are test-only, explicitly labelled sample data, and have no production route.

## Phase 02 — exported-reference shell

Implemented on `feat/frontend-02-layout`, from `472a54d`, after approval of the revised exported-image plan. **No live Figma inspection is claimed.** Earlier access/Starter-plan limits remain unresolved. All 14 user-supplied PNGs under `references/figma/` were visually reviewed; exports prove only their pictured states. They are preserved unchanged.

The foundations export explicitly labels Inter, the existing eight palette colors, secondary text `#736C6D`, borders `#E9E2DA`, 8px spacing, 24–40px margins, 10px controls and 16px cards. These are export-supported kit references, not measurements of live Figma nodes. Desktop active-row pixels support `#F8EDF0`. New additive tokens are `--rb-text-secondary`, `--rb-border-warm`, `--rb-surface-active`, `--rb-sidebar-width` (15.75rem) and `--rb-shell-gutter` (3rem). Existing Phase 01 muted/control/status tokens remain unchanged.

The 1440px desktop raster shows a 30px institutional strip, white header through y106, a sidebar boundary at x252, and content starting around x298. These inform minimum strip/header heights, a 252px sidebar and 48px content gutter. The mobile reference is 390×844, with a compact strip/header and four text-only bottom links. Typography uses local Inter only within shell subtrees. The unofficial PU monogram is text plus a gold CSS underline, not an official seal or downloaded artwork.

### Shared shell and component contracts

`layouts.app` owns the **single** role-aware navigation definition and the one existing staff waiting-count call. Shared partials render institutional masthead, header, account controls, navigation, advisory card and email notice. A single navigation DOM adapts to sidebar, representative bottom navigation or staff/admin disclosure. Existing `x-avatar`, `x-ui.button`, `x-ui.card` and `x-ui.alert` are reused.

- `x-ui.brand`: required `href`, forwarded attributes; text ReserveBot and institutional subtitle; decorative mascot-head logo (`x-ui.mascot-head`, hidden from assistive technology; the loop of facial expressions runs only on workspace pages below the sidebar-mascot breakpoint).
- `x-ui.nav-item`: `href`, escaped `label`, `tile`, optional `mobile`, `active=false`, `count=0`; forwarded attributes, native anchor, `aria-current=page` for active state, labelled nonzero waiting count. It does not authorize or query anything.
- Staff/admin Equipment links use the existing `manage.equipment` route. Equipment/categories activate Equipment; other `manage.*` routes activate Manage rooms. Existing in-content Rules/Timetable tabs stay intact. Accounts remains admin-only even though absent from the export.
- Account and logout are rendered once. The existing POST/CSRF logout occupies the action area where the concept shows unsupported Help. Real account name/role/photo replaces sample initials. Onboarding retains name/logout only. `hideUser` is evaluated before authentication. Email notice suppression, copy, POST resend and `connect_note` replacement behavior are preserved.

`css/layout.css` loads after foundations; `js/layout.js` is a deferred local progressive enhancement. Both use independent `filemtime` keys. Only shell elements opt into `.rb-ui`; main content is deliberately outside that scope. No legacy variables or stylesheet rules are modified.

### Responsive and accessibility decisions

The following are implementation assumptions approved with the revised plan, **not inferred live Figma interactions**: an 80rem breakpoint; fixed representative bottom navigation; an in-flow account/menu disclosure; staff/admin mobile navigation; Escape closing and returning focus; retaining an open menu if resizing would hide its focused control. The toggle transfers focus to the account link when it disappears at desktop width. There is no modal, focus trap, account dropdown, animation, polling or second navigation tree.

Without JavaScript, account/logout and staff links are visible; the nonfunctional toggle stays hidden. Bottom safe space has a rem fallback plus safe-area inset; JavaScript measures actual bottom-bar height using ResizeObserver. Final content and focus targets reserve that space. Minimum 44px actions, visible focus, a skip link, text labels, wrapping long names and 12px minimum shell text take precedence over tiny export microcopy. No official-services claim is made. Sidebar wording is “Reservations follow your department’s rules and current availability,” avoiding a claim that all reservations await approval.

Authenticated main content uses the available shell column instead of the old generic 960px cap. `main-class` is preserved, including availability's `wide` class. Page-owned `.narrow` (400px), `.book-card`/`.booking-card` (880px), `.today-card`/`.manage-card` (980px), `.account-card` (820px), `.welcome-card` (440px) and `.tt-card` (1180px) maxima remain in legacy CSS. Guest/onboarding main retains its prior sizing. Changes in available column width can reflow existing content; they do not migrate its typography, controls, tables or conditional selectors.

See [Phase 02 implementation evidence](../codex/PHASE_02_LAYOUT.md) for screenshots, tests, reference differences and verification limits.

## Phase 03 — authentication and own account

Phase 03 uses the committed `01 • Login — Desktop.png`, `00 • Foundations — Brand, color, type and reusable UI.png`, and `Reusable UI components.png`. No live Figma nodes were inspected. Export-supported details are the two-column desktop login, warm/cream surfaces, maroon primary action, architectural motif, Inter scale, 8px spacing rhythm and 10px/16px control/card radii. All existing tokens and font assets remain unchanged.

`css/auth.css` loads only through the affected views' `styles` push; `layouts.app` adds the stack after layout CSS. It uses `rb-auth-*` / `rb-account-*` selectors and existing `--rb-*` tokens. Only migrated content opts into `.rb-ui`. The Phase 02 shell, navigation, email notice, JavaScript and legacy stylesheet remain unchanged. Guest login uses the existing `main-class` extension point for a full-width composition.

New `x-ui.auth-card` composes `x-ui.card`, forwards attributes, and supports heading, default and footer slots. Callers supply semantic headings, descriptive paragraphs, forms, routes, messages and conditions. It contains no authentication/session/database logic. Account photo, email-state and information-form partials preserve three separate concerns and independent native forms. Existing `account._tabs` remains shared navigation between two server pages, with `aria-current`, not a client-side tab widget.

Implementation assumptions (not live Figma measurements): desktop login columns 51%/49%; left inset up to 96px, top inset 104px; illustration maximum 520px; 1024px two-column breakpoint; compact cards maximum 480px; login card maximum 560px; account content maximum 820px and password form maximum 480px. Mobile padding is 16px. These are rem/fluid dimensions; no fixed page/card height. The illustration is decorative SVG geometry local to its Blade partial and hidden from assistive technology; below 64rem it is omitted visually. The 12px/13px SVG captions are also decorative.

Deliberate adaptations: retain Forgot password and the original class-booking description; preserve the unofficial-design wording; retain high-contrast control borders and visible autofocus; allow a taller login card for existing information and recovery navigation. Empty inputs remain empty rather than containing the prototype's example email/password. The original login title is retained in the document title; the visible composition has one h1 plus the login card h2. No registration, remember-me, password-reveal, spinner, fake status, remote image or new JavaScript is introduced.

Unpictured recovery, reset, onboarding, account, email-result and error states use the same card/field/button/alert vocabulary. Default/info/photo bags remain explicit; summaries announce errors, while inline errors provide control descriptions without additional live regions. Fields retain existing names, old values, constraints, IDs where present, autocomplete, autofocus and native submit behavior. Password/file values are never restored. Photo guidance is associated with the native file input. Tabs and recovery links have visible focus and minimum 44px targets; long text wraps and content can grow.

See [Phase 03 report](../codex/PHASE_03_AUTH.md) for the complete parity matrix, actual tests, screenshots and outstanding HTTP/security review items.

## Phase 04 — representative dashboard and room availability

S08 representative content and S11 now compose existing card, table-container, link-button, select and button components using page-owned `dashboard.css` / `availability.css`. Only migrated wrappers opt into `rb-ui`; page classes use `rb-dashboard*` and `rb-availability*`. The staff/admin home, shared shell, foundations and class-answer partial remain unchanged. No new JavaScript or tokens are needed.

Visual direction comes from committed desktop dashboard, availability, mobile dashboard and foundation/component PNGs, not live Figma measurements. Provisional composition defaults: dashboard 2:1 columns, stacked at 70rem; availability 1.45:1 with 22rem minimum day column, stacked at 85rem; compact padding/headings at 40rem. Existing 10px control/16px card radii and Inter/palette tokens remain authoritative. Calendar minimum width is 28rem, reduced to 24.5rem on mobile inside a labelled keyboard-scrollable region; full accessible preview text and complete selected-day agenda remain. Semantic schedule tables scroll locally. Native details and forms work without JavaScript.

Export-only statistics, room classifications and sample bookings are omitted; all real shortcuts, guidance, schedule information, calendar states, search results and disclosures are retained. See [Phase 04 parity and evidence](../codex/PHASE_04_AVAILABILITY.md) for exact checks and outstanding HTTP requirements.

## Stage 1 — shared shell refinement

Approved Stage 1 refines only the shared shell, before the separate task-UX, visual-consistency and theme stages. No live Figma measurement is claimed. The scrolling behavior recorded below is historical and is superseded by the application-shell correction in the following section.

- Desktop navigation remains at the existing 80rem breakpoint. The sidebar is sticky, independently aligned, viewport-limited and vertically scrollable only when its contents overflow. Its advisory uses available space below navigation. Main content keeps document scrolling.
- `layout.js` measures the remaining visible normal-flow header height (including wrapped names), updates `--rb-sidebar-height` on resize/scroll via animation-frame scheduling, and observes header/masthead resizing. The CSS fallback remains sticky with a viewport height when JavaScript is absent. At extreme text enlargement/short heights, natural document scrolling reveals navigation beneath a tall header; content is not clipped to force an above-fold fit.
- Header flex items may wrap. Mobile representative bottom navigation, staff disclosure, Escape handling, focus transfer and safe-area clearance remain unchanged.
- `x-ui.nav-item` now accepts `icon` instead of `tile`. `x-ui.icon` is a local decorative outline SVG with a fixed allowlist (home, rooms, book, bookings, today, requests, manage, equipment, accounts), `aria-hidden` and `focusable=false`. Adjacent labels supply the accessible name. No icon package or external requests.
- Hover uses the existing muted surface; current-page navigation uses the existing active surface, semibold text and a maroon inset edge; keyboard focus retains its separate outline. Mobile current-page emphasis uses a top edge.
- Prototype labels are removed from the masthead/header. The header describes the reservation system; the login page no longer carries a student-design disclaimer (removed in the groupmate feedback pass, see GROUP_FEEDBACK_PASS.md), and the floating header descriptor was dropped. No official endorsement or new university mark is introduced.

See [Stage 1 implementation and verification](../codex/STAGE_01_SHELL_REFINEMENT.md). Page content, tokens, legacy CSS, fonts and Phase 05 remain outside this change.


## Desktop application-shell scrolling correction

The authenticated workspace now uses a viewport-height CSS Grid with `auto auto minmax(0, 1fr)` rows. The masthead/header and sidebar remain stationary; `.rb-shell__content` is the single main vertical scroll area, including the existing email notice. `<main>` retains natural height. The sidebar scrolls independently only when its contents overflow; the advisory stays near its bottom when space permits. Positioned containment keeps absolute accessibility text within the correct scroll area. The desktop root overflow rule is scoped to the workspace with `:has()`; no legacy conditional selectors change.

Desktop mode requires both **80rem width and 39.5rem height** (1280×632 CSS pixels at the default browser size). CSS and `layout.js` use the same condition. The primary 1438×638 viewport retains desktop mode. Below either threshold, the existing responsive menu/bottom navigation and natural document scrolling apply. Guests, onboarding and hidden-user errors always retain natural document scrolling.

The height boundary was measured: 200% long-name text produced a 473px header region and a 150px wrapped page action. Together with 8px focus clearance, these require 631px; the boundary rounds to 632px. The initial 608px candidate, sufficient for a 92px navigation row with compact padding, failed the larger page-action check and was rejected. (The former height-only rule that compacted the desktop sidebar up to 48rem has been removed; the sidebar no longer changes with viewport height, see GROUP_FEEDBACK_PASS.md, "Sidebar role card".) 631/632/633px boundary tests verify actual layout and focus behavior.

The header-dependent sidebar height variable, header observers and document-scroll sizing listeners are removed. Existing mobile menu/focus and bottom-bar measurement remain. A measured Chromium history limitation required a separate enhancement: same- and cross-document Back/Forward did not reliably restore an element scroll container. `layout.js` records only URL and panel coordinates in a namespaced property of the existing history entry, preserving other state. It restores coordinates on traversal/reload, leaves native links/fragments/query parameters and `history.scrollRestoration` unchanged, and does not add a router, storage dependency or server state. Scroll writes are debounced and flushed before native navigation. No-JS forms, fragment navigation, disclosures and keyboard scrolling remain usable; exact panel-position restoration without JS remains browser-dependent.

The workspace content wrapper is a named keyboard-focusable region; the existing `#rb-main` skip-link target and all page IDs remain. See [implementation, measurements and verification](../codex/SHELL_SCROLLING_ARCHITECTURE.md). Stage 2–4 and Phase 05 remain out of scope.

## Stage 2 — task-focused density (2026-11-05)

The approved Stage 2 implementation uses existing palette, typography, controls and radii; it does not introduce Stage 3 styling or a theme. These are implementation defaults, not live Figma measurements:

- Login places the form and recovery link first, then the introductory copy. Content padding is 16px, card padding 24px (16px on small screens), content maximum 34rem, two-column composition maximum 72rem. Decoration hides below 800px viewport height or the existing 1024px width threshold. Forms have natural height/scrolling.
- Representative identity is a compact heading rather than a large colored card. All three shortcuts precede meetings. Meetings are sorted chronologically within two groups: today's and non-ended waiting/freed meetings remain outside disclosures; all others are in “Other upcoming meetings (N)”. The complete semester timetable is a separate counted disclosure. No records or class-answer forms are duplicated or omitted.
- `<x-ui.disclosure summary="…" :open="false">` uses native `details`/`summary`, supports a named `summary` slot, forwards caller attributes, escapes string summaries, and uses the default slot for content. The native marker, 44px minimum summary height and visible focus remain. Counts come only from supplied collections. No JS state or custom ARIA toggle is necessary.
- Room availability prioritizes the selected date/navigation, native time search and full-width compact room results. Calendar and agenda follow in two equal secondary columns above 64rem, reached through a native “Calendar and agenda” link. Smaller screens stack those sections. Room rows use a 1:2 identity/details grid, stacking at 40rem, with 16px vertical padding and separators. Every free interval stays visible; existing busy-schedule disclosures remain.
- Compact calendar cells retain the original date URL, accessible preview, indicators and overflow text. Short weekday labels and event-count links keep cells compact. Those links retain native fragment destinations and progressively enhance to contextual event controls. With the page-only availability script, one selected date opens immediately in a panel beside the calendar (below it at mobile widths). Without JavaScript all date disclosures are open, so a native count link reveals details in one activation. Each disclosure exposes every supplied event's time, text, room, tooltip details and status; full dates remain in its accessible name. At narrow widths the existing named, keyboard-scrollable calendar region handles horizontal overflow. Expanded details grow naturally outside the table; calendar row heights remain unchanged. The selected-day agenda remains separate below this calendar/panel pair, with its original action links. Local panel selection adds no history entry or scroll-coordinate writes; native focus reveals the selected summary, and original navigation keeps the shell’s existing history behavior. No nested vertical scrolling is introduced.
- Dashboard layout gaps are 16px, meeting row vertical padding 8px, shortcut gaps 8px; all use existing tokens. Long identity/room content wraps. The stationary shell and its 1280×632 desktop threshold are unchanged.

See [Stage 2 verification and parity report](../codex/STAGE_02_TASK_UX.md) for the exact viewport matrix, evidence and limitations.

### Stage 2 room availability timeline

S11 uses one shared, horizontally scrollable board in `rooms._results`, with a presentation-only `x-ui.availability-track` for each room. The axis is the supplied `first(slots)` through `last(slots) + step`; no business-hour defaults or availability calculations live in the view. Band offsets and widths are percentages of that exact window. Green means **reported free**, and neutral means **not reported as free**, not occupied. The visible legend retains the distinction and the final-booking-validation caveat.

The room name/capacity, track with exact free-time text, permitted Book link and native schedule disclosure occupy four aligned columns. Existing success/neutral tokens provide colors. Implementation defaults are 11rem identity, at least 25rem time axis, 5rem action and 7rem disclosure columns; when the board is at most 50rem wide, the shared axis has a 25rem minimum, with identity and action rows sized to the scroll viewport using container units. Bands are 0.625rem tall. Rows use natural content height with 4px-equivalent vertical padding, not fixed heights. Exact intervals remain visible outside disclosures. Expanded schedules span the row and grow naturally. These defaults are not Figma measurements.

At narrow/enlarged widths, the entire board scrolls horizontally as one named keyboard-focusable region. Room names remain sticky; on narrow screens the identity and actions occupy separate rows so they cannot obscure each other during keyboard navigation. Bands have no controls or focus stops and are hidden from assistive technology because adjacent text conveys the same times. There is no added JavaScript or nested vertical scrolling. A positioned board contains existing visually hidden text. Invalid/empty axes use textual rows; malformed range collections suppress that room's graph while preserving format-safe supplied time text (or an explicit unavailable-time message). Existing native form values, search feedback, authorized details, Book URLs, calendar and agenda behavior remain caller-owned. See [timeline evidence and limitations](../codex/STAGE_02_TASK_UX.md#stage-2-room-availability-timeline).

## Stage 3 — coordinated visual consistency

Stage 3 retains the existing Inter faces, maroon `#6B1932`, deep maroon `#481021`, cream `#F2EADF`, canvas `#F8F5EF`, white `#FFFFFF`, gold `#D6A451`, and semantic status pairs. These are repository design decisions, not newly inspected Figma measurements. No theme, layout architecture, component API, markup or JavaScript changes accompany this pass.

- **Type:** workspace page titles remain 30px equivalents (22px on small screens), section headings 22px and subheadings 18px. Compact authentication/recovery/error card titles consistently use 22px without changing semantic heading levels. Supporting form/dashboard text and navigation section labels use 14px; captions remain at least 12px. Sentence case replaces CSS-forced capitals in supporting login/sidebar labels; institutional masthead/brand styling remains.
- **Surfaces:** white panels, warm decorative borders, flat elevation, 16px card and 10px control radii. New aliases are `--rb-border-panel: var(--rb-border-warm)`, `--rb-shadow-panel: none`, `--rb-panel-padding: var(--rb-space-4)`, `--rb-section-gap: var(--rb-space-4)`, and `--rb-action-secondary-border: var(--rb-border-control)`. No palette values are added or legacy tokens reassigned. Foundations own panel/table borders; page-specific border overrides are removed.
- **Density:** dashboard panels use 16px padding; auth form/card and account section gaps use 16px. General foundation cards keep their existing 24px padding and mobile reduction. Natural height, wrapping, document/panel scrolling and all breakpoints remain. Larger meeting controls are offset by compact surrounding spacing, not clipped rows.
- **Actions:** maroon filled primary actions; white secondary actions with the existing high-contrast control border and maroon text; existing quiet/danger variants remain. Representative meeting answer buttons opt into the same foundation declarations via `.rb-dashboard .answer-buttons .btn-mini`, preserving the shared form and leaving staff workflow controls unchanged. They have a 44px minimum height, 10px radius, visible focus, active hover, and dashed disabled borders. Existing selected answers retain a pale-maroon surface and native disabled semantics.
- **Statuses:** dashboard `st-ok` retains success; `st-wait` and `st-freed` use neutral tokens with unchanged explicit labels. Freed rows lose their extra blue wash. Availability's Today label uses the active maroon surface because it is a date marker; pending/free/freed status and timeline semantics are unchanged. Full row tints are not used as another badge.
- **Disclosures/navigation:** native markers remain; hover uses the active surface and open summaries gain an underline. No state is hidden behind hover. Account links/tabs get consistent hover feedback; keyboard outlines and active-navigation edges remain distinct.
- **Timeline:** board and sticky identity/mobile action surfaces are white with a 16px outer radius. A 1px inset shadow paints the decorative border without consuming layout space. There is deliberately no added padding or layout border: axis, bands, columns, row heights and scroll geometry remain identical. The finder uses the same white surface. The calendar's redundant rounded outer frame is visually removed with a transparent border while preserving its dimensions, cell borders and keyboard scroll region.

See [Stage 3 results, parity and screenshots](../codex/STAGE_03_VISUAL_REFINEMENT.md). This stage does not restyle unfinished workflow content or begin Stage 4.

## Groupmate feedback pass

Adds `x-ui.status-note` (compact non-critical status row; errors stay on `x-ui.alert`), the `danger-outline` button variant, phone cards for
the Free rooms timetable and My bookings, a single `--tt-*` column system for the desktop timetable, and a guarded Delete for unused rooms and
equipment. Palette, tokens and typography are unchanged. Details, audit and verification: [GROUP_FEEDBACK_PASS.md](GROUP_FEEDBACK_PASS.md).

## Avoid (anti-slop rules)

Rules that keep screens looking like ReserveBot and not like a template. Check every new or changed page against them.

- **No colored side stripes** on cards, rows, calendar events, menu items or picker options. A stripe is allowed only for a real status that needs action (Late, Overdue, a room turned off). Otherwise tint the fill and add a text label.
- **Group with spacing and a heading, not a border around every block.** Use `x-ui.section` (heading, optional plain count, content). One surface (`.rb-list`) may hold a form or a list; rows inside it are divided by hairlines. Never put a card inside a card, and no rule under every heading.
- **Radius and shadow by role.** Status chips 6px, buttons and inputs 8px, list containers 12px, pills only for avatars and the nav count. Shadows only on things that float (menus, drawers, pickers). No dashed borders except drop zones and genuinely pending calendar items.
- **Status is a word plus an icon**, never a colored dot alone. One color per meaning: green for done or approved, amber for waiting, red for needs attention, grey for closed, maroon for actions and the current place. Status chips come from the `st-*` classes in `components.css`.
- **Counts are plain secondary text** after the heading and are hidden at 0. The Requests count in the navigation stays (it is actionable).
- **No tracked all-caps eyebrows or labels.** Labels are sentence case, in the body font, in the secondary color. The PUP masthead strip is the only all-caps text (an official header).
- **No initials circles as placeholder images.** Show a photo when one is uploaded; otherwise show nothing, or say "No photo" where the photo identifies a borrower.
- **No glyph or emoji icons** (⚠ ✓ ✕ → ☰ ▸ ▾). Use `x-ui.icon` or the CSS masks in `tokens.css`, with an accessible name.
- **One primary action per view.** Secondary actions are outlined buttons at normal size; tertiary actions ("Details", "Edit", "See all") are text links (`.rb-link`) with a 24px hit area.
- **Home pages answer "what needs me now"**: a short list with a "See all" link and one summary line. Do not repeat the navigation as a "Shortcuts" card.
- **No decorative art that stands in for the product.** Show the real screen (a screenshot) instead of a gradient, a watermark or a slogan block. The mascot is the one brand illustration and keeps its places and animations.
- **Text contrast of at least 4.5:1** on its background. Legacy greys below `#736C6D` on cream are not allowed for text.
- **Page descriptions are one short line**, or absent when the title already says it. Never remove rules or deadlines users need to act.
