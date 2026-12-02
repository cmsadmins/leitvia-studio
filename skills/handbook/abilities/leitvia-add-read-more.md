# leitvia/add-read-more

Generated from Leitvia Studio 1.3.67. Do not edit. Group: Maintain. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Add read more.** Gives the post teasers of many posts their call to action: every query loop built as cards (a featured image, an excerpt or one group as the card) whose post template has no core/read-more gets one as the last block of its card (the one group of the post template, else the post template itself), as the teaser patterns of the theme have it. Lists of titles, such as title and date only or a block with the attribute display list, stay as they are; block in an item names one loop of that post (ID or path ID of the core/query from leitvia/get-page-outline), which then gets the link even as a list. core renders it as a link with the post title for screen readers; text sets its words for all of them, such as "Visit the exhibition", without it the words of core. Loops that have one stay as they are. items take each post with its hash from leitvia/list-content or leitvia/get-page-outline; a post without such a loop is refused with nothing_to_fix, the others go on. With a package key every change waits in that change package, where leitvia/get-package shows the diff per post. One loop gets it with the edit insert of leitvia/update-block.

MCP tool `leitvia-add-read-more`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `items` | array of object { post\*, base_hash\*, block }, min items `1`, max items `50` | yes | Posts whose query loops get a read more link, each with its hash. |
| `text` | string, min length `1`, max length `60`, pattern `^[^\<>]\*$` |  | Words of the link, the same in every loop, such as Visit the exhibition; left out, the words of core. |
| `base_hash` | string |  | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: a write with a key always goes into the change package of that key, even where the autonomy would allow it live, and operations with the same key share that package. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
