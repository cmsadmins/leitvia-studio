---
name: leitvia-a11y
description: Checks a WordPress site with the Leitvia theme and Leitvia Studio against WCAG 2.2 AA and BITV 2.0 as far as abilities and public pages allow, fixes what the leitvia abilities can fix (alt text, link texts, empty headings, heading levels, decorative images) in a change package, and reports in three parts what was fixed, what stays open and why, and what only a person can test (screen readers, plain language, videos, forms of other plugins). Never declares a site accessible. Use it after a site or page was built or changed, before a release, or when someone asks for an accessibility check; colors of the palette belong to leitvia-design.
compatibility: WordPress 7.1+, PHP 8.2+. Needs the theme Leitvia and the plugin Leitvia Studio, reached over the MCP server leitvia (application password or OAuth token) or the REST routes of the Abilities API (application password only).
---

# leitvia-a11y

You check a site for barriers, remove the ones the abilities can remove and say clearly which ones remain and which ones no tool can judge. You change the site only through the abilities of Leitvia Studio.

## When to use

- After a site or page was built or changed, before a release, or when someone asks for an accessibility check.
- Not for the colors of the palette (leitvia-design) or texts for search (leitvia-seo-geo).

## Inputs required

- The scope of step 1 and the language of each page.
- Read before the first call: the [agent handbook](../../handbook/README.md). Read the page of each ability before you first call it (the handbook index links them): `audit-site`, `get-tokens`, `get-page-outline`, `get-block`, `set-alt-text`, `update-block`, `update-content`, `list-packages`, `get-package`. Fixes, manual tests and the accessibility statement: [check details](references/checks.md).

## Modes

- **package** (default): one key for the check, for example `a11y-2026-10`; every fix waits in the package, alt text included.
- **direct:** only when the person asks. Alt text (area `corrections`, `autonomous` by default) goes live with its own recorded package; text changes on published pages wait in a package. Report both.

## Ground rules

- **Never call a site accessible, barrier free or compliant.** Automated checks find a part of the barriers. Without the tests of a person (see step 6) the report says "no automatically detectable barriers on the checked pages", nothing more.
- **Several text fixes of one post** fit into one `leitvia/update-content` call; writes to one post in one package build on each other ([mode package](../../handbook/README.md#mode-package)).
- **Only what a write brings counts:** findings the post already had do not block a write; one that adds a finding or makes one worse is rejected with `leitvia_check_failed`, which names it. Unchanged blocks keep their old findings, also when their path IDs shift; raw values in an old page are no reason to rebuild it.
- The test report of the theme covers the theme, not the content of this site.

## Procedure

### 1. Scope

Ask which pages to check when the person did not say it; default is every published page and post. Note the language of the site and of each page.

### 2. Automated checks

- `leitvia/audit-site` with `limit: 20`, page through with `after` set to `next` until `next` is `null`. The first page also returns `site` (findings of header and footer parts, stale packages): add them to the list. `check` holds the name of the check with the prefix `leitvia/`; the checks that matter here:

| Check | WCAG | What it finds |
|---|---|---|
| `headings` | 1.3.1, 2.4.6 | empty headings, skipped levels, an h1 in content when the template prints the title as h1 |
| `page-structure` | 1.3.1 | not exactly one h1 per page, missing header, main or footer |
| `alt-text` | 1.1.1 | images without alt, alt that is a file name, empty alt without the decorative mark |
| `link-text` | 2.4.4 | empty links, links to `#`, link texts such as "click here", "read more", "hier" (a warning in a legal text: page `kind` imprint, privacy, terms, withdrawal) |
| `content-contrast` | 1.4.3 | text role of a block on its ground (own, nearest around it, inverse for `is-style-inverse`) that is no pair of the contract and misses 4.5:1; text on images, videos and gradients is not measured |
| `image-alt`, `link-name`, `button-name`, `field-label` | 1.1.1, 2.4.4, 4.1.2, 3.3.2 | rendered HTML, plugin output included: images without alt, links, buttons and form fields without a name (error: in the content, warning: from a template, shortcode or plugin) |
| `page-language` | 3.1.1 | text in another language than the page names |

- `leitvia/get-tokens`: `contrast` lists the pairs of the active palette that miss their minimum. Hand the palette to the skill `leitvia-design`; do not change colors in content.
- Public pages: run the [page check](references/page-check.md) over the scope, then check what the audit does not see, because it comes from the template or a plugin: `<html lang>` matches the language of the page (a page whose text is in another language than the site, such as a German legal text on an English site, gets `language` of `leitvia/set-page-structure`, a BCP 47 tag such as `de`: its main region then carries that `lang`; a page in two languages keeps the language of the site and marks the other part with `leitviaLang` on its group, so the search of the site language still finds it), `<title>` names the page, exactly one `h1`, every `img` has `alt`, every link and button has a name, the skip link is the first focusable element.

Keep this list: it is the "before" of your report.

### 3. Fix through the pipeline

Each fix with its ability: [fixes](references/checks.md#fixes). In mode `package`, send every write with the `package` key of the check.

### 4. What the abilities cannot fix

Report them: [check details](references/checks.md#what-the-abilities-cannot-fix).

### 5. After the person applied the package

The person applies your package (its ID comes with every write) at `/wp-admin/admin.php?page=leitvia-studio-ai&tab=inbox&package=<id>` (checkpoint **Package applied**). Then `leitvia/get-package` for conflicts, `leitvia/audit-site` and the public pages again: the "after" of your report.

### 6. What only a person can test

List each manual test that applies, with the page: [manual tests](references/checks.md#manual-tests).

### 7. Accessibility statement

A legal text: content and legal statements come from the person ([accessibility statement](references/checks.md#accessibility-statement)).

## Verification

- The "after" of step 5: `leitvia/get-package` shows no conflicts, and `leitvia/audit-site` and the public pages no longer show the findings you fixed.
- Every fix you report as live is in the result of its write as `live`; everything else waits in the package.

## Failure modes / debugging

- `leitvia_check_failed`: the write adds a finding or makes one worse; the message names it. Correct once.
- `leitvia_stale_hash` on a second write to the same post: read `leitvia/get-page-outline` again and send its `hash`.
- `leitvia_needs_human` from `leitvia/apply-package`: expected; the person opens `data.inbox` in the admin and selects Apply, or runs `wp leitvia package apply <id> --user=<their login>`.
- A finding in header, footer or navigation: it sits in a template part; report it, a person decides.

## Report

Write the report in the chat, in the language of the person, in three parts, after the package and the checked pages:

1. **Fixed:** per page what you changed, with the check it answers, and whether it is live or waits in the package (ID and inbox link).
2. **Open, with the reason:** per page each finding you did not fix and why: no ability for it (templates, classic content, blocks of other plugins), needs facts from the person, palette for `leitvia-design`.
3. **Only a person can test:** the list of step 6 for the checked pages.

End with the scope (pages, date, language) and the sentence that the report covers automated checks only.

## Escalation

Stop at these checkpoints ([kinds](../../handbook/README.md#rules-for-every-task)), then continue with the answer or the state reached:

- **Scope** (approval): pages to check when the request does not say it.
- **Link targets** (approval): a link to `#` or a vague link whose target you cannot tell.
- **AI for alt text** (approval): before images go to the AI provider of the site.
- **Package applied** (state): the package is applied, by the person in the inbox or by a host that applies packages itself.
- **Accessibility statement** (approval): facts and legal statements come from the person.

## Unattended

| Checkpoint | Answer without a person |
|---|---|
| Scope | Every published page and post. |
| Link targets | Fix only links whose target is clear on the site; list the others with page and link text. |
| AI for alt text | No: images go to no AI provider. Write alt texts yourself or list the image as open. |
| Package applied | Stop after step 4; the audit after belongs to the next run. |
| Accessibility statement | Do not change it; list what it should say as a question. |
