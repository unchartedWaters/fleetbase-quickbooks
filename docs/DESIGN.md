# Design rules

The interface of the QuickBooks extension for the Fleetbase console: setup, settings, activity, a customer exclusion list and a dashboard widget that sync Fleetbase customers, invoices, payments, wallets and products with QuickBooks Online.

It is not a brand of its own. It lives inside the Fleetbase console and builds from the console's parts (`@fleetbase/ember-ui` 0.4.7: Button, ContentPanel, InfoBlock, InputGroup, Pagination) and its Tailwind palette. The extension adds a small stylesheet for the one place the console's styles do not reach: the dashboard widget. This page records both, with the values the code uses. The tokens are in [design-tokens.json](design-tokens.json); each token's `usage` names the Tailwind class it stands for.

Screenshots of every screen are in [images/](images/).

## Content fundamentals

The voice is plain, exact and calm. Copy lives in `translations/en-us.yaml`; follow it.

- **Say what is true and what to do.** "Not connected. Choose Connect to QuickBooks." A state, then the next step, naming the control exactly as it is labelled.
- **Name where things are.** Paths use arrows: "Admin → QuickBooks → Settings", "the gear menu → Account and settings → Advanced → Currency".
- **Explain why something is unavailable, next to it.** "You do not have permission to run Sync now." Never a silent disabled button, never a tooltip.
- **Consequences in full.** Destructive choices say what goes and what stays: "Removes the links, queued work and Activity history. Fleetbase records and sync settings stay." and "This cannot be undone."
- **Sentence case** for buttons and labels ("Sync now", "Connect a different company"); panel titles are uppercased by the console, written in title case in the source ("Connection", "Data Resolution").
- **Product names as written:** QuickBooks, QuickBooks Online, Fleetbase, Intuit. Write "QuickBooks", never "QBO" or "QB".
- Status lines are full sentences with a period: "Loading QuickBooks status."
- No exclamation marks, no emoji, no "oops".

## Visual foundations

**Neutral first.** The UI is gray: panels on `surface-panel`, text in `ink-muted`. Colour is kept for meaning: `primary` for the one action that moves sync forward, `success` for the single "Connected to QuickBooks." line, `danger` for errors, `caution` for the "Kept out of QuickBooks" badge, and the dark `info-*` / `warning-*` blocks for guidance and non-blocking problems.

**Text.** Almost everything is `text-sm` (14px/20px) in `ink-muted`; values and names step up to `ink` with `font-medium`. Help and errors under fields are `caption` (12px). The family is the console's `"Inter UI", Arial, Helvetica, sans-serif`; the console ships no Inter UI files, so most people see Arial (the screenshots do).

**Structure.** Cards are ContentPanels (`bordered-classic`): a `surface-panel-header` bar with an uppercase `panel-title`, a `surface-panel` body, `border` on the outside, `radius-md` corners. Inside a panel, blocks are spaced by `space-4`; panels on a page by `space-6`. Order inside a panel: status sentence, details, guidance, actions last.

**Depth.** Flat. `shadow-sm` on the widget card and inputs; `shadow` on primary buttons, and on default buttons in dark. No other elevation, no gradients.

**Corners.** One radius, `radius-md` (0.375rem), for everything; `radius-sm` only for the focus outline on guidance summaries.

**Themes.** Light and dark follow the console's `body[data-theme]`. Every colour token has both values; the info and warning blocks are the same dark blocks in both.

**Focus.** The console removes focus outlines app-wide. Where the extension adds its own only-control-in-a-block (the guidance `<summary>`), it brings back a 2px `currentcolor` outline with a 2px offset.

**Contrast, as the source has it.** These pairs measure under 4.5:1 and are kept, not fixed, because they are the console's: white on `primary` (3.75:1); `ink-muted` and `danger` on `surface-panel` in light (4.39:1); `ink-faint` on `surface` in light (2.54:1, widget state notes only); and in dark, the 9 `text-gray-500` uses with no `dark:` class (3.04:1 on `surface-panel`, listed in the `ink-muted` note). Do not add new uses of these pairs for essential text.

## Iconography

Icons are Font Awesome, by name, through the console's `<FaIcon @icon>` and `<Button @icon>`: `play` (Sync now), `plug` (Connect), `unlink` (Disconnect), `rotate` (Connect a different company, widget refresh), `eye` / `eye-slash` (show or hide a secret), `circle-info` (info blocks), `triangle-exclamation` (warnings). Icons go beside a label; the icon-only controls, the widget refresh and the show/hide toggles beside the Client secret and Webhook verifier token, each have an `aria-label` ("Show Client secret", "Hide Client secret"). At rest an icon button is `icon`, on hover `icon-hover` on `icon-hover-bg`. No icon files ship with the extension.

## Logos

The repository has no logo, and the extension uses none: the menu entry and every title read "QuickBooks" in plain type. Do not draw the QuickBooks or Intuit marks; they belong to Intuit.

## Using it

- Build with the console's components first (`<Button>`, `<ContentPanel>`, `<InfoBlock>`, `<InputGroup>`, `<Pagination>`) and its Tailwind classes; name colours by the class the token's `usage` gives, with its `dark:` variant.
- Anything that may render on the main dashboard (widgets) must carry its own `quickbooks-`-prefixed styles in `addon/styles/quickbooks-engine.css`, with a `body[data-theme='dark']` rule for each colour.
- Every colour in `quickbooks-engine.css` must be a token: `.github/workflows/check-design-tokens.py` fails CI otherwise. Add the token to `design-tokens.json` with a `usage` note, then use it.
- Tailwind colours other than the console's `sky` override are Tailwind v3's defaults; the console values come from `@fleetbase/ember-ui` 0.4.7.

## Components

### Button

The console's `<Button>` from @fleetbase/ember-ui; this extension uses two types at `@size="sm"`.

- **primary** (`--primary`, white label, `--shadow`): the one action that moves sync forward: *Sync now*, *Connect to QuickBooks*, the confirm button of a data choice. One per action row.
- **default** (`--button-default`, `--border-input`, `--shadow-sm`): everything else: *Disconnect*, *Connect a different company*, *Cancel*, *Sync with QuickBooks* / *Keep out of QuickBooks*, and the icon-only show/hide toggles beside secret fields (`btn-md`, with an `aria-label`).
- Icons are Font Awesome names passed as `@icon` (`play`, `plug`, `unlink`, `rotate`, `eye`, `eye-slash`).
- Show only the actions the current state allows; never show a disabled button with no reason. When a permission or missing credential blocks one, put a `text-sm` `--ink-muted` sentence in the same row saying why (see SyncWidget).
- Labels are verbs in sentence case: "Sync now", "Connect a different company".

Consumer supplies: `@type`, `@size`, `@text`, `@icon`, `@disabled`, `@onClick`, and a `data-test-*` attribute.

White on `--primary` measures 3.75:1, below 4.5:1 for a 14px label. That is the console's pair and is kept here as it is.

### ContentPanel

Every setup, settings and activity card is the console's `<ContentPanel>` with `@open={{true}}` and `@wrapperClass="bordered-classic"`.

- Header: `--surface-panel-header`, `--border`, `panel-title` style (14px, 600, uppercase), with the collapse chevron.
- Body: `--surface-panel`, bordered on three sides, `radius-md` at the bottom.
- Inside, blocks are separated with `mb-4` (`space-4`); the status line comes first, then details (a `dl`, `space-8` between columns), then the action row last.
- Status sentences: `--success` for connected, `--danger` when QuickBooks must be connected again, `--ink-muted` for everything else, loading included.
- Panels on one page stack with `space-y-6`.

Consumer supplies: `@title` (a translation), the body. Wide content such as the activity table also passes `min-w-0 max-w-full` to every class argument, so it scrolls inside the panel instead of widening the page.

### InfoBlock

The console's `<InfoBlock>`, used for guidance (`@type="info"`, `@icon="circle-info"`) and for problems that do not stop the page (`@type="warning"`, `@icon="triangle-exclamation"`).

- Info: `--info-bg`, `--info-border`, `--info-ink`. Warning: `--warning-bg`, `--warning-border`, `--warning-ink`. Both are dark blocks in both themes.
- Long guidance folds behind `<details>`: the `<summary>` gets `quickbooks-guidance-summary` (it carries the focus ring the console otherwise removes) and is the block's only control. Fields never fold away, only guidance.
- Links inside take the block's ink and stay underlined: `class="quickbooks-guidance-link text-inherit cursor-pointer underline"`. Without it the light theme paints them dark gray on the dark block.
- Lists inside use `mt-1 list-disc|list-decimal space-y-1 pl-5`.
- Use a block with `class="mb-4"` inside a panel. Do not use it for field errors: those go under the field in `--danger`.

### FormField

A setting is the console's `<InputGroup @name @required>` around an `<Input>` or `<select>` with `class="form-input w-full"` (`form-select form-input` for a select).

- Order under the control: the error (if any), then the help text. Both `text-xs mt-1`: error in `--danger`, help in `--ink-muted`.
- Invalid: add `border-red-500 dark:border-red-400` and the inline `style="border-color:#dc2626"` the templates use (it is what shows: `--danger-border`), `aria-invalid="true"` and `aria-describedby="<key>-error"`; the error paragraph has `id="<key>-error"` and `tabindex="-1"` so focus can move to it on save.
- Read-only installs pass `disabled={{@readOnly}}`; do not hide the field.
- A search box uses `type="search"` with both a placeholder and an `aria-label`.
- Codes a person must type (the disconnect confirmation) use `form-input w-40 font-mono uppercase` and the `code` text style.

Consumer supplies: the field key, label, value, hint and error from `addon/utils/settings-form.js`.

### SyncWidget

The dashboard widget (`widget/quickbooks-sync`): last sync time, records waiting, failures and Sync now.

- It also renders on the main dashboard, where no engine stylesheet loads, so it carries its own `quickbooks-widget*` rules from `addon/styles/quickbooks-engine.css` and must not rely on other engine classes.
- Header: `widget-title` in `--ink-title` and the status as `widget-subtitle` in `--ink-muted`, both one line with ellipsis; the refresh control is a `quickbooks-icon-button` (1.75rem square, `--icon`, hover `--icon-hover-bg`) with an `aria-label`.
- Body (`space-widget` padding, `space-y-4`): label/value pairs as `caption` + `label`; a failure count as a `text-sm` `--danger` sentence that points to Activity.
- Empty, loading, error and no-access states replace the body with one centred `quickbooks-widget-empty` sentence. This text is `--ink-faint` (2.54:1 in light): keep it to short state notes that the rest of the console repeats elsewhere.
- Why Sync now is unavailable is a `--ink-muted` sentence beside the button, never a tooltip.

### ActivityTable

The sync history table in `quickbooks-activity`, inside a ContentPanel, with the console's `<Pagination>` under it.

- `table.w-full.whitespace-nowrap.text-sm`; head row `--ink-muted`, `font-medium`; the head row and every main row `border-b` (`--border-table`: the default gray-200 in both themes), the error row none; cells `py-2 pr-4`, the last cell without `pr-4` and allowed to wrap.
- The trigger cell is the row header (`<th scope="row">` with an id, `font-normal`). An error goes in its own full-width row below, `colspan="5"`, `headers="<row id>"`, `--danger`, wrapping and breaking long words.
- The wrapper scrolls sideways (`overflow-x-auto`) rather than widening the page.
- No rows: one `text-sm --ink-muted` sentence. Load failed: the same, with `role="alert"` and `tabindex="-1"`.

Copy: `quickbooks.activity` in `translations/en-us.yaml`.

### DataChoice

The choice shown before a disconnect or a company switch (`quickbooks-data-choice`): what happens to linked records, confirmed with a typed code when the choice destroys links.

- Title `text-sm font-semibold --ink`; intro and counts `--ink-muted`; options in a `role="radiogroup"`, each a `label` with the radio, a `font-medium` title and a `--ink-muted` detail.
- A choice that removes data asks for the shown code (`code` style, `select-none` so it cannot be pasted) in a `form-input w-40 font-mono uppercase`; a wrong code shows a `--danger` sentence above the input.
- Actions last: primary confirm (disabled until the choice is complete), default Cancel.
- It replaces the panel's action row while open; it never opens as a modal.

Copy: `quickbooks.choice` in `translations/en-us.yaml` (four options: keep, clear sync data, clear sync data and settings, clear everything).

### ExcludedCustomers

The customer list where a person keeps customers out of sync (`quickbooks-excluded-customers`), inside a ContentPanel.

- Description, search, then a `divide-y` list (`--border`); each row: name (`font-medium --ink`, truncated) and email (`caption --ink-muted`, truncated) on the left; on the right the `Kept out of QuickBooks` badge (`caution`: 12px, 600, `--caution`) and a default *Sync with QuickBooks* / *Keep out of QuickBooks* button.
- People who cannot edit see the list and badges without buttons.
- Loading, empty and unavailable are one `--ink-muted` sentence in place of the list.

Copy: `quickbooks.excluded` in `translations/en-us.yaml`.
