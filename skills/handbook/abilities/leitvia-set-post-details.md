# leitvia/set-post-details

Generated from Leitvia Studio 1.3.75. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set post details.** Sets texts and choices of every single post in the theme Leitvia: the labels before the publish and update date in byline and sidebar, such as "As of %s" for the date of the last update, the heading of the related posts below the post, where they come from (categories: all categories of the post, primary: its primary category from Yoast SEO or Rank Math, else its first, tags: its tags) the aspect ratio of the featured image above the text (auto keeps the ratio of each image) and where the featured image stands on the page of its post (featured_image) and of a page (page_featured_image): top where the template has it, after_first after the first block of the content (the lead or the first section), hidden for none; one post or page takes its own with featured_image_place of leitvia/update-content. author, reading_time and author_box (shown or hidden) switch the author in byline and sidebar, the reading time in the byline and the box About the author below the text, for posts that are no articles, such as the dates of a shop; the dates stay. Only the fields you send change; "" brings back the default of the theme. leitvia/get-template with template single returns the values in effect as post_details. Blocks after the text or in the sidebar go into the template parts post-after-content and post-aside (leitvia/update-template-part). base_hash is empty. Like every setting it waits in a change package for a person.

MCP tool `leitvia-set-post-details`, REST POST. Annotations: readonly false, destructive true, idempotent false.

| Input | Type | Required | Description |
|---|---|---|---|
| `published_label` | string, max length `60`, pattern `^$\|^[^%]\*%s[^%]\*$` |  | Label of the publish date with the placeholder of the date, such as Published %s; "" for the default. |
| `updated_label` | string, max length `60`, pattern `^$\|^[^%]\*%s[^%]\*$` |  | Label of the date of the last update with the placeholder of the date, such as As of %s; "" for the default. |
| `related_heading` | string, max length `80` |  | Heading of the related posts, such as More from this category; "" for the default. |
| `related_by` | one of `categories`, `primary`, `tags` |  | Where the related posts come from: categories (the default), primary or tags. |
| `image_ratio` | one of `auto`, `1`, `4/3`, `3/2`, `16/9`, `21/9` |  | Aspect ratio of the featured image above the text, 16/9 by default; auto keeps the ratio of each image. |
| `featured_image` | one of `top`, `after_first`, `hidden` |  | Where the featured image stands on the page of a post: top (the default), after_first (after the first block of the content, such as the lead) or hidden. |
| `page_featured_image` | one of `top`, `after_first`, `hidden` |  | Where the featured image stands on a page: top (the default), after_first (after the first section of the content) or hidden. |
| `author` | one of `shown`, `hidden` |  | The author (By name) in the byline and the sidebar of a post: shown (the default) or hidden, such as for posts that are dates of a shop. |
| `reading_time` | one of `shown`, `hidden` |  | The reading time in the byline of a post: shown (the default) or hidden. |
| `author_box` | one of `shown`, `hidden` |  | The box About the author below a post and a page with the template page-article: shown (the default) or hidden. |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
