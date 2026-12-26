<?php
/**
 * The Chat Log block reads the transcripts the plugin says it reads.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Names, times and every line of each message.
 */
class Test_Chatlog_Parser extends WP_UnitTestCase {

	/**
	 * Parse a transcript into "name|time|message" strings.
	 *
	 * @param string $transcript Pasted text.
	 * @return string[]
	 */
	private function parse( $transcript ) {
		$messages = chatlog_parse_transcript( $transcript );
		$this->assertIsArray( $messages, 'The transcript was refused.' );

		return array_map(
			static function ( $message ) {
				return "{$message['speaker']}|{$message['timestamp']}|{$message['body']}";
			},
			$messages
		);
	}

	/**
	 * Every documented example keeps every word of every message.
	 */
	public function test_documented_examples_lose_nothing() {
		$examples = file_get_contents( PFBT_PLUGIN_DIR . '.wordpress-org/CHAT-LOG-FORMAT-EXAMPLES.md' );
		preg_match_all( '~^### (Format \d+: [^\n]+).*?^```\n(.*?)^```~ms', $examples, $matches, PREG_SET_ORDER );
		$this->assertCount( 9, $matches );

		foreach ( $matches as list( , $title, $transcript ) ) {
			$parsed = implode( "\n", $this->parse( $transcript ) );

			foreach ( explode( "\n", trim( $transcript ) ) as $line ) {
				// Subtitles number each line and give a start and an end time.
				if ( 'WEBVTT' === $line || ctype_digit( $line ) || str_contains( $line, '-->' ) ) {
					continue;
				}
				$line = str_replace( '— Today at', '', $line );
				foreach ( preg_split( '~<v |[\s\[\]()>|—]+~u', rtrim( $line ), -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
					$this->assertStringContainsString( rtrim( $word, ':,' ), $parsed, "{$title} lost a word of: {$line}" );
				}
			}
		}
	}

	/**
	 * The same conversation, pasted from each app, reads the same way.
	 *
	 * @dataProvider data_pastes
	 *
	 * @param string $transcript Pasted text.
	 * @param string $first      First time, as the page shows it.
	 * @param string $second     Second time, as the page shows it.
	 */
	public function test_pasted_conversation( $transcript, $first = '9:30 AM', $second = '9:32 AM' ) {
		$this->assertSame(
			array(
				"Alice Smith|{$first}|Hello there\nHow are you?",
				"Bob|{$second}|Fine, thanks",
			),
			$this->parse( $transcript )
		);
	}

	/**
	 * One conversation in each layout.
	 *
	 * @return array[]
	 */
	public function data_pastes() {
		$a = "\nHello there\nHow are you?\n";
		$b = "\nFine, thanks";

		return array(
			'Slack, one line'         => array( "Alice Smith  9:30 AM{$a}Bob  9:32 AM{$b}" ),
			'Slack, name above time'  => array( "Alice Smith\n  9:30 AM{$a}Bob\n  9:32 AM{$b}" ),
			'Slack, status emoji'     => array( "Alice Smith\n:flag-ie:  9:30 AM{$a}Bob\n:palm_tree:  9:32 AM{$b}" ),
			'Slack, brackets'         => array( "Alice Smith [9:30 AM]{$a}Bob [9:32 AM]{$b}" ),
			'Slack, thread link'      => array( "Alice Smith  9:30 AM{$a}2 replies\nView thread\nBob  9:32 AM{$b}" ),
			'Discord, today'          => array( "Alice Smith — Today at 9:30 AM{$a}Bob — Yesterday at 9:32 AM{$b}" ),
			'Discord, time only'      => array( "Alice Smith — 9:30 AM{$a}Bob — 9:32 AM{$b}" ),
			'Discord, date'           => array( "Alice Smith — 1/16/2024 9:30 AM{$a}Bob — 1/16/2024, 9:32 AM{$b}" ),
			'Discord, 24-hour'        => array( "Alice Smith — 21:30{$a}Bob — 21:32{$b}", '21:30', '21:32' ),
			'Discord, separate lines' => array( "Alice Smith\n — \nToday at 9:30 AM{$a}Bob\n — \nToday at 9:32 AM{$b}" ),
			'Teams, time first'       => array( "[9:30 AM] Alice Smith{$a}[9:32 AM] Bob{$b}" ),
			'Teams, date first'       => array( "[1/16 9:30 AM] Alice Smith{$a}[Yesterday 9:32 AM] Bob{$b}" ),
			'Teams, name above time'  => array( "Alice Smith\n9:30 AM{$a}Bob\n9:32 AM{$b}" ),
			'Teams, captions file'    => array( "WEBVTT\n\n00:00:01.000 --> 00:00:05.000\n<v Alice Smith>Hello there\nHow are you?</v>\n\n00:00:06.000 --> 00:00:08.000\n<v Bob>Fine, thanks</v>", '00:00:01.000', '00:00:06.000' ),
		);
	}

	/**
	 * A second message from the same person has a time and no name.
	 */
	public function test_follow_up_message_keeps_its_speaker() {
		$this->assertSame(
			array( 'Alice|9:30 AM|Hello', 'Alice|9:31|One more thing' ),
			$this->parse( "Alice  9:30 AM\nHello\n9:31\nOne more thing" )
		);
	}
}
