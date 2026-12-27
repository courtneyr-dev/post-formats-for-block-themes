<?php
/**
 * The core blocks in the plugin's templates and patterns show what they should.
 *
 * Each test renders the files the plugin ships, so a change to a core block
 * in a new WordPress release fails here where a visitor would notice it.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Renders the shipped templates and display patterns.
 */
class Test_Shipped_Templates extends WP_UnitTestCase {

	/**
	 * What each block in templates/single-format-*.html must print.
	 */
	const SINGLE = array(
		'core/template-part'                => '~<header class="wp-block-template-part">.*<footer class="wp-block-template-part">~s',
		'core/post-content'                 => '~<div [^>]*class="[^"]*wp-block-post-content[^"]*"[^>]*>\s*(?:<div[^>]*>\s*)*<p[^>]*>Body text</p>~',
		'core/post-terms'                   => '~class="[^"]*wp-block-post-terms[^"]*"[^>]*>.*?<a [^>]*rel="tag">Field notes</a>~s',
		'core/comments'                     => '~<div class="[^"]*wp-block-comments[ "]~',
		'core/comments-title'               => '~<h2[^>]*class="[^"]*wp-block-comments-title[^"]*"[^>]*>3 responses to~',
		'core/comment-template'             => '~<ol class="[^"]*wp-block-comment-template[^"]*">\s*<li id="comment-\d+"~',
		'core/columns'                      => '~<li id="comment-\d+"[^>]*>\s*<div class="[^"]*wp-block-columns~',
		'core/column'                       => '~<div class="[^"]*wp-block-column[ "][^>]*style="flex-basis:40px"~',
		'core/avatar'                       => '~<img[^>]*class=[\'"][^\'"]*avatar-40[^>]*>~',
		'core/comment-author-name'          => '~class="[^"]*wp-block-comment-author-name[^"]*"[^>]*>.*?Ada Two~s',
		'core/comment-date'                 => '~class="[^"]*wp-block-comment-date[^"]*"[^>]*>\s*<time datetime="2026-01-02T~',
		'core/comment-edit-link'            => '~class="[^"]*wp-block-comment-edit-link[^"]*"[^>]*>\s*<a [^>]*comment\.php\?action=editcomment~',
		'core/comment-content'              => '~class="[^"]*wp-block-comment-content[^"]*"[^>]*>\s*<p>Comment number 2</p>~',
		'core/comment-reply-link'           => '~class="[^"]*wp-block-comment-reply-link[^"]*"[^>]*>\s*<a [^>]*replytocom=~',
		'core/comments-pagination'          => '~class="[^"]*wp-block-comments-pagination[ "]~',
		'core/comments-pagination-previous' => '~<a [^>]*class="[^"]*wp-block-comments-pagination-previous~',
		'core/comments-pagination-numbers'  => '~class="[^"]*wp-block-comments-pagination-numbers[^"]*"[^>]*>.*?<span[^>]*aria-current="page"[^>]*>2</span>~s',
		'core/comments-pagination-next'     => '~<a [^>]*class="[^"]*wp-block-comments-pagination-next~',
		'core/post-comments-form'           => '~class="[^"]*wp-block-post-comments-form.*<form[^>]*id="commentform".*<textarea[^>]*name="comment"~s',
	);

	/**
	 * What each block in templates/v2/single-post-*.html must print.
	 */
	const SINGLE_V2 = array(
		'core/template-part' => self::SINGLE['core/template-part'],
		'core/pattern'       => '~<main [^>]*>\s*<article class="[^"]*pfbt-format-card--%s[ "].*</article>\s*</main>~s',
	);

	/**
	 * What each block in templates/v2/archive-post-format-*.html must print.
	 */
	const ARCHIVE = array(
		'core/template-part'             => '~<header class="wp-block-template-part">.*<footer class="wp-block-template-part">~s',
		'core/query-title'               => '~<h1 class="[^"]*wp-block-query-title[^"]*">[^<]*\w~',
		'core/term-description'          => '~class="[^"]*wp-block-term-description[^"]*"[^>]*>\s*<p>About this format\.</p>~',
		'core/pattern'                   => '~<article class="[^"]*pfbt-format-card--%s~',
		'core/query-pagination'          => '~class="[^"]*wp-block-query-pagination[ "]~',
		'core/query-pagination-previous' => '~<a [^>]*class="[^"]*wp-block-query-pagination-previous~',
		'core/query-pagination-numbers'  => '~class="[^"]*wp-block-query-pagination-numbers[^"]*"[^>]*>.*?<span[^>]*aria-current="page"[^>]*>2</span>~s',
		'core/query-pagination-next'     => '~<a [^>]*class="[^"]*wp-block-query-pagination-next~',
	);

	/**
	 * What each block in patterns/display/*.php must print in an archive.
	 */
	const PATTERN = array(
		'core/avatar'              => '~<img[^>]*class=[\'"][^\'"]*avatar-48[^>]*>~',
		'core/post-author-name'    => '~class="[^"]*wp-block-post-author-name[^"]*"[^>]*>\s*<a [^>]*>Grace Author</a>~',
		'core/post-excerpt'        => '~class="[^"]*wp-block-post-excerpt[^"]*"[^>]*>\s*<p class="[^"]*wp-block-post-excerpt__excerpt[^"]*">A short summary~',
		'core/post-featured-image' => '~<figure[^>]*class="[^"]*wp-block-post-featured-image[^"]*"[^>]*>\s*<a [^>]*>\s*<img ~',
		'core/post-terms'          => '~class="[^"]*wp-block-post-terms[^"]*"[^>]*>.*?<a [^>]*rel="tag">Field notes</a>~s',
		'core/read-more'           => '~<a [^>]*class="[^"]*wp-block-read-more[^"]*"[^>]*href="[^"]+"|<a [^>]*href="[^"]+"[^>]*class="[^"]*wp-block-read-more~',
	);

	/**
	 * Use the theme whose header and footer the templates name.
	 */
	public function set_up() {
		parent::set_up();

		switch_theme( 'twentytwentyfive' );
		wp_set_current_user(
			self::factory()->user->create(
				array(
					'role'         => 'administrator',
					'display_name' => 'Grace Author',
				)
			)
		);
	}

	/**
	 * Create a published post with a category and an excerpt.
	 *
	 * @param string $format Post format slug.
	 * @return int Post ID.
	 */
	private function create_post( $format ) {
		$post_id = self::factory()->post->create(
			array(
				'post_author'  => get_current_user_id(),
				'post_excerpt' => 'A short summary',
				'post_content' => '<!-- wp:paragraph --><p>Body text</p><!-- /wp:paragraph -->',
			)
		);
		set_post_format( $post_id, 'standard' === $format ? '' : $format );
		wp_set_object_terms( $post_id, 'Field notes', 'category' );

		return $post_id;
	}

	/**
	 * Names of the core blocks in some markup.
	 *
	 * @param string $markup Block markup.
	 * @return string[] Block names.
	 */
	private function core_blocks( $markup ) {
		preg_match_all( '~<!-- wp:([a-z-]+)[ /]~', $markup, $matches );

		return array_map(
			static function ( $name ) {
				return 'core/' . $name;
			},
			array_unique( $matches[1] )
		);
	}

	/**
	 * Check every listed block a file uses, and return the names checked.
	 *
	 * @param array  $expected Patterns by block name.
	 * @param string $markup   Block markup of the shipped file.
	 * @param string $html     Rendered HTML.
	 * @param string $file     File name for messages.
	 * @return string[] Block names checked.
	 */
	private function check_blocks( $expected, $markup, $html, $file ) {
		$used = array_intersect( array_keys( $expected ), $this->core_blocks( $markup ) );

		foreach ( $used as $name ) {
			$this->assertMatchesRegularExpression( $expected[ $name ], $html, "{$name} in {$file} doesn't show what it should." );
		}

		return $used;
	}

	/**
	 * Fail when a file no longer has one of the listed blocks.
	 *
	 * @param array  $expected Patterns by block name.
	 * @param string $markup   Block markup of the shipped file.
	 * @param string $file     File name for messages.
	 */
	private function assert_has_every_block( $expected, $markup, $file ) {
		$this->assertSame( array(), array_values( array_diff( array_keys( $expected ), $this->core_blocks( $markup ) ) ), "{$file} lost a block." );
	}

	/**
	 * The post, its terms, comments and their pagination show on single posts.
	 */
	public function test_single_format_templates_show_comments_and_terms() {
		update_option( 'page_comments', 1 );
		update_option( 'comments_per_page', 1 );
		update_option( 'default_comments_page', 'oldest' );
		update_option( 'comment_order', 'asc' );
		update_option( 'thread_comments', 1 );
		update_option( 'show_avatars', 1 );

		$files = glob( PFBT_PLUGIN_DIR . 'templates/single-format-*.html' );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$post_id = $this->create_post( str_replace( 'single-format-', '', basename( $file, '.html' ) ) );
			foreach ( array( 1 => 'Ada One', 2 => 'Ada Two', 3 => 'Ada Three' ) as $day => $author ) {
				self::factory()->comment->create(
					array(
						'comment_post_ID' => $post_id,
						'comment_author'  => $author,
						'comment_content' => "Comment number {$day}",
						'comment_date'    => "2026-01-0{$day} 10:00:00",
					)
				);
			}

			$this->go_to( add_query_arg( 'cpage', 2, get_permalink( $post_id ) ) );
			the_post();
			$markup = file_get_contents( $file );
			$html   = do_blocks( $markup );
			$this->assert_has_every_block( self::SINGLE, $markup, basename( $file ) );
			$this->check_blocks( self::SINGLE, $markup, $html, basename( $file ) );

			$this->assertStringNotContainsString( 'Comment number 1', $html, 'Page 2 shows a comment from page 1.' );
		}
	}

	/**
	 * The plugin offers a template for every format that has a file, and the
	 * other way around. The tests below read the plugin's list, so a format
	 * dropped from it would drop out of them too.
	 */
	public function test_v2_template_list_matches_the_files() {
		foreach ( array( 'single-post-', 'archive-post-format-' ) as $prefix ) {
			$formats = array();
			foreach ( glob( PFBT_PLUGIN_DIR . "templates/v2/{$prefix}*.html" ) as $file ) {
				$formats[] = substr( basename( $file, '.html' ), strlen( $prefix ) );
			}

			$this->assertEqualsCanonicalizing( $formats, PFBT_Block_Templates::FORMATS, "PFBT_Block_Templates::FORMATS doesn't match templates/v2/{$prefix}*.html." );
		}
	}

	/**
	 * The opt-in single templates show the post in its format's pattern.
	 */
	public function test_v2_single_templates_show_the_post() {
		foreach ( PFBT_Block_Templates::FORMATS as $format ) {
			$name = "single-post-{$format}.html";
			$this->go_to( get_permalink( $this->create_post( $format ) ) );
			the_post();

			$expected                 = self::SINGLE_V2;
			$expected['core/pattern'] = sprintf( $expected['core/pattern'], $format );
			$markup                   = file_get_contents( PFBT_PLUGIN_DIR . "templates/v2/{$name}" );
			$html                     = do_blocks( $markup );
			$this->assert_has_every_block( $expected, $markup, $name );
			$this->check_blocks( $expected, $markup, $html, $name );
			$this->assertMatchesRegularExpression( self::SINGLE['core/post-content'], $html, "{$name} doesn't show the post." );
		}
	}

	/**
	 * Format archives show their title, description, posts and pagination.
	 */
	public function test_archive_templates_show_posts_and_pagination() {
		update_option( 'posts_per_page', 1 );

		$files = glob( PFBT_PLUGIN_DIR . 'templates/v2/archive-post-format-*.html' );
		$this->assertNotEmpty( $files );
		foreach ( $files as $file ) {
			$format = str_replace( 'archive-post-format-', '', basename( $file, '.html' ) );
			foreach ( range( 1, 3 ) as $ignored ) {
				$this->create_post( $format );
			}
			$term = get_term_by( 'slug', "post-format-{$format}", 'post_format' );
			wp_update_term( $term->term_id, 'post_format', array( 'description' => 'About this format.' ) );

			$this->go_to( add_query_arg( 'paged', 2, get_post_format_link( $format ) ) );
			$expected                 = self::ARCHIVE;
			$expected['core/pattern'] = sprintf( $expected['core/pattern'], $format );
			$markup                   = file_get_contents( $file );
			$html                     = do_blocks( $markup );
			$this->assert_has_every_block( $expected, $markup, basename( $file ) );
			$this->check_blocks( $expected, $markup, $html, basename( $file ) );

			$this->assertStringNotContainsString( 'No posts found in this format.', $html );
		}
	}

	/**
	 * An empty format archive says so: core/query-no-results.
	 */
	public function test_empty_archive_says_no_posts_found() {
		foreach ( glob( PFBT_PLUGIN_DIR . 'templates/v2/archive-post-format-*.html' ) as $file ) {
			$this->go_to( add_query_arg( 'post_format', 'post-format-aside', home_url( '/' ) ) );
			$this->assertFalse( have_posts() );

			$this->assertStringContainsString( '>No posts found in this format.</p>', do_blocks( file_get_contents( $file ) ), basename( $file ) );
		}
	}

	/**
	 * Display patterns show the author, summary, image, terms and link.
	 */
	public function test_archive_patterns_show_post_details() {
		update_option( 'show_avatars', 1 );

		$image_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$checked  = array();
		foreach ( glob( PFBT_PLUGIN_DIR . 'patterns/display/*.php' ) as $file ) {
			$format  = basename( $file, '.php' );
			$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( "pfbt/{$format}-archive" );
			$post_id = $this->create_post( $format );
			set_post_thumbnail( $post_id, $image_id );

			$this->go_to( get_permalink( $post_id ) );
			the_post();
			$html    = do_blocks( $pattern['content'] );
			$checked = array_merge( $checked, $this->check_blocks( self::PATTERN, $pattern['content'], $html, basename( $file ) ) );
		}

		$this->assertSame( array(), array_diff( array_keys( self::PATTERN ), $checked ), 'No display pattern uses these blocks now. Remove them from the list.' );
	}

	/**
	 * The reference the plugin writes for a synced pattern, a core/block, shows the pattern.
	 */
	public function test_synced_pattern_reference_shows_the_pattern() {
		set_current_screen( 'dashboard' );
		PFBT_Pattern_Manager::force_register_patterns();
		set_current_screen( 'front' );

		$reference = PFBT_Pattern_Manager::get_synced_pattern_reference( 'quote' );

		$this->assertStringStartsWith( '<!-- wp:block {"ref":', $reference );
		$this->assertStringContainsString( '<blockquote class="wp-block-quote', do_blocks( $reference ) );
	}

	/**
	 * A video from another site, a core/embed, is found and shown as the post's video.
	 */
	public function test_first_video_finds_and_shows_an_embed() {
		$post_id = self::factory()->post->create(
			array(
				'post_content' => '<!-- wp:paragraph --><p>Intro</p><!-- /wp:paragraph --><!-- wp:group --><div class="wp-block-group"><!-- wp:embed {"url":"https://example.org/video","type":"video","providerNameSlug":"example"} --><figure class="wp-block-embed is-type-video is-provider-example"><div class="wp-block-embed__wrapper">https://example.org/video</div></figure><!-- /wp:embed --></div><!-- /wp:group -->',
			)
		);

		$block = PFBT_Format_Helpers::get_first_video( $post_id );

		$this->assertSame( 'core/embed', $block['blockName'] );
		$this->assertMatchesRegularExpression( '~<figure class="wp-block-embed is-type-video[^>]*>.*https://example\.org/video~s', PFBT_Format_Helpers::render( $block ) );
	}
}
