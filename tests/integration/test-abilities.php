<?php
/**
 * Abilities API: who can run each ability, and whether it answers the way it says it does.
 *
 * AI clients and the REST API act on what an ability declares. When a declaration is wrong, PHP
 * callers rarely notice: a refused write that answers 200 looks like it worked, and a read that
 * doesn't say it's a read makes a client ask for permission first.
 *
 * From the shared starter test in courtneyr-dev/wp-release-audit-method (41f24e35,
 * plugin-theme-authors/starter-tests/phpunit/test-abilities.php). The constants, cases(),
 * quote_post() and the check_permissions() assertion are this plugin's. test-ability-surface.php pins every role and schema in detail.
 *
 * @package PostFormatsBlockThemes
 */

class Test_Abilities extends WP_UnitTestCase {

	const PREFIX = 'post-formats/';

	/** Not a real role, so this user holds no capability, not even 'read'. */
	const NO_ROLE = 'no-role';

	const QUOTE = '<!-- wp:quote --><blockquote class="wp-block-quote"><p>Fixture quote.</p></blockquote><!-- /wp:quote -->';

	/**
	 * One entry for every ability the plugin registers.
	 *
	 * rest     True when REST clients can run it, false when only PHP can.
	 * reads    True when it changes nothing on the site.
	 * allowed  A role that may run it.
	 * refused  Roles that may not. For an ability that works on one person's content, list the same
	 *          role again: each user here is a new one, so 'author' means a different author.
	 *          An ability anyone may run has array( 'anyone' ), and is run signed out instead.
	 * input    Leave out if it takes none. Gets the allowed user's ID and returns the input.
	 */
	public static function cases() {
		return array(
			'post-formats/list-formats' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
			),
			'post-formats/get-format-template' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'contributor',
				'refused' => array( 'subscriber' ),
				'input'   => fn() => array( 'format' => 'quote' ),
			),
			'post-formats/validate-format' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'contributor',
				'refused' => array( 'subscriber' ),
				'input'   => fn() => array( 'format' => 'quote', 'content' => self::QUOTE ),
			),
			'post-formats/set-post-format' => array(
				'rest'    => true,
				'reads'   => false,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'publish' ), 'format' => 'quote' ),
			),
			'post-formats/get-post-format' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'private' ) ),
			),
			'post-formats/score-format' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'contributor',
				'refused' => array( 'subscriber' ),
				'input'   => fn() => array( 'content' => self::QUOTE ),
			),
			'post-formats/detect-format' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'publish' ) ),
			),
			'post-formats/switch-format' => array(
				'rest'    => true,
				'reads'   => false,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'publish' ), 'new_format' => 'quote' ),
			),
			'post-formats/repair-formats' => array(
				'rest'    => true,
				'reads'   => false,
				'allowed' => 'administrator',
				'refused' => array( 'editor' ),
				'input'   => fn( $user_id ) => array( 'post_ids' => array( self::quote_post( $user_id, 'publish' ) ) ),
			),
			'post-formats/get-format-stats' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'contributor',
				'refused' => array( 'subscriber' ),
			),
			'post-formats/mf2-markup' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'private' ) ),
			),
			'post-formats/mf2-validate' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'publish' ) ),
			),
			'post-formats/posse-prepare' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'author',
				'refused' => array( 'subscriber', 'contributor', 'author' ),
				'input'   => fn( $user_id ) => array( 'post_id' => self::quote_post( $user_id, 'publish' ) ),
			),
			'post-formats/posse-targets' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'contributor',
				'refused' => array( 'subscriber' ),
			),
			'post-formats/webmention-context' => array(
				'rest'    => true,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
				'input'   => fn() => array( 'format' => 'quote' ),
			),
			'post-formats/suggest-format' => array(
				'rest'    => false,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
				'input'   => fn() => array( 'content' => self::QUOTE ),
			),
			'post-formats/analyze-content' => array(
				'rest'    => false,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
				'input'   => fn() => array( 'content' => self::QUOTE ),
			),
			'post-formats/validate-format-content' => array(
				'rest'    => false,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
				'input'   => fn() => array( 'format' => 'quote', 'content' => self::QUOTE ),
			),
			'post-formats/get-format-signals' => array(
				'rest'    => false,
				'reads'   => true,
				'allowed' => 'subscriber',
				'refused' => array( self::NO_ROLE ),
				'input'   => fn() => array( 'format' => 'quote' ),
			),
		);
	}

	private static function quote_post( $user_id, $status ) {
		return self::factory()->post->create(
			array(
				'post_author'  => $user_id,
				'post_status'  => $status,
				'post_content' => self::QUOTE,
			)
		);
	}

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			$this->markTestSkipped( 'The Abilities API arrived in WordPress 6.9.' );
		}
	}

	public static function names() {
		$names = array_keys( self::cases() );
		return array_combine( $names, array_map( fn( $name ) => array( $name ), $names ) );
	}

	public function test_every_ability_has_a_case() {
		$registered = array_filter( array_keys( wp_get_abilities() ), fn( $name ) => str_starts_with( $name, self::PREFIX ) );
		$this->assertEqualsCanonicalizing(
			array_keys( self::cases() ),
			array_values( $registered ),
			'cases() and the registered abilities differ. A new ability needs a case, and one that is gone breaks whoever called it.'
		);
	}

	/** @dataProvider names */
	public function test_is_in_rest_only_if_it_should_be( $name ) {
		$this->assertArrayHasKey( 'rest', self::cases()[ $name ], "$name: say whether REST clients can run it." );
		wp_set_current_user( $this->user( 'administrator' ) );
		$rest = self::cases()[ $name ]['rest'];
		$this->assertSame(
			$rest ? 200 : 404,
			rest_do_request( "/wp-abilities/v1/abilities/$name" )->get_status(),
			"$name should " . ( $rest ? '' : 'not ' ) . "be in REST. Check 'show_in_rest' in its meta."
		);
	}

	/** @dataProvider names */
	public function test_says_whether_it_only_reads( $name ) {
		$annotations = $this->ability( $name )->get_meta_item( 'annotations' );
		$this->assertSame(
			self::cases()[ $name ]['reads'],
			! empty( $annotations['readonly'] ),
			"$name: the 'readonly' annotation is wrong or missing. Core picks GET or POST from it, and AI clients decide from it whether to ask first."
		);
	}

	/** @dataProvider names */
	public function test_schemas_are_valid_json_schema( $name ) {
		$ability = $this->ability( $name );
		$this->assertNotEmpty( $ability->get_output_schema(), "$name has no output schema, so nothing checks what it returns." );
		foreach ( array( 'input' => $ability->get_input_schema(), 'output' => $ability->get_output_schema() ) as $which => $schema ) {
			$this->assertSame(
				array(),
				self::bad_properties( $schema, $which ),
				"$name: leave 'properties' out when there are none. An empty array() becomes [], which strict clients reject. With new stdClass(), a client that sends any property gets a fatal error from core instead of a 400."
			);
		}
	}

	/** @dataProvider names */
	public function test_runs_for_someone_allowed_and_matches_its_output_schema( $name ) {
		$case    = self::cases()[ $name ];
		$allowed = $this->user( $case['allowed'] );
		$input   = $this->input( $case, $allowed );

		wp_set_current_user( array( 'anyone' ) === $case['refused'] ? 0 : $allowed );
		$answer = $this->run_ability( $name, $input );
		$this->assertSame( 200, $answer['status'], "$name should run for {$case['allowed']}: " . wp_json_encode( $answer['data'] ) );

		// Checked again here because a filter can switch off core's own check.
		$valid = rest_validate_value_from_schema( $answer['data'], $this->ability( $name )->get_output_schema(), 'output' );
		$this->assertTrue( $valid, "$name: " . ( is_wp_error( $valid ) ? $valid->get_error_message() : '' ) );
	}

	/** @dataProvider names */
	public function test_refuses_everyone_else_with_403( $name ) {
		$case = self::cases()[ $name ];
		$this->assertNotEmpty( $case['refused'], "$name: name a role that may not run it, or say 'anyone' may." );
		if ( array( 'anyone' ) === $case['refused'] ) {
			return;
		}
		$input = $this->input( $case, $this->user( $case['allowed'] ) );
		foreach ( $case['refused'] as $role ) {
			wp_set_current_user( $this->user( $role ) );
			// An execute callback that refuses late can also answer 403, so ask the permission check itself.
			$this->assertNotTrue( $this->ability( $name )->check_permissions( $input ), "$name: permission_callback let this $role in." );
			$answer = $this->run_ability( $name, $input );
			$this->assertSame(
				403,
				$answer['status'],
				"$name should refuse this $role. A 200 means permission_callback let them in: check the capability for the item itself there, not in execute_callback. It answered: " . wp_json_encode( $answer['data'] )
			);
		}
	}

	/**
	 * A read-only ability runs over GET, where false arrives as the text "false".
	 *
	 * WordPress 7.2 turns it into a boolean first. Earlier versions pass the text through, and PHP
	 * counts any text but "" and "0" as true.
	 *
	 * @dataProvider boolean_inputs
	 */
	public function test_reads_true_and_false_sent_as_text( $name, $input, $flag, $key ) {
		wp_set_current_user( $this->user( 'contributor' ) );
		$this->ability( $name ); // The plugin loads the class when abilities register.
		$callback =array( PFBT_Core_Abilities::instance(), 'execute_' . str_replace( '-', '_', substr( $name, strlen( self::PREFIX ) ) ) );

		foreach ( array( 'true' => true, 'false' => false ) as $text => $expected ) {
			$request = new WP_REST_Request( 'GET', "/wp-abilities/v1/abilities/$name/run" );
			$request->set_query_params( array( 'input' => array( $flag => $text ) + $input ) );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );

			foreach ( array( 'REST' => $response->get_data(), 'PHP' => $callback( array( $flag => $text ) + $input ) ) as $caller => $data ) {
				$item = $data['formats'][0] ?? $data;
				$this->assertSame( $expected, array_key_exists( $key, $item ), "$caller read $flag=$text the wrong way." );
			}
		}
	}

	public static function boolean_inputs() {
		return array(
			'include_templates' => array( 'post-formats/list-formats', array(), 'include_templates', 'template' ),
			'include_counts'    => array( 'post-formats/list-formats', array(), 'include_counts', 'post_count' ),
			'include_content'   => array( 'post-formats/get-format-template', array( 'format' => 'quote' ), 'include_content', 'pattern_content' ),
		);
	}

	private function ability( $name ) {
		$this->assertTrue( wp_has_ability( $name ), "$name is not registered." );
		return wp_get_ability( $name );
	}

	private function user( $role ) {
		return self::factory()->user->create( array( 'role' => $role ) );
	}

	private function input( $case, $user_id ) {
		return isset( $case['input'] ) ? $case['input']( $user_id ) : null;
	}

	/** Over REST, as a client would. A case with 'rest' => false runs in PHP, with the same answers. */
	private function run_ability( $name, $input ) {
		$ability     = $this->ability( $name );
		$annotations = $ability->get_meta_item( 'annotations' );

		if ( ! self::cases()[ $name ]['rest'] ) {
			if ( true !== $ability->check_permissions( $input ) ) {
				return array( 'status' => 403, 'data' => null );
			}
			$result = $ability->execute( $input );
			return is_wp_error( $result )
				? array( 'status' => 500, 'data' => $result->get_error_message() )
				: array( 'status' => 200, 'data' => $result );
		}

		$method = 'POST';
		if ( ! empty( $annotations['readonly'] ) ) {
			$method = 'GET';
		} elseif ( ! empty( $annotations['destructive'] ) && ! empty( $annotations['idempotent'] ) ) {
			$method = 'DELETE';
		}
		$request = new WP_REST_Request( $method, "/wp-abilities/v1/abilities/$name/run" );
		if ( null !== $input && 'POST' === $method ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( wp_json_encode( array( 'input' => $input ) ) );
		} elseif ( null !== $input ) {
			$request->set_query_params( array( 'input' => $input ) );
		}
		$response = rest_do_request( $request );
		return array( 'status' => $response->get_status(), 'data' => $response->get_data() );
	}

	/**
	 * Where in a schema 'properties' is anything but an array of named properties.
	 *
	 * Inside 'properties' every key is a name the plugin chose, so one called 'default' or 'enum' is
	 * another schema. Anywhere else those keys hold data, which can have empty lists in it.
	 */
	private static function bad_properties( $schema, $path, $keys_are_names = false ) {
		$found = array();
		foreach ( is_array( $schema ) ? $schema : array() as $key => $value ) {
			if ( ! $keys_are_names && in_array( $key, array( 'default', 'enum', 'examples' ), true ) ) {
				continue;
			}
			$is_properties = ! $keys_are_names && 'properties' === $key;
			if ( $is_properties && ( ! is_array( $value ) || wp_is_numeric_array( $value ) ) ) {
				$found[] = "$path.properties";
			}
			$found = array_merge( $found, self::bad_properties( $value, "$path.$key", $is_properties ) );
		}
		return $found;
	}
}
