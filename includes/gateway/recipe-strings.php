<?php
/**
 * Texts of the base recipes, listed for the extraction of translatable strings. Recipes::localized() translates them
 * in the language of the site; titles carry the context "recipe title". tests/unit/recipe-strings.test.mjs checks
 * that every text of recipes/<name>/recipe.json is listed here once and nothing else.
 *
 * @package LeitviaStudio
 */

defined( 'ABSPATH' ) || exit;

return array(
	// Recipe Blog.
	_x( 'Blog', 'recipe title', 'leitvia-studio' ),
	__( 'A personal or team blog: the latest posts on the front page, an about page and a contact page.', 'leitvia-studio' ),
	__( 'About', 'leitvia-studio' ),
	__( 'Contact', 'leitvia-studio' ),
	__( 'Imprint', 'leitvia-studio' ),
	__( 'Please note: this page is a placeholder and not a valid imprint yet. Check the details and complete them before the site goes live.', 'leitvia-studio' ),
	__( 'Who is responsible for this site', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( '{organization_name}, {organization_legal_form}, {organization_street}, {organization_postal_code} {organization_city}', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( 'Commercial register: {organization_register}', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( 'Phone: {organization_phone}', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( 'E-mail: {organization_email}', 'leitvia-studio' ),
	__( 'Privacy policy', 'leitvia-studio' ),
	__( 'Please note: this page is a placeholder and not a valid privacy policy. Replace it before the site goes live.', 'leitvia-studio' ),
	__( 'Who is responsible for your data', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( 'Responsible for the data processed on this site is {organization_name}, {organization_street}, {organization_postal_code} {organization_city}.', 'leitvia-studio' ),
	__( 'Placeholder: which personal data the site processes, on which legal basis and for how long.', 'leitvia-studio' ),
	__( 'Placeholder: which service providers receive data, and the rights of the people concerned.', 'leitvia-studio' ),
	/* translators: Keep the placeholders in braces, such as {organization_name}, as they are. */
	__( 'For questions about your data write to {organization_email}.', 'leitvia-studio' ),
	__( 'Accessibility statement', 'leitvia-studio' ),
	// Recipe Company.
	_x( 'Company', 'recipe title', 'leitvia-studio' ),
	__( 'A company or agency site: a home page that routes to services, about and contact, plus an imprint.', 'leitvia-studio' ),
	__( 'Home', 'leitvia-studio' ),
	__( 'See our services', 'leitvia-studio' ),
	__( 'Services', 'leitvia-studio' ),
	// Recipe Documentation.
	_x( 'Documentation', 'recipe title', 'leitvia-studio' ),
	__( 'Product documentation: a home page, a documentation section with a page tree and search beside the content, and a contact page.', 'leitvia-studio' ),
	__( 'Documentation', 'leitvia-studio' ),
	__( 'Getting started', 'leitvia-studio' ),
	__( 'Configuration', 'leitvia-studio' ),
	__( 'Changelog', 'leitvia-studio' ),
	// Recipe Publication.
	_x( 'Publication', 'recipe title', 'leitvia-studio' ),
	__( 'A news site or magazine with the transparency pages that Google News looks for: editorial standards, authors, contact and imprint. The latest articles live on a news page.', 'leitvia-studio' ),
	__( 'News', 'leitvia-studio' ),
	__( 'Editorial standards', 'leitvia-studio' ),
	__( 'How we report, check and correct', 'leitvia-studio' ),
	__( 'We publish what we can confirm from our own reporting or from at least two independent sources.', 'leitvia-studio' ),
	__( 'Opinion pieces are marked as opinion. Sponsored content is labelled and kept apart from reporting.', 'leitvia-studio' ),
	__( 'Every article shows when it was published and when it was last updated.', 'leitvia-studio' ),
	__( 'When we get something wrong, we correct it in the article and say what changed and when.', 'leitvia-studio' ),
	__( 'Authors', 'leitvia-studio' ),
	__( 'The people who write for us', 'leitvia-studio' ),
	__( 'Every article names its author in the byline, and the name links to the author\'s page.', 'leitvia-studio' ),
	__( 'Each author page shows a short biography and every article by that person, newest first.', 'leitvia-studio' ),
	__( 'Authors write about subjects they know from their own work or research and name the sources they draw on.', 'leitvia-studio' ),
	__( 'To reach an author, use the contact page and we will forward your message.', 'leitvia-studio' ),
	__( 'Publisher and editor in charge', 'leitvia-studio' ),
	// Recipe Shop.
	_x( 'Shop', 'recipe title', 'leitvia-studio' ),
	__( 'An online shop with WooCommerce: the shop header with search, account and mini cart, a home page that leads into the catalogue, about and contact, and the legal pages a shop needs as placeholders to replace. WooCommerce data sharing is switched off.', 'leitvia-studio' ),
	__( 'Restocked every month.', 'leitvia-studio' ),
	__( 'Questions before you order', 'leitvia-studio' ),
	__( 'Not sure which product fits? Ask us.', 'leitvia-studio' ),
	__( 'Shipping', 'leitvia-studio' ),
	__( 'Placeholder: what shipping costs and how long it takes.', 'leitvia-studio' ),
	__( 'Returns', 'leitvia-studio' ),
	__( 'Placeholder: how many days customers have to return an order.', 'leitvia-studio' ),
	__( 'Payment', 'leitvia-studio' ),
	__( 'Placeholder: the payment methods your shop offers.', 'leitvia-studio' ),
	__( 'Every page of the checkout is encrypted.', 'leitvia-studio' ),
	__( 'Where we ship from', 'leitvia-studio' ),
	__( 'Placeholder: where you pack and send the orders.', 'leitvia-studio' ),
	__( 'Placeholder: how fast you answer questions.', 'leitvia-studio' ),
	__( 'Write to us about sizes, materials or delivery.', 'leitvia-studio' ),
	__( 'Contact us', 'leitvia-studio' ),
	__( 'Placeholder: who makes what this shop sells', 'leitvia-studio' ),
	__( 'This page is a placeholder. Replace it with the story of your shop before it goes live.', 'leitvia-studio' ),
	__( 'Browse the shop', 'leitvia-studio' ),
	__( 'Placeholder: replace this text with your story', 'leitvia-studio' ),
	__( 'Who runs the shop, since when and where the products are made.', 'leitvia-studio' ),
	__( 'What the products are made of and how they are made.', 'leitvia-studio' ),
	__( 'What customers can rely on, in facts you can back up.', 'leitvia-studio' ),
	__( 'How customers reach you with questions before and after an order.', 'leitvia-studio' ),
	__( 'Placeholder: replace this text with your contact details', 'leitvia-studio' ),
	__( 'This page is a placeholder. Replace it before the shop goes live.', 'leitvia-studio' ),
	__( 'E-mail address and phone number for questions about products and orders.', 'leitvia-studio' ),
	__( 'Postal address, and opening hours if customers can visit.', 'leitvia-studio' ),
	__( 'How soon you answer, and where to find shipping and returns.', 'leitvia-studio' ),
	__( 'Who is responsible for this shop', 'leitvia-studio' ),
	__( 'Placeholder: which data the shop processes for orders, payment and shipping, on which legal basis and for how long.', 'leitvia-studio' ),
	__( 'Terms and conditions', 'leitvia-studio' ),
	__( 'Placeholder: replace this text with your terms and conditions', 'leitvia-studio' ),
	__( 'This page is a placeholder and not valid terms. Replace it before the shop goes live.', 'leitvia-studio' ),
	__( 'Who the contract is with and how it comes about when an order is placed.', 'leitvia-studio' ),
	__( 'Prices, payment, delivery and retention of title.', 'leitvia-studio' ),
	__( 'Warranty, liability and how disputes are resolved.', 'leitvia-studio' ),
	__( 'Right of withdrawal', 'leitvia-studio' ),
	__( 'Placeholder: replace this text with your cancellation policy', 'leitvia-studio' ),
	__( 'This page is a placeholder and not a valid cancellation policy. Replace it before the shop goes live.', 'leitvia-studio' ),
	__( 'The withdrawal period and when it starts.', 'leitvia-studio' ),
	__( 'How customers declare the withdrawal, with the model withdrawal form.', 'leitvia-studio' ),
	__( 'What happens to payments and goods after a withdrawal, and any exceptions.', 'leitvia-studio' ),
	__( 'Shipping and payment', 'leitvia-studio' ),
	__( 'Placeholder: replace this text with your shipping and payment details', 'leitvia-studio' ),
	__( 'The countries you deliver to, shipping costs and delivery times.', 'leitvia-studio' ),
	__( 'The payment methods you accept and when payment is due.', 'leitvia-studio' ),
	__( 'Any restrictions, such as items that cannot be shipped to some countries.', 'leitvia-studio' ),
);
