import { describe, expect, it } from 'vitest';
import { forgetSearch, rememberSearch, recentSearches } from '../../src/svelte/lib/searchHistory';

describe('recent searches', () => {
  it('keeps the longest form of a query typed in pauses', () => {
    try {
      localStorage.clear();
    } catch {
      return;
    }
    rememberSearch('col');
    rememberSearch('colon');
    rememberSearch('colonial');
    rememberSearch('kenya');
    expect(recentSearches()).toEqual(['kenya', 'colonial']);
  });
});

describe('forgetting a recent search', () => {
  it('drops that query, whatever its case, and keeps the rest in order', () => {
    try {
      localStorage.clear();
    } catch {
      return;
    }
    rememberSearch('benin');
    rememberSearch('Kenya');
    rememberSearch('mali');
    forgetSearch('kenya');
    expect(recentSearches()).toEqual(['mali', 'benin']);
  });
});
