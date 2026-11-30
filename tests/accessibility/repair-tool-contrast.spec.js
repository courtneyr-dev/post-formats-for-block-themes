/**
 * Post Format Repair - template names keep text contrast.
 *
 * Needs a site with at least one post whose template doesn't match its
 * format, so the Template Issues table renders.
 *
 * @package PostFormatsPowerUp
 */

const { test, expect } = require('@playwright/test');
const { loginToWordPress } = require('./utils');

/**
 * Contrast of an element's text over the color painted behind it. Every
 * translucent background and ancestor opacity is composited, and a
 * background image or gradient fails the check instead of being guessed.
 *
 * @param {import('@playwright/test').Locator} locator Element.
 * @return {Promise<number>} Contrast ratio.
 */
function paintedContrast(locator) {
	return locator.evaluate((el) => {
		const view = el.ownerDocument.defaultView;
		const parse = (value) => {
			const ctx = el.ownerDocument.createElement('canvas').getContext('2d');
			ctx.fillStyle = '#000';
			ctx.fillStyle = value;
			ctx.fillRect(0, 0, 1, 1);
			const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
			return [r, g, b, a / 255];
		};
		const over = (top, below) =>
			[0, 1, 2].map((i) => top[i] * top[3] + below[i] * (1 - top[3])).concat(1);
		const mix = (a, b, t) => a.map((c, i) => c * (1 - t) + b[i] * t);
		const chain = [];
		for (let node = el; node; node = node.parentElement) {
			chain.unshift(node);
		}
		const paint = (i, below, withText) => {
			if (i === chain.length) {
				return withText ? over(parse(view.getComputedStyle(el).color), below) : below;
			}
			const style = view.getComputedStyle(chain[i]);
			if (style.backgroundImage !== 'none') {
				throw new Error(`Background image on ${chain[i].tagName}`);
			}
			const inside = over(parse(style.backgroundColor), below);
			return mix(below, paint(i + 1, inside, withText), parseFloat(style.opacity));
		};
		const lum = (c) =>
			[0, 1, 2]
				.map((i) => c[i] / 255)
				.map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
				.reduce((sum, v, i) => sum + v * [0.2126, 0.7152, 0.0722][i], 0);
		const a = lum(paint(0, [255, 255, 255, 1], true));
		const b = lum(paint(0, [255, 255, 255, 1], false));
		return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
	});
}

test.describe('Post Format Repair', () => {
	test.beforeEach(async ({ page }) => {
		await loginToWordPress(page);
	});

	test('template names in the issues table meet 4.5:1', async ({ page }) => {
		const response = await page.goto('/wp-admin/tools.php?page=pfbt-repair-tool');
		expect(response.status()).toBe(200);

		const names = page.locator('.pfbt-template-issues tbody code');
		const count = await names.count();
		expect(count, 'the fixture has template issues to check').toBeGreaterThan(0);

		for (let i = 0; i < count; i++) {
			const ratio = await paintedContrast(names.nth(i));
			expect(ratio, `code ${i}: ${await names.nth(i).textContent()}`).toBeGreaterThanOrEqual(4.5);
		}
	});
});
