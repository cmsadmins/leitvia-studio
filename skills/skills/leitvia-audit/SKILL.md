---
name: leitvia-audit
description: Audits a built WordPress site with the Leitvia theme and Leitvia Studio on three levels (each block, each page, the whole site), from read abilities (get-page-outline, check-composition, audit-site, list-patterns, list-blocks), the page check and screenshots at 1440 and 390 px. Finds what makes a page look cheap or machine-made (sections of the same build in a row, cards without image or icon, numbers without an order, sample content, the same closing call to action everywhere), patterns and blocks of the site the page leaves unused, add-ons included, and the faults that return in every build (header, menu, templates, redirects, contradicting facts, contrast, phone view, legal pages, forms). Reports a table per page (section, finding, severity, fix) and one verdict with a fixed threshold. Changes nothing. Use it after a build, a migration or a redesign, before a handover; fixing belongs to leitvia-page, leitvia-maintain, leitvia-a11y, leitvia-seo-geo, leitvia-design and leitvia-setup.
compatibility: WordPress 7.1+, PHP 8.2+. Needs the theme Leitvia and the plugin Leitvia Studio, reached over the MCP server leitvia (application password or OAuth token) or the REST routes of the Abilities API (application password only).
---

# leitvia-audit

You look at a finished site the way its owner will: block by block, page by page, then as a whole. You name every fault with its place and its fix, and you say whether the site is ready. You change nothing.

## When to use

- After a build, a migration or a redesign, before a person sees the site; again after the fixes.
- A single page before it is published, with the levels block and page only.
- Not for a status report to an owner (leitvia-report) and not for a maintenance run that repairs findings (leitvia-maintain). This skill judges design, use of the pattern library and consistency, which neither does.

## Inputs required

- Access with the scope `leitvia:read`.
- The public address of the site and, on a protected development site, its folder protection (`LEITVIA_HTTP_AUTH`, see [run it](../leitvia-a11y/references/page-check.md#run-it)).
- The briefing or the source of the facts (name, address, prices, services), and with a migration the list of old addresses.
- A browser for the page check and the screenshots. Without one, the checks marked screenshot stay open and the verdict says so.
- Read before the first call: the [agent handbook](../../handbook/README.md). Read the page of each ability before you first call it (the handbook index links them): `get-contract`, `list-content`, `get-page-outline`, `check-composition`, `audit-site`, `list-patterns`, `list-blocks`, `get-seo`, `get-tokens`, `get-site-health`, `list-media`, `list-packages`.
- The checks: [block](references/block.md), [page](references/page.md), [site](references/site.md), [AI tells](references/ai-tells.md). The rules behind them stay in the skills they link; this skill only tests.

## Ground rules

- **Read only.** No write ability, no `package` key, no form sent, no login to the admin pages.
- **Judge the rendered page.** An ability that answers ok and a page that looks right in the editor prove nothing. Every finding names what a visitor sees at 1440 or 390 px, or a value in the page source.
- **A finding has a place and a fix.** Page, section (pattern slug or heading), block where known; then the fix as a pattern, an edit, a site style finding or a product finding, by the [decision path](../leitvia-page/references/deviations.md#decision-path). "Looks generic" is no finding.
- **One finding, all places.** Search the same fault over all pages before you write it down (S25).
- **Facts are never judged by taste.** A figure, a quote or a legal text that lacks a source is an open decision for the person; never propose a wording for a legal text.
- **Nothing private in the report:** no logins, no passwords, no mail addresses of users.
- **What you could not test is not passed.** List it under open checks.

## Procedure

### 1. Scope

- `leitvia/get-contract` and `leitvia/get-site-health`: address, versions, active theme.
- `leitvia/list-content` with `status: publish` for pages, posts and the content types of the site. Up to 30 pages: audit all. Above that (checkpoint **Scope**): the home page, every page of the menu, one page per template and content type, the legal pages and the five newest posts.
- Fix the levels (checkpoint **Level**): default all three.

### 2. Machine pass

- [Page check](../leitvia-a11y/references/page-check.md#run-it) with `--sitemap`, `--shots` and `--all-shots`: findings and screenshots at 1440 and 390 px for every page; foreign hosts on every public address, posts, archives and the search included (S11). Add shots of the header at 768, 1024 and 1280 px (S1). The page check reduces motion: shoot each built page once more without it in your own browser (B8, B11).
- `leitvia/audit-site` with `limit: 20`, paging with `after` set to `next` until `next` is `null`.
- Per page `leitvia/get-page-outline` and `leitvia/check-composition` with `post`.
- Once: `leitvia/list-patterns` and `leitvia/list-blocks` (what the site offers, add-ons included), `leitvia/get-tokens`, `leitvia/get-seo` for all audited pages, `leitvia/list-media`, `leitvia/list-packages` with `state: open`.

### 3. Block level

Per page, section by section, with outline and both screenshots side by side: [block checks](references/block.md) B1 to B21.

### 4. Page level

First the reading pass (P22) on every page of the menu, its five answers per page in the report. Then the sequence of each page and the [page checks](references/page.md) P1 to P28, with the [AI tells](references/ai-tells.md) counted per page.

### 5. Site level

[Site checks](references/site.md) S1 to S32, with the sequences of all pages side by side and the facts of the site in one list.

### 6. Weigh and report

Severity by the [scale](../leitvia-report/references/format.md#severity) and the column of the check; when unsure the lower. Then the report below.

### 7. Second pass

After the fixes, run the steps 2 to 6 once more on the changed pages and on the site level. A first pass misses faults; a fix makes new ones (a replaced pattern brings sample content, a new section repeats its neighbor). Two passes are the rule, a third only when the second still finds a high finding.

## Verification

- Every audited page has both screenshots, and you looked at each in full length.
- Every row of the report names a check ID, a place and a fix.
- Every high finding was seen twice: in the data and on the rendered page, or at both widths.
- The counts in the verdict match the rows of the tables.
- Nothing on the site changed: `leitvia/list-packages` with `state: open` shows no package of this run.

## Failure modes / debugging

- A section or image is blank in a screenshot: lazy images or an entry effect. The page check scrolls and reduces motion; with your own browser scroll at about 500 px per 250 ms and check `img.complete && naturalWidth > 0` before you call it empty.
- The page check exits with 2: no browser or no sitemap. Follow [run it](../leitvia-a11y/references/page-check.md#run-it); with pages from `leitvia/list-content` pass `--pages`.
- HTTP 401 on public pages: the folder protection is missing in the environment. Robots, sitemap and indexing checks on such a site are open, not failed.
- `leitvia/check-composition` names `unknownPattern`: the section was built by hand or by another tool; that is finding B16, and its build is judged from the screenshot. `pendingPattern` is a pattern that waits for approval: no finding of the page; list the `leitvia/pattern-approval` finding of `leitvia/audit-site` once, with its link, as an open decision.
- `leitvia/check-composition` with `post` ends in `leitvia_invalid_input`: no section of the page comes from a pattern. That is B16 for every section; judge the sequence (P1) from the outline and the screenshots.
- `leitvia_rate_limited`, or over OAuth HTTP 429 with `Retry-After`: wait that long and read again.
- `leitvia_no_contract`: the active theme is not Leitvia; the audit ends with that sentence.

## Report

In the chat or as a Markdown file, in the language of the person. Order:

1. **Verdict** with the counts of high, medium and low findings and the date: one line for the site, counted from the pages of the menu and the templates only, then one line each for built pages, legacy pages and posts. Legacy content left unchanged on a menu page (raw px or hex values, warnings of `leitvia/content-tokens`) counts medium and stands apart from the sections built in this run.
2. **Site**: one table of the site findings.
3. **Per page**, the page with the most severe findings first, one table each. A page without findings gets one line.
4. **Open decisions** for the person (facts, rights, legal texts, plugins).
5. **Open checks**: what you could not test and why. Always a line for hover, focus and keyboard (B19) when no keyboard test ran.
6. **Hints**: patterns or blocks of an add-on the site does not have that would carry a section better. Hints never count for the verdict.

| Section | Finding | Severity | Fix |
|---|---|---|---|
| Position and pattern slug or heading | Check ID, what is wrong, where it shows (width) | High, medium or low | Pattern, edit, site style or product, and the skill that does it |

Verdict:

| Verdict | Threshold |
|---|---|
| Not ready | A high finding, a page with a composition `score` below `min_score` that the rendered page confirms, or a page with five or more AI tells (P21) |
| Ready with open points | No high finding, at most two medium findings per page and ten on the whole site |
| Ready once site style is transferred | As Ready with open points, but high findings remain that need only a rule of the operator in the [site style](../leitvia-page/references/deviations.md#a-site-style-finding); name who takes that last step |
| Ready | No high and no medium finding, and no open check on a main page |

No verdict says ready before every page of the menu has its reading pass (P22). An open decision does not change the verdict, but the site goes to nobody outside before the person has answered it.

## Escalation

Stop at these checkpoints ([kinds](../../handbook/README.md#rules-for-every-task)), then continue with the answer or the state reached:

- **Scope** (approval): a site with more than 30 published pages: all, or the selection of step 1.
- **Level** (approval): all three levels, or block and page for single pages.
- **Browser** (person): no browser for the page check and the screenshots: wait for one, or audit the data only.
- **Facts** (approval): no briefing or source for the facts of the site: which page or document counts.

## Unattended

| Checkpoint | Answer without a person |
|---|---|
| Scope | The selection of step 1; name the pages left out. |
| Level | All three levels. |
| Browser | Audit the data only, list every screenshot check as open, and give no verdict better than Ready with open points. |
| Facts | The contact page and the legal pages count; every fact that differs elsewhere is a finding, every fact without any source an open decision. |
