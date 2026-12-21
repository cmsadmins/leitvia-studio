# Full pages of a plugin

Details for code that renders a page of its own on a Leitvia site, such as a login, an account area or a booking flow of a plugin. Leitvia is a block theme: it has no `header.php` and no `footer.php`. `get_header()` and `get_footer()` then load the old fallback of core (`wp-includes/theme-compat/`, with a deprecation notice): a bare classic header without the header and footer template parts, without the navigation and often without the styles of the blocks. Never build a page on them.

## App pages: the template page-app

Logged-in pages that a plugin fills with a shell of its own (a dashboard with a sidebar, a customer portal, an account area) take the template `page-app` of the theme: the slim part `header-app` (site logo, an optional context label such as Dashboard, small text links out of the app, a slot for a language switcher and the login or logout link), the content over the full width with no page title, no breadcrumbs and no text width, and the quiet part `footer-app` (copyright, privacy policy, cookie settings). The page holds only the block or shortcode of the plugin.

- On a site: create the page with the shortcode block of the plugin as its only content and set `template: "page-app"` in `leitvia/update-content`. The plugin renders its own `h1`; the template prints none, and where the rendered content has no `h1` (an account form) the theme puts the page title before it as a visually hidden `h1`. The structure check renders no shortcodes (their output depends on the visitor), so a page without an `h1` of its own but with a registered shortcode gets the note `leitvia_h1_of_plugin` of `leitvia/page-structure` instead of the error; a note holds no write back. Then open the page as a visitor and check that the plugin prints exactly one `h1`; never add an `h1` of your own above the shortcode, or the page has two.
- In code: put `page-app` first in the hierarchy of the request (`page_template_hierarchy`, see below), so the page needs no setting.
- Change the context label and the links of `header-app` with `leitvia/update-template-part`; a language switcher goes into its empty group named Language switcher. The Login/out block is the account area; a plugin with an account menu of its own replaces it there.
- The menu of `header-app` holds its links itself: set their `label` and `url` with `edits` at their path IDs, and an icon before the text with `attributes.leitviaIcon` (a name of the icon set, such as `book-open` for the documentation, [attributes](../../leitvia-page/references/block-edits-attributes.md)). Every link needs a target: the pattern shows Documentation only when the site has a documentation (archive of a type `docs`, a page `docs` or `documentation`), and `leitvia/audit-site` reports a link without an address or with `#` alone in a header or footer part (`leitvia/empty-link`). On phones the links go into the menu button, which opens the overlay of the header (`overlay` `navigation-overlay`) with the same links, also when the saved part `navigation-overlay` holds the site menu (a `ref`): the links of the app header win there. A saved `header-app` from before keeps the centred overlay of core until its navigation gets it: one edit at the navigation block with `attributes: { "overlay": "navigation-overlay" }` (`overlayMenu` `mobile` is the default and needs no edit).
- The plugin keeps its own layout inside the content: give its outer element no width of the theme and no `alignwide`; the template sets none.

## Block template of the plugin (preferred)

Register a block template (WordPress 6.7+) that holds the header and footer parts of the theme and a placeholder in between: a block of the plugin or a `core/shortcode` with its shortcode. The page then gets header, footer, global styles and block styles like every template of the theme, and a person can change the template in the Site Editor.

```php
add_action( 'init', function () {
	register_block_template(
		'my-plugin//my-plugin-account',
		array(
			'title'       => __( 'Account', 'my-plugin' ),
			'description' => __( 'The account area of My Plugin.', 'my-plugin' ),
			'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->
<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} -->
<main class="wp-block-group"><!-- wp:shortcode -->[my_plugin_account]<!-- /wp:shortcode --></main>
<!-- /wp:group -->
<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
		)
	);
} );

// Use it for the request of the plugin: put its slug (the part after //) first in the hierarchy.
add_filter( 'page_template_hierarchy', function ( array $templates ): array {
	return is_page( 'account' ) ? array_merge( array( 'my-plugin-account' ), $templates ) : $templates;
} );
```

- The slug after `//` must not collide with a template of the theme; a template of the theme or one saved in the Site Editor with the same slug wins.
- Pick the hierarchy filter of the request type (`page_template_hierarchy`, `single_template_hierarchy`, `404_template_hierarchy` for a route without a post, …), or pass `post_types` (`array( 'page' )`) so a person can choose the template for a page.
- `unregister_block_template()` on deactivation is not needed; the registration lives only while the plugin runs.

## PHP template (fallback)

When the plugin must keep a PHP template (`template_include`), render the parts yourself and **before** `wp_head()`: blocks enqueue their styles while they render, and a style enqueued after `wp_head()` arrives in the footer, too late for the first paint.

```php
add_filter( 'template_include', function ( string $template ): string {
	return is_page( 'account' ) ? __DIR__ . '/templates/account.php' : $template;
} );
```

```php
<?php // templates/account.php
$header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
$main   = do_shortcode( '[my_plugin_account]' );
$footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
<?php
echo $header; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks.
echo '<main id="main" class="wp-block-group">' . $main . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the shortcode.
echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks.
?>
</div>
<?php wp_footer(); ?>
</body>
</html>
```

- `wp_body_open()` is where other plugins print right after `<body>`; `wp-site-blocks` is the wrapper the global styles of the theme expect (spacing, sticky header). Core adds its skip link only to block templates, so a PHP template brings its own link to `#main` if the header has none.
- `do_blocks()` with a `core/template-part` block keeps the landmark (`<header>`, `<footer>`). `block_template_part( 'header' )` echoes the same blocks without that wrapper and at once, so it cannot run before `wp_head()`; use it only where the order does not matter.
- Content of your own goes in `<main id="main">`, the target of the skip link; one `h1` per page.

## Slugs of the parts

Leitvia names its parts `header` and `footer` (areas `header` and `footer`); a shop uses `header-shop`, the checkout `checkout-header` and `checkout-footer`, the template `page-app` `header-app` and `footer-app`. A child theme or a site may use other slugs: read `templateParts` of `leitvia/get-contract`, or the parts of the area with `get_block_templates( array( 'area' => 'header' ), 'wp_template_part' )` in code, instead of assuming a slug.
