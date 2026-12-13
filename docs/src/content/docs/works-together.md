---
title: Works together
description: "How Post Formats for Block Themes behaves alongside Post Kinds for IndieWeb, Link Extension for XFN, the Outpost composer and Games Collector on one site."
---

Post Formats for Block Themes is part of a small suite of IndieWeb plugins that detect each other and coordinate when they share a site: [Post Kinds for IndieWeb in Block Themes](https://courtneyr-dev.github.io/post-kinds-for-indieweb/), [Link Extension for XFN](https://courtneyr-dev.github.io/link-extension-for-xfn/), and the [Outpost composer](https://courtneyr-dev.github.io/outpost/). Each plugin works alone; none of them requires the others.

The screenshots on this page come from a demo site running the whole suite with a styled block theme, so they show what readers see on a real site rather than a default install.

## Formats map to post kinds

![Choose Post Format modal where each format card shows a Sets Post Kind line, with the Post Kind panel visible in the editor sidebar](../../assets/screenshots/suite-editor-new-post.png)

With Post Kinds for IndieWeb active, the format selection modal announces the mapping on every card — **Standard → Article**, **Aside → Note**, **Audio → Listen**, **Gallery/Image → Photo**, and so on. Choosing a format sets the matching kind, so the two taxonomies stay in step without extra clicks. The **Post Kind** panel stays available in the sidebar for kinds that have no format equivalent (check-ins, RSVPs, reads).

## Daymark Marks

A Mark can have the **Photo** kind and the **Standard** post format. For example, Daymark 0.23.0 assigns Standard to a Mark that starts with a photo and also contains a video. Select **Daymark** under [Format ownership](/post-formats-for-block-themes/settings/#format-ownership) to keep that format.

If you also use Post Kinds, check the kind after the first save. Daymark flags the post as a Mark after WordPress creates it. Before that flag appears, Post Formats can assign the **Photo** kind to a post that starts with a photo. This can happen even when you set Daymark classification to `none` in Post Kinds. In the example above, editing the Mark in Daymark keeps **Photo**.

Select **Post Formats** if you want a photo-first Mark to use your theme's **Image** presentation. This works even without Post Kinds. Your theme decides how Image posts look.

## Styled themes carry the format treatment

![Published quote-format post styled by a zine-style block theme, with the format badge in the margin and the pullquote as the post body](../../assets/screenshots/suite-frontend-quote-badge.png)

A quote post on a styled theme: the theme's own single-post treatment applies (this one suppresses the title for quote posts), and the Format Badge renders in the margin. Posts published from the Outpost composer get their format inferred the same way — a note posted from your phone arrives as an Aside without touching the editor.

## What each plugin adds

- **Post Formats for Block Themes** — this plugin: format patterns, detection, badges, and templates.
- **Post Kinds for IndieWeb** — card blocks (listen, watch, read, check-in…) and microformats; formats map onto kinds automatically.
- **Link Extension for XFN** — relationship attributes on links in any post, whatever its format.
- **Outpost** — a phone-friendly composer that publishes via Micropub; its posts flow through format inference like any other post.

## Games Collector and game activities

[Games Collector](https://github.com/jazzsequence/games-collector) keeps a catalog of the games you own, as `gc_game` records. Post Kinds for IndieWeb records what you do with games as ordinary posts: plays, wishes, acquisitions and reviews. Post Formats for Block Themes contains no Games Collector code. It formats the Post Kinds activity posts and never touches a catalog record.

### Which format each game activity gets

| Activity (Post Kinds kind) | Format this plugin sets |
|---|---|
| Play | Status |
| Wish | Status |
| Acquisition | Status |
| Review | Standard |
| Collection | None from the kind; the first block decides, as for any post |

Two maps set these formats:

- When a post's kind changes, the kind map (`includes/post-kinds/class-pfbt-post-kinds-integration.php`, lines 127–152) sets the matching format. It skips a post whose format you picked yourself, and a post that already has a format other than Standard.
- When a post starts with a Post Kinds card block, the card map (`includes/class-format-registry.php`, lines 279–309) sends the play, wish and acquisition cards to Status.

There's no game format. A wish or an acquisition gets Status like a play does, so the format says nothing about whether you own the game. Ownership lives only in the catalog link Post Kinds stores on the activity, and Post Kinds owns that field.

### With Games Collector installed, absent or removed

The format rules above are the same in all three cases. They read only the post's kind and first block.

Format detection runs on the `post` type alone (`includes/class-format-detector.php`, lines 118 and 180), so detection never sets a format on a `gc_game` record. The kind map has no post-type check: it sets a format on any post that gets a Post Kinds kind (`includes/post-kinds/class-pfbt-post-kinds-integration.php`, line 425). A catalog record carries no kind by default. Post Kinds registers kinds for `post` unless a site adds types through its `pkiw_kind_post_types` filter, and its catalog writer adds no terms. If you add `gc_game` to that filter and give a record a kind, this plugin can set that record's format, under the same kind-map rules as a post.

Deactivating or deleting Games Collector leaves nothing to clean up here: this plugin stores no setting, meta key or format term for the catalog. Your activity posts keep their formats.

### Game activities sent to rss.chat

[RSS Chat Routing](https://courtneyr-dev.github.io/rss-chat-routing/) can send a post to rss.chat while it briefly reads the post as Chat. A routed play, wish or acquisition still stores Status afterward; this plugin never saves the Chat format it reads during that window. Because game activities are Status posts, a routing rule of **Default post format: Status** matches them once they have that format. No test runs both plugins together. Read from code, not tested: a kind sent with the save request sets Status before RSS Chat Routing reads the format, but Post Kinds sets a kind taken from the post's first block on `wp_after_insert_post`, at or after that read, so the first publish of such a post may be decided before it's Status. Pick a kind rule instead if you want to send only some of them.

### For developers

To change a game kind's format, filter `pfbt_kind_format_map` (kind slug to format slug) and `pfbt_kind_card_format_map` (card block name to format slug). To stop formats following kinds altogether, return `false` from `pfbt_auto_suggest_format`. The `pfbt_format_auto_suggested` action fires after a kind sets a format, with the post ID, the format and the kind.

### What the tests prove

`tests/integration/test-game-activity-formats.php` (12 tests) and `tests/integration-pkiw/test-game-activity-formats-pkiw.php` (7 tests) cover play, wish and acquisition, routed and not routed. They run against Post Kinds 1.9.1, the version this plugin's CI pins, and against a copy of RSS Chat Routing's routing window, not the plugin itself. Review and collection posts have no test of their own.
