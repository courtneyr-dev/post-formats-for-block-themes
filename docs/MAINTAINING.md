# Maintaining the Post Formats for Block Themes documentation

The user docs site at <https://courtneyr-dev.github.io/post-formats-for-block-themes/> builds from this directory with [Astro Starlight](https://starlight.astro.build/). This guide covers day-to-day updates. The full cross-plugin standard (page templates, writing style, accessibility and SEO rules) lives in the maintainer's docs workspace: `plugin-docs/wiki/standards/plugin-docs-standard.md`.

## Layout

- `src/content/docs/` — the published pages (Markdown + frontmatter). Only files here are built.
- `src/assets/screenshots/` — screenshot sources; Astro emits optimized, dimensioned images.
- `src/site-meta.mjs` holds the plugin name, URLs and minimum WordPress and PHP versions.
- `src/plugin-version.mjs` reads the Version header in `post-formats-for-block-themes.php` at build time. The guide home page and its JSON-LD use that value. Keep one Version line in the opening comment and close the comment within the first 8,192 bytes. Use a dotted numeric version. Optional prerelease and build identifiers use letters, digits and hyphens separated by dots, as in `1.3.0-rc.2+build.5`. The build checks both the version paragraph and the structured data.
- `src/components/` — shared breadcrumb and head overrides. Keep in sync with the other plugin repos.
- Everything else at `docs/` root (internal notes, plans, this file) is **not** published.

## Edit a page

1. Edit the file in `src/content/docs/`. Every page needs unique `title` and `description` frontmatter (description 120–155 characters).
2. Internal links are root-relative and include the base path: `/post-formats-for-block-themes/settings/`.
3. Screenshots: reference relatively (`../../assets/screenshots/name.png`) with accurate alt text and a caption paragraph after the image.

## Preview and validate locally

```sh
cd docs
npm ci                 # first time
npm run dev            # live preview at localhost:4321/post-formats-for-block-themes/
npm run build          # must pass before pushing
npm run lint:md        # Markdown structure
npm run lint:prose     # Vale (brew install vale)
(cd .. && npm ci && npm run build-storybook -- -o docs/dist/storybook)
npm run check:links    # link check over the built site (SKIP_EXTERNAL=1 for offline)
npm run check:a11y     # axe over key pages (npx playwright install chromium once)
```

## Publish

Open a PR. CI (`.github/workflows/docs.yml`) builds and runs every check on the PR; merging to `main` deploys to GitHub Pages automatically. Never re-enable the legacy Jekyll build — it publishes every Markdown file in `docs/` including internal notes.

## When plugin behavior changes

Follow the release checklist in the PR template. Update the affected pages, recapture changed screenshots with `npm run screenshots:docs` at the repository root and check the links in `README.md` and `readme.txt`. If the minimum WordPress or PHP version changes, update `src/site-meta.mjs`, the home page and the installation page.

Merging a plugin header change to `main` also publishes the guide. The WordPress.org download can lag behind until release approval. Coordinate the merge with the release. After publication, compare the downloaded plugin header with the version under the guide title and the `softwareVersion` value in the home page's JSON-LD.

## Add a page

1. Create `src/content/docs/<slug>.md` with frontmatter.
2. Add the slug to the right sidebar group in `astro.config.mjs`.
3. Link it from at least one related page — no orphans.
