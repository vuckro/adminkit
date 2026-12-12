# Integrations

An **integration** is a small adapter that makes AdminKit cooperate with another
plugin or theme. It's optional code: AdminKit ships standalone and looks good
without any integration; removing an integration folder removes its support
cleanly. This page is the contract, the build walkthrough, and the patterns.
Token vocabulary: [TOKENS.md](TOKENS.md). Asset registry: [ARCHITECTURE.md](ARCHITECTURE.md).
Every hook: [EXTENDING.md](EXTENDING.md).

## Native vs. generic — the support model

AdminKit themes plugins at two levels; the **Plugins** tab lists every installed
plugin and badges the Native ones:

- **Generic** — *every* plugin gets this for free, with no adapter. AdminKit's
  base layer themes the building blocks any plugin shares with WP core: the
  admin-wide component CSS (buttons, inputs, tables, `form-table`, chrome), a
  WordPress / `@wordpress-components` CSS-variable remap (`assets/css/tokens.css`),
  and shared surfaces — `.card`, `.welcome-panel`, inline `code` / `kbd` / `pre` —
  in `assets/css/wp-core/chrome.css`. A plugin built on standard WP
  markup and the WordPress component variables lands here looking right with zero
  per-host work.
- **Native** — a plugin (or theme) with a tuned adapter under
  `inc/integrations/`. The adapter remaps the host's *own* colours/variables (and
  gets dark mode), adds a per-host enable toggle, and handles surfaces the generic
  layer can't.

**The honest limit.** A plugin that **hardcodes its own colours in its own
classes** (e.g. `.acme-panel { background: #1e2a3a }`) can't be reached by the
generic layer — no CSS algorithm can auto-map a literal it has never seen to a
token. Those plugins need a **native adapter** to override (or version-gate) those
selectors. The generic layer covers the shared, variable-driven vocabulary;
everything a host paints in its own private classes is adapter territory. The rest
of this page is how to write that adapter.

## Conventions

```
inc/integrations/{plugins|themes}/{slug}/class-{slug}.php
    └─ class AdminKit_Integration_{Studly_Slug} extends AdminKit_Integration_Base
       css/   (optional) integration CSS, registered by the class
       baseline.json   (optional) host CSS snapshot for drift detection
```

`php dev/build-integrations-manifest.php` compiles `inc/generated/integrations-manifest.php`
from `inc/integrations/{plugins,themes}/*/class-*.php`. On `after_setup_theme`,
`AdminKit_Plugin::run_integrations()` checks each adapter's fast `is_host_active()`
probe and request context, requiring only the active adapters' PHP files and running
`maybe_init()`. The `{plugins,themes}` group is organizational; the class name must
match the file basename (`fluent-crm` → `AdminKit_Integration_Fluent_Crm`).

## The minimum integration

```php
<?php
defined( 'ABSPATH' ) || exit;

class AdminKit_Integration_Foo extends AdminKit_Integration_Base {
    public static function slug()      { return 'foo'; }
    public static function is_active() { return defined( 'FOO_VERSION' ); }
}
```

If `is_active()` returns false, `maybe_init()` short-circuits — the integration
does nothing. Override only what you need; the base no-ops the rest:

| Method | Purpose |
| --- | --- |
| `slug()` | REQUIRED — identifier used in handles. |
| `is_active()` | REQUIRED — host detection (`defined()` / `class_exists()`). |
| `register_assets()` | Declare CSS via `AdminKit_Assets::register()`. |
| `boot()` | Wire non-asset filters/actions. |
| `owns_screen( $screen )` | True on screens the integration cares about; used in `condition` closures. |
| `bails_core_forms()` | Return `true` to skip `adminkit/enqueue_forms` on `owns_screen()` (Element Plus / Tailwind SPAs). |
| `menu_icon()` / `menu_icon_selector()` | Return an `AdminKit_Icons` glyph name or raw `<svg…>` to mask a base64 menu icon. |
| `host_version()` + `max_tested_host_version()` | Tier B only — version gate (see below). |

`maybe_init()` (concrete) enforces `host_within_tested_range()` and runs `register_assets → boot` plus optional form-bail, menu-icon, and wordmark hooks. Don't override it.

---

## Walkthrough — skin a new host

The scanner does the mechanical ~80% (find the colors, map them to `--ak-*`,
write the folder); you do the ~20% that needs judgment (surface split, scope,
fine-tuning). The dev tooling lives in `dev/` (tracked; excluded from the
distributed zip).

```bash
# 1. discover the host (by hand — not reliably in the CSS):
grep -rn "define.*_VERSION" ../<host> --include=*.php   # version constant → is_active()
#    open the host's admin page, inspect <body class> → owns_screen() scope
grep -rln "attachShadow" ../<host>                      # shadow DOM? → JS-bridge delivery

# 2. scan admin AND frontend CSS (a host's :root vars often live in its frontend bundle)
php dev/adapter-scan.php ../<host>/assets ../<host>/public --slug=<slug>

# 3. generate the live-but-inert folder (is_active/owns_screen return false until you fill TODOs)
php dev/adapter-scan.php ../<host>/assets --slug=<slug> --emit

# 4. fill the TODOs in class-<slug>.php, fine-tune css/admin.css (the 20% below)
# 5. verify in Chrome (http://localhost:10018/wp-admin/), light AND dark
php dev/adapter-audit.php                                # Tier A = 0 !important; gate set for Tier B
php dev/adapter-drift.php --slug=<slug> --host=../<host> --update   # freeze the host baseline
```

The scan reports two tiers and emits a paste-ready scaffold:

- **Tier A — the host's CSS variables.** Each `--x: <color>` with a suggested
  `--ak-*` remap. Non-empty → remap these first and most of the UI (dark mode
  included) follows for free, **zero `!important`**. It also reveals the variable
  *graph* (e.g. Element Plus `--el-*` alias down to a few `--fc-*` roots — remap
  the roots).
- **Tier B — hardcoded literals** (`#hex` / `rgb()` / `hsl()`), ranked by use,
  grouped by property (bg / border / text), each classified to a token by
  lightness + chroma + hue.

> **Scanner blind spots.** It reads CSS by regex, so it can't parse `light-dark()`,
> native nesting, `oklch()`, or shadow DOM. When the scaffold comes back wrong,
> hand-map straight from the host's `:root` variable block — the mapping is
> mechanical once you have the list.

### The 20% — fine-tune `css/admin.css`

- **3-surface split** (the #1 manual fix). The scanner can't tell the page from
  the lightest card. Confirm by role: `--ak-bg` (page) vs `--ak-surface` (cards /
  inputs / rows) vs `--ak-elevated` (headers / dropdowns / selected).
- **Brand vs info blue.** The busiest hued color is auto-promoted to `--ak-primary`.
  If the host's blue is informational, route it to `--ak-info`.
- **Prune & merge the Tier B draft**, scope each rule under
  `body.adminkit.<screen-id-or-wrapper>`, and keep any hardcoded host literal in
  **one** place so a host change is a one-line fix.
- **Don't tokenize fixed logos** (a two-tone masthead loses its light parts).
  **Flatten shadows** (AdminKit is shadow-free — set host shadow vars to `none`).
- **Dark-mode guard.** If the host toggles its own dark class, redeclare the
  remapped vars on both `:root` and `body.adminkit.<scope>` so your values win.
- **Bail bare-element primitives.** If the host ships its own inputs/buttons,
  `add_filter( 'adminkit/enqueue_forms', '__return_false' )` scoped to its screens
  in `boot()` (FluentForm / FlyingPress precedent).

### PR checklist

```md
- [ ] Host discovered: version constant `____`, screen scope `____`
- [ ] Render target checked: shadow DOM? → JS bridge; else asset registry
- [ ] Scanned admin + frontend CSS; tier decided
- [ ] Generated with `php dev/adapter-scan.php --slug=<slug> --emit`
- [ ] is_active() + owns_screen() filled (+ version gate if Tier B)
- [ ] 3-surface split confirmed; brand vs info routed
- [ ] Tier B selectors pruned, merged, scoped; logos left; shadows flattened; dark guarded
- [ ] Verified every host screen in Chrome — light AND dark
- [ ] `php dev/adapter-audit.php` clean; `php dev/adapter-drift.php --slug=<slug> --update` baseline frozen
```

---

## Patterns

### Inject tokens (provider)

Pipe a host CSS file as a dependency of `adminkit-tokens` so AdminKit inherits
its variables. [Bricks](../inc/integrations/themes/bricks/class-bricks.php) is the
reference (pipes Bricks' generated `style-manager.min.css`).

```php
protected static function boot() {
    add_filter( 'adminkit/extra_tokens_handle', array( __CLASS__, 'provide_tokens' ), 10, 2 );
}
public static function provide_tokens( $handle, $context ) {
    wp_enqueue_style( 'my-host-tokens', /* url */, array(), /* version */ );
    return 'my-host-tokens';
}
```

**Always fall back to AdminKit's baseline when the host file is missing.** A
provider on a fresh install often hasn't generated its CSS yet (Bricks's
Style Manager unsaved, an ACSS palette never exported, …). Returning the
caller's handle untouched leaves `adminkit-tokens` chained onto a phantom and
the cascade collapses (`--background`, `--surface`, `--accent` — gone). The
Bricks adapter's `provide_tokens()` enqueues `AdminKit_Assets::WAASKIT_HANDLE`
in that case and returns it instead, so AdminKit's shipped defaults carry the
same variables until the host's saved colours arrive. Mirror the same logic
in any dedicated enqueue path if your integration also touches
a builder/UI surface — same chain, two contexts, single source of truth.

### Bypass restyling in a host's full-screen UI

```php
add_filter( 'adminkit/should_load', function ( $load, $context ) {
    return ( 'admin' === $context && self::is_inside_host_ui() ) ? false : $load;
}, 10, 2 );
```

### Target the host's colors in the right order

The cheapest adapter never touches the host's selectors. Reach for these in order
— earlier is more stable:

1. **The host's own CSS variables** — remap to `--ak-*`, dark mode included, zero
   `!important` (*Tier A*; see [wpcode](../inc/integrations/plugins/wpcode/css/admin.css)).
2. **Shallow utility/state classes** (`.bg-indigo-600`) — only when there's no
   variable layer (a Tailwind app).
3. **Deep component chains** (`.el-tabs__item.is-active`) — last resort, brittle.

Always scope to the screen (`body.adminkit.{screen-id}`).

### White-label a host's in-app logo

Many hosts paint their own brand logo into an in-app top bar (a dark mark that
vanishes once AdminKit goes dark). Hide it and drop a **text wordmark** in its
place — but source the text from the host's **WP admin-menu title**, not a
hard-coded string, so the wordmark tracks the menu name (and any later rename of
the menu item). The base class does the PHP: `maybe_init()` auto-hooks
`print_menu_wordmark()` on `admin_head`, which resolves the menu title (top-level
`$menu` + `$submenu`) and emits `body.adminkit{ --ak-wordmark: "Title" }` on the
owned screen. The adapter only needs:

```css
.host-logo a::after { content: var( --ak-wordmark, "Fallback" ); /* + color/size */ }
```

Override `wordmark_menu_slug()` when the host's menu slug differs from `slug()`
(FluentCRM `fluentcrm-admin`, FluentSMTP `fluent-mail`, ACF the CPT URL). The CSS
fallback shows if the title can't be resolved, so it degrades cleanly.

### Version-gate selector overrides (Tier B)

A Tier B adapter breaks **silently** when the host renames a selector. Declare the
tested range so that case degrades to the host's clean native UI:

```php
protected static function host_version()            { return defined( 'FOO_VERSION' ) ? FOO_VERSION : null; }
protected static function max_tested_host_version() { return '2'; } // '2' for 2.x, or '2.5' for <= 2.5.x
```

`AdminKit_Integration_Base::maybe_init()` enforces `host_within_tested_range()`
centrally before `register_assets()`, `boot()` and `print_menu_wordmark()`, and
exposes a `Skin paused` badge in *Design system → Plugins* when the host version
is outside the tested range.
[fluent-booking](../inc/integrations/plugins/fluent-booking/class-fluent-booking.php)
and [flying-press](../inc/integrations/plugins/flying-press/class-flying-press.php)
are the reference. Element Plus hosts share `AdminKit_Assets::ELEMENT_PLUS_HANDLE`
(`assets/css/vendor/element-plus.css`), and FunnelKit hosts share
`AdminKit_FunnelKit_Integration` (`inc/integrations/trait-funnelkit-integration.php`).
**Pair every Tier B adapter with a `baseline.json`** (drift
detection) so a host class/color change is caught before it ships — see
[TOKENS.md → Drift detection](TOKENS.md#drift-detection-keeping-adapters-alive).

### Deliver CSS into a shadow root

Some hosts (Query Monitor 4.0+) render inside an **open shadow root**: a normal
enqueued stylesheet never reaches it (selectors don't cross the boundary), but CSS
custom properties **do inherit in**. So the token remap is unchanged — only
delivery differs: scope the CSS to the in-shadow id (no `body.adminkit` prefix),
and inject it as a `<link>` into the host's `shadowRoot` from a small JS bridge
(poll for it — `attachShadow` fires no observer). Mirror AdminKit's mode onto the
host's own theme attribute (one-way) for `color-scheme`. The
[query-monitor adapter](../inc/integrations/plugins/query-monitor/) is the reference.

---

## Anti-patterns

- **No *unguarded* third-party JS feedback loops.** A MutationObserver bridging two
  theme attributes once caused a runtime loop. AdminKit's own toggle stays
  authoritative; if you mirror it both ways (as the Bricks adapter does —
  `data-adminkit-theme` ⇄ `data-brx-theme`), gate the observers with a reentrancy
  lock so the two mirrors can't ping-pong.
- **No hard dependencies on the host.** `class_exists()` / `defined()` live in
  `is_active()`. Removing the host must not break AdminKit.
- **No global state mutation outside `boot()`.** Hooks wire only when active.
- **Don't load CSS unconditionally** — always scope via a `condition` closure.
- **Don't target deep component chains when a CSS variable exists** — and
  version-gate selector overrides.

## Reference implementations

- [fluent-booking](../inc/integrations/plugins/fluent-booking/) — FluentBooking 2.5–2.6 semantic tokens, legacy aliases, Element Plus and same-origin TinyMCE theme synchronization via `AdminKit_Fluent_Theme::print_spa_sync()`.
- [bricks](../inc/integrations/themes/bricks/class-bricks.php) — token injection + opt-in builder theming (with a baseline fallback when the builder's colours are cleared), plus Bricks 2.4+ `--brx-admin-*` / `--bricks-admin-color-*` variable bridge (`0 !important`).
- [etch](../inc/integrations/plugins/etch/class-etch.php) — Tier A adapter (`0 !important`) covering Etch's settings shell while leaving the visual frontend builder canvas untouched.
- [gutenberg](../inc/integrations/plugins/gutenberg/class-gutenberg.php) — core editor chrome always accompanies the admin skin, independent of third-party integration opt-outs. It is excluded from the plugin integration catalog, and never touches the editor content canvas (`.editor-styles-wrapper`); `adminkit/integration_enabled` can still disable the adapter explicitly.
- [wpcode](../inc/integrations/plugins/wpcode/class-wpcode.php) — minimal Tier A (remap `--wpcode-*`, zero `!important`).
- [acf](../inc/integrations/plugins/acf/class-acf.php) — clean Tier B (host hardcodes hex), screen-scoped + version-gated.
- [woocommerce](../inc/integrations/plugins/woocommerce) — WooCommerce 10/11: onboarding, React/WPDS, classic products, HPOS orders, settings, SelectWoo and shared toolbar.
- [flying-press](../inc/integrations/plugins/flying-press/class-flying-press.php) — Tier B against a Tailwind app compiled `important: true`.
- [query-monitor](../inc/integrations/plugins/query-monitor/) — Tier A delivered into an open shadow root via a JS bridge.

## FunnelKit Builder, Automations et Cart

Les trois adaptateurs Tier B (`funnel-builder` majeure `3`, `wp-marketing-automations` majeure `3` et `cart-for-woocommerce` majeure `1`) partagent les composants BWF via le trait `AdminKit_FunnelKit_Integration` sans exiger que les extensions compagnes soient actives. Les fichiers communs livrés dans `plugins/funnel-builder/` (`shared.css`, `controls.css`, `components.css`, `shared.js`) se limitent aux écrans possédés et à leurs portails ; `menu.css` ne traite que les entrées FunnelKit du menu WordPress ; aucun habillage de checkout public, de corps d’e-mail ou de l’aperçu en direct du panier boutique (`#fkcart-modal`).

## Fluent applications (Hub & standalone)

Les 12 adaptateurs Fluent (`fluent-toolkit` Hub, `fluent-booking`, `fluent-boards`, `fluent-cart`, `fluent-crm`, `fluent-affiliate`, `fluent-community`, `fluent-support`, `fluent-snippets`, `fluent-smtp`, `fluent-auth`, `fluentform`) partagent le pont Element Plus `AdminKit_Assets::ELEMENT_PLUS_HANDLE` (`assets/css/vendor/element-plus.css`) et `AdminKit_Fluent_Theme` (`inc/class-fluent-theme.php`), qui synchronise `fluent_theme_mode` / `BroadcastChannel`, inscrit `/adminkit/` dans les allowlists d’assets natives (`fluent_crm_asset_listed_slugs`, `fluent_booking/asset_listed_slugs`, `fluent_boards/asset_listed_slugs`, `fluent_support/asset_listed_slugs`, `fluent_snippets_asset_listed_slugs`, `fluentform/exclude_js_slugs_from_dequeue`) et synchronise les classes sombres SPA ainsi que les iframes TinyMCE (`print_spa_sync()`). En particulier, `fluentform` bascule automatiquement entre la SPA Vue 3 / Tailwind + Éditeur moderne de Fluent Forms 7.x (`modern.css`, `editor-modern.css`, `tinymce.css`, `fluent_toolkit/unified_apps`) et le repli hérité 6.x / `?ff_legacy=1` (`admin.css`). Les portails publics (`/portal`, formulaires de réservation/paiement/connexion publics) restent intégralement gérés par leurs extensions hôtes.

## Rank Math SEO

The `rank-math` adapter targets Rank Math Free 1.0.282 (major series `1`).
It is auto-discovered and respects the host's per-plugin appearance toggle,
AdminKit's classic-interface/appearance gates and the host-version pause.
The Pro plugin file is recognized for settings classification; Pro-only screens
and paid/cloud services have not been certified.

Host pages use a stable `ak-rank-math-page` body scope, including registered menu
moves. Editor, taxonomy, list and dashboard-widget styling loads only alongside
Rank Math's enqueued styles. Every rule stays inside AdminKit and a Rank Math
component; the adapter has no frontend assets or SEO/save hooks.

The stylesheet maps hardcoded page, module, CMB2 and modal surfaces to `--ak-*`
tokens. Score categories retain their error/warning/success meanings. It preserves
native module controls, links, editor data, capabilities, nonces and SEO output.
`dev/checks/check-rank-math.php` covers screen routing, moved pages and asset isolation.
A CSS drift baseline is included for the installed 1.0.281 host.

Secondary Rank Math pages additionally load `css/pages.css`; the shared editor,
widget and SEO-column surfaces do not load that bundle. It covers role labels,
system-status panels and loading states, import/export backup rows, analyzer
panels, Link Genius tables, settings variable/page selectors and Content AI
controls/chat/history/usage. The Content AI writing canvas remains owned by the
content/theme. The network dashboard screen ID is explicitly supported by routing
regressions; this does not imply a live Multisite visual certification.

The follow-up COOMS Chromium review traverses the 14 available Rank Math page
routes and 77 available settings/tool/AI tabs in dark mode. It checks corresponding
light/mobile samples and affected WordPress list, taxonomy and editor surfaces.
Cloud-connected result states, paid-only features, import/restore/delete actions,
SEO submissions and generated AI output remain outside that visual recipe.

Rank Math editor refinements load through the canonical `rank-math` adapter's
`css/editor.css` only when the host has editor assets on a post/term screen.
The bridge includes a translucent modal overlay, token borders, keyboard focus,
hover states, variable-menu rows and semantic publish-box scores. Social preview
chrome follows the current palette while the image and SEO values stay host-owned.
SEO header/bulk-edit-icon spacing lives in `css/columns.css`, conditional on the
host's real list stylesheet. Avoid installing a second `seo-by-rank-math` adapter
alongside this one: competing editor rules can make the modal overlay opaque.
Embedded ACF input separators and text-field states remain owned by the ACF adapter.
