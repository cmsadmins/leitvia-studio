<?php
/**
 * Detail of a change package for people: changes in plain words and the preview before and after.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Abilities\Content;
use LeitviaStudio\Gateway\Diff;
use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Gateway\Packages;
use LeitviaStudio\Gateway\Pipeline;
use LeitviaStudio\Gateway\Preview;

/**
 * Diff::fields() and Preview::links(), as Packages::detail() hands them to the Inbox.
 */
class Test_Packages_Preview extends WP_UnitTestCase {

	/**
	 * Signs in an agent.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => Gateway::ROLE ) ) );
	}

	/**
	 * Clears the request.
	 */
	public function tear_down(): void {
		unset( $_GET[ Preview::ARG ], $_GET[ Preview::SIGN ] );
		parent::tear_down();
	}

	/**
	 * A diff entry as Diff::states() makes it.
	 *
	 * @param string $id     Entry ID.
	 * @param string $change Change.
	 * @param string $before Text before.
	 * @param string $after  Text after.
	 * @param string $block  Block name, '' for a field.
	 * @param int    $nth    Number of the block among the blocks of its type on the page.
	 * @return array<string, mixed>
	 */
	private static function entry( string $id, string $change, string $before, string $after, string $block = '', int $nth = 1 ): array {
		$entry = array(
			'id'            => $id,
			'change'        => $change,
			'before_text'   => $before,
			'after_text'    => $after,
			'attrs_changed' => array(),
			'attrs'         => array(),
			'block'         => $block,
		);
		return '' === $block ? $entry : $entry + array( 'nth' => $nth );
	}

	/**
	 * Fields empty on both sides and entries whose text stays (moved, attributes only) are left out; added means empty
	 * before, removed empty after.
	 */
	public function test_empty_unchanged_fields_are_dropped(): void {
		$fields = Diff::fields(
			array(
				self::entry( 'field:post_excerpt', 'added', '', '' ),
				self::entry( 'field:post_title', 'changed', 'Same', 'Same' ),
				self::entry( 'p:2', 'moved', 'Moved text', 'Moved text', 'core/paragraph' ),
				self::entry( 'field:meta_input._wp_page_template', 'added', '', ' ' ),
				self::entry( 'field:post_name', 'added', 'old-slug', 'new-slug' ),
				self::entry( 'field:post_excerpt', 'changed', '', 'Short text' ),
				self::entry( 'p:0', 'removed', 'Gone', '', 'core/paragraph' ),
			)
		);
		$this->assertSame( array( 'field:post_name', 'field:post_excerpt', 'p:0' ), array_column( $fields, 'key' ) );
		$this->assertSame( array( 'changed', 'added', 'removed' ), array_column( $fields, 'change' ), 'added only when empty before' );
		$this->assertSame( array( 'old-slug', '', 'Gone' ), array_column( $fields, 'before' ) );
		$this->assertSame( array( 'new-slug', 'Short text', '' ), array_column( $fields, 'after' ) );
	}

	/**
	 * Fields carry plain names: Title, Status with the name of the status, blocks by kind and number, the AI mark as
	 * Written by AI: Yes. Unknown keys stay as they are.
	 */
	public function test_field_labels_are_plain(): void {
		$fields = Diff::fields(
			array(
				self::entry( 'field:post_title', 'changed', 'Old', 'New' ),
				self::entry( 'field:post_status', 'changed', 'draft', 'publish' ),
				self::entry( 'field:post_excerpt', 'added', '', 'Short' ),
				self::entry( 'p:0', 'changed', 'One', 'Two', 'core/paragraph' ),
				self::entry( 'p:4', 'added', '', 'Three', 'core/paragraph', 3 ),
				self::entry( 'h:0', 'changed', 'Old heading', 'New heading', 'core/heading' ),
				self::entry( 'field:meta_input.' . Content::AI_META, 'added', '', '1' ),
				self::entry( 'field:meta_input.' . \LeitviaStudio\Gateway\Abilities\Import::MODIFIED_META, 'added', '', '2020-01-02 10:00:00' ),
				self::entry( 'field:meta_input.my_key', 'added', '', 'x' ),
				self::entry( 'field:value.postTypes.service', 'changed', 'a', 'b' ),
				self::entry( 'field:rows', 'changed', 'a', 'b' ),
			)
		);
		$labels = array_column( $fields, 'label', 'key' );
		$this->assertSame( 'Title', $labels['field:post_title'] );
		$this->assertSame( 'Status', $labels['field:post_status'] );
		$this->assertSame( 'Excerpt', $labels['field:post_excerpt'] );
		$this->assertSame( 'Paragraph 1', $labels['p:0'] );
		$this->assertSame( 'Paragraph 3', $labels['p:4'], 'the number is the place on the page' );
		$this->assertSame( 'Heading 1', $labels['h:0'] );
		$this->assertSame( 'Written by AI', $labels[ 'field:meta_input.' . Content::AI_META ] );
		$this->assertSame( 'Last change on the old site', $labels['field:meta_input._leitvia_import_modified'] );
		$this->assertSame( 'my_key', $labels['field:meta_input.my_key'] );
		$this->assertSame( 'Setting: postTypes / service', $labels['field:value.postTypes.service'] );
		$this->assertSame( 'Table rows', $labels['field:rows'] );
		foreach ( $labels as $label ) {
			$this->assertStringNotContainsString( 'field:', $label );
		}
		$values = array_column( $fields, 'after', 'key' );
		$this->assertSame( 'Published', $values['field:post_status'] );
		$this->assertSame( 'Yes', $values[ 'field:meta_input.' . Content::AI_META ] );
	}

	/**
	 * The preview of a package opens the page with preview=true and the signed package; before is the same address
	 * without the package. The detail of the package carries both and the fields of each open operation.
	 */
	public function test_preview_url_has_preview_true(): void {
		$post    = self::factory()->post->create(
			array(
				'post_status'  => 'draft',
				'post_title'   => 'Old title',
				'post_content' => '<!-- wp:paragraph --><p>Old</p><!-- /wp:paragraph -->',
			)
		);
		$package = Packages::add(
			'preview-test',
			array(
				'ability'   => 'leitvia/update-content',
				'area'      => 'content',
				'target'    => array( 'post' => $post ),
				'base_hash' => '',
				'level'     => 'suggest',
				'kinds'     => array(),
				'state'     => array( 'post_title' => 'New title' ) + Pipeline::state( $post ),
				'findings'  => array(),
			)
		);
		$links   = Preview::links( $package );
		wp_parse_str( (string) wp_parse_url( $links['after'], PHP_URL_QUERY ), $after );
		$this->assertSame( 'true', $after['preview'] ?? '' );
		$this->assertSame( (string) $package, $after[ Preview::ARG ] ?? '' );
		$this->assertSame( Preview::sign( $package ), $after[ Preview::SIGN ] ?? '' );
		$this->assertSame( $links['after'], Preview::url( $package ) );

		wp_parse_str( (string) wp_parse_url( (string) $links['before'], PHP_URL_QUERY ), $before );
		$this->assertSame( 'true', $before['preview'] ?? '' );
		$this->assertArrayNotHasKey( Preview::ARG, $before, 'before is the live page' );

		$detail = Packages::detail( $package );
		$this->assertSame( $links, $detail['previews'] );
		$this->assertSame( 'Title', $detail['items'][0]['fields'][0]['label'] );
		$this->assertSame( 'New title', $detail['items'][0]['fields'][0]['after'] );

		// A package that only creates a post has nothing to show yet.
		$create = Packages::add(
			'preview-create',
			array(
				'ability'   => 'leitvia/update-content',
				'area'      => 'content',
				'target'    => array(),
				'base_hash' => '',
				'level'     => 'suggest',
				'kinds'     => array(),
				'state'     => array(
					'post_type'  => 'page',
					'post_title' => 'New',
				),
				'findings'  => array(),
			)
		);
		$this->assertSame(
			array(
				'before' => null,
				'after'  => '',
			),
			Preview::links( $create )
		);
	}

	/**
	 * Blocks are numbered by their place among the blocks of their type on the page, from the real diff.
	 */
	public function test_block_number_is_place_on_page(): void {
		$p      = static fn( string $text ): string => '<!-- wp:paragraph --><p>' . $text . '</p><!-- /wp:paragraph -->';
		$fields = Diff::fields( Diff::states( array( 'post_content' => $p( 'A' ) . $p( 'B' ) . $p( 'C' ) ), array( 'post_content' => $p( 'A' ) . $p( 'B' ) . $p( 'C changed' ) ) ) );
		$this->assertSame( array( 'Paragraph 3' ), array_column( $fields, 'label' ) );

		$old = self::entry( 'p:0', 'changed', 'One', 'Two', 'core/paragraph' );
		unset( $old['nth'] );
		$this->assertSame( array( 'Paragraph' ), array_column( Diff::fields( array( $old ) ), 'label' ), 'without nth no number, not 0' );
	}

	/**
	 * The preview shows the title and excerpt of an agent filtered as core filters them on save: no script runs in
	 * the session of the person who opens it.
	 */
	public function test_preview_strips_script_from_title(): void {
		$post    = self::factory()->post->create( array( 'post_title' => 'Old' ) );
		$package = Packages::add(
			'preview-script',
			array(
				'ability'   => 'leitvia/update-content',
				'area'      => 'content',
				'target'    => array( 'post' => $post ),
				'base_hash' => '',
				'level'     => 'suggest',
				'kinds'     => array(),
				'state'     => array(
					'post_title'   => 'New<script>alert(1)</script> <em>title</em>',
					'post_excerpt' => 'Short<script>alert(2)</script>',
				) + Pipeline::state( $post ),
				'findings'  => array(),
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET[ Preview::ARG ]  = (string) $package;
		$_GET[ Preview::SIGN ] = Preview::sign( $package );
		$shown                 = Preview::posts( array( get_post( $post ) ) )[0];
		$this->assertStringStartsWith( 'New', $shown->post_title );
		$this->assertStringNotContainsString( '<script', $shown->post_title );
		$this->assertStringContainsString( '<em>title</em>', $shown->post_title );
		$this->assertStringNotContainsString( '<script', $shown->post_excerpt );
		$this->assertSame( 'Old', get_post( $post )->post_title, 'nothing saved' );
	}
}
