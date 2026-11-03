import { describe, it, expect } from 'vitest';

describe('Website Baseline Test', () => {
  it('verifies that vitest is properly configured', () => {
    expect(1 + 1).toBe(2);
  });

  it('verifies environment variables baseline format', () => {
    const siteUrl = process.env.NEXT_PUBLIC_SITE_URL || 'http://localhost:3000';
    expect(siteUrl).toContain('localhost');
  });
});
