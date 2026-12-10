# parisek/definition-kit

[![Packagist Version](https://img.shields.io/packagist/v/parisek/definition-kit.svg)](https://packagist.org/packages/parisek/definition-kit)
[![PHP Version](https://img.shields.io/packagist/php-v/parisek/definition-kit.svg)](https://packagist.org/packages/parisek/definition-kit)
[![Twig](https://img.shields.io/badge/Twig-3.10%2B-blue.svg)](https://twig.symfony.com/)
[![ACF Pro](https://img.shields.io/badge/ACF_Pro-6.8.x-blue.svg)](https://www.advancedcustomfields.com/pro/)
[![Tests](https://github.com/parisek/definition-kit/actions/workflows/tests.yml/badge.svg)](https://github.com/parisek/definition-kit/actions/workflows/tests.yml)
[![License](https://img.shields.io/packagist/l/parisek/definition-kit.svg)](LICENSE)

Authored per-component **definition** (`<name>.yaml`) → CMS **projection** generator + **drift-lint**.

A component's editable surface is authored once, as a human-readable semantic YAML definition. From it, definition-kit generates the CMS-specific implementation (WordPress ACF `acf.json` + Gutenberg `block.json`) and a drift-lint fails CI whenever the committed projection stops matching `generate(<name>.yaml)`. For Drupal it migrates definitions from the paragraph config, lints them against a config export, and generates paragraph config back into that export by merge (see [Drupal paragraphs](#drupal-paragraphs)). The definition is the single source of truth; `acf.json`/`block.json` become generated artifacts.

Companion to [`parisek/acf-json-schema`](https://github.com/parisek/acf-json-schema) (which *validates* ACF JSON); definition-kit *authors and generates* it.

## Install

```bash
composer require --dev parisek/definition-kit
```

It's a build/lint tool — a dev dependency, not a runtime one. Requires PHP 8.3+.

## CLI

Five executables land in `vendor/bin/`:

| Command | Does |
| --- | --- |
| `fields-migrate` | Bootstrap: `acf.json` (+ sibling `block.json`, + `<name>.twig` front-comment for metadata) → authored `<name>.yaml`, stripping the front-comment once written. `--strip-comment` retires the comment on a component migrated before this. |
| `fields-generate` | `<name>.yaml` → `acf.json` + `block.json` projection, for `kind: block` and for a definition with no `kind`. With `--target=drupal`, paragraph config merged into a Drupal config export instead. |
| `fields-validate` | Validate `<name>.yaml` against the bundled JSON Schema (`page.schema.json` for a page, `doc.schema.json` for a doc, see below). |
| `fields-lint` | Drift-lint: fail when the committed projection differs from `generate(migrate(source))`. |
| `fields-lint-drupal` | Drift-lint against a Drupal config export: fail when a definition and its paragraph type differ. See [Drupal paragraphs](#drupal-paragraphs). |

Each accepts a single component directory or `--root=<components-root>` to sweep every `component/*/` under it (`--dry-run` on `fields-migrate` writes nothing).

`--root` regenerates every sibling component under the root. Authors who share a root pass the single component directory instead.

```bash
# one component
vendor/bin/fields-migrate path/to/component/service-feature

# whole tree
vendor/bin/fields-generate --root=path/to/components
vendor/bin/fields-lint --root=path/to/components
```

`fields-generate` writes projections only for `kind: block`. A component with another `kind` (`section`, `element`, `part`, `utility`) registers no Gutenberg block, so it prints `SKIP <name>: kind <kind> has no CMS projection` and gets neither file. The generator never deletes or rewrites an `acf.json` or `block.json` that is already on disk. A definition with no `kind` still gets both files, because the `kind` backfill may not have reached it yet. `--dry-run` writes nothing and reports the same lines.

The last line reads `N component(s), N failed`, and ends in `, N skipped` when a component was skipped. A page or doc is not in either count. The exit code is 1 when anything failed, and 0 when the rest only skipped.

`fields-migrate` on a component strips the twig front-comment once `<name>.yaml` is written and complete, the same way page/doc migration always has — a migrated component's metadata then lives in exactly one file, not two. A component migrated before this (#84) still has both: `<name>.yaml` exists and the comment is still sitting on the twig. Retire it separately with `--strip-comment`, which never re-derives anything and only removes the comment, and only when `<name>.yaml` already says everything the comment says:

```bash
vendor/bin/fields-migrate --strip-comment --root=path/to/components          # prints what would strip
vendor/bin/fields-migrate --strip-comment --write --root=path/to/components  # strips the matching ones
```

A component is refused, per key, when the yaml disagrees with the comment or lacks a key the comment has — `FAIL <name>: category: comment='Block' yaml='Content'` — so a hand-edited yaml the comment fell behind never loses the disagreement silently. `usage: a, b` in the comment matches `usage: [a, b]` in the yaml regardless of order. A component with no front-comment left reports `OK <name>: no front-comment left to strip` and is not counted.

## Pages — `page/<id>/<id>.yaml`

A styleguide page is not a component. It composes components, has no editor fields and no CMS projection. Its metadata lives in `page/<id>/<id>.yaml` and validates against its own schema, `schemas/page.schema.json`:

```yaml
# yaml-language-server: $schema=../../../../vendor/parisek/definition-kit/schemas/page.schema.json
name: 'Hlavní strana'
usage:
  - page-header-image
  - gallery-slider
weight: 1
```

- **Required:** `name`. **Allowed:** `usage`, `category`, `render`, `web`, `asana`, `figma`, `drupal`, `description`, `dev`, `aliases`, `variants_order`, `weight`, `responsive`, `body_class`, `variants` (legacy), `design` (see [Design references](#design-references)). **Refused:** `fields`, `kind`, `wp`, `key`, `mcp`.
- **A file is a page when it is `<id>.yaml` in a directory below `page/`** (nearest `page` or `component` ancestor decides; nested `page/_partials/` and `page/<group>/<id>/` count) — the same rule `parisek/styleguide` types an entry by. The `$schema` comment is an editor hint, not the rule.
- `fields-validate` checks a page against `page.schema.json`. `fields-lint`, `fields-generate` and `fields-roles` report it as `SKIP`.
- `fields-migrate page/<id>` (or `--root=path/to/page`, which also finds nested `page/<group>/<id>/` and skips `_`-prefixed partial directories) moves the twig front-comment into `<id>.yaml` and removes the comment from the twig. It refuses a comment with a component-only key and never overwrites an existing `<id>.yaml` (unless `--force`).

## Docs — `doc/<id>/<id>.yaml`

A styleguide doc is prose, not a widget. Its metadata lives in `doc/<id>/<id>.yaml` and validates against `schemas/doc.schema.json`:

```yaml
# yaml-language-server: $schema=../../../../vendor/parisek/definition-kit/schemas/doc.schema.json
name: Typografie
description: 'Škála a próza na jednom místě.'
weight: 98
```

- **Required:** `name`. **Allowed:** `description`, `dev`, `aliases`, `variants_order`, `weight`, `body_class`, `variants` (legacy). **Refused:** `fields`, `kind`, `wp`, `key`, `mcp`, and the keys `parisek/styleguide` gives no effect on a doc: `render` (forwarded only for a component), `responsive` (forced to `false` for every doc), `usage`, `category`, `web`, `asana`, `figma`, `drupal` (the SPA shows none of them on a doc route), and `design` (a doc has no parts to compare).
- **A file is a doc when it is `<id>.yaml` in a directory below `doc/`.** The nearest `page`, `doc` or `component` ancestor decides, as for pages.
- The CLI treats a doc like a page: `fields-validate` checks it against `doc.schema.json` and names a refused key; `fields-lint`, `fields-generate` and `fields-roles` report it as `SKIP`; `fields-migrate doc/<id>` (or `--root=path/to/doc`) moves the twig front-comment into `<id>.yaml`.

## Design references

`design:` links the parts of a component or a page to elements of a design, per viewport. It is one key for every design tool: a Figma file, a Claude Design canvas, an HTML or Webflow export, a screenshot, or an existing website. It lives in `<name>.yaml` and in `page/<id>/<id>.yaml`. A doc refuses it.

```yaml
design:
  - part: root                          # unique per definition; `root` is the component element
    sources:
      canvas:                           # a source id that the project declares once
        desktop-1280: { ref: Example.dc.html, select: 'a.card' }
        mobile-390: { ref: ExampleMobile.dc.html, select: 'a.row-card' }
      figma:
        desktop-1280: { ref: '123:456' }
      screenshots:
        mobile-390: { ref: example-card-mobile@2x.png, scale: 2, region: { x: 0, y: 120, width: 390, height: 640 } }
  - part: title
    site: '.example-card__title'        # default: the component root
    sources:
      canvas:
        desktop-1280:
          ref: Example.dc.html
          select: 'a.card h3'
          state: hover
          reveal:
            - { action: hover, selector: '.example-card' }
  - part: item
    site: '.example-card__item'
    target: page/example-full           # default: this entry's own styleguide render
    repeat: true                        # the selectors match a list, compared by index
    sources:
      legacy:
        desktop-1280: { ref: /integrations/example/, select: '.card li' }
```

An entry has these keys. Any other key is an error.

| Key | Required | Meaning |
| --- | --- | --- |
| `part` | yes | Name of the part. Unique in the definition. `root` is the component element. |
| `site` | no | CSS selector of the part inside the render. Default: the component root. |
| `target` | no | Render that shows the part, for example `page/example-full`. Default: the entry's own styleguide render. |
| `repeat` | no | `true` when the selectors match a list. The consumer compares the matches by index. |
| `sources` | yes | `<source id>: { <viewport id>: <reference> }`. Both ids are the project's own strings: a source id names a source the project declares once, a viewport id is the one the project's test tools use. |

A reference has these keys. Any other key is an error.

| Key | Applies to | Meaning |
| --- | --- | --- |
| `ref` | all, required | What the source's provider resolves: a file, a path against the source's origin, or a node id. |
| `select` | `render`, `structured` | The element inside the ref: a CSS selector, or a node path in the tree. |
| `region` | `raster` | `{ x, y, width, height }` of the image area in CSS px at `scale`. All four are numbers; `width` and `height` are above 0. |
| `scale` | `raster` | Device scale of the image, a number above 0. The consumer defaults it to 1. |
| `state` | `render`, `structured` | Name of the state the ref shows: `hover`, `open`, `error`. |
| `reveal` | `render` | Steps that bring the render into that state. See below. |

### Source kinds

The definition does not say which tool a source is. **The project declares the kind of each source once**, in the consumer's configuration (in test-kit, the side declaration). The kind decides which reference keys apply.

| Kind | Examples | `ref` | Part selection | Compared |
| --- | --- | --- | --- | --- |
| `render` (has a DOM) | Claude Design canvas, HTML export, Webflow export, an existing website, another styleguide | file, or path against the source's origin | `select` (CSS) | structure (box, layout, type, paint, tokens) and pixels |
| `structured` (node tree, no DOM) | Figma | node id | node id, optional `select` as a path in the tree | structure and pixels |
| `raster` | screenshot, PNG export, PDF page | file | `region` and `scale` | pixels only |

definition-kit cannot see a source's kind, so it validates the key set only:

- `select` together with `region` in one reference is an error.
- `region` needs numeric `x`, `y`, `width` and `height`.
- `scale` is a positive number.
- Each `part` is unique in the definition.

The consumer validates against the declared kind: `select` on a `raster` source and `region` on a `render` source are its errors, and they name the source and the part. A consumer that captures an existing website compares against a stored snapshot of each import, never against the live page.

### `reveal` and test-kit

A `reveal` step has the shape of a test-kit [`settle.reveal`](https://github.com/parisek/test-kit/blob/main/docs/specification.md) step (R5.10), key for key, so a consumer passes the list on unchanged:

| `design:` reveal step | test-kit `settle.reveal` step |
| --- | --- |
| `action: click` \| `hover` \| `focus` | `action`, the same three values |
| `selector: <CSS>` | `selector`, the same string |

The list keeps its order. The steps run on the render that is compared with the ref, so the render shows the same state as the ref. definition-kit checks the shape only. Limits such as the step count and the selector length belong to the consumer.

### Consumers

- **test-kit** is to read the key through `targetSource` ([parisek/test-kit#342](https://github.com/parisek/test-kit/issues/342)). A source id names a test-kit side.
- **Design-sync tooling** reads it to know which element of a design is which part of a component.

The key has no CMS projection. `fields-generate` writes the same `acf.json` and `block.json` with and without it, and `fields-lint` does not compare it.

## Wire the drift-lint into CI

Add a composer script and a CI step so a hand-edit to a generated `acf.json`/`block.json` (or a stale definition) fails the build:

```json
{
  "scripts": {
    "lint:fields-drift": "fields-lint --root=path/to/components"
  }
}
```

Output, one line per component:

- `OK` — the projection matches the definition.
- `DRIFT` — the projection differs; the lines under it show where.
- `FAIL` — an error, such as an invalid definition or a missing `acf.json`.
- `SKIP` — nothing to compare: no `<name>.yaml` yet, a page or doc, or a component whose `kind` is not `block` and which has no `acf.json` or `block.json`. Only `kind: block` needs a projection. A component with no `kind` is not skipped.

A non-block component with a committed `acf.json` is still compared. When it drifts, the fix line tells you to delete the file or change the `kind`, because `fields-generate` does not rewrite it. A non-block component with a `block.json` still fails, because that file is stale.

The last line reads `N component(s), N failed`. When a component was skipped it ends in `, N skipped`. A page or doc is not in either count. The exit code is 1 when anything failed, and 0 when the rest only skipped.

## The definition, briefly

`<name>.yaml` is an **authored semantic layer**, not a verbatim ACF mirror:

- **Abstract types** (`text`/`richtext`/`number`/`boolean`/`select`/`media`/`link`/`reference`/`object`/`list`/`flexible_content`/`date`) decouple the definition from ACF field-type names.
- **`object` and `list` are the structural types.** `object` is one nested object. `list` is a list of objects — never a list of scalars. Both enumerate `fields:`. A field that projects becomes an ACF `group` or `repeater`. `group` and `repeater` stay valid aliases with the same keys and byte-identical output; `fields-migrate` writes the canonical names. Rename existing definitions in one reviewed commit:

  ```bash
  vendor/bin/fields-migrate --rename-structural-types --root=path/to/component          # prints what would change
  vendor/bin/fields-migrate --rename-structural-types --write --root=path/to/component  # rewrites type: lines only
  ```

  The rewrite changes only the value of a `type:` line. Comments, quoting and key order stay. A field named `group` or a `wp.acf_type` marker is not touched, and a second run changes nothing.
- Properties equal to the shared **type-defaults baseline** (`schemas/acf-defaults-baseline.yaml`) are dropped on migrate and re-added on generate — the definition holds only what's meaningful.
- Semantic annotations — `label`, `description` (editor instructions), `mcp` (AI-agent guidance), `translatable`, constraints (`maxlength`/`min`/`max`/`step`/`accept`), `visible_when`, `add_label`, `placeholder`, `options` — carry authored intent.
- **Root metadata:** `name`, `category` and `fields` are required. `asana` is an absolute http(s) URL whose host is asana.com or a subdomain. `web` and `drupal` are a site-relative path (starts with `/`, not `//`) or an absolute http(s) URL with a host. Pages use the same formats for these keys. `aliases` is a list of extra search names for `parisek/styleguide`'s catalogue search: a plain string opens the entry itself, `{name, variant}` opens one variant tile (`variant` is a lowercase-kebab id). It has no CMS projection — it never reaches `acf.json` or `block.json` — so no generator or lint tool needs to know it; it lives in `<name>.yaml`, `page/<id>/<id>.yaml` and `doc/<id>/<id>.yaml` alike. Older `parisek/styleguide` versions ignore it. `variants_order` is a variant id, or a list of them, to show first in the catalogue; the rest keep file-name order. Same treatment: no CMS projection, shared across component, page and doc.
- A per-field / root **`wp:` escape hatch** captures genuinely CMS-specific residue verbatim (e.g. block `postTypes`/`supports`, accordion `wpml`) so the round-trip stays lossless without polluting the semantic surface.
- **Do not set `wp.wpml_cf_preferences` on a leaf field.** Write `translatable: true` for Translate (WPML value 2) and omit it for Copy (1). `fields-validate` warns on a hand-written value. A 3 (Copy once) or 0 (Ignore) is the usual mistake: 3 is not Translate, so the field copies its value to every language. A container (`group`, `repeater`, `flexible_content`) is exempt: its value is always 3.
- **`wp.block` replays only `description`, `keywords`, `acf`, `supports`, `attributes` and `example`.** `fields-validate` warns on any other key under `wp.block`, because the generator drops it.
- **A block with an empty or missing `wp.block.acf.postTypes` is open to every post type.** `fields-validate` warns unless a root `dev` item starts with `post-types: open, <reason>`. The reason is the point: it tells the next reader that the open list is a decision.
- A per-field **`drupal:` block** does the same for Drupal (`field`, `storage`, `widget`, `formatter`, `target_type`, `target_bundles`, `bundles`). It is closed: the Drupal lint reads every key. The root `drupal:` key is something else, the admin link, and stays a string.

The round-trip contract: `generate(migrate(acf.json)) == acf.json`, modulo documented ACF-export-era residuals.

### A form field

A form plugin stores each form as a post. A form field is therefore a `reference` to that post type: `of: post:wpforms` for WPForms, `of: post:wpcf7_contact_form` for Contact Form 7. The `of:` value is required on a `reference`.

```yaml
form:
  label: Form
  type: reference
  of: post:wpforms        # or post:wpcf7_contact_form
  wp:
    return_format: object
    allow_null: 0
```

The generator writes an ACF `post_object` field with `post_type: [wpforms]`. A test builds a component from this snippet on every run, so the example cannot drift from the generator.

With the `object` return format, `parisek/timber-kit` renders the form itself: `Helpers::formatFields()` returns the form's HTML, and the template prints it. See [timber-kit](https://github.com/parisek/timber-kit#helpers) for the rules.

### Project-owned data — `third_party_settings`

A component, a field and a flexible-content layout take an optional `third_party_settings` key. It holds data that your project or a tool outside this package owns, for example which sites a component is for. It follows Drupal, where `third_party_settings` is keyed by module name:

```yaml
third_party_settings:
  my_theme:
    sites: [site-a]
```

The package checks the shape only. Each key is an owner (`^[a-z][a-z0-9_]*$`) and each value is an object. It never reads what is inside, never merges it into the Drupal, ACF or `block.json` output and never lets it override a generated property. Your own tools read their key. A typo inside it goes unnoticed here, so check the content in your CI. Pages and docs do not take the key. `parisek/styleguide` copies a field's `third_party_settings` into its `fields` API output, so do not keep anything private there. `fields-migrate --force` derives a definition from generated output and does not restore the key.

## Drupal paragraphs

A Drupal component is built from a paragraph type. `drush config:export` writes the paragraph types and fields to YAML. definition-kit reads that export, lints definitions against it, and merges generated config back into it. [ADR 0001](docs/adr/0001-lint-drupal-paragraphs-against-a-config-export.md) records the lint and the migration; [ADR 0002](docs/adr/0002-generate-drupal-paragraph-config-by-merge.md) records the generator.

```bash
# bootstrap the definitions from the export (fields) and the twig front-comments (metadata)
vendor/bin/fields-migrate --drupal-config=config/sync \
  --drupal-display=web/modules/custom/<module>/src/Plugin/ExtraField/Display/<Class>.php \
  --root=path/to/component

# then lint them in CI; point --drupal-config at a fresh export when config/sync lags the database
vendor/bin/fields-lint-drupal --drupal-config=config/sync --root=path/to/component

# after a definition changes: see the plan, then merge it into the export
vendor/bin/fields-generate --target=drupal --drupal-config=config/sync --root=path/to/component --dry-run
vendor/bin/fields-generate --target=drupal --drupal-config=config/sync --root=path/to/component \
  --names-out=config-names.txt
```

**Which paragraph type a component describes.** First the bundle in the root `drupal:` admin link (`/admin/structure/paragraphs_type/<bundle>/fields`). Otherwise the component name in snake_case, when the export has that bundle. Plus every bundle that `drupal.bundle_aliases` maps to the component. A component with none of these is not a paragraph: the lint prints `SKIP`.

A field the aliased bundles do not all share names the ones that do have it in a `drupal.bundles` list. Without it, a field is expected on every aliased bundle; with it, the lint and the generator only look for/create it on the bundles listed, and skip it entirely on the rest. `fields-migrate --drupal-config` writes it automatically when it finds a field on only some of a component's aliased bundles in the export.

**Which Drupal field a definition field is.** Only `role: field` (the default) maps to a Drupal field. Its name is `drupal.field` when pinned, otherwise `field_<leaf>`. An `object` without a pin is a field_group: `heading.title` maps to `field_title` on the same bundle. An `object` pinned to an entity_reference_revisions field is one nested paragraph. A `list` is an entity_reference_revisions field and expects the child bundle `<bundle>_item`, unless `drupal.target_bundles` names another. A `flexible_content` has one layout per target bundle.

**Types.**

| Kit type | Drupal storage (first is the default) |
| --- | --- |
| `text` | `string`, `string_long`, `email`, `telephone`, `language_field`, `color_field_type`, `video_embed_field` |
| `text` + `multiline: true` | `string_long`, `text_long`, `text` |
| `richtext` | `text_long`, `text`, `text_with_summary` |
| `number` | `integer`, `decimal`, `float` |
| `boolean` | `boolean` |
| `select` | `list_string`, `list_integer`, `list_float` |
| `media` | `entity_reference` to media, `image`, `file` |
| `link` | `link` |
| `reference` | `entity_reference`, `webform` |
| `date` | `datetime`, `daterange`, `timestamp` |
| `list`, `flexible_content`, pinned `object` | `entity_reference_revisions`; `list` and `object` also `double_field`, `address`, `geofield`, `office_hours` |

`drupal.storage` pins one exact type. The migration writes it wherever the export uses a type other than the default.

**Contrib field types.** Eight contrib storage types are in the bundled map. Each one always carries its `drupal.storage` pin:

| Storage type (module) | Kit type | Notes |
| --- | --- | --- |
| `double_field` ([Double Field](https://www.drupal.org/project/double_field)) | `list` (several values) or `object` (one value, pinned by `drupal.field`) | `fields:` holds the two parts, `first` and `second`. A part is `text`, `richtext`, `number`, `boolean` or `date` after its subfield type, or `select` when the instance gives it a fixed list of values. `label` and `required` come from the instance. A part pins the exact subfield storage type in its own `drupal.storage` when the kit type alone would not create it (`integer` behind a `number`, `uri` or `email` behind a `text`). The lint always compares the subfield type: the pin, else the type the kit type creates, so a part without its pin is drift when the export has another subfield type. Subfield settings that differ from the module default (`maxlength`, `precision`, `scale`, `datetime_type`, `min`, `max`, and `on_label` and `off_label` for a boolean part) go in the part's `drupal.settings`. Each applies only to the subfield types that use it, as in the module (`maxlength` to `string` and `telephone`; `precision` and `scale` to `numeric`; `datetime_type` to `datetime_iso8601`; `min` and `max` to `integer`, `float` and `numeric`; the labels to `boolean`). Drupal keeps stale values when a subfield type changes. The migration drops them, the lint ignores them and the generator leaves them alone. The lint checks the two part names and each part's type against its subfield type. `max:` is the cardinality limit. |
| `address` ([Address](https://www.drupal.org/project/address)) | `object` (one value) or `list` (several), `open: true` | The address properties that are active depend on the instance's country settings, and a display class reshapes them. So the definition does not list them. `available_countries`, `langcode_override` and `field_overrides` decide which countries and fields the editor gets, so they go in `drupal.settings` when they differ from the default. The module's deprecated `fields` setting (the address fields to show) wins over `field_overrides`. The migration reads it as a `hidden` override for each address field it leaves out, so a definition carries only `field_overrides`. The lint treats the two forms as equal, and the generator writes the modern form and empties `fields` when it changes an override. |
| `webform` ([Webform](https://www.drupal.org/project/webform)) | `reference` with `of: entity:webform` | The target type is compared like a core entity reference. |
| `language_field` ([Language Field](https://www.drupal.org/project/languagefield)) | `text`, `multiple: true` when the field takes several values | The value is a language code. The list of languages is the site's, not the author's, so a `select` with options would go stale. `language_range`, `included_languages`, `excluded_languages` and `groups` go in `drupal.settings` when they differ from the default. |
| `geofield` ([Geofield](https://www.drupal.org/project/geofield)) | `object` (one value) or `list` (several), `open: true` | One item holds a geometry with derived columns (`value`, `geo_type`, `lat`, `lon`, bounds, `geohash`), not one scalar, so `text` would claim less than the storage keeps. `backend` (how the geometry is stored) goes in `drupal.settings` when it differs from the default. It shapes the database column, so the generator sets it on a new field and refuses to change it on an existing one. |
| `office_hours` ([Office Hours](https://www.drupal.org/project/office_hours)) | `list`, `open: true` (`object` only when a site stores one item) | One item is one time slot of a day. The module fixes the field type to unlimited cardinality, so a real field is a `list`; `object` is listed only because the type map needs a structured type under both keys, and a generated `object` would get cardinality 1. `exceptions`, `seasons`, `all_day`, `comment` and `cardinality_per_day` change which values an item holds and go in `drupal.settings` when they differ from the default. The time format, step, limits and validation only shape the form, and the lint does not compare them. |
| `color_field_type` ([Color Field](https://www.drupal.org/project/color_field), module `color_field`) | `text` | The usual value is the color string. `format` (the stored string, for example `#123ABC` or `123abc`) and `opacity` (a second value per item) go in `drupal.settings` when they differ from the default, so a field that records opacity is not read as a plain `text` by accident. `format` sets the column length, so the generator refuses to change it on an existing field. |
| `video_embed_field` ([Video Embed Field](https://www.drupal.org/project/video_embed_field)) | `text` | The value is one URL, as a `link` without a title. `allowed_providers` goes in `drupal.settings` as the checked providers (`{youtube: youtube}` or `[youtube]`). The module stores `0` for each unchecked provider and reads an all-unchecked list as "any provider", so the lint reads `{youtube: '0'}` and `[]` as the same. |

**`drupal.settings`.** A closed map of the settings that change what a field does. Each storage type lists its keys in the type map (`settings_keys`, and `part_settings_keys` for a part). The migration writes the keys that differ from the default. The lint compares every listed key, with the default for a key the definition leaves out, and reports a key the type does not list. The generator writes them into a new field and updates an existing field to the definition's value. A subfield storage setting (`precision`, `scale`, `maxlength`, `datetime_type`) holds data in its shape, so the generator refuses to change it on an existing field.

The generator creates these types from the map. For a `double_field` it takes the subfield storage types, sub-widgets (select for a fixed list, checkbox, textarea, datetime, number, else textfield), labels, required flags and options from the parts. Fields that share one `double_field` storage must agree on the subfield types, or the plan refuses. It never changes the subfield storage types of an existing field: a part its subfield cannot hold is a `REFUSE`.

A `reference` targeting an entity type outside `term:`/`post:`/media (a config entity such as `webform`, or a content entity Drupal-side only) uses `of: entity:<target_type>[:<bundle>,…]` — omitting the bundle list means no restriction, Drupal's own `target_bundles: null`. See [ADR 0009](docs/adr/0009-generic-drupal-entity-reference-target-vocabulary.md).

**What the lint compares.** The field set in both directions, the storage type, cardinality (one value or several, and a fixed limit against `max:`), the required flag, reference targets and nested paragraph bundles. Not labels, descriptions, translatability, widgets, formatters, weights or field_group layout. After a `--root` run it lists every paragraph type that no component claimed.

**`fields-generate --target=drupal`.** It plans the whole export in one pass, because components share field storage, and prints one line per config entity:

- `REUSE`: the entity exists and every key the definition owns already matches.
- `CREATE`: the entity does not exist. The generator writes it whole, from the type map (`schemas/drupal-type-map.yaml`, plus the project's `drupal.type_map`) and the defaults baseline (`schemas/drupal-defaults-baseline.yaml`). A new file has no `uuid`.
- `UPDATE`: an owned key differs. Only that key changes; the rest of the file stays byte for byte.
- `REFUSE`: the change needs a data migration, or two definitions contradict each other. Then nothing is written and the exit code is 1.

The definition owns the field set, instance label, description and required flag, `translatable` when it sets it, effective cardinality, storage type and the storage settings the type implies (target type, select options), reference targets, the link title mode (`shape: url`), and where a new field goes on the displays. The site keeps everything else: `uuid`, `_core`, the paragraph type label and description, widget and formatter settings, weights, field_group groups, contrib third-party settings. The generator never deletes a file, a field or a display entry; `fields-lint-drupal` reports what a definition dropped.

It refuses a storage type change, a target type change, a dropped select option, and a cardinality the existing storage cannot hold. An instance can narrow an unlimited (or larger) storage when `drupal.field_config_cardinality` is on. A new paragraph type needs a root `drupal:` link that names it; the snake_case convention only finds a type that exists. `--names-out=<file>` lists the created and changed config names, one per line, for a deploy step that imports only those. It is written on `--dry-run` too, and it is empty when the plan refuses or a component fails. `--dry-run` writes no config.

**`fields-migrate` with `--drupal-config`.** A component whose paragraph type exists in the export gets `kind: block` and its fields from the export. When `drupal.bundle_aliases` maps more than one bundle in the export onto the component, every one of them is read and merged: a field present on all of them is written once, unscoped; a field present on only some gets `drupal.bundles` naming that subset. Its metadata still comes from the twig front-comment. `--drupal-display` names the PHP class that copies field values into the template's `content` array. The migration tokenizes it (it never runs it) to name each field after the template prop and to pin `drupal.field` where the two differ. Without `--drupal-config`, a `drupal:` link to a paragraph type still sets `kind: block`, and the twig `fields:` annotation becomes editor-authored (`role: field`). `--default-category=<name>` fills `category:` where a front-comment has none.

**Settings**, in the `drupal:` section of `definition-kit.yaml` (all optional):

```yaml
drupal:
  field_naming: generic       # generic: field_<leaf> (default) | prefixed: field_<bundle>_<leaf>
  bundle_aliases:             # bundle => component directory
    html: content
  bundles_without_component:  # bundles that render no component on purpose
    - from_library
  ignore_fields:              # framework fields on many bundles: not migrated, not reported as extra
    - field_wrapper_id
    - field_wrapper_classes
  # fields-generate --target=drupal only:
  langcode: cs                # langcode of new config entities (default en)
  text_format: basic          # the allowed format of a new richtext field
  media_bundles:              # media kind => media types of a new media field without drupal.target_bundles
    image: [image]
  host_fields:                # fields that get each new top-level paragraph type as a target
    - field.field.node.page.field_paragraphs
  translation: true           # a new paragraph type gets language.content_settings and the translation form entry
  view_display: hidden        # a new field on the view display: content (default) | hidden
  field_config_cardinality: true  # an instance may narrow its storage's cardinality (contrib module)
  baseline: drupal-baseline.yaml  # deep-merged over schemas/drupal-defaults-baseline.yaml, relative to this file
  type_map: drupal-types.yaml     # merged over schemas/drupal-type-map.yaml, relative to this file
  top_level_fields:           # fields every new top-level paragraph type gets; also ignored like ignore_fields
    field_wrapper_id:
      label: ID
      description: Creates an HTML anchor
    field_wrapper_classes:
      label: CSS classes
  top_level_form_group:       # optional: the field_group that holds them on the new form display
    name: group_advanced
    label: Advanced
    open: false
```

**Fields on every top-level paragraph type.** Some sites put the same framework fields, for example an HTML anchor and extra CSS classes, on every paragraph type an editor adds to a page. `drupal.top_level_fields` lists them, field name => `label` and optional `description`. Each new top-level paragraph type that `fields-generate --target=drupal` creates gets an instance of each field: not required, not translatable, with the default widget of its storage type (`string_textfield` for a `string` storage), inside `drupal.top_level_form_group` when set, and under `hidden` on the view display. The storage must exist in the export. The kit never creates it: a missing storage is a `REFUSE` that names the field. An existing paragraph type gets nothing from the generator; `fields-lint-drupal` reports each top-level paragraph type that lacks a listed field, and you add the field in Drupal. A definition never declares these fields: the definition comparison and `fields-migrate` skip them, as they skip `ignore_fields`. A definition that declares one anyway keeps its own field.

Top-level means the paragraph type a component resolves to: the root `drupal:` link, the snake_case convention, or a `drupal.bundle_aliases` entry. A nested type (the target of a `list`, a pinned `object` or a `flexible_content` layout) is not top-level. A type that is both a component and a layout of another component is top-level.

**A project type map.** A paragraph field whose storage type is not in `schemas/drupal-type-map.yaml` stops `fields-migrate`, and `fields-generate` cannot create it. To map a contrib type without a kit release, set `drupal.type_map` to a YAML file. The path is relative to `definition-kit.yaml`. All three commands read it: `fields-migrate --drupal-config`, `fields-lint-drupal` and `fields-generate --target=drupal`. The error for an unknown storage type names this setting. The other way out is `drupal.ignore_fields`, which hides the field name on every bundle.

The file has the sections of the bundled map (read its header for each key). Every section is optional:

```yaml
kit_types:                       # kit type => storage types it accepts
  text: [my_text_type]       # appended after the bundled list, so the canonical type stays first
storage_types:                   # what the generator writes when it creates the field
  my_text_type:
    module: my_module
    storage_settings: {format: '#HEXHEX', opacity: false}
    instance_settings: {opacity: false}
    widget: {type: my_text_widget, settings: {}}
    formatter: {type: my_text_formatter, label: above, settings: {format: hex, opacity: false}}
widget_modules:                  # plugin id => providing module (a dependency of a new display entry)
  my_text_widget: my_module
formatter_modules:
  my_text_formatter: my_module
```

- **Merge.** `kit_types` lists are appended to the bundled lists. `storage_types`, `target_types` and `media_reference` merge key by key, all the way down: state only what changes (`storage_types.language_field.widget.settings.format.name`, or `storage_types.webform.formatter.type`). A list or a scalar replaces the bundled value, and an empty map changes nothing. `widget_modules` and `formatter_modules` merge by plugin id. A new `storage_types` entry must be complete.
- **Checks.** The overlay passes the same checks as the bundled map. After the merge, each `storage_types` entry needs a `module`, a `widget.type` and a `formatter.type`. Each storage type that a `kit_types` list names needs a `storage_types` entry. A `kit_types` key must be a bundled kit type, and a storage type under `object` or `list` must be listed under both, because the migration picks one by cardinality. A storage type under `reference` is an entity reference. An empty file is valid and changes nothing. A violation stops the command (exit 2) and names the file and the entry.
- **What the migration writes.** It reads the kit type from the `kit_types` list that names the storage type: `text`, `text_multiline`, `richtext`, `number`, `boolean`, `date`, `select` and `reference` give a field of that type. `object` and `list` give an `open` field, or the named parts when the entry has `parts` and `part_types` as `double_field` does. The migration pins the storage type with `drupal.storage`. A storage type under `media`, `link`, `flexible_content` or the paragraph types is not readable from an overlay.

The project baseline carries what a new entity needs beyond the kit's defaults, typically contrib third-party settings. A module named as a `third_party_settings` key becomes a module dependency:

```yaml
paragraphs_type:
  third_party_settings:
    paragraphs_library: {allow_library_conversion: true}
widget_third_party_settings:
  media_library_widget:
    media_library_edit: {show_edit: '1', edit_form_mode: default}
view_display:
  content:                    # always rendered, for example an extra field that renders the component
    extra_field_default_paragraph_display: {settings: {}, third_party_settings: {}, weight: 0, region: content}
```

## Project settings — `definition-kit.yaml`

Optional. Place it next to the components root or one directory up (the same two locations the framework-props baseline is discovered in).

```yaml
key_style: snake   # slug (default) | snake
drupal: {}         # see Drupal paragraphs
```

**`key_style`** decides how a component slug is spelled inside a *derived* ACF key. A component directory named `article-list` produces:

| `key_style` | Group key | Field key |
| --- | --- | --- |
| `slug` (default) | `group_article-list` | `field_article-list_title` |
| `snake` | `group_article_list` | `field_article_list_title` |

Both work — an ACF key is an opaque identifier and templates read fields by `name`, never by key — so this is a spelling convention, not a correctness question. It exists because projects already disagree and neither side can be migrated cheaply: **renaming a key orphans stored content** (block attributes bind `_<field>` to the key string), so an existing spelling is frozen wherever content exists. Without the setting, a snake_case project had to pin `key:` on every field of every multi-word component, forever — boilerplate encoding no design intent.

Three things worth knowing:

- **It governs keys only.** The Gutenberg block name (`acf/<slug>`) and the field group's `location` param stay verbatim under every style — they are the block's identity in WordPress, and folding them would point the group at a block that does not exist.
- **`slug` is the default and stays it.** Components whose committed keys match today's derivation carry no `key:` *because* they match; a changed default would spuriously pin every one of them on the next migrate.
- **Changing it on a project that already has content is not a config change.** It is a content migration — the setting decides what new keys are derived, it does not rewrite what is stored.

An unrecognised value throws and names the file. Falling back to the default would rewrite every key on the next generate, and the drift-lint would report it as your doing rather than as a typo.

## Development

```bash
composer install
composer check   # phpunit + phpstan (level 8)
```

## Releasing

See [`RELEASING.md`](RELEASING.md). Behaviour-affecting changes accumulate under `## [Unreleased]` in `CHANGELOG.md`; the **Stamp Release** GitHub Action cuts the version, tags, and publishes the GitHub Release. Packagist auto-updates via webhook.

## License

GPL-3.0-or-later.
