# leitvia/update-site-values

Generated from Leitvia Studio 1.3.80. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Update site values.** Sets values of site settings of the content model declared with bindable true, the values blocks show on every page through the binding source leitvia/setting, such as opening hours or a phone number. values names them by key; the settings you leave out stay. Each value follows the field type of its setting, an empty string empties a text. leitvia/get-content-model returns the values as settings_values and their hash as settings_hash, the base_hash. Like every setting it waits in a change package for a person, and leitvia/rollback undoes it once applied. Declare a new setting with leitvia/define-content-type first. date_format and time_format set the formats of WordPress for dates and times, such as j. F Y and H:i; with Polylang a page in another language shows the formats of its language while nobody chose them.

MCP tool `leitvia-update-site-values`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `values` | object | yes | New values by setting key, for example {"opening_hours": "Mon to Fri 8 to 18"}; only settings with bindable true, and date_format and time_format of the site (PHP date characters, such as j. F Y). |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
