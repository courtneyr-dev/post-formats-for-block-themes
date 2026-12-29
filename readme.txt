=== Post Formats for Block Themes ===
Contributors: courane01, tjcafferkey, derintolu
Donate link: https://github.com/sponsors/courtneyr-dev
Tags: post-formats, block-theme, patterns, block-editor, chat-log
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Pick a post format and start with its matching pattern in any block theme. Includes a Chat Log block for Slack, Discord, and Teams transcripts.

== Description ==

Choose **Chat** when you start a post (1). WordPress inserts a **Chat Log** block. Paste a conversation you have permission to share, then preview the names, initials and times (2, 3). For a quick test, use a made-up exchange between two speakers.

You can also start with a quote, a gallery, a status update or any of the other WordPress post formats. Each format provides a starting pattern you can edit. You’ll need a block theme. On a classic theme, the plugin shows a notice and deactivates itself.

[Read the Post Formats for Block Themes guide](https://courtneyr-dev.github.io/post-formats-for-block-themes/) or [follow the Chat Log example](https://courtneyr-dev.github.io/post-formats-for-block-themes/common-tasks/#publish-a-chat-transcript).

### Choose a format

**10 Format-Specific Block Patterns**

Each WordPress post format gets a block pattern for its content type. Choosing a format inserts its pattern into the post, and you can edit every block in it:

- **Standard** – Traditional blog post with full title, featured image, and content blocks
- **Aside** – Short note or update displayed in a styled bubble container without title requirement
- **Status** – Short status update with a 280-character soft limit and a live counter
- **Link** – Link sharing with automatic [Bookmark Card](https://wordpress.org/plugins/bookmark-card/) integration when available, with graceful fallback to standard linked paragraphs
- **Gallery** – Photo gallery starting with a Gallery block for image collections
- **Image** – Single image post with prominent image display and caption support
- **Quote** – Quotation or citation using the Quote block
- **Video** – Video content using native video blocks or popular embed services. Adds layout styles for [Able Player](https://wordpress.org/plugins/ableplayer/) when it's active.
- **Audio** – Audio file or podcast embed with native player styling. Adds layout styles for the [Podlove Podcasting Plugin](https://wordpress.org/plugins/podlove-podcasting-plugin-for-wordpress/) player and [Able Player](https://wordpress.org/plugins/ableplayer/) when either is active.
- **Chat** – Conversation transcript using the integrated Chat Log block

**Integrated Chat Log Block**

**No separate plugin needed!** Post Formats for Block Themes includes a full-featured Chat Log block for displaying conversation transcripts. Perfect for interviews, customer support examples, team discussions, or any dialogue format.

Supported platforms: Slack, Discord, Microsoft Teams, WhatsApp, Telegram, Signal, and generic chat transcripts. Additional text format support: SRT subtitles, VTT captions, and plain text exports from any chat application.

Chat Log uses participants’ initials for avatars. Choose bubbles, IRC, transcript or timeline, then set the timestamp format, thread display, participant list and device frame. The block supports right-to-left text.

**Automatic Format Detection**

The first block can set the format on the first save. Gallery, Image, Video, Audio, Quote, Chat Log and Bookmark Card map to their formats. An Aside or Status paragraph needs its pattern’s class. A Pullquote doesn’t count as a Quote. The plugin keeps a format you choose yourself.

**Format Selection Modal**

When creating a new post, a visual format selection modal appears with all 10 formats displayed as cards showing an icon, name, and description. It's built on the WordPress Modal component and announces your choice to screen readers.

**Change Format Mid-Edit**

Use the Format row in the post sidebar (WordPress core's control). Picking a new format inserts that format's pattern at the top of the post and keeps your existing blocks. If the post is empty, the pattern replaces the empty block.

**Status Format Validation**

The Status format shows a live "N characters remaining" counter with a 280-character soft limit, warning and over-limit styling, and screen reader announcements. It never blocks publishing.

**Post Format Repair Tool**

The repair tool (Tools → Post Format Repair) scans your posts when you open it and lists posts whose format doesn't match their first block. Use "Apply All Suggestions" or the per-row "Apply". Dry run is on by default, and each change saves a revision first. Useful when migrating from classic themes.

**Theme-Agnostic Styling**

Format styles use `--pfbt-*` CSS custom properties that resolve through your theme.json, so they follow your theme's colors, typography, and spacing and work with Global Styles.

**Also Included**

* Settings → Post Formats picks the icon set for the Format Icon block.
* A theme can [opt in to format templates](https://courtneyr-dev.github.io/post-formats-for-block-themes/theme-integration/#templates--opt-in-to-plugin-defaults-or-ship-your-own). The plugin leaves your theme’s templates in place by default.
* The Format Badge and Format Icon blocks show a post's format. Block Hooks can place the badge before the post title.
* Opt-in block style variations for Image, Gallery, and Quote blocks. Both feature flags (`image_gallery_styles`, `quote_styles`) are off by default.
* Query Loop variations "Format archive: Quote", "Link" and "Status" list one format's posts on any page or template.
* Abilities API support, including read abilities for MCP clients on WordPress 6.9+ (see the 1.1.10 changelog).

### Change a format

In the **Post** sidebar, open **Format** and choose another format (9). The new pattern appears above your existing blocks. Preview the post to decide which blocks to keep.

### Try a quote

Choose **Quote**, enter the quotation and add its source in the citation field (4). Check the preview. If your theme shows the Format Badge, it can appear above the title (8).

### Paste a chat

1. Start a Chat post or add the **Chat Log** block to a draft.
2. Paste the conversation. For Teams, open the downloaded `.vtt` transcript and copy its text.
3. Check the platform. If detection picked the wrong one, select it under **Display Settings**.
4. Choose the display style and timestamp format. Preview the post to check speakers, times and thread replies before you share it.

You can collapse threaded replies. The parser skips reaction counts and reply indicators in the pasted text.

### Detect a format on the first save

Start a post without choosing a format. Insert a Gallery, Video or Quote block first and save the draft. Check **Format** in the sidebar. A Pullquote doesn’t trigger the Quote format. Detection runs once for each post.

= How to Repair Mismatched Formats =

Fix format assignments across your entire site:

1. Navigate to Tools → Post Format Repair
2. The page scans your posts on load
3. Review the Detected Mismatches table
4. Leave "Dry run" checked to preview, or uncheck it to apply
5. Click "Apply All Suggestions", or "Apply" on one row
6. Verify the changes

Common scenarios: migrating from classic themes, imported content, incorrect manual assignments, exploring your format distribution. The repair tool saves a revision before each change and edits the post's format, not its content. (The separate Template Assignments section on that screen lists posts that still point at one of this plugin's format templates from before 1.2.0. With format templates off, the plugin writes nothing on its own; the section clears such an assignment only when you click Fix, and only when it doesn't render. With format templates on, it assigns each format post its format template instead. It never changes a template from your theme, the Site Editor or another plugin, even one named single-format-*, or a template an author chose for a post. After a theme switch, a single-format-* template the previous theme supplied can be listed, because the new theme doesn't supply it.)

= Migrating from Classic Theme Post Formats =

Preserve post format styling when switching to block themes:

**Before Migration:**
1. Install plugin on classic theme site
2. Leave classic theme active
3. Open the repair tool (dry run stays on, so nothing is applied)
4. Review the mismatches

**During Migration:**
1. Switch to block theme
2. Activate Post Formats for Block Themes
3. Visit Tools → Post Format Repair
4. The page scans your posts on load
5. Review the mismatches
6. Uncheck Dry run, then click Apply All Suggestions

**After Migration:**
1. Check frontend display
2. Customize styling in theme.json
3. Create new posts with format patterns
4. Optional: update old posts to use patterns

What transfers: format assignments, post content, featured images, post meta. What changes: theme template styling becomes pattern styling, classic PHP templates become block templates. Tips: test on staging first, take database backup, check one post per format, customize theme.json colors, use patterns for new content.

### Check your theme

Open **Appearance → Editor** to see your block theme’s templates. To change the layout of one format, [read the theme integration guide](https://courtneyr-dev.github.io/post-formats-for-block-themes/theme-integration/). Developers can [look up format, detection and style hooks](https://courtneyr-dev.github.io/post-formats-for-block-themes/hooks-reference/).

*Testing on a disposable site:* Use the [WordPress post format test cases](https://github.com/courtneyr-dev/indieweb-test-data/tree/main/cases/post-formats) to import synthetic examples.

== Installation ==

You’ll need WordPress 6.9 or later, PHP 8.2 or later, a block theme and JavaScript in your browser.

1. Open **Plugins → Add Plugin** and search for **Post Formats for Block Themes**. If you have the plugin ZIP, choose **Upload Plugin** and select it.
2. Select **Install Now**, then **Activate**.
3. Start a draft. Choose a format (1), add some content and preview the result.
4. To review older posts, open **Tools → Post Format Repair**. Leave **Dry run** checked while you review the suggestions (6).

== Frequently Asked Questions ==

= Does this work with classic themes? =

No, this plugin requires block themes with Full Site Editing. Classic themes use PHP templates incompatible with block patterns. This plugin requires block theme with theme.json, block templates in templates/ folder, and WordPress 6.9+. Consider migrating to a modern block theme like Twenty Twenty-Five.

= Will this work with my existing posts? =

Open **Tools → Post Format Repair**. Review the suggestions with **Dry run** checked. Applying a suggestion saves a revision and changes the assigned format. Your post text stays the same.

= What happens if I deactivate or delete the plugin? =

Deactivating the plugin keeps your posts and format choices in the database. WordPress still recognizes the core blocks in your patterns. The editor marks Chat Log as unsupported until you reactivate the plugin.

Deleting the plugin also removes its settings and its record of detected and repaired formats. It keeps your posts, their formats and templates, the links you typed for Link posts, and the synced patterns.

= Can I customize the format patterns? =

Yes, multiple ways:
- Use filters in functions.php to modify pattern HTML
- Register custom patterns to override defaults
- Edit the blocks after insertion
- Use Global Styles to change colors, typography, spacing

= Does the Status format prevent publishing over 280 characters? =

No, 280-character limit is a soft suggestion, not a hard block. Shows real-time counter, visual warning when approaching limit, accessibility announcements, but you CAN publish longer status updates if needed.

= What is the Bookmark Card integration? =

Link format checks if the [Bookmark Card plugin](https://wordpress.org/plugins/bookmark-card/) is installed. If active, uses bookmark-card blocks with rich previews, images, descriptions, automatic metadata fetching. If not installed, uses standard linked paragraphs. Both work perfectly—integration just enhances experience.

= Does this work with podcasting plugins? =

Partly. If the [Podlove Podcasting Plugin for WordPress](https://wordpress.org/plugins/podlove-podcasting-plugin-for-wordpress/) is active, the plugin adds styles so its web player fits the Audio format layout. It doesn't read Podlove's podcast metadata. The patterns themselves use WordPress core audio blocks.

= What about accessible media players? =

When [Able Player](https://wordpress.org/plugins/ableplayer/) is active, the plugin adds styles so its player fits the Video and Audio format layouts. The patterns themselves use WordPress core media blocks.

= How do I use the Chat format? =

**You don't need a separate plugin!** Post Formats for Block Themes includes integrated Chat Log block (chatlog/conversation). Chat format works out of the box, no additional plugins required. Just select Chat format and paste conversation transcripts from Slack, Discord, Teams, WhatsApp, Signal, or Telegram.

= Does the Chat format work with the RSS Chat plugin? =

Yes, and it is worth knowing what that means before running both. [RSS Chat](https://github.com/pfefferle/wordpress-rss-chat) publishes posts to the rss.chat network, and it decides what to send by looking for the core **chat** post format. Once RSS Chat is connected, a post you format as Chat here is also syndicated there.

Two things follow from that. Do not set the Chat format on a post just to get it syndicated, because this plugin will badge and style it as a conversation transcript, which is what the format is for. And if you leave format auto-detection on, a post that opens with a Chat Log block is given the Chat format for you, so it would be syndicated without anyone choosing that — set the format by hand on those posts, or turn detection off, if that matters to you.

Whether RSS Chat could route on something other than the post format is open upstream: [issue #6](https://github.com/pfefferle/wordpress-rss-chat/issues/6). RSS Chat is distributed on GitHub, not WordPress.org.

= Can I change formats after creating a post? =

Yes. Open the post, select the Format row in the Post tab of the sidebar, and pick a format. The new format's pattern is inserted at the top of the post and your existing blocks stay.

= How does auto-detection know when NOT to change my format? =

Detection applies once, on a post's first save, and only when you haven't chosen a format. After that it never reclassifies the post, so a format you change later stays. It also runs on posts created programmatically, such as through Micropub or WP-CLI.

== Screenshots ==

1. Choose Post Format shows the ten choices for a new post.
2. Chat Log in the editor with a pasted conversation.
3. The published conversation shows participants’ initials, names and timestamps.
4. A Quote post in the editor with text and a citation.
5. A Status post with the remaining character count.
6. Post Format Repair lists potential mismatches for a dry run.
7. A Gallery post with six images in the editor.
8. A Format Badge appears above the title of a published Quote post.
9. The Format menu in the Post sidebar with Gallery selected.

== Changelog ==

### 1.3.0

* **Missing chat lines.** Chat Log keeps short second lines and lines that start with an emoji shortcode or `+1`. Updating restores those lines in published chats without another save.
* **Discord and Teams transcripts.** [Paste a chat transcript](https://courtneyr-dev.github.io/post-formats-for-block-themes/common-tasks/#publish-a-chat-transcript) from Discord or a Teams `.vtt` export. Chat Log reads caption times without hours and keeps AM or PM on a separate line.
* **Your pattern edits.** Changes to a synced pattern’s content, name or category survive updates and reactivation. Unedited patterns still receive updates.
* **Block search.** Look for Post Format in the inserter. The old label was Formats.
* **Editor feedback.** Settings → Post Formats shows one save confirmation. The Repair Tool and Site Editor use translated names. Each Chat Log region has a name that screen readers can announce.
* **Plugin removal.** Deleting the plugin clears settings and working notes on every site in the network. Your posts, formats, typed links and synced patterns stay in place.
* **REST clients.** Use GET for the [ten read-only abilities](https://github.com/courtneyr-dev/post-formats-for-block-themes/blob/main/CHANGELOG.md#130---2026-12-28). POST returns HTTP 405. If you can’t read or edit a post, HTTP 403 now carries the code `rest_ability_cannot_execute`.

### 1.2.0

* **Theme templates.** Your theme controls single posts by default, including posts with a saved format template. [Opt in to the nine format templates](https://courtneyr-dev.github.io/post-formats-for-block-themes/theme-integration/#templates--opt-in-to-plugin-defaults-or-ship-your-own) with `pfbt_register_format_templates` to restore the Default option and automatic assignment on save.
* **Quote blocks.** Choose Side rule (plugin) for a 4-pixel line in the quote’s text color at the start of the line. Plain quotes keep your theme’s style.
* **Related plugins.** You can choose who controls the format for Daymark Marks. The guide also covers Games Collector compatibility.
* **Compatibility.** Tested with WordPress 7.2.

### 1.1.12

* **Thread controls.** Chat Log "Thread replies" buttons expand and collapse threads again. The block's script now loads as a script module, and the thread state renders on the server. The old fallback script (`view.js`) is removed. WordPress 6.9 is the minimum.
* **Collapsed replies.** Collapsed Chat Log threads stay readable in feeds and without JavaScript, then collapse once the page loads.
* **Chat labels.** The Chat format card and Chat Log block no longer [list DOC, HTML or RTF as supported formats](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues/51). Paste your transcript as text. The editor remembers WebVTT, SubRip and plain-text choices and uses the plugin’s translations.
* **Discord timestamps.** Discord frame timestamps use the higher-contrast color from 1.1.8, which the compiled stylesheet had missed. The thread button meets the 24px target size.
* **Query Loop.** Three Query Loop variations, "Format archive: Quote", "Format archive: Link" and "Format archive: Status", for listing one format's posts on any page or template. Each post shows its own date.
* **Theme testing.** A CI job loads Post Kinds for IndieWeb with this plugin and checks that the `post-formats/format-data` block bindings source has one owner.

### 1.1.11

* **Readme and screenshots.** Five new images show how the editor works. The guide now covers settings, format templates, Format Badge, Format Icon and block styles.
* **Corrected instructions.** Updated the steps for automatic detection and repair, plus notes on Podlove and Able Player. Removed references to a custom sidebar, locked blocks, a Scan All Posts button and a Pullquote pattern.

### 1.1.10

* **Read access.** Fourteen read abilities (list-formats, get-post-format, suggest-format, mf2-markup and others) are now available to MCP clients through the MCP Adapter's default server.
* **Editing permissions.** The switch-format and repair-formats abilities are no longer exposed over MCP. They still work through the REST API and PHP with the same permission checks.
* **Ability names.** `detect-format` and `get-format-stats` are annotated as read-only.

### 1.1.9

* **Slideshow controls.** The Lightbox Slideshow gallery variation's dialog now fills the screen. Since 1.1.8 it opened as a small box in the top-left corner, because a native dialog keeps the browser's fit-content width. The page behind it is dimmed again.
* **Closed dialog.** A closed Lightbox Slideshow dialog no longer stays painted on the page after the first open and close.

### 1.1.8

* **Gallery slideshow.** With `image_gallery_styles` on, each image in a Lightbox Slideshow has a button. Tab stays inside the open dialog. Escape closes it and returns focus to the button.
* **Text size.** Removed the hardcoded large font size from the Status format pattern's paragraph. Size now comes from a theme-paintable `--pfbt-format-status-font-size` CSS custom property.
* **Format patterns.** Removed leftover empty placeholder paragraphs from the Aside, Audio, Chat, Gallery, Image, Link, Quote, Standard, and Video format patterns, and added a front-end-only filter that strips any future empty paragraph so it never reaches visitors or screen readers as a blank line.
* **Link fallback.** The Link format's fallback markup no longer includes an empty, non-functional anchor element.
* **Title display.** Aside, Quote, and Status (title-less formats) now include a visually-hidden heading so every post has a real `h1`/`h2` for screen readers and document outline.
* **Discord frame.** Chat Log block's Discord device-frame timestamp color now meets WCAG AA contrast (was 2.54:1, now roughly 6:1), and its container's ARIA role changed from `log` to `region`.
* **Status posts.** The Status archive/single author avatar is now marked decorative for screen readers, since the adjacent author name link already conveys the same information.
* **Gallery filters.** The Filter Tags gallery variation's chip bar role changed from `toolbar` to `group`, matching its actual (non-roving) keyboard behavior.
* **Escape key.** Pressing Escape now dismisses an open Lookbook Hotspots popover.
* **Before and After.** Pairing images in the Before/After Pairs gallery variation no longer drops a caption's text from the DOM.

### 1.1.7

* **Post permissions.** `post-formats/mf2-markup`, `post-formats/mf2-validate`, `post-formats/posse-prepare` and `post-formats/get-post-format` now check whether you can read or edit the requested post. A sitewide role alone used to allow access to private posts or another author’s draft.
* **Permission errors.** These four abilities return `pfbt_not_found` for missing or invalid posts, replacing `invalid_post`. They return `pfbt_forbidden` when you lack permission.
* **Password-protected posts.** The same four abilities require permission to edit the post. Previously, a signed-in reader could retrieve the content through `mf2-markup` without the post password.
* **Format statistics.** `post-formats/get-format-signals` had its permission callback set to always allow. It now requires the `read` capability like the plugin's other abilities.
* **Removed nonce.** Removed an unused editor nonce that was generated on every editor load, localized to JavaScript, and never verified or consumed anywhere.
* **Pattern reactivation.** Deactivating and reactivating the plugin now restores a synced pattern you hand-deleted, the same as it did in 1.1.6. Deactivation clears the stored plugin version, so the next visit to wp-admin after reactivation re-registers any pattern that's missing.
* **Synced patterns.** Version 1.1.7 replaces edits to the ten built-in patterns once, on the first visit to the dashboard after an update. The previous weekly reset is gone. Later edits stay in place until another plugin update.
* **Pattern registration.** The plugin records the version after creating the patterns. The deprecated `pfbt_register_patterns()` wrapper checks that `PFBT_Pattern_Manager` exists before it runs.

### 1.1.6

* **Missing format icons.** The plugin ZIP now includes the missing images, so readers see format icons in place of empty boxes. Props to [@derintolu for the icon report](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues/24) and [the packaging fix](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/25). [Choose an icon style](https://courtneyr-dev.github.io/post-formats-for-block-themes/common-tasks/#change-the-format-icon-style).
* **ActivityPub warnings.** The integration accepts a post ID as well as a post object. Props to [@derintolu for reporting the PHP warnings](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues/26) and [fixing the callbacks](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/27).
* **Activation.** The ZIP includes the files the plugin needs to start.
* **Default template.** Creating a post no longer triggers an undefined array key warning. The Default option stays in the template picker without loading a blank template in the Site Editor. Props to [@tjcafferkey for the template fix](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/31).
* **Format Badge.** WordPress 7.0 and later recognize this block in the editor without JavaScript. Props to [@tjcafferkey for diagnosing and fixing registration](https://github.com/courtneyr-dev/post-formats-for-block-themes/pull/32).
* **Developer tools.** The `get-format-stats` ability declares its MCP resource URI. Tests cover template queries, Format Badge support and registration of the abilities.
* **Compatibility.** Tested with WordPress 7.1.

### 1.1.5

* **Directory numbering.** This release collects the GitHub-only 1.2.x and 2.x changes since the directory’s 1.1.4. [Read the full release history](https://github.com/courtneyr-dev/post-formats-for-block-themes/blob/main/CHANGELOG.md).
* **Theme styling.** The plugin sets the layout and your theme supplies the colors. If you changed `--wp--preset--color--format-*` values, rename those properties to `--pfbt-format-*`. The default appearance stays the same.
* **Format blocks.** Format Badge and Format Icon blocks, a Block Bindings source (`post-formats/format-data`), SVG icon sets with a settings-page picker, and Chat Log front-end interactivity with thread grouping.
* **Block styles.** Choose from 52 variations (16 image, 20 gallery and 16 quote or pullquote) behind the `image_gallery_styles` and `quote_styles` feature flags (default off). All variation colors resolve through the token contract, so palette-mapped styles follow the active theme automatically.
* **Templates and patterns.** 20 display patterns and 18 opt-in block templates covering all nine non-standard formats, plus the Tools → Post Format Repair screen.
* **WordPress abilities.** WordPress Abilities API integration with core, IndieWeb (microformats2, POSSE, webmention), and AI format-suggestion abilities, all behind feature flags.
* **Automatic detection.** The first save sets a format from the content. It leaves your manual choice in place.
* **Requirements.** Requires WordPress 6.9 or newer. Tested up to 7.0.
* **Template selection.** Template registration no longer leaks single-post markup onto the homepage, pages, or archives on heavily-themed sites.
* **Theme settings.** The `theme.json` merging is additive. The active theme's palette, gradients, and templates are preserved.
* **Post Kinds.** Post Kinds for IndieWeb integration registers after the kind taxonomy exists and maps all 24 default kinds.
* **Style loading.** Style variation CSS loads on block-theme front ends. Quote and Video patterns no longer trigger the editor recovery prompt. Debug logging is gated behind WP_DEBUG.

### 1.1.4 (December 19, 2025)

* **Blank templates.** Your theme keeps its content width, wide width and spacing presets. The plugin removed the conflicting `appearanceTools` setting and now limits its `theme.json` additions to format colors.

### 1.1.3 (December 18, 2025)

* **Pattern performance.** The plugin caches pattern registration, skips it on public pages and updates a pattern only when the content changes. This release limited synced patterns to three revisions and cleared the cache on deactivation.
* **Editor fixes.** Choosing a format inserts one pattern. Status posts show one character counter. The Aside icon appears in the Posts list, and the Settings link opens Post Format Repair.
* **Simpler patterns.** Status and Aside start with a paragraph. Other patterns use a primary block and a paragraph without a surrounding Group.
* **Post Format block.** The script waits for the editor, checks for an icon and declares its dependencies. This prevents an error during startup.

### 1.1.2 (December 11, 2025)

* **Template choices.** The Default option clears an assignment. The picker lists the theme’s Single template, shows the saved selection and uses the correct template for Standard posts.
* **Editor controls.** Removed a second format selector. The Status character count moved into an editor notice.
* **Developer tools.** Added template assignment logging and a `rest_prepare_post` filter so the REST response reflects the saved template, including the default.

### 1.1.1 (December 9, 2025)

* **Template picker.** Your theme’s templates stay visible. WordPress can apply a format template without listing it as a separate choice. Since 1.2.0, [your theme opts in to format templates](https://courtneyr-dev.github.io/post-formats-for-block-themes/common-tasks/#enable-the-plugins-block-templates).

### 1.1.0 (December 8, 2025)

* **Post Format block.** Show the format on a published post. All nine format templates display categories, tags and the format.
* **Posts list.** Sort and filter posts by format. The new column uses an icon for each format. You can hide the column in Screen Options.
* **Theme support.** The plugin combines its formats with the theme’s choices and avoids registering Chat twice. Saving template slugs keeps the selected name in sync with the editor.
* **REST API.** The block editor can read the post format taxonomy.
* **Packaging and tests.** Removed debug logging and development files, escaped the admin columns and corrected Plugin Check findings. Added PHP compatibility checks, accessibility tests and setup instructions for PHPCS, PHPStan and PHPUnit.

### 1.0.0

* **Ten post formats.** Choose a format when you start a post. Each choice opens a matching pattern. The plugin checks for a block theme during activation.
* **Detection and repair.** Automatic detection checks the first block on save. Tools → Post Format Repair helps you review existing posts.
* **Status posts.** A counter tracks the 280-character limit.
* **Chat Log.** Paste conversations from Slack, Discord, Teams, Telegram, WhatsApp or Signal. Display them as bubbles, IRC, a transcript or a timeline.
* **Link posts.** The Link format works with Bookmark Card and has a fallback when that plugin is inactive.
* **Editor access.** The controls support keyboard navigation, screen reader announcements, translations and right-to-left text. The styles use theme properties.
* **Filters and actions.** The initial hooks include `pfbt_registered_formats`, `pfbt_detected_format`, `pfbt_pattern_content`, `pfbt_format_detected`, `pfbt_format_repaired` and `pfbt_format_changed`.

### Community reports

Props to [Cyrille Sanson for reporting blank pages with Twenty Twenty-Five](https://wordpress.org/support/topic/activation-leads-to-no-more-display-of-pages/) and [Peter Müller for confirming the symptom](https://wordpress.org/support/topic/activation-leads-to-no-more-display-of-pages/#post-18786996).

== Upgrade Notice ==

= 1.3.0 =
Recommended if you use the Chat Log block: it stops dropping lines from short messages, and published chats show them after you update. Synced patterns you edited are kept. If you call the plugin's abilities over REST, read-only ones now need GET.

= 1.2.0 =
Format posts now use your theme's single template instead of the plugin's format templates. To keep them, add `add_filter( 'pfbt_register_format_templates', '__return_true' );` to your theme.

= 1.1.12 =
Recommended if you use the Chat Log block's thread replies: the toggle works again. Adds Query Loop presets for Quote, Link and Status archives.

= 1.1.10 =
MCP clients get the read abilities, and lose access to the two abilities that change posts' formats.

= 1.1.9 =
Recommended if you use the Lightbox Slideshow gallery style: the slideshow fills the screen again and disappears when closed.

= 1.1.7 =
Required if you use the Abilities API or MCP: fixes gaps that let a lower-privileged user read another user's private or password-protected post, or act on another user's draft. A hand-edited synced format pattern is overwritten once on this upgrade.

= 1.1.6 =
Recommended for all users: restores missing format icons in packaged installs, fixes an activation fatal in the zip build and editor warnings when creating posts, and registers the Format Badge in the editor on WordPress 7.0+. Tested up to WordPress 7.1.

= 1.1.5 =
Large consolidated update (the 1.2.x/2.x GitHub lines folded into one release). Breaking only for customized sites: rename `--wp--preset--color--format-*` token overrides to `--pfbt-format-*`. Uncustomized sites upgrade with no visible change.

= 1.1.4 =
Critical fix: Resolves issue where plugin's theme.json was overriding theme layout settings and causing blank templates. All users should upgrade immediately.

= 1.1.3 =
Critical performance fix: Resolves database performance issue with revision queries. Also fixes duplicate pattern insertion, character counter appearing twice, and JavaScript errors. Simplified patterns for cleaner editing. All users should upgrade.

= 1.1.2 =
Editor UI improvements: Simplified format selection, better template chooser, fixed standard posts incorrectly showing format templates.

= 1.1.1 =
Critical fix: Format templates no longer appear in Template dropdown, fixing template selection issues.

= 1.1.0 =
Major update: Adds Post Format Block for frontend display, post format admin column with filtering, template improvements with category/tag/format display, and critical bug fixes for template assignment. All users should upgrade.

= 1.0.0 =
Initial release of Post Formats for Block Themes. Requires WordPress 6.8+ and a block theme. Includes integrated Chat Log block—no separate plugin needed. Full WCAG 2.2 AA accessibility compliance.

== Additional Information ==

### Scripts and privacy

The editor loads the controls for choosing a format. Interactive features such as Chat Log threads can also load scripts on published posts. Automatic detection runs when you first save a post without an assigned format.

Chat Log saves the text in your post. Review names, messages and links before publishing. Readers, feeds and any syndication tools you use can receive the published content. [Read how Post Formats handles your data](https://courtneyr-dev.github.io/post-formats-for-block-themes/privacy-and-data/).

### Help and contributions

[Search the Post Formats support forum](https://wordpress.org/support/plugin/post-formats-for-block-themes/) or [report a reproducible problem on GitHub](https://github.com/courtneyr-dev/post-formats-for-block-themes/issues). Include your WordPress version, active theme and steps that reproduce the issue. Replace real conversations with sample text.

= Credits =

Inspired by WordPress Twenty Thirteen theme's post format treatments. Built with WordPress Gutenberg components. Icons by Dashicons. Developed by Courtney Robertson. License: GPL v2 or later.

### External services

Chat Log parses pasted text without sending it to a chat service. A post can contain external links and embeds. Other plugins can share the post when you publish it.
