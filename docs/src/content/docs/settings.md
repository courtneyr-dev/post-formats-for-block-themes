---
title: Settings
description: "Every admin screen the plugin adds — the icon set picker, Daymark format ownership, the Post Format Repair tool, and the block templates opt-in — and what each changes."
---

Every admin screen the plugin adds, what each setting does, and what you can change without code.

All three screens require the administrator capability (`manage_options`).

## Settings → Post Formats

Use the [WordPress post format test cases](https://github.com/courtneyr-dev/indieweb-test-data/tree/main/cases/post-formats) to import synthetic examples on a disposable WordPress site.

Choose an icon set under **Format icons** and decide who sets the format of a Daymark Mark under **Format ownership**.

### Icon set

- **What it does:** picks the icon style used by the Format Icon block (and format badges) across your site.
- **Choices:** **Hand-drawn (default)** or **Filled silhouettes** — a radio choice with previews.
- **Default:** Hand-drawn.
- **When to change it:** if the filled style fits your theme better. Switching is instant; no posts need to be re-saved.
- **Note:** a theme that filters icons directly (via the `pfbt_format_badge_icon` filter) continues to override this picker.

![Icon set picker on the Post Formats settings page with hand-drawn and filled silhouette options](../../assets/screenshots/admin-settings-post-formats.png)

### Format ownership

Post Formats for Block Themes 1.2.0 adds this setting for sites that publish Marks with Daymark. It leaves automatic format detection for ordinary posts unchanged.

1. In **Settings → Post Formats**, find **Format ownership**.
2. Under **Daymark Marks**, select **Post Formats** or **Daymark**.
3. Select **Save changes**.

With **Post Formats** (the default), the first block determines the format. For example, a Mark that starts with a photo and also contains a video gets the **Image** format. With **Daymark**, the same Mark keeps the **Standard** format that Daymark 0.23.0 assigns. Both choices keep the photo and video.

Changing the setting does not rewrite existing posts. Check the format after you publish or edit a Mark in Daymark. A Daymark edit can replace a format you chose in WordPress. To restore the default for future saves, select **Post Formats** and save again.

If the result differs from the saved choice, ask your developer to check the [Daymark format policy filter](/post-formats-for-block-themes/hooks-reference/#pfbt_daymark_format_policy).

## Tools → Post Format Repair

A maintenance tool that scans your posts and flags format/content mismatches — for example, a post marked Chat whose first block is a plain paragraph. For each mismatch it suggests a format, and you can apply fixes one at a time or in bulk. A **dry run** checkbox previews changes without applying them, and a revision is created for each post before changes are applied.

![Post Format Repair tool showing scan results with all posts correctly formatted and no mismatches](../../assets/screenshots/admin-repair-tool.png)

This page is also what the plugin's "Settings" link on the Plugins screen points to.

## Tools → Post Format Templates

An opt-in toggle for the plugin's starter block templates. One checkbox: **"Use the plugin's opt-in single + archive templates per post format."**

- **Default:** off. When off, the plugin registers no templates and doesn't touch the WordPress template hierarchy.
- **What enabling does:** registers 18 starter templates — nine `single-post-{format}` and nine `archive-post-format-{format}` variants — and routes single posts and post-format archives to them. The page lists all 18 so you can see exactly what you're enabling.
- **When to enable it:** the page's own guidance: only if your active theme does *not* provide format-specific templates and you want the plugin's starter templates to render single posts and post-format archives. Most block themes ship their own.

![Post Format Templates page with the opt-in checkbox and the list of single and archive templates](../../assets/screenshots/admin-block-templates.png)

## What you can change without code

- A post's format, per post (modal, Format Switcher, or the core Format control).
- Whether a detected format sticks (change it manually; your choice wins).
- The icon set (Settings → Post Formats).
- Format mismatch fixes (Tools → Post Format Repair).
- The block templates opt-in (Tools → Post Format Templates).
- Each format's look — templates, styles, colors, typography — through the Site Editor and Global Styles. See the [Site Editor guide](https://github.com/courtneyr-dev/post-formats-for-block-themes/blob/main/SITE-EDITOR-GUIDE.md).

## What requires code or developer help

- **The 52 opt-in block style variations** (16 image, 20 gallery, 16 quote/pullquote). These are off by default and have no admin toggle; enabling them requires a feature flag — a filter such as `pfbt_feature_image_gallery_styles` / `pfbt_feature_quote_styles`, an option set via code, or a constant. See [Block style variations](/post-formats-for-block-themes/block-style-variations/).
- **Most feature flags** (IndieWeb, MCP, ActivityPub, AI suggestions, and others) — filter, option, or constant only; no settings UI.
- **theme.json / design-token overrides** — see [Design tokens](/post-formats-for-block-themes/design-tokens/) and [Theme integration](/post-formats-for-block-themes/theme-integration/).
