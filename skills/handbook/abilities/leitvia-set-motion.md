# leitvia/set-motion

Generated from Leitvia Studio 1.3.67. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set motion.** Sets the motion of the whole site: off (no effect on scroll and no hover motion of the theme), subtle (800 ms, the default) or bold (twice the way, 1200 ms). It is the strength and duration of every effect of leitviaAnimation without leitviaMotion, so one setting keeps the motion of all pages the same. When a person wants more or less motion, change this setting instead of giving single blocks effects or leitviaMotion. reading_progress and page_transition switch the two motions of the whole site, both off by default and both without effect while motion is off; send motion as it is to change only them. base_hash is empty. Like every setting it waits in a change package for a person.

MCP tool `leitvia-set-motion`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `motion` | one of `off`, `subtle`, `bold` | yes | off, subtle or bold. |
| `reading_progress` | boolean |  | A thin line in the accent color at the lower edge of the header that grows as a post or an article page scrolls. For long reads, guides and blogs; off for short pages. |
| `page_transition` | boolean |  | From one page of the site to the next the old content fades out in 100 ms and the new one fades in after it in 150 ms, one after the other, so no two headings stand over each other; header and footer stand still. For sites that should feel of one piece; off in calm sectors. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
