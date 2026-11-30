<?php
/**
 * Test_Chatlog_User_Color — chatlog_get_user_color() stays in range for any name.
 *
 * Names longer than about 13 characters used to overflow the hash into a
 * float, which warned "not representable as an int" and could return an
 * undefined (negative) palette index, leaving the avatar with no color.
 *
 * @package PostFormatsBlockThemes
 *
 * @covers ::chatlog_get_user_color
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName
// phpcs:disable WordPress.Files.FileName.NotHyphenatedLowercase

class Test_Chatlog_User_Color extends WP_UnitTestCase {

	/**
	 * Long names return a palette color without a PHP warning.
	 */
	public function test_long_names_return_a_palette_color_without_warnings() {
		$names = array( 'Ada', 'Courtney Robertson', 'Aaron D. Campbell', 'A WordPress Credits student from a partner university', str_repeat( 'x', 500 ) );

		set_error_handler(
			static function ( $errno, $errstr ) {
				throw new ErrorException( $errstr, 0, $errno );
			}
		);
		try {
			foreach ( $names as $name ) {
				$color = chatlog_get_user_color( $name );
				$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $color, $name );
			}
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * The same name always gets the same color.
	 */
	public function test_color_is_stable_per_name() {
		$this->assertSame( chatlog_get_user_color( 'Courtney Robertson' ), chatlog_get_user_color( 'Courtney Robertson' ) );
	}
}
