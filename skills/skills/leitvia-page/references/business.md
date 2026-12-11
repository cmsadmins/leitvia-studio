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

- **Stage:** `leitvia/hero-cover-image-facts` and `leitvia/hero-split-image-facts` add two to four figures below the lead; `leitvia/hero-centered-soon` opens a page before an opening or a launch with the date and a button to the waiting list.
- **People and partners:** `leitvia/proof-team-bio` gives each person two sentences, a direct phone number and an email link; `leitvia/proof-logos-tiers` shows sponsors or partners in two levels, each with its subheading.
- **Prices and dates:** `leitvia/content-price-list-services` lists services in groups with duration and a starting price; `leitvia/content-feature-tabs-program` has one tab per day of a programme with time, title and person; `leitvia/content-changelog-labels` starts each change with New, Improved or Fixed.
- **Place and reviews:** `leitvia-studio/content-location-map` puts address and the way there next to a map that loads after consent (set the marker to the real place); `leitvia-studio/proof-rating-reviews` shows three real reviews with stars of a course, product or book, never of the business itself.

## Speakers, trainers and authors

A person who speaks, trains or writes sells formats and shows proof.

- **Formats:** `leitvia/offer-pricing-3` with one card per format (talk, workshop, coaching), the facts duration, place, group and result as the features in the same order on every card, the price or On request. Each button links to the contact page with `?topic=<format>`, so the form opens with that format chosen ([contact form](contact-form.md)); the format must be one of `subjects` word for word. A comparison feature by feature is `leitvia/content-comparison`.
- **Book:** `leitvia/content-media-pair` or a text section beside the cover, with publisher, year, pages and ISBN as a list and the links to publisher and bookshops as buttons.
- **Press:** `leitvia/content-downloads` for press photos and a short bio as a file, the coverage as a list of links with medium and date.
- **Topics:** each topic the person offers is a category with a description; its archive is the hub of the topic with an optional offer ([topic hubs](blog.md#topic-hubs)).

The skill of the add-on, when installed, names sections made for these pages.
