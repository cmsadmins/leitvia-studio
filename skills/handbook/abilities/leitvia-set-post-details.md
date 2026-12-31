# leitvia/set-post-details

Generated from Leitvia Studio 1.3.86. Do not edit. Group: Set up. How to call abilities, hashes, autonomy and rejections: [agent handbook](../README.md).

**Set post details.** Sets texts and choices of every single post in the theme Leitvia: the labels before the publish and update date in byline and sidebar, such as "As of %s" for the date of the last update, the heading of the related posts below the post, where they come from (categories: all categories of the post, primary: its primary category from Yoast SEO or Rank Math, else its first, tags: its tags) the aspect ratio of the featured image above the text (auto keeps the ratio of each image) and where the featured image stands on the page of its post (featured_image) and of a page (page_featured_image): top where the template has it, after_first after the first block of the content (the lead or the first section), hidden for none; one post or page takes its own with featured_image_place of leitvia/update-content. author, reading_time and author_box (shown or hidden) switch the author in byline and sidebar, the reading time in the byline and the box About the author below the text, for posts that are no articles, such as the dates of a shop; the dates stay. updated, byline, author_photo, comments_count, excerpt, breadcrumb_title, tags, post_navigation, contents and contents_heading shape the rest of the post, card_excerpt, card_date and card_read_more the post card of archives, search_results the search, category_chips and category_lead the category pages: use them instead of a changed template, which gets no updates of the theme any more. Only the fields you send change; "" brings back the default of the theme. leitvia/get-template with template single returns the values in effect as post_details. Blocks before or after the text or in the sidebar go into the template parts post-before-content, post-after-content and post-aside, blocks above the list of a category page into category-intro; all four are empty at first (leitvia/update-template-part). base_hash is empty. Like every setting it waits in a change package for a person.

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
| `updated` | one of `shown`, `hidden` |  | The date of the last update in byline and sidebar: shown (the default) or hidden. The structured data keep it. |
| `byline` | one of `sidebar`, `title` |  | Where author and dates stand on large screens: sidebar (beside the text, the default) or title (one line under the title at every width). |
| `author_photo` | one of `shown`, `hidden` |  | The photo of the author from the media library in the byline, the box About the author and on the author page: hidden (the default) or shown. An author without a photo there shows none; nothing loads from Gravatar. |
| `comments_count` | one of `shown`, `hidden` |  | The number of comments with a link to them at the end of the byline: hidden (the default) or shown. Posts closed for comments show none. |
| `excerpt` | one of `shown`, `hidden` |  | The own excerpt under the title of a post: shown (the default) or hidden. Cards and search engines keep it. |
| `breadcrumb_title` | one of `shown`, `hidden` |  | The title of the post as the last step of its breadcrumbs: shown (the default) or hidden. |
| `tags` | one of `shown`, `hidden` |  | The tags below the text of a post: shown (the default) or hidden, such as when tags only pick posts for the start page. |
| `post_navigation` | one of `shown`, `hidden` |  | The links to the previous and next post: shown (the default) or hidden. |
| `contents` | one of `auto`, `collapsed` |  | The table of contents beside the text of a post: auto (the default, closed from 12 entries) or collapsed (one closed line above the text on small screens however short it is, always open beside the text on large ones). |
| `contents_heading` | string, max length `40` |  | Name of every table of contents, such as Contents; "" for the default On this page. |
| `card_excerpt` | one of `shown`, `hidden` |  | The excerpt on the post card of archives, search and related posts: shown (the default) or hidden. |
| `card_date` | one of `shown`, `hidden` |  | The date on that card: shown (the default) or hidden. |
| `card_read_more` | one of `shown`, `hidden` |  | The line Continue reading on that card: shown (the default) or hidden. The title links the whole card either way. |
| `search_results` | one of `list`, `cards` |  | How the search lists its results: list (the default, without images) or cards (the post card with its image). |
| `category_chips` | one of `all`, `children` |  | The chips on a category page: all categories (the default) or only the children of the current one; a category without children shows none. |
| `category_lead` | string, max length `120`, pattern `^$\|^[a-z0-9_-]+:[^\s:]+$` |  | A term as taxonomy:slug, such as format:test: its latest post in the category or below opens the category page as a large card and is left out of the list; "" for none (the default). |
| `base_hash` | string | yes | Hash of the target as last read; empty for a new object. |
| `package` | string, max length `64` |  | Key of the task: every write with the same key waits in one change package, even where it could go live. |

Output: the write result. Its fields: [Write results](../README.md#write-results).
