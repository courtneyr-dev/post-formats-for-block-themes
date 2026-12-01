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
 * CI activates Twenty Twenty-Five before the suite; the spec fails if
 * another theme is active.
 *
 * @package PostFormatsForBlockThemes
 */

const { test, expect } = require("@playwright/test");

test.use({ baseURL: process.env.WP_BASE_URL || "http://localhost:8888" });

const AUTHOR_COLOR = "rgb(122, 31, 92)";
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

  test.beforeAll(async ({ playwright }) => {
    api = await playwright.request.newContext({
      baseURL: process.env.WP_BASE_URL || "http://localhost:8888",
      storageState: { cookies: [], origins: [] },
      extraHTTPHeaders: {
        Authorization: `Basic ${Buffer.from(`admin:${process.env.WP_APP_PASSWORD || "password"}`).toString("base64")}`,
      },
    });
    const themes = await api.get("/wp-json/wp/v2/themes?status=active");
    expect(themes.ok()).toBeTruthy();
    expect((await themes.json()).map((t) => t.stylesheet)).toEqual(["twentytwentyfive"]);

    const res = await api.post("/wp-json/wp/v2/posts", {
      data: { title: "E2E quote side rule", status: "publish", content: CONTENT },
    });
    expect(res.ok()).toBeTruthy();
    const post = await res.json();
    postId = post.id;
    link = post.link;
  });

  test.afterAll(async () => {
    if (postId) {
      await api.delete(`/wp-json/wp/v2/posts/${postId}?force=true`);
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
      }
      expect(ltr[1].color, `${label}: author color applies`).toBe(AUTHOR_COLOR);
      for (const q of rtl) {
        expect(q.rightWidth, `${label} ${q.text}: RTL rule on the right`).toBe("4px");
        expect(q.leftWidth, `${label} ${q.text}: RTL rule leaves the left`).not.toBe("4px");
      }
    }

    const paint = (qs) => qs.map(({ text, color, startWidth, startStyle, startColor, startPadding }) => ({ text, color, startWidth, startStyle, startColor, startPadding }));
    expect(paint(editorLtr)).toEqual(paint(frontLtr));
    expect(paint(editorRtl)).toEqual(paint(frontRtl));
  });
});
