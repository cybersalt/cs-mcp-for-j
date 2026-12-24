// Accessibility problems we know about, by screen and axe rule id, each with
// the issue that will fix it. Proclaim's pattern, not a baseline file:
//
// - a rule that is not listed fails the scan (a new problem);
// - a listed rule that no longer shows up also fails the scan, so the entry
//   is removed when the fix lands and can't come back unnoticed.
//
// Empty since the fixes for #86 to #90. An entry looks like this:
//   dashboard: { 'color-contrast': 'https://github.com/cybersalt/cs-mcp-for-j/issues/87' },
// Overview: https://github.com/cybersalt/cs-mcp-for-j/issues/85
export const KNOWN = {};
