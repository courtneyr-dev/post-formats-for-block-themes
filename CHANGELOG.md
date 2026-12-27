# Changelog

All notable changes to Post Formats for Block Themes will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.3.0] - 2026-12-28

### Added

- Every ability declares `open_world`, so a client knows whether it can contact another site. It's true for `mf2-markup` and `mf2-validate`, which render the post and can fetch embed data, and false for the other 17.
- Deleting the plugin removes its options, transients and working notes from every site in a network. It keeps post formats, templates, typed links, synced patterns, and the post meta that stops a reinstalled plugin from changing a format or template someone chose. Before this, `pfbt_activated_time` and other settings stayed in the database.

### Changed

- Abilities that change nothing now say so with a `readonly` annotation, so MCP clients can run them without asking first. WordPress runs a read-only ability over GET, so a REST client that sent POST to one of these gets a 405: `list-formats`, `get-format-template`, `validate-format`, `get-post-format`, `score-format`, `mf2-markup`, `mf2-validate`, `posse-prepare`, `posse-targets` and `webmention-context`.

### Fixed

- The block inserter lists the Post Format block by that name. WordPress showed its own name, "Formats", instead. Blocks already in posts and templates don't change. (#173)
- Synced patterns you edited, renamed or moved to another category stay that way when you reactivate, reinstall or update the plugin. It used to put its own title, content and category back each time. A pattern you never touched still gets the plugin's updates. Patterns saved by 1.2.0 or earlier have no record of who changed them, so the plugin updates one only if its text matches a past release exactly. To get the plugin's version of a pattern back, delete yours, then deactivate and reactivate the plugin. (#167)
- Settings → Post Formats shows "Settings saved." once. WordPress prints notices on every page under Settings, and the plugin printed them again.
- An ability run on a post you can't read or edit is now refused by its permission check, before it runs. `set-post-format`, `switch-format`, `detect-format`, `mf2-validate`, `posse-prepare`, `get-post-format` and `mf2-markup` used to pass that check and refuse later, with an error code of their own. PHP callers now get `ability_invalid_permissions` and REST clients get `rest_ability_cannot_execute` with a 403.
- `list-formats` and `get-format-template` read `false` in a REST request as false. On WordPress 7.1 and earlier, `include_templates=false`, `include_counts=false` and `include_content=false` used to count as true.
- The `posse-targets` and `get-format-stats` input schemas no longer have an empty `properties` list, which strict MCP clients reject.
- Format names in the Repair Tool's tables, and the plugin's template names in the Site Editor, follow the site's language. They were always in English.
- Screen reader users can distinguish repeated Chat Log regions by name in the landmark list.
- The Chat Log block no longer drops the second line of a message when it's under 80 characters, or a line that starts with an emoji shortcode or "+1". WhatsApp and Descript messages keep their other lines too. Published chats show the missing lines after the update, with no need to save them again. In Slack and Discord chats, the block still leaves out lines below a message that match the app's own labels: a reaction or number on its own, "3 replies", "New", "image.png", and a date such as "Today".
- The Chat Log block leaves out the IDs and notes in the `.vtt` transcripts Teams exports, and reads caption times without hours, such as `00:04.500`.
- The Chat Log block reads chats copied from Discord, including `Name — Today at 9:30 AM`, follow-up times such as `[9:31 AM]`, and the narrow space Discord puts before AM and PM. It also reads the `[9:30 AM] Name` layout Teams copied until August 2024.
- The Chat Log block keeps AM and PM when the time is on its own line, and no longer shows Slack's "Last reply today at 9:45 AM" as a person.

## [1.2.0] - 2026-12-10

### Added

- Docs: the Works together page covers Games Collector: which format each game activity gets, why a catalog record never gets one, rss.chat routing of game activities, and the filters that change the mapping.
- Settings → Post Formats → Format ownership chooses who sets the format of a Daymark Mark. Post Formats (the default, and the behavior before this setting) classifies a Mark from its first block on every Daymark publish and edit, so a photo and video Mark is Image even without the kind bridge. Daymark leaves the format Daymark assigns, so the same Mark stays Standard; Post Formats then neither detects nor bridges kinds for Marks. Ordinary posts are unchanged. The `pfbt_daymark_format_policy` filter overrides the option.

### Changed

- The plugin no longer adds templates to any theme by default. `pfbt_register_format_templates` now defaults to `false`, and every legacy template hook checks it: the `get_block_templates` injection of the nine `single-format-*` templates and the "Default" pseudo-template, their lookup by id, the `single-format-*` template types, the template-type warning suppression, the REST template and post responses, and the automatic assignment and clearing on save.
- Visible consequence: a format post that stored `single-format-{format}` (bare, or `post-formats-for-block-themes//single-format-{format}`) now renders the theme's `single` template. A Site Editor customization of a `single-format-*` template keeps rendering. To keep the plugin's templates, add `add_filter( 'pfbt_register_format_templates', '__return_true' );`.
- Ownership is decided by what a stored template resolves to, not by its `single-format-*` name. The plugin owns only `post-formats-for-block-themes//single-format-{format}`, or a bare `single-format-{format}` for one of its nine formats when every template core resolves for that slug is the plugin's (core's `plugin` field names this plugin, the id is in this plugin's namespace, or `origin` is `plugin` with no other plugin named). So the plugin's own template customized in the Site Editor stays the plugin's, while a theme file, a Site Editor template, another plugin's registered template, another namespace and any template an author chose (`_pfbt_manual_template`, on or off) are the site's. The plugin never flags, clears or overwrites the site's. This applies to the repair tool, every REST save and direct lookups by id (`pre_get_block_file_template` serves only this plugin's namespace, or the active theme's when nothing else supplies the slug). A stored namespaced id now resolves to its format template.
- No error handler outlives one call. 1.1.x replaced the site's error handler for the whole request; 1.2.0 installs one only around the plugin's own `get_block_templates()` call, for E_WARNING only, passes every other warning to the earlier handler with that handler's own result, and restores it in a `finally` block. `pfbt_format_templates_enabled()` checks the opt-in without loading the plugin's classes, the template-meta watcher does nothing with templates off, and the unused `on_format_change()` and `auto_assign_template()` are removed.
- The repair tool writes nothing on its own. With templates off it clears a plugin-owned assignment only on an explicit Fix, and only one that doesn't render; it asks core about each slug once per scan.
- The repair tool's Template Assignments section follows the opt-in: with templates off it flags stale `single-format-*` assignments and clears them; it never flags or changes a theme template, and with templates on it writes the bare slug.
- Abilities report an empty `template_slug` (and `template` in `list-formats`) while format templates are off.

### Fixed

- A format sent in a REST create or update that changes the post's format, Standard included, is the post's explicit choice: the kind → format bridge no longer replaces it, including a kind sent in the same request. Sending the post's current format changes nothing.
- Theme-supplied Aside Post Title blocks stay visible when the format stylesheet loads. Bundled Aside headings still use the `pfbt-format-title-sr` class to hide them visually.

### Added

- A "Side rule (plugin)" block style for `core/quote` (`is-style-pfbt-quote`): `border-inline-start: 4px solid currentcolor` and `padding-inline-start: var(--wp--preset--spacing--medium, 1.25rem)`, so the rule follows the quote's text color and sits on the right in RTL; `border-width: 0` first drops the theme's own quote border, so RTL shows one rule. The selector's specificity is (0,2,0), above theme.json styles, so a theme overrides it with a more specific selector; core prints it with the block library styles on every page that loads them. It replaces the global `core/quote` rule removed in #99 for themes that want it; a plain quote keeps the theme's styling.

## [1.1.12] - 2026-11-13

### Fixed

- Chat Log thread toggles work again. The Interactivity API store in `blocks/chatlog/view-interactivity.js` was compiled as a classic script but declared as `viewScriptModule`, so it never loaded; the block also lacked `supports.interactivity`, so core skipped server-side directive processing, and the classic `view.js` stood down whenever `data-wp-interactive` was present. The store now builds as a real script module, the block declares `supports.interactivity` (`interactive`, `clientNavigation`), and `view.js` plus the render callback's non-Interactivity fallback are removed (WordPress 6.9 is the minimum). (#55)
- Collapsed threads render expanded on the server and collapse on hydration (`data-wp-init`), so feeds and readers without JavaScript get every reply. The toggle is `type="button"` with a 24px minimum block size. (#55)
- The Chat format card, the Chat Log source option and the transcript placeholder no longer claim DOC, HTML or RTF support (#51). `vtt`, `srt` and `transcript` are now in the `source` attribute enum, so core no longer coerces them to `auto`. The 42 Chat Log editor strings that used the text domain `chatlog-block` now use `post-formats-for-block-themes`. (#55)
- `blocks/chatlog/build/` is rebuilt from source by `npm run build` (`build:editor` plus `build:chatlog`), which ships the Discord frame timestamp color (`#b9bbbe`) from the 1.1.8 contrast fix that the compiled CSS had missed. (#55)

### Changed

- Plugin Check 2.2.0 findings: `Tested up to` now lives only in readme.txt (removed from the plugin header), and the 1.1.7 upgrade notice is trimmed to the 300-character limit.

### Added

- Query Loop variations "Format archive: Quote / Link / Status" (`post-formats/format-archive-<slug>` namespaces), loaded in every block editor from `build/format-archive-variations.js`. Each post's date is bound to `core/post-data`. (#54)
- An `integration-pkiw` PHPUnit suite (`composer phpunit:pkiw`) and CI job that load Post Kinds for IndieWeb (tag `v1.9.1`, then named `pkiw-1.9.1`) with this plugin and check that `post-formats/format-data` has one owner and no duplicate-registration notice. (#53)

## [1.1.11] - 2026-11-10

### Changed

- readme and screenshots refreshed to match the plugin. Removed claims about a custom Format Switcher panel, locked first blocks in the format modal's patterns, a "Scan All Posts" button, and a Pullquote-based Quote pattern, none of which exist. Corrected the descriptions of auto-detection, the repair tool, the Status counter, and Podlove and Able Player support. Added the Settings and Format Templates pages, the Format Badge and Icon blocks, and the opt-in style variations. New screenshots 1 to 5; captions 3, 6, and 7 reworded. README.md no longer lists `.docx` and `.html` Chat Log file support.

## [1.1.10] - 2026-10-21

### Changed

- The fourteen read abilities are now public on the MCP Adapter's default server when the `mcp_integration` flag is on (the default): `list-formats`, `get-format-template`, `validate-format`, `get-post-format`, `score-format`, `suggest-format`, `analyze-content`, `validate-format-content`, `get-format-signals`, `mf2-markup`, `mf2-validate`, `posse-prepare`, `posse-targets`, `webmention-context`. Before, only `detect-format`, `switch-format`, `repair-formats` and `get-format-stats` were. Write abilities keep the exposure their own registration declares; permission callbacks still apply.

### Security

- `post-formats/switch-format` and `post-formats/repair-formats` now register with `mcp.public: false`, so MCP clients can't call them through the default server. Both registered with `public: true` before. REST and PHP callers are unaffected; permission callbacks are unchanged.
- `post-formats/detect-format` and `post-formats/get-format-stats` carry `readonly`, non-destructive and idempotent annotations, so MCP clients can tell them from the writes.

## [1.1.9] - 2026-10-20

### Fixed

- Lightbox Slideshow gallery variation: the open dialog now fills the viewport. Since 1.1.8 made it a native `<dialog>`, it kept the browser's `width: fit-content` and opened as a small box in the top-left corner; it now sets `width` and `height` to 100% with `box-sizing: border-box`, and dims the page through `::backdrop` with the same `--pfbt-lightbox-overlay` token.
- Lightbox Slideshow gallery variation: a closed dialog no longer stays on the page. The stylesheet's `display: flex` outranked the browser's `display: none` for a closed `<dialog>`, so after the first open and close the dialog stayed painted over the content; `display: flex` now applies only while the dialog is `[open]`.
- New Playwright spec `tests/e2e/lightbox-dialog.spec.js` checks the open dialog's box against the viewport, the `::backdrop` opacity, that Escape hides it, and that focus returns to the trigger. CI turns on the `image_gallery_styles` flag for it.

## [1.1.8] - 2026-09-24

### Changed (Accessibility)

- Lightbox Slideshow gallery variation (`blocks/gallery-variations/lightbox-slideshow/`): each `.wp-block-image` in a `.is-style-lightbox-slideshow` gallery now gets a real `<button class="pfbt-lightbox-trigger" aria-label="Open {alt text or 'image N'} in lightbox">` appended to it, instead of the figure itself being made focusable via `tabindex="0"` plus a manual click/keydown handler. The lightbox dialog is now a native `<dialog>` opened with `.showModal()` — Escape-to-close and Tab focus cycling come from the browser instead of a hand-rolled keydown handler, and focus returns to the button that opened the dialog (not just the figure) when it closes.
- Status format pattern (`patterns/status.php`): removed the hardcoded `"fontSize":"large"` block attribute from the status paragraph. Size now comes from a theme-paintable CSS custom property, `--pfbt-format-status-font-size` (defaults to `inherit`), applied via `.pfbt-format-status .status-paragraph` in `styles/format-tokens.css`.
- Removed trailing empty `<p></p>` placeholder paragraphs seeded by the `aside`, `audio`, `chat`, `gallery`, `image`, `link`, `quote`, `standard`, and `video` format patterns. An unfilled placeholder rendered as an empty paragraph on the front end and was announced as a blank line by screen readers. A new front-end-only `render_block_core/paragraph` filter (`PFBT_A11y_Output`, skipped when `is_admin()`) also strips any paragraph block that renders as empty, so a future empty paragraph doesn't ship to visitors either way. The filter matches the equivalent one already shipped in the companion courtneyr-child theme (`inc/a11y-output.php`) so both hold consistently.
- Link format pattern (`patterns/link.php`): the fallback markup's empty anchor (`<a href="#"></a>`) is now a plain placeholder paragraph with no anchor element, so an unfilled fallback no longer ships a link that goes nowhere.
- Title-less formats (Aside, Quote, Status) now carry a visually-hidden `post-title` block — `level 1` on the single templates (`single-format-aside.html`, `single-format-status.html`), `level 2` in the archive/single display patterns (`patterns/display/aside.php`, `patterns/display/quote.php`, `patterns/display/status.php`) — so every post has a real heading for screen readers and document outline, even though the title stays visually hidden. The existing visually-hidden rule in `styles/format-tokens.css` now also targets the new `.pfbt-format-title-sr` class.
- Chat Log block (`blocks/chatlog/`): the Discord device-frame timestamp color changed from `#72767d` to `#b9bbbe` against the `#36393f` background, raising contrast from 2.54:1 to roughly 6:1 and meeting WCAG AA. The block's outer container's `role="log"` changed to `role="region"`, since its content isn't a live log of new messages arriving.
- Status display pattern (`patterns/display/status.php`): the archive/single author avatar is now marked decorative (`alt=""`, `role="presentation"`) via a `render_block_core/avatar` filter scoped to that pattern's `pfbt-status-avatar` block className, since the adjacent author-name link already conveys the same information. The filter does not affect avatars anywhere else (comments, other patterns, theme templates).
- Filter Tags gallery variation (`blocks/gallery-variations/filter-tags/view.js`): the chip bar's `role="toolbar"` (which implies arrow-key roving-tabindex navigation the code never implemented) changed to `role="group"`; the chips already expose their state via `aria-pressed` and are independently focusable via Tab.
- Lookbook Hotspots gallery variation (`blocks/gallery-variations/lookbook-hotspots/view.js`): pressing Escape while a hotspot button is focused now dismisses its open popover.
- Before/After Pairs gallery variation (`blocks/gallery-variations/before-after-pairs/view.js`): fixed a bug where pairing two images cloned only their `<img>` elements, silently dropping any `<figcaption>` text from the DOM. The whole figure (image plus caption) is now cloned for both the before and after sides.

## [1.1.7] - 2026-09-22

### Security

- `execute_mf2_markup()`, `execute_mf2_validate()`, `execute_posse_prepare()`, and `execute_get_post_format()` each validated a sitewide capability (`read` or `edit_posts`) in their ability's `permission_callback`, then loaded whatever `post_id` the caller supplied with a bare `get_post()` — no check that the caller could act on that specific post. A Subscriber could read a private post's content through `post-formats/mf2-markup`, and a Contributor could run `post-formats/posse-prepare` against another user's draft, by passing that post's ID. Added `pfbt_ability_post_or_error()` (`includes/abilities/functions-ability-guards.php`), a shared guard every post-bound ability now runs its `post_id` through: it 404s on a missing, invalid (`$post_id < 1`), or non-`post` post as `pfbt_not_found` (was `invalid_post` at each individual call site), then checks `read_post`/`edit_post` against that specific post before returning it, as `pfbt_forbidden`.
- The same guard closes a second gap in its `read_post` branch: `current_user_can( 'read_post', $id )` maps to the primitive `read` capability for any published post, with no awareness of a post password — so any logged-in user could read a password-protected post's content through `mf2-markup`. The guard now also requires `post_password_required( $post )` to be false, or the caller to hold `edit_post` on it. `post_password_required()` itself has no such exemption; the analogous rule already exists in core as `WP_REST_Posts_Controller::can_access_password_content()`, which grants password-protected content to anyone who holds `edit_post` when the request context is `edit`.
- `post-formats/get-format-signals` registered with `permission_callback => '__return_true'`. Changed to `array( $this, 'can_read_posts' )`, the same method the other three MCP abilities already use, rather than a duplicate inline closure.

### Fixed

- Removed `pfbt_editor_nonce`: created with `wp_create_nonce()` on every block-editor load and localized to `pfbtData.nonce`, but never verified server-side or read by any JavaScript.
- Deactivating and reactivating the plugin no longer restores a synced pattern the site owner hand-deleted, since pattern registration is now gated on `pfbt_version` rather than a transient that deactivation cleared unconditionally (see the transient-vs-version behavior described under Changed below). `pfbt_deactivate()` now also clears `pfbt_version`, so the next `admin_init` after reactivation re-registers any missing pattern the same way 1.1.6's deactivation hook did.

### Changed

- Synced-pattern creation (`PFBT_Pattern_Manager::register_all_patterns()`) previously ran on the `init` hook, on every admin, admin-ajax, and REST request, gated by a one-week transient (`pfbt_patterns_registered`) rather than by `PFBT_VERSION`. That meant it re-ran roughly every week regardless of whether the plugin version had changed — and each re-run overwrote any admin edit to a synced pattern's content back to the plugin's shipped default, since `create_synced_pattern()` replaces `post_content` whenever it differs from the pattern file. Patterns are now (re)created only in `pfbt_maybe_upgrade()`, on the first `admin_init` request after `PFBT_VERSION` changes — once per version, not once a week — so upgrading to 1.1.7 overwrites a hand-edited pattern once, and leaves it alone until the next version bump. Activation no longer writes `pfbt_version` itself (it only sets `pfbt_activated_time`); `pfbt_maybe_upgrade()` records the version only once the patterns it corresponds to have actually been (re)created, so a context where `register_all_patterns()` no-ops — WP-CLI, Playground, or `admin_init` fired outside `is_admin()` — doesn't strand the site on a version number with no matching patterns. `pfbt_register_patterns()` remains as a deprecated wrapper, guarded against a missing `PFBT_Pattern_Manager` class, so third-party code still calling it by name does not fatal.

## [1.1.6] - 2026-08-20

### Fixed

- The 15 abilities in `PFBT_Core_Abilities`, `PFBT_IndieWeb_Abilities`, and `PFBT_MCP_Abilities` now actually register. Their names used underscores (`post_formats/list_formats`, `post-formats/suggest_format`), and core's `WP_Abilities_Registry::register()` only accepts `/^[a-z0-9-]+\/[a-z0-9-]+$/` — lowercase alphanumerics, dashes, one slash. Each was refused with a `_doing_it_wrong()` notice and nothing else, so with `WP_DEBUG` off they had been missing since 1.2.0 without a trace. `PFBT_Core_Abilities::NAMESPACE` is now `post-formats` and every name uses dashes. No aliases: the old names never registered.
- `PFBT_Abilities_Formats` passed a top-level `type` property on its four abilities, which is not one of `WP_Ability`'s properties. Core discarded it and emitted a `_doing_it_wrong()` notice on every request that touched the registry. The same value was already being set at `meta.mcp.type`, so the top-level key was removed.
- Format icon sprites now ship in distributed builds. `.distignore` excluded the whole `img/` directory, but `img/icon-sets/{slug}/format-icons.svg` loads at runtime, so every packaged install rendered `.pfbt-format-icon` as an empty box. Reported and fixed by @derintolu ([#24](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues/24), [#25](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/25)).
- The ActivityPub transformer no longer assumes its `$post` argument is a `WP_Post`. The `activitypub_*` filters can pass a post ID, which produced "Attempt to read property post_type on string" warnings in three callbacks; the argument is now resolved before use. Reported and fixed by @derintolu ([#26](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues/26), [#27](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/27)), with regression coverage in [#29](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/29).
- The plugin zip no longer omits files required at activation — the packaged build fataled on activation until [#28](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/28).
- The `get-format-stats` ability declares an `mcp` resource URI and `detect-format` is no longer exposed as a resource ([#30](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/30)).
- Slug-limited template queries no longer receive the "Default" pseudo-template they never requested. It leaked into `resolve_block_template()`'s priority sort, producing an undefined-array-key warning when creating a post and letting an empty Default template win Site Editor resolution. Fixed by @tjcafferkey ([#31](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/31)); the Default option still appears where it belongs, in the editor's template list.
- The Format Badge block now registers in the editor without JavaScript via WordPress 7.0's `supports.autoRegister`, ending the "your site doesn't include support for this block" placeholder. Diagnosed and fixed by @tjcafferkey ([#32](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/32)); the flag is declared in `block.json` so the block's other supports survive registration. On WordPress 6.9 the flag is ignored and the previous editor behavior remains.

### Changed

- `PFBT_Core_Abilities`'s content-analysis ability is `post-formats/score-format`, not `post-formats/detect-format`. `PFBT_Abilities_Formats` already registers `detect-format`, which resolves a format from a post ID or raw content and returns no confidence; the renamed one takes content plus an optional title and returns `detected_format`, `confidence`, and `first_block`. Two abilities cannot share a name. `execute_detect_format()` on `PFBT_Core_Abilities` is now `execute_score_format()`.
- Tested up to WordPress 7.1, backed by a runtime pass: the full suite against a real 7.1 install, plus probes confirming synthetic template objects serialize the new `WP_Block_Template::$date` field as `null` through REST and that the badge lands in the 7.1 auto-register bridge ([#34](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/34)).
- `readme.txt` contributors now include @tjcafferkey and @derintolu.

### Added

- `Test_Abilities_Registry` asserts all 19 `post-formats/*` abilities are present in `wp_get_abilities()` after init, that the expected names are unique and satisfy core's grammar, and that nothing registers under the namespace without being listed.
- Six integration tests guarding the two contracts from [#31](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/31)/[#32](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/32): slug-limited template queries never receive unrequested slugs, and the registered Format Badge supports must match `block.json` exactly ([#33](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/33)). Both proven to fail against the pre-fix code.

## [1.1.5] - 2026-07-10

> **Version renumbering.** WordPress.org never published the 1.2.x–2.3.0 releases (its listing continues from 1.1.4), so the public line resumes at 1.1.5. The 1.2.0–2.3.0 entries below record GitHub-only releases; everything in them ships to WordPress.org as part of 1.1.5.

### Changed

- Every one of the 52 block style variation colors now resolves through a `--pfbt-*` token contract: override token → theme palette preset → fixed default. Palette-mapped variations follow the active theme via dual slug chains (primary→accent-1, main→contrast, tertiary→base, …) so both Ollie-style and Twenty Twenty-Four/Five-style palettes work with zero configuration. Skeuomorphic materials (photo paper, aged card, device chrome, dark editor, lightbox overlay) are detached from palette presets so dark or brand-heavy palettes can't break the metaphor; solid accent fills that carry text chain to `contrast` rather than `accent-1`. The full token reference and mapped/fixed classification is documented in `docs/BLOCK-STYLE-VARIATIONS.md`.

### Fixed

- Post Kinds for IndieWeb integration, four gaps closed: (1) the active check ran before the `kind` taxonomy registered, so hooks never registered on PKIW-only installs — registration now defers to `init:12`; (2) `pfbt_auto_suggest_kind` / `pfbt_auto_suggest_format` default to enabled when the kind taxonomy exists, and the format→kind direction routes through `set_object_terms` on the `post_format` taxonomy (core has no `set_post_format` action); (3) `kind_format_map` now covers all 24 PKIW default kinds and `set_post_kind()` refuses unregistered slugs so a bad mapping can't create junk terms; (4) contentless registered dynamic blocks (what the Micropub builder writes for kind cards) count as meaningful first blocks, mapped to formats via the filterable `pfbt_kind_card_format_map`.

## [2.3.0] - 2026-07-03

### Added

- Block Bindings source (`post-formats/format-data`) for binding core block attributes to post format metadata
- Format Badge block (`post-formats/format-badge`) with Block Hooks auto-injection before post titles
- Seven bindable keys: `format_name`, `format_label`, `format_icon`, `has_format`, `char_count`, `media_url`, `quote_attribution`
- Interactivity API integration for Chat Log block with thread grouping and frontend interactivity
- `block_bindings` feature flag in `PFBT_Feature_Flags`
- SVG icon sets (`PFBT_Icon_Set`, `img/icon-sets/{slug}/format-icons.svg`) with a settings-page picker and `pfbt_icon_sets` / URL filters
- First runnable test suites: PHPUnit (254 tests, 9-job CI matrix), Playwright e2e, and axe accessibility specs

### Changed

- Automatic format detection re-enabled with apply-once semantics: applies once on first save from content, never overrides a manual or externally-set format
- Style-variation CSS and Interactivity view modules now load via a `render_block` filter attached at `init`, because block themes render template HTML before `enqueue_block_assets` and core's `style_handle` conditional loading never fires there

### Fixed

- Quote and Video format patterns emitted markup that fails core block validation ("unexpected or invalid content" recovery prompt)
- All 52 image/gallery/quote style variations rendered unstyled on block-theme front ends (registered, visible in the picker, but their CSS never enqueued)
- Format selection modal stacked on top of the WordPress welcome guide; it now defers until the guide is dismissed (`isFeatureActive` gating)
- Format Badge hooked block did not render (missing render wiring + dashicons on the front end)
- Feature flags could silently fail to store an "off" value (`update_option(false)` no-op)
- Format analyzer let Status/Aside outrank strong structural matches (structural score ≥60 now wins)
- Chat speaker labels failed to match across `</p>` boundaries without newlines

## [2.0.1] - 2026-04-30

### Added

- New filter `pfbt_format_badge_icon` lets themes replace the Format Badge's Dashicon span with their own icon markup (SVG, image, icon font). Default returns the existing dashicon. Theme example in `/docs/THEME-INTEGRATION.md`.
- Expanded block supports across the four plugin blocks:
  - `post-formats/format-badge`: `anchor`, `className`, `__experimentalBorder` (color/radius/width/style), `typography.lineHeight`, `typography.letterSpacing`
  - `post-formats/format-icon`: `anchor`, `className`, `align: [left, center, right]`, `color.background`, `__experimentalBorder`, `typography.lineHeight`
  - `post-formats-for-block-themes/post-format`: `anchor`, `className`, `align: [left, center, right, wide, full]`, `__experimentalBorder`
  - `chatlog/conversation`: was previously declared but unused at render — fixed (see below)

### Fixed

- **Chat Log block now honors its declared block supports.** The render callback hardcoded `<div class="chatlog">` without calling `get_block_wrapper_attributes()`, so the `align`, `className`, `color`, `spacing`, `typography`, and `border` supports declared in `block.json` never reached the DOM. Users who set the chat block to "Wide width" or "Full width" in the editor saw their setting ignored. Fixed by wrapping the rendered output in a `<div %s>` carrying the wrapper attributes.



## [2.0.0] - 2026-04-30

### Major release — format styling system

Twelve-session overhaul that establishes a hard contract between the plugin and consumer themes: **plugin owns layout, theme owns paint**. Every plugin reference to color or typography routes through `var(--pfbt-format-X-*, NEUTRAL)` tokens where NEUTRAL is `transparent` / `inherit` / `currentColor` / `none`. Themes that customize see their brand applied to the plugin's structural treatment; themes that don't customize see the format inherit normal theme styling — distinctive structure, no distinctive paint.

This is a **breaking change**. See the migration table at the bottom.

### Added

- **34 design tokens** (`--pfbt-format-X-*`) in a new `@layer pfbt-format-tokens` cascade layer covering: per-format bg/fg/accent/font for nine non-standard formats, plus extras for chat (row striping, speaker, meta, rule, highlight, link, code, avatar) and image (caption font).
- **Structural CSS** in the same layer: title-hiding for aside / status / quote (with `is-style-show-format-title` opt-back-in class), Format Icon slot, per-format containers, chat row striping, video 16:9 default, gallery photo-count badge slot, `.screen-reader-text` utility.
- **Format Icon block** (`post-formats/format-icon`) — manually-placed standalone icon block for use inside patterns and templates. Renders an SVG that inherits text color via `currentColor`. Standard-format posts render nothing (block bails). Three filters: `pfbt_format_icon_svg` (full short-circuit), `pfbt_format_icon_map` (slug→symbol-id), `pfbt_format_icon_sprite_url` (sprite location). One label filter: `pfbt_format_icon_label`.
- **9-symbol SVG sprite** at `/img/format-icons.svg` — one symbol per non-standard format. 24x24 viewBox, stroke-based icons that follow text color.
- **Three new body + post classes** via new class `PFBT_Format_Classes`:
  - `pfbt-format-{slug}` — plugin-namespaced parallel to WP core's `.format-{slug}`
  - `pfbt-format-titleless` — aside, status, quote (formats with hidden titles)
  - `has-post-format` — any non-standard format
  Filter: `pfbt_format_card_classes` lets themes append their own.
- **Two new block-bindings keys** in the `post-formats/format-data` source: `format_icon_svg` (full SVG markup) and `format_permalink_archive` (URL to format's taxonomy archive). Plus `link_url` for link-format posts (with 3-layer fallback: `_pfbt_link_url` meta → first Bookmark Card block URL → empty).
- **Twenty display patterns** registered under the `pfbt/` namespace — 10 formats × 2 variants (archive + single). Each pair shares one PHP base file via the new `pfbt_pattern_variant` variable. Visual DNA stays identical between variants; only content depth differs (Excerpt vs Content).
- **18 opt-in block templates** in `templates/v2/` — 9 single-post + 9 archive variants. Gated by the `pfbt_use_block_templates` option (default false) + matching filter. New Tools subpage at `Tools → Post Format Templates` for the toggle. When enabled, the plugin filters `template_hierarchy` to inject `single-post-{format}` and `archive-post-format-{format}` ahead of the generic slugs.
- **`_pfbt_link_url` post meta** registered via `register_post_meta` with `show_in_rest=true` — REST-editable external URL for link-format posts. Used by the link display pattern's post-title binding to render the title as an anchor to the external URL. Bookmark Card plugin fallback when meta is empty.
- **Three first-media helpers** for archive teaser composition: `pfbt_get_first_gallery()`, `pfbt_get_first_video()`, `pfbt_get_first_audio()`. Walk parsed blocks depth-first; return null when no match. Three filters extend the candidates: `pfbt_first_gallery_candidates`, `pfbt_first_video_candidates`, `pfbt_first_audio_candidates`.
- **Contract enforcement test** `tests/unit/test-no-color-leakage.php` scans every plugin CSS / SCSS / pattern / template file for forbidden color literals. Fails CI on any violation. Respects `@pfbt-allow-color brand-replica` markers for device-frame brand replicas (Slack, Discord, IRC, iPhone, macOS) where the literal color IS platform identity.
- **PFBT_Format_Classes coverage tests** in `tests/unit/test-format-classes.php` covering all nine formats, the title-less subset, non-post post types, and the filter-extension hook.
- **`/docs/DESIGN-TOKENS.md`** — exhaustive token reference with "What this paints" + "What happens if you don't set it" columns, structural class catalog, migration table.
- **`/docs/THEME-INTEGRATION.md`** — quick-start theme-integration guide covering token setting from `theme.json` or stylesheets, section style variations, opt-in template toggle, opt-out filters, migration from 1.x.
- **`/docs/HOOKS-REFERENCE.md`** — exhaustive list of every filter and action, with code examples and `@since` tags.

### Changed

- **Pattern slug namespace `pfpu/` → `pfbt/`** for all new display patterns. The pre-2.0 `pfpu/` synced reusable blocks (`wp_block` post type entries) remain in the database and are not deleted (would break user content that referenced them).
- **Chatlog block (`blocks/chatlog/style.scss` + `editor.scss`) tokenized** — 30+ raw hex values migrated to `--pfbt-format-chat-*` tokens. Five device-frame selectors (IRC, iPhone, macOS Desktop, Slack-app, Discord-app) keep their literal brand-replica colors with `@pfbt-allow-color brand-replica` markers documenting the contract exemption.
- **Plugin's `theme.json` palette emptied.** The 12 stock-Gutenberg `format-X-bg` / `format-X-border` palette entries (`#f0f0f1`, `#0073aa`, `#cccccc`) are removed. Themes own the palette in 2.0.
- **`PFBT_Format_Styles::add_format_body_classes()` is now a deprecated stub.** The `body_class` filter that called it is no longer registered. `PFBT_Format_Classes` is the single source of truth for body + post class additions.
- **`PFBT_Pattern_Manager` extended** with `register_v2_display_patterns()` on init priority 11 — registers each format's archive + single variants from `patterns/display/{format}.php` via a scope-isolating closure.

### Deprecated

- `--wp--preset--color--format-aside-bg` → use `--pfbt-format-aside-bg`
- `--wp--preset--color--format-aside-border` → use `--pfbt-format-aside-accent`
- `--wp--preset--color--format-status-bg` → use `--pfbt-format-status-bg`
- `--wp--preset--color--format-link-bg` → use `--pfbt-format-link-bg`
- `--wp--preset--color--format-link-border` → use `--pfbt-format-link-accent`
- `--wp--preset--color--format-quote-border` → use `--pfbt-format-quote-accent`
- `--wp--preset--color--format-quote-accent` → use `--pfbt-format-quote-accent`
- `--wp--preset--color--format-gallery-border` → use `--pfbt-format-gallery-accent`
- `--wp--preset--color--format-image-border` → removed; use the theme's normal `core/image` rules instead (no separate format-image accent)
- `--wp--preset--color--format-video-bg` → use `--pfbt-format-video-bg`
- `--wp--preset--color--format-audio-bg` → use `--pfbt-format-audio-bg`
- `--wp--preset--color--format-chat-bg` → use `--pfbt-format-chat-row-bg-odd` and/or `--pfbt-format-chat-row-bg-even` (split into row striping)

### Removed

- Stock Gutenberg color fallbacks in plugin CSS (`#f0f0f1`, `#0073aa`, `#cccccc`, `#f0f8ff`). Replaced with neutral `transparent` / `inherit` / `currentColor` / `none` fallbacks.
- The 12 plugin-contributed palette entries from `theme.json`. Themes that relied on them appearing in the WP color picker now define their own equivalents.
- `customTemplates` entries in plugin's `theme.json` referencing the legacy `single-format-*` template files (those files were never registered with WP and are superseded by the new opt-in `templates/v2/` set).
- The `body_class` filter registration in `PFBT_Format_Styles::init()`. `PFBT_Format_Classes` replaces it.
- The pattern-naming `pfpu/` namespace for new patterns (existing wp_block reusable blocks under that name remain in DB; new patterns register under `pfbt/`).

### Migration

Sites that did NOT customize tokens see no visible color change after upgrading. They saw stock Gutenberg colors before; they see the theme's normal post styling now. Most themes will look BETTER — formatting that previously fought brand identity now inherits it.

Sites that customized via the old `--wp--preset--color--format-*` token names need to rename to `--pfbt-format-*`. Full migration table in `/docs/THEME-INTEGRATION.md`.

Sites that referenced patterns by `pfpu/{format}` slug need to update to `pfbt/{format}-archive` or `pfbt/{format}-single` depending on context.

Sites that customized `format-styles.css` directly need to migrate to the new token system or use the `pfbt_enqueue_format_styles` filter to opt out and ship their own CSS.



## [1.2.5] - 2026-04-29

### Fixed

- **Root-cause fix for homepage / page / archive resolution rendering with `single.html` markup** on heavily-themed sites. `add_block_templates()` (registered on the `get_block_templates` filter) was running `array_unshift($single_template, $query_result)` on every `wp_template` query, which placed `single` at the front of the result array even for queries asking about other slugs (`front-page`, `page-home`, `page`, `singular`, `index`). The block-template renderer's first-match resolution then picked `single` for the front page, leaking post-title, author byline, related-posts, and reading-progress markup onto pages that had their own templates resolved correctly.
- The single-template injection is now scoped to queries that actually want it: empty `slug__in` (editor's full-template list), `slug__in` containing `single`, or `post_type === 'post'` (editor querying templates assignable to a post). For all other queries the result order is preserved.
- The `pfbt_register_format_templates` opt-out filter from 1.2.4 is still honored as a complete bypass; this fix narrows the failure mode for themes that haven't opted out.

## [1.2.4] - 2026-04-29

### Added

- New filter `pfbt_register_format_templates` (default `true`) lets themes opt out of the entire `add_block_templates()` body — the `single` injection, the "Default" pseudo-template, and the nine `single-format-*` registrations. Use:

  ```php
  add_filter( 'pfbt_register_format_templates', '__return_false' );
  ```

  Useful for themes that ship their own template hierarchy and don't want the plugin to interfere. Stop-gap for the underlying bug fixed properly in 1.2.5.

## [1.2.3] - 2026-04-29

### Added

- New filter `pfbt_enqueue_format_styles` (default `true`) lets themes opt out of enqueueing `styles/format-styles.css`. The plugin's stylesheet ships with stock WordPress fallback colors (`#0073aa`, `#f0f0f1`, `#cccccc`, etc.) that override branded child-theme palettes when both target the same `.format-X` body-class selectors. Use:

  ```php
  add_filter( 'pfbt_enqueue_format_styles', '__return_false' );
  ```

- New filter `pfbt_merge_format_palette` (default `true`) lets themes opt out of merging the plugin's `theme.json` palette additions (12 `format-X-bg` / `format-X-border` entries with stock Gutenberg defaults) into the resolved `theme.json`. Useful for themes whose palette is fully bespoke. Use:

  ```php
  add_filter( 'pfbt_merge_format_palette', '__return_false' );
  ```

## [1.2.2] - 2026-04-29

### Fixed

- Bumped version header so Git Updater detects an update on installs that pulled the v1.2.1 release before commit `8daf545` ("fix: add missing activitypub and post-kinds include files") landed. Those installs were missing `includes/activitypub/class-pfbt-activitypub-transformer.php` and `includes/post-kinds/class-pfbt-post-kinds-integration.php`, causing a fatal in `pfbt_include_files()` during `plugins_loaded`. No code changes — release marker only.

## [1.2.1] - 2026-01-15

### Fixed

- Plugin no longer wholesale-replaces the host theme's `theme.json` data when merging format colors. The merge is now additive: theme palette, gradients, styles, custom templates, and template parts are preserved alongside the plugin's contributions. Resolves an issue where activating this plugin would strip the active theme's brand palette from the Site Editor color picker.
- Bumped plugin `theme.json` schema from version 2 to version 3 for forward compatibility with WordPress 6.6+.

## [1.2.0] - 2025-12-20

### Added

- WordPress Abilities API integration (requires WordPress 6.9+)
- Six core abilities for machine-readable post format operations (`list_formats`, `get_format_template`, `validate_format`, `set_post_format`, `get_post_format`, `detect_format`)
- Five IndieWeb abilities for microformats2, POSSE, and webmentions (`mf2_markup`, `mf2_validate`, `posse_prepare`, `posse_targets`, `webmention_context`)
- Four MCP abilities for AI-powered format suggestions (`suggest_format`, `analyze_content`, `validate_format_content`, `get_format_signals`)
- Feature flags system for optional integrations (IndieWeb, MCP, ActivityPub)
- Microformats2 markup generation with format-specific classes (h-entry, p-note, h-cite, u-photo)
- POSSE content preparation for Twitter/X, Mastodon, Bluesky, Threads, LinkedIn, Tumblr
- Webmention context mapping for format-specific interaction types
- `pfbt_abilities_registered` action for extending abilities
- `PFBT_Feature_Flags` class for managing optional feature toggles
- `PFBT_Abilities_Manager` class for Abilities API registration
- `PFBT_Core_Abilities`, `PFBT_IndieWeb_Abilities`, `PFBT_MCP_Abilities` classes
- `PFBT_Format_Analyzer`, `PFBT_Format_Mf2`, `PFBT_Posse_Transformer`, `PFBT_Webmention_Context` classes
- Unit tests for all abilities, IndieWeb, and MCP classes

### Changed

- Minimum WordPress version increased to 6.9 (for Abilities API support)

## [1.1.4] - 2025-12-19

### Fixed

- Critical issue where plugin's theme.json was overriding theme layout settings (contentSize, wideSize), causing blank templates
- Plugin no longer overrides theme spacing settings (spacingSizes)
- Removed appearanceTools setting that could conflict with theme settings

### Changed

- Simplified theme.json to only include format-specific color palette additions
- Plugin now respects all theme layout and spacing settings

## [1.1.3] - 2025-12-18

### Added

- Settings link on Plugins page that links to Post Format Repair tool
- Revision limiter for wp_block post type (limits to 3 revisions to prevent database bloat)
- Asset file for Post Format Block script dependencies

### Changed

- Simplified all format patterns by removing unnecessary wrapper Group blocks
- Status pattern now uses single paragraph with `status-paragraph` class
- Aside pattern now uses single paragraph (no wrapper)
- All other format patterns now use primary block + paragraph structure
- Pattern Manager now uses transient-based caching to avoid unnecessary database operations
- Pattern registration skipped entirely on front-end for better performance
- Pattern updates only occur when content has actually changed

### Fixed

- **Critical:** Performance issue with revision queries on sites with many synced patterns
- Duplicate pattern insertion when selecting format from modal (patterns were being inserted twice)
- Status format character counter appearing twice in editor
- Aside format icon not displaying in Posts admin list (changed from `dashicons-aside` to `dashicons-format-aside`)
- JavaScript error "Cannot read properties of undefined (reading 'postCategories')" in block editor
- Pattern transient cleared on plugin deactivation to ensure fresh patterns on reactivation

### Security

- Added `domReady` wrapper for Post Format Block to prevent race conditions
- Added null check with fallback icon for safer script initialization

## [1.1.2] - 2025-12-11

### Added

- "Default" template option in template chooser that explicitly clears template assignment
- Comprehensive logging system for tracking template assignment and REST API behavior

### Changed

- Simplified editor UI by removing duplicate "Post Format" dropdown from sidebar
- Status format character counter moved from sidebar panel to editor notice
- Format selection modal now shows "Standard (Single Template)" with descriptive text
- "Single" template from theme now properly appears in template chooser
- REST API now correctly returns 'default' template value when no template is assigned

### Fixed

- Standard format posts no longer incorrectly show format templates
- Template chooser modal now displays all available templates including theme's "Single" template
- Editor now properly reflects actual database state for template assignments

## [1.1.1] - 2025-12-09

### Fixed

- Critical issue where format templates were appearing in Template dropdown and hiding theme templates

## [1.1.0] - 2025-12-08

### Added

- Post Format Block - Display block for showing post formats on frontend
- Post format column in Posts admin list with clickable filtering
- Screen Options toggle for post format column visibility
- Post format taxonomy display in all 9 format templates
- Sortable post format column in admin list
- Dashicons for each post format in admin column
- Comprehensive test suite with 15 validation categories
- PHPCS, PHPStan, and PHPUnit configuration files
- Security scanning (SAST) and vulnerability checking
- PHP compatibility checks (7.4 - 8.4)
- Accessibility testing infrastructure
- Complete testing documentation

### Changed

- Template assignment system now uses slug-only format
- All 9 format templates now display categories, tags, and post format
- Post format taxonomy now available in REST API
- Post format support now properly merges with theme's existing format support
- Variable naming to follow WordPress coding standards
- Output escaping in admin columns for security compliance
- File naming (removed spaces from image filenames)

### Fixed

- Template assignment dropdown showing "Aside Format" for all post types
- Post format support conflicting with theme-defined formats
- Duplicate post format registration from Chat Log block
- Template storage format causing UI mismatch in editor sidebar
- Plugin check errors for WordPress.org submission compliance

### Removed

- All debug error_log() statements from production code
- Development files, test scripts, and backup files

## [1.0.0] - 2025-01-02

### Added

- Initial release
- Support for all 9 WordPress post formats (aside, gallery, link, image, quote, status, video, audio, chat)
- Format-specific block patterns with auto-insertion
- Auto-detection of post format based on content
- Chat Log block for chat post format
- Format-specific single post templates
- Post Format Repair tool for bulk template assignment
- Format switcher in block editor sidebar
- Media player integration for audio/video formats
- Format-specific styling using theme.json custom properties
- Block locking for format patterns
- Format validation and content detection
- Accessibility features (ARIA labels, keyboard navigation, semantic HTML)
- Full internationalization support
- RTL language support

### Requirements

- WordPress 6.9 or higher
- Block theme (Classic themes not supported)
- PHP 7.4 or higher

[Unreleased]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.1.4...v1.2.0
[1.1.4]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.1.3...v1.1.4
[1.1.3]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.1.2...v1.1.3
[1.1.2]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.1.1...v1.1.2
[1.1.1]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/courtneyr-dev/post-formats-for-block-themes/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/courtneyr-dev/post-formats-for-block-themes/releases/tag/v1.0.0
