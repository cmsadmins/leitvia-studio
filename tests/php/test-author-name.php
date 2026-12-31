<?php
/**
 * Public names of authors.
 *
 * @package LeitviaStudio
 */

use LeitviaStudio\Gateway\Gateway;
use LeitviaStudio\Model\Author_Name;

/**
 * No login name in bylines, author links, REST answers and author pages.
 */
class Test_Author_Name extends WP_UnitTestCase {

	/**
	 * A user whose display name is the login.
	 *
	 * @param array<string, mixed> $args Further fields.
	 */
	private static function login_only( array $args = array() ): int {
		return self::factory()->user->create(
			$args + array(
				'user_login'   => 'chefadmin',
				'display_name' => 'chefadmin',
				'role'         => 'administrator',
			)
		);
	}

	/**
	 * The login stays hidden in every public way to the name; a real display name stays as it is.
	 */
	public function test_login_stays_hidden(): void {
		update_option( 'blogname', 'Example Works' );
		$user = self::login_only();
		$this->assertSame( 'Example Works', get_the_author_meta( 'display_name', $user ) );
		$GLOBALS['authordata'] = get_userdata( $user ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As setup_postdata() does.
		$this->assertSame( 'Example Works', get_the_author() );
		unset( $GLOBALS['authordata'] );
		$this->assertSame( home_url( '/' ), get_author_posts_url( $user ) );

		wp_update_user(
			array(
				'ID'         => $user,
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
			)
		);
		$this->assertSame( 'Ada Lovelace', get_the_author_meta( 'display_name', $user ) );

		$named = self::factory()->user->create(
			array(
				'user_login'   => 'ada',
				'display_name' => 'Ada L.',
			)
		);
		$this->assertSame( 'Ada L.', get_the_author_meta( 'display_name', $named ) );
		$this->assertNotSame( home_url( '/' ), get_author_posts_url( $named ) );

		$agent = self::factory()->user->create(
			array(
				'role'         => Gateway::ROLE,
				'first_name'   => 'Bot',
				'display_name' => 'Leitvia Agent',
			)
		);
		$this->assertSame( 'Example Works', Author_Name::of( $agent ) );
	}

	/**
	 * The author page of such a user answers 404; the REST answer holds no login for visitors.
	 */
	public function test_archive_and_rest(): void {
		$user = self::login_only();
		self::factory()->post->create( array( 'post_author' => $user ) );
		$this->go_to( add_query_arg( 'author', $user, home_url( '/' ) ) );
		Author_Name::close_archive();
		$this->assertTrue( is_404() );

		wp_set_current_user( 0 );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/' . $user ) );
		$this->assertStringNotContainsString( 'chefadmin', (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * A user with a name of their own whose slug is the login keeps the name but has no author link (the byline is
	 * text), no author page, no slug in REST and sitemap and no comment class with it; audit-site reports the account.
	 * With a slug of its own everything stays as core has it.
	 */
	public function test_slug_that_is_the_login(): void {
		$user = self::factory()->user->create(
			array(
				'user_login'   => 'Redaktion.Login',
				'display_name' => 'Redaktion',
				'role'         => 'editor',
			)
		);
		$this->assertSame( 'redaktion-login', get_userdata( $user )->user_nicename );
		$this->assertTrue( Author_Name::exposes_login( get_userdata( $user ) ) );
		$post = self::factory()->post->create( array( 'post_author' => $user ) );

		$this->assertSame( 'Redaktion', get_the_author_meta( 'display_name', $user ) );
		$this->assertSame( '', get_author_posts_url( $user ) );
		$this->go_to( get_permalink( $post ) );
		the_post();
		$byline = do_blocks( '<!-- wp:post-author-name {"isLink":true} /-->' );
		wp_reset_postdata();
		$this->assertStringContainsString( 'Redaktion', $byline );
		$this->assertStringNotContainsString( '<a', $byline );

		$this->go_to( add_query_arg( 'author', $user, home_url( '/' ) ) );
		Author_Name::close_archive();
		$this->assertTrue( is_404() );

		$comment = self::factory()->comment->create(
			array(
				'comment_post_ID' => $post,
				'user_id'         => $user,
			)
		);
		$this->assertNotContains( 'comment-author-redaktion-login', get_comment_class( '', $comment ) );
		$this->assertContains( 'byuser', get_comment_class( '', $comment ) );
		$this->assertContains( $user, apply_filters( 'wp_sitemaps_users_query_args', array( 'has_published_posts' => array( 'post' ) ) )['exclude'] );

		wp_set_current_user( 0 );
		$data = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/users/' . $user ) )->get_data();
		$this->assertSame( 'author-' . $user, $data['slug'] );
		$this->assertSame( 'Redaktion', $data['name'] );
		$by_slug = new WP_REST_Request( 'GET', '/wp/v2/users' );
		$by_slug->set_param( 'slug', 'redaktion-login' );
		$this->assertSame( array(), rest_do_request( $by_slug )->get_data(), 'the slug confirms no login' );
		$search = new WP_REST_Request( 'GET', '/wp/v2/users' );
		$search->set_param( 'search', 'Login' );
		$this->assertSame( array(), rest_do_request( $search )->get_data(), 'a search looks at the display name only' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$audit = wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/author-login' ) );
		$this->assertCount( 1, $audit );
		$this->assertStringContainsString( 'Redaktion (' . $user . ')', current( $audit )['message'] );
		$this->assertStringNotContainsString( 'Redaktion.Login', current( $audit )['message'] );

		wp_update_user(
			array(
				'ID'            => $user,
				'user_nicename' => 'redaktion-team',
			)
		);
		$this->assertFalse( Author_Name::exposes_login( get_userdata( $user ) ) );
		$this->assertStringEndsWith( '/?author=' . $user, get_author_posts_url( $user ) );
		$this->assertSame( array(), wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/author-login' ) ) );
	}

	/**
	 * A display name like the slug is public where the login is another one: the name shows and the author page is open.
	 * It stays hidden where the slug is the login, and a name that is the login stays hidden with any slug.
	 */
	public function test_name_like_a_slug_of_its_own(): void {
		update_option( 'blogname', 'Example Works' );
		$create = static fn( string $login, string $slug, string $name ): int => self::factory()->user->create(
			array(
				'user_login'    => $login,
				'user_nicename' => $slug,
				'display_name'  => $name,
				'role'          => 'author',
			)
		);
		$open   = $create( 'k7-desk', 'newsdesk', 'Newsdesk' );
		$this->assertFalse( Author_Name::closed( get_userdata( $open ) ) );
		$this->assertSame( 'Newsdesk', get_the_author_meta( 'display_name', $open ) );
		self::factory()->post->create( array( 'post_author' => $open ) );
		$this->go_to( get_author_posts_url( $open ) );
		Author_Name::close_archive();
		$this->assertTrue( is_author() );
		$this->assertFalse( is_404() );

		foreach ( array( $create( 'Desk.Login', 'desk-login', 'desk-login' ), $create( 'k8-desk', 'evening-desk', 'k8-desk' ) ) as $hidden ) {
			$this->assertTrue( Author_Name::hides( get_userdata( $hidden ) ) );
			$this->assertSame( 'Example Works', Author_Name::of( $hidden ) );
		}
	}

	/**
	 * An author with published pages only, as the admin of a fresh kit site, has no author archive to reach: no finding.
	 */
	public function test_pages_only_raise_no_author_login(): void {
		$admin = self::factory()->user->create(
			array(
				'role'       => 'administrator',
				'user_login' => 'kitadmin',
			)
		);
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_author' => $admin,
			)
		);
		wp_set_current_user( $admin );
		$this->assertTrue( Author_Name::exposes_login( get_userdata( $admin ) ) );
		$this->assertSame( array(), wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/author-login' ) ) );
		self::factory()->post->create( array( 'post_author' => $admin ) );
		$this->assertCount( 1, wp_list_filter( \LeitviaStudio\Gateway\Abilities\Read_Audit::site(), array( 'check' => 'leitvia/author-login' ) ), 'a post opens the archive' );
	}
}
