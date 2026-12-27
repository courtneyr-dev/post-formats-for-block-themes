---
title: Privacy and data
description: "What Post Formats for Block Themes stores, what it sends, and what it adds to your pages — based on a code audit of the plugin source."
---

What the plugin stores, what it sends, and what it adds to your pages, based on a code audit of version 1.1.5 (plugin header).

## External requests: none found

A search across the plugin's PHP and JavaScript (`includes/`, `blocks/`, `src/`) for outbound HTTP mechanisms (`wp_remote_*`, `curl_*`, `fsockopen`, `file_get_contents` with URLs, `WP_Http`) found no external network calls. The plugin does not phone home, load remote assets, or send content to third-party services.

The [IndieWeb](https://indieweb.org/), [ActivityPub](https://wordpress.org/plugins/activitypub/), and [POSSE](https://indieweb.org/POSSE) modules transform content for *other* plugins to send; they hook into those host plugins rather than making requests themselves. If you use those companion plugins, their own privacy behavior applies. (A line-by-line audit of every transformer when host plugins are active is listed under maintainer review.)

## Options stored (site-wide, in wp_options)

- `pfbt_version` — installed plugin version.
- `pfbt_activated_time` — activation timestamp.
- `pfbt_icon_set` — chosen icon set.
- `pfbt_daymark_format_policy` — [who sets the format of a Daymark Mark](/post-formats-for-block-themes/settings/#format-ownership). Version 1.2.0 adds this site preference. It stores `post-formats` or `daymark` and contains no post content.
- `pfbt_use_block_templates` — the block templates opt-in.
- `pfbt_feature_{flag}` — feature flag values, when set.

## Post meta stored (per post, prefixed `_pfbt_`)

- `_pfbt_link_url` — the link-format URL (exposed via the REST API with sanitization and permission checks).
- `_pfbt_format_manual` — records that a format was chosen manually, so auto-detection won't override it.
- `_pfbt_format_repaired` — records a Repair Tool fix.
- `_pfbt_format_detected` and `_pfbt_format_applied` — the format the detector found, and whether it set it.
- `_pfbt_format_repair_undo` — what the Repair Tool's Undo needs for the last fix.
- `_pfpu_post_format` — which format a synced pattern belongs to. This one is on the pattern, not on a post.
- `_pfbt_pattern_saved` — a fingerprint of a synced pattern as the plugin last saved it. The plugin compares it with the pattern before an update, and leaves the pattern alone if you edited or renamed it. This one is also on the pattern.
- `_pfbt_manual_template` / `_pfbt_manual_template_slug` — manual template choices.

None of this is visitor data; it describes the post itself.

## Transients

`pfbt_bookmark_card_available`, `pfbt_chatlog_block_available`, and `pfbt_patterns_registered` cache availability checks. All are deleted on deactivation. `pfbt_repair_message` holds the Repair Tool's last notice until you see it.

## What uninstall removes

Deleting the plugin from the Plugins screen removes, on every site in a network:

- All the options and transients on this page.
- `_pfbt_format_detected`, `_pfbt_format_repaired`, `_pfbt_format_repair_undo`, and `_pfpu_post_format`.

It keeps:

- Your posts, their formats, and their templates.
- `_pfbt_link_url`, because you typed it.
- The synced patterns and their Post formats category. Posts embed a synced pattern by ID, so removing one would leave a gap in those posts. Delete them under Patterns if you don't use them.
- `_pfbt_pattern_saved`. If you install the plugin again, this lets it update the synced patterns you never edited and leave yours alone.
- `_pfbt_format_manual`, `_pfbt_format_applied`, `_pfbt_manual_template`, and `_pfbt_manual_template_slug`. If you install the plugin again, these stop it from changing a format or template you chose.

**If you have two copies installed,** deleting one also resets the other's settings, even when the deleted copy is inactive. Both copies store their settings under the same names.

**If you use Daymark,** deleting the plugin also removes your [Format ownership](/post-formats-for-block-themes/settings/#format-ownership) choice. After you install it again, the choice is back to **Post Formats**, so saving an existing Mark again can change its format, for example from Status to Standard. To prevent that, select **Daymark** again before you edit a Mark. Deactivating and reactivating the plugin keeps your choice.

## User data

The plugin stores no user meta and collects nothing about site visitors. It sets no cookies of its own and adds no analytics.

**Chat Log content is user-entered only.** When you paste a transcript, the names, avatars/initials, timestamps, and messages you publish come from what you pasted — the block fetches nothing from Slack, Discord, or any other platform. Treat transcripts like any other content you publish: remove anything the participants wouldn't want public.

## Frontend markup

- CSS classes on the body and posts: `.pfbt-format-{slug}`, `.pfbt-format-titleless`, alongside core's `.format-{slug}`.
- One structural stylesheet (`format-tokens.css`), removable with the `pfbt_enqueue_format_styles` filter.
- Optional Format Badge / Format Icon output where those blocks are used.

## Other WordPress data it touches

- Assigns terms in core's `post_format` taxonomy (that's what a post format is). With Post Kinds for IndieWeb in Block Themes active, it can also assign a matching `kind` term.
- Creates a revision before each Repair Tool change.
- Limits revisions for reusable blocks (`wp_block`) to 3.
- Does not modify comments, links, or users.

## What couldn't be fully verified

- Outbound behavior of IndieWeb/ActivityPub/POSSE transformers when their host plugins are active (none found in this plugin's code; flagged for maintainer confirmation).
- An exhaustive search for custom REST routes (none were found; the plugin registers meta and filters template REST responses).
