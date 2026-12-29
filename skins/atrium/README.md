# Atrium

CubeCart v6 storefront skin. Tailwind CSS v4 + Alpine.js 3.

Requires **CubeCart 6.8.0 or newer**. Core does not enforce `<minVersion>`, so the
skin shows an admin-only banner on older stores — but note the placeholder image
genuinely needs 6.8.0, see below.

---

## How it works

| Path | What it is |
| --- | --- |
| `templates/` | 78 Smarty templates. Core fetches 31 of them unguarded |
| `css/src/` | Tailwind sources. **Edited, not shipped** |
| `css/tailwind.css` | The compiled stylesheet. Committed, served directly |
| `css/cubecart.<style>.css` | One per sub-theme, linked from `$SKIN_SUBSET` |
| `css/custom.css` | Yours. Loaded last, never overwritten. Shipped as `custom.css-dist`, which CubeCart copies into place if you have none |
| `fonts/` | Bundled Figtree woff2 + its OFL licence |
| `images/noimage.svg` | The "no image" placeholder. Vector, 1KB |
| `js/src/` | Alpine components. **Edited, not shipped** |
| `js/vendor/atrium.app.js` | Built bundle: `js/src/*.js` + Alpine plugins + Alpine core, minified, with `.map`. Committed |
| `js/vendor/atrium.head.js` | Built bundle: jQuery + jquery-migrate, minified, with `.map`. Committed |
| `config.xml` | Sub-themes, image sizes, admin settings, `<custom>` block |

Every colour, radius and font resolves through a `--cc-*` custom property with a
fallback:

```css
--color-brand-600: var(--cc-brand-600, oklch(53.8% 0.153 246));
```

So setting `--cc-brand-600` anywhere repaints the skin, with no build step and no
Node. That indirection is the whole customisation model; the sub-themes and the
admin colour settings are just different places that set the same tokens.

Node is needed **only to develop the skin**. Merchants build nothing: the
compiled CSS and JS are committed and shipped.

---

## Customising

### From the admin panel

**Sub-theme.** Seven styles, chosen where the skin is chosen: Blue (default),
Grey, Teal, Green, Purple, Red, Amber. Each repaints the brand ramp only, so
buttons, links, focus rings and price accents change; the bands, the neutrals
and the semantic red/green/amber stay put. A sub-theme should change what the
store is branded with, not what "your payment failed" looks like.

**Font.** Skin default is **Figtree, bundled** (`fonts/`, 30KB across two
subsets, served from the store's own origin). The dropdown also offers 17
Google-hosted families; picking one sets `--cc-font-sans` and replaces Figtree,
whose files are then never requested. That path is opt-in because it adds a
third-party request to every page including checkout: render-blocking, a GDPR
transfer of the visitor's IP to Google, and one more line in a PCI script
inventory.

**Main Menu.** Horizontal band under the header (default), or a vertical rail
down the left of the page. Desktop only — below `lg` both use the slide-out
drawer. Same markup either way; `main.php` renders `.cc-navbar` or `.cc-navrail`
and switches the content wrapper to `.cc-layout-rail`, a grid that puts the
sidebar boxes under the content at `lg` and beside it at `xl`.

**Image Fit.** Fit the whole image inside the square tile (default), or crop
it to fill the tile. Applies to every square catalogue thumbnail: listings, the featured
box, search results, basket lines and the gallery strip. The main product image
is always fitted whole whatever this is set to, and `.cc-media` gives the blank
space a white backing. Each template that uses it includes
`element.media_fit.php`, which resolves `$cc_media_fit` to the class name
itself. That include cannot live in `main.php`: content templates render first,
so the variable would be empty in every listing.

**Logo Size.** The logo's maximum height, 40px (default) to 80px. The header
row grows to `max(4rem, logo + 0.5rem)`, so 5.5rem at the top setting.
`element.logo_size.php` sets `--cc-logo-height` and `--cc-header-height`, read
by the `logo` and `header` spacing tokens in `theme.css`. The row is `h-header`
and the drawer is `top-header`, so both follow the one variable. It renders
nothing at the default, and only emits one of the listed values.

**Category Image Width.** Empty (default) stretches the category page image
across the page with `w-full`. A value such as `120px` or `50%` drops `w-full`
for an inline `max-width`, so the image shows at its own size up to that limit.
It is a `size` setting, validated by `GUI::cssSize()` on save and when read.

**Products Per Row.** 3, 4 (default) or 5 products across category, search and
home page listings at `xl`; phones always get two. `element.product_grid.php`
resolves it into `$cc_grid_cols` and `$cc_grid_row`, the first-row count that
must not be lazy loaded.

**Category Description.** Above the subcategories and products (default), or
below the products, for long descriptions written for search engines.

**Show Subcategory Images.** On by default. Off turns the subcategory tiles into
bordered name-only links, for categories that have no images of their own.

**Colour Scheme.** Light (default), Dark, or Follow browser. Dark stamps
`data-theme="dark"` on `<html>` in `main.php`, `main.checkout.php` and
`main.stream.php`; Follow browser sets it from `prefers-color-scheme` in
`element.colour_scheme.php` before first paint, and keeps following it if the
device switches. In dark mode `.cc-logo` gets a white plate so dark logos stay
visible.

**Rewards and flourishes.** Applying a valid discount code fires a short burst
of confetti out of the discount line (see `js/src/41-coupon.js` for why that has
to survive a redirect). Adding to the basket flies a copy of the product image
into the basket icon. Both respect `prefers-reduced-motion`, and neither can
break a purchase: every guard returns rather than throwing.

**Only N left.** Off by default. Shows the store's real `stock_level` on the
product page once it drops to a chosen threshold — never an invented number and
never a countdown timer. Needs core's own *Display Stock Levels* on as well,
because a low-stock warning is a stock level.

**Recently viewed.** A row of the visitor's last few products on the product and
category pages. The list lives in their own `localStorage`, is never sent
anywhere, and is read back as untrusted input: URLs are scheme-checked and every
node is built with `textContent`, never `innerHTML`.

**Skin settings** (the cog on the skin's card in Manage Extensions) cover the
menu and colours plus what to show: quick view, listing add-to-basket, basket
count and total, company name, mobile number, mailing list, coupon field, order
comments, review stars, product view, checkout registration mode. `<settings>`
in `config.xml` is the full list.

| Control | Paints | Notes |
| --- | --- | --- |
| Sub-theme | brand ramp | Curated, contrast-checked, dark mode included |
| Brand Colour | brand ramp | Exact hex. **Replaces the sub-theme** |
| Header Colour | navigation band | No sub-theme touches the bands |
| Footer Colour | footer band | Independent of the header |

### The placeholder image

`images/noimage.svg` is what a product with no image shows. It is a **vector**,
which needs core 6.8.0: skin placeholders normally go through `imagePath()`'s
GD resize-and-cache pipeline, and 6.8.0 added an early return that serves an SVG
under `skins/` straight from where it lives. On an older core the config's
`default="noimage.svg"` resolves to a path that does not exist and every
image-less product 404s, so do not back-port the skin without that change.

One 1KB file replaces the eight cached PNGs the old raster needed, and it is
crisp at every size. There is deliberately **no text in it** — the previous
placeholder had "NO IMAGE AVAILABLE" burned into the pixels, which no
translation could reach.

### `css/custom.css`

**The only file in this skin you should edit.** Updates overwrite templates in
place with no backup. `custom.css` loads last, so it beats everything above.

The skin does not ship `custom.css` itself. It ships `custom.css-dist`, and CubeCart
copies that to `custom.css` the first time the skin is used by a store that has
none, so an update never has a file to write over yours. The stylesheet is linked
with its own modification time, so an edit reaches visitors without clearing any
cache.

```css
:root {
  --cc-brand-600: oklch(52% 0.19 25);   /* brand colour */
  --cc-brand-700: oklch(45% 0.17 25);   /* its hover state */
  --cc-radius: 0.25rem;                 /* squarer corners */
  --cc-font-sans: "Your Font", ui-sans-serif, system-ui, sans-serif;
}
```

Self-hosting a webfont? Put the `@font-face` here too — it is the privacy- and
performance-safe way to change the type, and it beats the Font setting.

### `<custom>` in `config.xml` (developer-only, no admin UI)

`container_width`, `recaptcha_badge_position`. Dark mode moved to the Colour
Scheme setting.
Flattened into `$SKIN_CUSTOM[<name>]`, one level deep, cached under
`skin.atrium.custom` — clear the cache after editing.

### Adding a sub-theme

Two files: a `<style>` block in `config.xml` and a matching
`css/cubecart.<directory>.css`. The stylesheet **must** exist —
`element.css.php` links it unconditionally from `$SKIN_SUBSET`, so a missing one
404s on every page. Give it a `[data-theme="dark"]` block as well as `:root`:
`theme.css` lifts brand 50/100/600/700 for dark mode at the same specificity, and
a sub-theme file loads later, so without one the light ramp wins in dark mode.

---

## Developing

### Build

```bash
npm install            # once
./build/build.sh       # compile CSS (minified) + stamp the cache-buster
./build/watch.sh       # rebuild CSS on change, unminified
./build/bundle-js.sh   # concatenate js/src/*.js into the shipped bundle
./build/vendor.sh      # refresh Alpine/jQuery from node_modules
./build/lint-compile.php   # compile every template through real Smarty
```

Run `build.sh` and `bundle-js.sh` before every commit. `lint-compile.php` exits
non-zero on failure, so it can gate one.

### Testing a change

```bash
redis-cli FLUSHDB    # this store caches in redis (global.inc.php:7)
rm -f cache/skin/*   # compiled templates
```

Caches that otherwise hide edits: `info.skins.list` (every skin's parsed
`config.xml`), `skin.atrium.custom`, `skin.atrium.settings`, the rendered
navigation, and Smarty's compiled templates — **not** recompiled at all when
debug is off and cache is on (`bootstrap.view.inc.php:37`).

Preview without changing the store default by appending
`?select_skin=atrium|default`, or any sub-theme directory in place of `default`.
This is **not** admin-gated (`gui.class.php:110-119`), so any visitor can switch
skins on a live store. Develop on staging.

### Two rules that are not style preferences

**1. No ES6 template literals in `js/src/`.** CubeCart minifies skin JS with
JSMin (2002-era), which predates backticks; one apostrophe inside a template
literal throws an uncaught PHP exception and white-pages every customer.
`bundle-js.sh` fails the build if it finds one. The rest of ES2020 is fine.

**2. Alpine components as function references, never object literals.**

```html
GOOD:  x-data="ccDrawer('menuOpen')"     :class="open ? 'block' : 'hidden'"
BAD:   x-data="{open:false}"             :class="{'block':open}"
```

Smarty parses `{` followed by a non-space as a tag. `auto_literal` happens to
save `{ ` with a space, but relying on that puts a fatal one keystroke away.

### The stylesheet bypasses `{combine}`

`css/tailwind.css` is served with a plain `<link>`: `{combine}` would re-minify
already-minified output, rewrite relative `url()` paths and blanket-replace
`'../images/'` inside the file's content (`function.combine.php:97,101`). That
loses its mtime cache-busting, so `build/stamp.php` writes a content hash into
`templates/element.css.version.php` instead. (`{$SKIN_VERSION}` does not exist in
CubeCart; only `SKIN_FOLDER` and `SKIN_SUBSET` are assigned.)

`{combine}`'s minifier strips units from zero values, so an **unregistered**
`--gap: 0rem` becomes `0` and any `calc()` using it is dropped. Never give a token
in `custom.css` a bare zero length that `calc()` consumes. (It does *not* break
Tailwind's `ring-*` utilities, despite the claim — unitless zero is a valid
`<length>`.)

### Templates core requires

31 are fetched **unguarded**: a missing one throws `SmartyException` and takes the
page down, with no fallback to another skin. `box.basket.php` is fetched on
nearly every page (`gui.class.php:435`); `main.stream.php` and
`print.receipt.php` are standalone documents with their own `<html>`. A further
13 box/element templates are `templateExists()`-guarded and may be omitted.

`main.checkout.php` is used **automatically** for `_a` in
`confirm|basket|gateway|cart|checkout` whenever it exists
(`controller.index.inc.php:64`). Delete it and checkout silently reverts to
`main.php` with the full nav and sidebar.

`element.recaptcha.invisible.php` is intentionally empty: it is a `file_exists()`
capability marker read by the admin settings screen. Delete it and the admin
claims this skin cannot do invisible reCAPTCHA.

### Module template overrides — Atrium ships none

The slot is `templates/modules/gateway/<ModuleDir>/<file>` and
`GUI::getCustomModuleSkin()` (`gui.class.php:463`) has exactly two callers:
Card_Capture and PayPal Commerce.

Occupying it forks that module's form permanently, so a later release that
renames a field breaks payment for Atrium stores only. Card_Capture's `.colorbox`
CVV lightbox — the one behaviour the reference skin supplied — comes from
`js/src/90-compat.js` as a delegated handler instead.

If you add one anyway: it resolves against the **store default** skin, not the
session skin, and fails silently, so Atrium must be the store default to test it.
It also keeps the module's `.tpl` extension, which is why `css/src/input.css` and
`build/lint-compile.php` both glob `.tpl` under `templates/modules/` — leave
those lines in.

### PayPal Commerce placement

The module picks its DOM injection points from
`modules/plugins/paypal_commerce/config.<skin>.json`. **2.0.7 and later ship
`config.atrium.json`.** Anything older falls back to `config.foundation.json`,
whose product selector matches nothing here, and the product-page button and
pay-later message vanish **with no console error** — the guard tests the length
of the selector *string*, which is never zero. Fix by copying
`config.dillion.json` to `config.atrium.json` (it targets the same
`id="call_to_action_block"` Atrium ships), then clear the cache: the module
memoises it under `pp_config.atrium`.

### Exit modal

`modal.exit.php` is driven by Store Settings → *Show exit modal*. Core never
fetches it, so `main.php` includes it explicitly; `main.checkout.php` deliberately
does not — an interstitial over a customer mid-payment costs more than a
subscriber is worth. Every id carries an `_exit` suffix so it cannot collide with
the footer newsletter box.

The trigger (`ccExitModal` in `js/src/60-newsletter.js`) is the pointer leaving
past the top edge, armed 3s after load, remembered for 30 days in the
`newsletter_exit` cookie. Touch has no such event so it never fires there, which
also keeps it clear of Google's intrusive-interstitial penalty.

### jQuery

3.7.1 + Migrate, loaded in `<head>` purely as a shim for third-party plugins;
nothing here uses it. It cannot be dropped or deferred — plugins inject raw
jQuery through the `class.gui.head_js` hook and it must already be defined. Not
4.x (removes the deprecated APIs those plugins call), not slim (omits `$.ajax`
and the effects methods).

### Testing the basket with curl

You can't by default: `session.class.php:141-145` skips session creation unless
the `cc_browser` cookie is present, and that cookie is set by JavaScript
(`gui.class.php:176-181`). Add it to your cookie jar by hand:

```
.dev1.cubecart.com	TRUE	/v6	TRUE	<expiry>	cc_browser	1
```

AJAX calls must use the product's **SEO URL**;
`index.php?_a=product&product_id=N` is 302-redirected and the POST body is lost.

### Licensing

Everything shipped is MIT and GPL-3.0 compatible: Tailwind CSS, Alpine.js and
plugins, jQuery, jQuery Migrate. See `js/vendor/VERSIONS.txt`.

The bundled **Figtree** in `fonts/` is copyright 2022 The Figtree Project
Authors, SIL Open Font License 1.1. The licence ships verbatim as
`fonts/LICENSE` — do not delete it. OFL permits redistribution alongside a
GPL-3.0 skin; it is a font, not linked code.

Country flags in `images/flags/` are from
[lipis/flag-icons](https://github.com/lipis/flag-icons) (4x3 set), copyright (c)
2013 Panayiotis Lipiridis, MIT. The licence text ships verbatim as
`images/flags/LICENSE` — do not delete it. `images/flags/README.md` explains the
language-code-to-country-code mapping.

**No markup here is derived from Tailwind Plus.** That kit's licence prohibits
using its components to build a theme distributed to other people, free or paid.
Look at it for ideas; copy nothing.

---

Last reconciled with CubeCart **6.7.6**.
