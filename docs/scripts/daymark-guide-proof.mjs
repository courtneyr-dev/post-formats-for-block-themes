import assert from 'node:assert/strict';
import { chromium } from 'playwright';
import { startPreview } from './preview-server.mjs';

const { base, stop } = await startPreview(4326);
const browser = await chromium.launch();
try {
  for (const colorScheme of ['light', 'dark']) {
    for (const width of [320, 1280]) {
      const page = await browser.newPage({ viewport: { width, height: 800 }, colorScheme });
      const response = await page.goto(base + 'works-together/');
      assert.equal(response.status(), 200);
      const explanation = await page.locator('main').innerText();
      assert.match(explanation, /check the kind after the first save/);
      assert.match(explanation, /Before that flag appears, Post Formats can assign the Photo kind/);
      assert.match(explanation, /Daymark classification to none/);
      assert.match(explanation, /[Ee]diting the Mark in Daymark keeps Photo/);
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), 0);
      console.log('First-save exception verified', width, colorScheme);
      for (const [name, path, selector] of [
        ['Format ownership', 'settings/#format-ownership', 'h3#format-ownership'],
        ['Daymark format policy filter', 'hooks-reference/#pfbt_daymark_format_policy', 'h4#pfbt_daymark_format_policy'],
        ['Daymark format ownership', 'settings/#format-ownership', 'h3#format-ownership'],
      ]) {
        const link = page.getByRole('link', { name, exact: true });
        assert.equal(await link.count(), 1, name + ' link missing or duplicated');
        await link.focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(base + path, { timeout: 10000 });
        await page.locator('main ' + selector).waitFor({ timeout: 5000 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), 0);
        assert.equal(await page.locator('html').getAttribute('data-theme'), colorScheme);
        if (path.startsWith('hooks-reference/')) {
          const code = page.locator('main pre').filter({ hasText: "add_filter( 'pfbt_daymark_format_policy'" });
          assert.match(await code.innerText(), /return 'daymark';/);
        }
        console.log('Passed', name, width, colorScheme);
      }
      await page.close();
    }
  }
} finally { await browser.close(); stop(); }
