# leitvia/set-variation

Generated from Leitvia Studio 1.3.75. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set style variation.** Applies a style variation of the contract to the global styles of the active theme: a full variation replaces them, a colors or typography variation replaces only its part. Names come from the style variations of leitvia/get-contract. heading and body set fonts of leitvia/list-fonts for headings and text over that. It replaces the presets of an active token set, which notice then names: set the variation first and the token set after it. The base hash is the hash of the global styles. leitvia/get-tokens returns it as hash.

MCP tool `leitvia-set-variation`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `variation` | string, pattern `^[a-z0-9-]+$` | yes | Slug of a style variation from leitvia/get-contract. |
| `colors` | string, pattern `^[a-z0-9-]+$` |  | Slug of a colors variation laid over the style variation. |
| `typography` | string, pattern `^[a-z0-9-]+$` |  | Slug of a typography variation laid over the style variation. |
| `heading` | string, pattern `^[a-z0-9-]+$` |  | Slug of a font from leitvia/list-fonts for headings, laid over the variations: it replaces the font of the preset heading. |
| `body` | string, pattern `^[a-z0-9-]+$` |  | Slug of a font from leitvia/list-fonts for text, laid over the variations: it replaces the font of the preset body. |
| `accent_font` | string, pattern `^[a-z0-9-]+$` |  | Slug of a font from leitvia/list-fonts for the accent role (fontFamily accent: lettering such as a founding year or a claim), laid over the variations; without it the role follows the font of the headings. |
| `accent` | string, pattern `^#[0-9a-fA-F]{6}$` |  | Own accent color as #rrggbb. Leitvia picks white or ink as text color on it and refuses colors where neither reaches 4.5:1. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
