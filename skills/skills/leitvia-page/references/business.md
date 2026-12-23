# Business pages

Details for `leitvia-page`. Read this for a business whose history and craft sell it: a workshop in its second or third generation, a builder, a bakery, a family company. Also for a part of a business with its own audience, and whenever a page goes out with sample images or texts.

## Business with a history

1. **Stage:** `leitvia/hero-cover-image` with a real photo of the work or the team; one sentence on what the business does and where, one button to the inquiry. A dark stage is a dark token set (Leitvia Pro brings `workshop-dark`, the colors of the brand go on top), not the inverse style on every section. Light and dark bands then alternate: after the page exists, set `className` `is-style-inverse` on the group of a section with `leitvia/update-block`, `null` takes it off.
2. **Figures:** `leitvia-studio/content-stats-counter`, only with figures the person gave (year of foundation, people, projects). No figure without a source.
3. **History:** `leitvia-studio/content-timeline`, one entry per time with its year, a heading and one or two sentences; four to six entries, with `remove` or `repeat`. Leitvia Pro adds a history pattern with a large photo per station; its skill names it. Years and stations are facts of the person, like figures.
4. **How a job runs:** `leitvia/content-steps`; with a photo or a drawing per step `leitvia/content-steps-images`, three to five steps on one screen (`remove` or `repeat` a column, a title of a few words, one or two sentences). With Leitvia Pro a scroll story, but only when every step needs a large photo and a longer text; never one section with a large photo per step.
5. **Proof and close:** projects with place and year (many photos of one service: `leitvia/content-gallery`, see [photo collage and gallery](photo-collage.md)), testimonials, then the inquiry. One strong quote: `leitvia/proof-testimonial`. Two or three: `leitvia/proof-testimonials-grid`, the longest in the large slot. Four to six long quotes: a slider block when `leitvia/list-blocks` lists one, one quote per slide with its name; otherwise the grid with the three strongest and the rest on the page of references. Never two of these bands next to each other, both are dark. Inquiries with photos or in several steps: [Gravity Forms](gravity-forms.md).

Cards for services or plans: `is-style-card` on each group of a grid, `is-style-card-accent` on the one that stands out (at most one per row, it takes the primary button, the others outline buttons). Two quotes of the same weight keep the same `fontSize`; set the large one of `leitvia/proof-testimonials-grid` to the size of the others, or `null`. Eyebrows above headings, over price hints and as footer heads are paragraphs with `is-style-eyebrow` typed in normal case; the style sets the capitals. Without capitals: `is-style-label` (the line above the title of hero-text, hero-centered and hero-editorial, the labels of content-answer-facts) keeps normal case in the ui font; switch either way with a `className` edit (`{ "block": "p:0.0.0", "attributes": { "className": "is-style-eyebrow" } }` for capitals, `is-style-label` without). Pages built before keep the capitals they had. Leitvia Pro adds sections for a sober company site (stage with a box, cards with icons, price cards, panels on a photo); its skill names them.

A cover on the inverse style keeps its overlay at 70 % or more; the theme raises lower values on inverse covers, so a light photo never takes the text below 4.5:1.

## Sub-brand

A part of the business with its own audience, such as the apprenticeship or a second trade, gets its own section or page, never its own design:

- the same token set, logo, header and footer as the rest of the site;
- its own tone in the texts: an apprenticeship speaks to school leavers in short sentences, and in the informal form where the language of the site has one;
- its own heading and, for a page of its own, its own entry in the navigation or the footer;
- a logo of its own only when the person supplies it and asks for it; then it stands in the section, never in the header.

Job openings of the sub-brand: one page per position, structured data in [job postings](../../leitvia-seo-geo/references/local-business.md).

## Sample images and sample texts

Until the person sends real photos and texts, a page may carry samples, marked so nobody takes them for the real thing:

- **Alt text** of a sample image starts with "Sample image:" in the language of the page, then what it shows.
- **Media library:** add it with `leitvia/add-media` and a `title` that starts with "Sample", so the person finds and replaces every one.
- **Texts:** a text you wrote without a source is a question in your report, with its block. Never sample figures, names, prices, quotes or testimonials; those slots stay out until the person gives them.
- **Acceptance:** before the page is published, the report lists every sample image and every sample text with page and block; the person replaces or approves each. A published page with a sample left is a finding of your report.

## Variants with more facts

A slug with a suffix is a variant of its pattern; take it only when the person gave the facts it needs, else the plain pattern.

- **Stage:** `leitvia/hero-cover-image-facts` and `leitvia/hero-split-image-facts` add two to four figures below the lead, `leitvia/hero-text-facts` four figures below a stage without an image; `leitvia/hero-split-panel` puts a short list on the dark band beside the text (recent activity, a live log, results of a check) where a product has no photo, and with `className` `is-style-card` on its panel group (`p:0.0.1.0`) a light field instead (a code example, a note, a search), so the page head has no second dark ground; its heading is the h1 of the page, keep `level` 1 under a template without a title such as `page-landing`; `leitvia/hero-centered-soon` opens a page before an opening or a launch with the date and a button to the waiting list.
- **People and partners:** `leitvia/proof-team-bio` gives each person two sentences, a direct phone number and an email link; `leitvia/proof-logos-tiers` shows sponsors or partners in two levels, each with its subheading.
- **Prices and dates:** `leitvia/content-price-list-services` lists services in groups with duration and a starting price; `leitvia/content-feature-tabs-program` has one tab per day of a programme with time, title and person; `leitvia/content-changelog-labels` starts each change with New, Improved or Fixed.
- **Place and reviews:** `leitvia-studio/content-location-map` puts address and the way there next to a map that loads after consent (set the marker to the real place); `leitvia-studio/proof-rating-reviews` shows three real reviews with stars of a course, product or book, never of the business itself.
- **Closing band:** `leitvia/cta-banner-inverse` is `leitvia/cta-banner` on the dark band (role `band`) when a full accent band is too loud for the brand; `leitvia/cta-banner-row` puts heading and sentence beside two buttons in one row.
- **Header with an account:** `leitvia/header-cta-link` adds a plain text link such as Log in before the button of `header-cta`; the menu button stays at the outer edge on phones, a language switcher before it.
- **Footer:** `leitvia/footer-mega` has the site logo on top of the brand column and holds up to five plain link columns in one even grid beside it, in one row from 1280 px; its last column lists product logos (block style Logo row), each image linked to its product with the product name as alt, and a row of trust facts with check marks stands beside the copyright line. Without product logos `remove` that column. A logo file made for dark grounds takes the image style Light, so it keeps its colors; a two-colored site logo with its own light file goes in as an Image block in place of the site logo.

## Product and software pages

- **Without eyebrow:** every hero works without its eyebrow; `remove` it when the design has none, never put a line of words joined by dots in its place.
- **Stage with a dark panel:** a product that shows itself at work takes a panel beside the text: a short list or log `leitvia/hero-split-panel`, many parts or checks as tiles `leitvia/hero-split-panel-tiles`, a few events in columns `leitvia/hero-split-panel-table`. Both variants open without an eyebrow and close with a row of check marks below the buttons (list style Checklist row). The log table of the panel keeps every word whole; where the panel is narrower than 26rem (phones, tablets beside the text) it shows only its first column and the last two, so keep time first and event and status last.
- **Rows instead of cards:** ways into an offer for different visitors (I run a shop, I work in a team) read as rows over the full width with `leitvia/content-row-list` (icon, title, one sentence, a link at the end); problems a product solves or features of a plan with a badge per row (Included in Free) take `leitvia/content-row-list-badges`. Cards in a grid of three plus one never stand in for them. A line below the heading or below the rows (a short intro, a link to more tools) is a paragraph inserted after the heading or after the rows; it takes the wide width of the section by itself, as in `leitvia/content-steps-labels`.
- **Figures beside the heading:** `leitvia/content-stats-beside` sets heading and lead on the left third and four figures in one row on the right; `content-stats` puts the heading above them. Without a heading of its own (the lead alone beside the figures) `remove` the h2 (`p:0.0.0.0`).
- **Points beside the heading:** what one feature or plan covers, four points of a title and one sentence each, two by two under fine lines beside heading and lead: `leitvia/content-points-beside`. Not `content-answer-facts` with `columns` 2, which puts the heading above.
- **Product family:** products or brands with a logo and a page each take `leitvia/teaser-logo-cards` (heading with a link to the overview at the end of its row, cards three across over the wide width). Each logo goes as an Image block into the small Logo row group of its card: the font size of that group sets the height, so leave the height of the image empty. A logo alone in its group may take the width of the card, and keeps the shared height of the row, so lockups up to about 10:1 stand at full height three across; longer ones (12:1 to 16:1) all stand at one height in their grid, the height at which the widest of the grid fits the card (about 18 px at 16:1 three across at 1440 px), so set nothing per logo; for their full height set `columns` 2 on the grid. Never give the logo of a card a width or height of its own. Product logos in a column of `leitvia/footer-mega` (a vertical Logo row) all stand at one height, at least 1.375em of the meta size (16:1 at about 22 px at 1440 px): the column takes the width it needs beside the links, or a row of its own below them where the footer is narrower. Never set a width or height on these images. A logo with a `height` and no `width` (a lockup at 1.5rem in a mega menu or a link list) keeps that height and takes the width of its aspect ratio.
- **Quiet steps and a closing row:** `leitvia/content-steps-labels` gives each step a small Step label and a line, the first one in the accent, instead of big numbers; `leitvia/cta-banner-row` closes with heading and sentence on the left and two buttons side by side on the right, without an eyebrow.

## Speakers, trainers and authors

A person who speaks, trains or writes sells formats and shows proof.

- **Formats:** `leitvia/offer-pricing-3` with one card per format (talk, workshop, coaching), the facts duration, place, group and result as the features in the same order on every card, the price or On request. Each button links to the contact page with `?topic=<format>`, so the form opens with that format chosen ([contact form](contact-form.md)); the format must be one of `subjects` word for word. A comparison feature by feature is `leitvia/content-comparison`.
- **Book:** `leitvia/content-media-pair` or a text section beside the cover, with publisher, year, pages and ISBN as a list and the links to publisher and bookshops as buttons.
- **Press:** `leitvia/content-downloads` for press photos and a short bio as a file, the coverage as a list of links with medium and date.
- **Topics:** each topic the person offers is a category with a description; its archive is the hub of the topic with an optional offer ([topic hubs](blog.md#topic-hubs)).

The skill of the add-on, when installed, names sections made for these pages.
