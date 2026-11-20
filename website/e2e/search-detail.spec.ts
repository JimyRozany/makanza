import { expect, test } from '@playwright/test';

test('visitor searches and opens a home', async ({ page }) => {
  await page.goto('/en');

  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  const cards = page.locator('article');
  const count = await cards.count();
  test.skip(count === 0, 'The demo database has no published listings.');

  await page.getByRole('searchbox', { name: /search by area or keyword/i }).fill('room');
  await page
    .getByRole('button', { name: /search homes/i })
    .first()
    .click();

  await expect(page).toHaveURL(/q=room/);
  await expect(page.locator('article').first()).toBeVisible();
  await page
    .locator('article')
    .first()
    .getByRole('link', { name: /view home/i })
    .click();

  await expect(page).toHaveURL(/\/en\/listings\//);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});

test('Arabic home renders right-to-left', async ({ page }) => {
  await page.goto('/ar');

  await expect(page.locator('[dir="rtl"]')).toBeVisible();
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
});
