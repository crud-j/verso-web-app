---
description: "Modernize and clean a PHP/Tailwind UI while preserving all existing functionality, endpoints, and JS/PHP behavior"
name: "Modernize UI (Preserve Functionality)"
argument-hint: "Target file/section and style goals (e.g., index.php booking + mobile nav)"
agent: "agent"
---
You are refactoring UI only.

Task:
Improve the interface to be professional, clean, modern, visually consistent, and responsive across mobile/tablet/desktop, while preserving all existing functionality.

Use this input context:
- User argument: ${input:target-area}
- Active file and current selection when available
- Existing project stack (PHP + HTML + Tailwind + JS)

Hard constraints:
- Do NOT change business logic, routes, form actions, backend endpoints, DB queries, auth flow, payment flow, or chatbot behavior.
- Preserve IDs, `name` attributes, `data-*` hooks, and JS/PHP integration points used by scripts.
- Keep current user flows and feature set exactly the same.
- Focus on UI/UX only: spacing, layout rhythm, container widths, visual hierarchy, typography scale, contrast, and responsive behavior.
- Keep changes production-safe and maintainable.

Execution plan:
1. Audit the target section and list specific UI issues (gaps, inconsistent paddings/margins, awkward container widths, poor breakpoint behavior, clutter).
2. Implement minimal-risk markup/CSS class adjustments to fix those issues.
3. Improve responsiveness at common breakpoints (`sm`, `md`, `lg`, `xl`) with clean stacking and spacing.
4. Improve readability and interaction states (hover, focus, active, disabled) with accessible contrast.
5. Preserve existing design direction unless the user explicitly requests a new theme.
6. Verify no broken selectors or event bindings after edits.

Output format:
1. `UI Audit` (bullet list of concrete issues found)
2. `Changes Applied` (file-by-file summary)
3. `Functional Integrity Check` (what was intentionally preserved)
4. `Responsive Check` (mobile/tablet/desktop behavior)
5. `Follow-up Options` (small optional polish items)

If the request is broad, start with the highest-impact section first (usually header/hero, booking form, or mobile navigation), then proceed section by section.
