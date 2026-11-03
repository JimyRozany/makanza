import { test, expect } from '@playwright/test';

test.describe('Website E2E Baseline', () => {
  test('sanity check that test runner executes', async () => {
    expect(true).toBe(true);
  });
});
