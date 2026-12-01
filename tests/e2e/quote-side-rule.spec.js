// @ts-check
/**
 * E2E: the opt-in quote side rule (is-style-pfbt-quote) on Twenty Twenty-Five.
 *
 * The computed side rule of each quote must match between the editor
 * canvas and the front end: 4px solid in the quote's own text color
 * (currentcolor), including a quote whose author set a text color. The
 * rule is on the inline-start side, so with dir="rtl" it moves to the
 * right edge.
 *
 * The spec activates Twenty Twenty-Five in beforeAll and restores the
 * previous theme in afterAll; it fails if the switch doesn't take.
 *
 * @package PostFormatsForBlockThemes
 */

const { test, expect } = require("@playwright/test");

test.use({ baseURL: process.env.WP_BASE_URL || "http://localhost:8888" });

const AUTHOR_COLOR = "rgb(122, 31, 92)";

/** Activate a theme through its admin link, which carries the nonce. */
async function activateTheme(browser, stylesheet) {
  const context = await browser.newContext({
    baseURL: process.env.WP_BASE_URL || "http://localhost:8888",
    storageState: require("path").join(__dirname, "..", ".auth", "admin.json"),
  });
  const page = await context.newPage();
  await page.goto("/wp-admin/themes.php");
  const href = await page
    .locator(`a[href*="action=activate"][href*="stylesheet=${stylesheet}"]`)
    .first()
    .getAttribute("href");
  expect(href, `no activate link for ${stylesheet}`).toBeTruthy();
  await page.goto(href);
  await context.close();
}
const quote = (attrs, cls, style, text) =>
  `<!-- wp:quote ${JSON.stringify(attrs)} --><blockquote class="${cls}"${style}><!-- wp:paragraph --><p>${text}</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->`;
const CONTENT =
  quote({ className: "is-style-pfbt-quote" }, "wp-block-quote is-style-pfbt-quote", "", "Theme color quote.") +
  quote(
    { className: "is-style-pfbt-quote", style: { color: { text: "#7a1f5c" } } },
    "wp-block-quote is-style-pfbt-quote has-text-color",
    ' style="color:#7a1f5c"',
    "Author color quote.",
  );

/** Computed side-rule values for every opted-in quote in a document. */
const measure = (dir) => {
  document.documentElement.dir = dir;
  return [...document.querySelectorAll("blockquote.is-style-pfbt-quote")].map((el) => {
    const cs = getComputedStyle(el);
    return {
      text: el.textContent.trim(),
      color: cs.color,
      startWidth: cs.borderInlineStartWidth,
      startStyle: cs.borderInlineStartStyle,
      startColor: cs.borderInlineStartColor,
      startPadding: cs.paddingInlineStart,
      leftWidth: cs.borderLeftWidth,
      rightWidth: cs.borderRightWidth,
    };
  });
};

test.describe("Quote side rule", () => {
  test.describe.configure({ mode: "serial" });

  /** @type {import('@playwright/test').APIRequestContext} */
  let api;
  let postId = 0;
  let link = "";
  let previousTheme = "";

  test.beforeAll(async ({ playwright, browser }) => {
    api = await playwright.request.newContext({
      baseURL: process.env.WP_BASE_URL || "http://localhost:8888",
      storageState: { cookies: [], origins: [] },
      extraHTTPHeaders: {
        Authorization: `Basic ${Buffer.from(`admin:${process.env.WP_APP_PASSWORD || "password"}`).toString("base64")}`,
      },
    });
    const active = async () => {
      const res = await api.get("/wp-json/wp/v2/themes?status=active");
      expect(res.ok()).toBeTruthy();
      return (await res.json()).map((t) => t.stylesheet);
    };
    previousTheme = (await active())[0];
    if (previousTheme !== "twentytwentyfive") {
      await activateTheme(browser, "twentytwentyfive");
    }
    expect(await active()).toEqual(["twentytwentyfive"]);

    const res = await api.post("/wp-json/wp/v2/posts", {
      data: { title: "E2E quote side rule", status: "publish", content: CONTENT },
    });
    expect(res.ok()).toBeTruthy();
    const post = await res.json();
    postId = post.id;
    link = post.link;
  });

  test.afterAll(async ({ browser }) => {
    if (postId) {
      await api.delete(`/wp-json/wp/v2/posts/${postId}?force=true`);
    }
    if (previousTheme && previousTheme !== "twentytwentyfive") {
      await activateTheme(browser, previousTheme);
    }
    await api.dispose();
  });

  test("editor canvas and front end paint the same side rule, LTR and RTL", async ({ page }) => {
    await page.goto(link);
    const frontLtr = await page.evaluate(measure, "ltr");
    const frontRtl = await page.evaluate(measure, "rtl");

    await page.goto(`/wp-admin/post.php?post=${postId}&action=edit`);
    const canvas = page.frameLocator('iframe[name="editor-canvas"]');
    await expect(canvas.locator("blockquote.is-style-pfbt-quote")).toHaveCount(2, { timeout: 30000 });
    await expect(page.locator(".block-editor-warning")).toHaveCount(0);
    const frame = page.frame({ name: "editor-canvas" });
    expect(frame).not.toBeNull();
    const editorLtr = await frame.evaluate(measure, "ltr");
    const editorRtl = await frame.evaluate(measure, "rtl");

    for (const [label, ltr, rtl] of [["front", frontLtr, frontRtl], ["editor", editorLtr, editorRtl]]) {
      expect(ltr.map((q) => q.text), label).toEqual(["Theme color quote.", "Author color quote."]);
      for (const q of ltr) {
        expect(q.startWidth, `${label} ${q.text}`).toBe("4px");
        expect(q.startStyle, `${label} ${q.text}`).toBe("solid");
        expect(q.startColor, `${label} ${q.text}: border follows text color`).toBe(q.color);
        expect(q.leftWidth, `${label} ${q.text}: LTR rule on the left`).toBe("4px");
        expect(q.rightWidth, `${label} ${q.text}: LTR shows one rule`).toBe("0px");
      }
      expect(ltr[1].color, `${label}: author color applies`).toBe(AUTHOR_COLOR);
      for (const q of rtl) {
        expect(q.rightWidth, `${label} ${q.text}: RTL rule on the right`).toBe("4px");
        expect(q.leftWidth, `${label} ${q.text}: RTL shows one rule, not the theme's left border too`).toBe("0px");
      }
    }

    const paint = (qs) => qs.map(({ text, color, startWidth, startStyle, startColor, startPadding }) => ({ text, color, startWidth, startStyle, startColor, startPadding }));
    expect(paint(editorLtr)).toEqual(paint(frontLtr));
    expect(paint(editorRtl)).toEqual(paint(frontRtl));
  });
});
