<?php
/**
 * The Chat Log parser as version 1.2.0 shipped it. Don't edit it.
 *
 * Published posts keep the pasted text and parse it on every view, so
 * test-chatlog-parser.php compares the current parser with this one.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Parse a transcript the way version 1.2.0 did.
 *
 * @param string $raw_transcript Raw transcript text.
 * @param string $source         Platform identifier or 'auto'.
 * @return array|WP_Error
 */
function pfbt_test_chatlog_parser_1_2_0( $raw_transcript, $source = 'auto' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
	if ( empty( $raw_transcript ) ) {
		return new WP_Error( 'empty_transcript', __( 'No transcript provided', 'post-formats-for-block-themes' ) );
	}

	$messages        = array();
	$lines           = explode( "\n", $raw_transcript );
	$current_message = null;
	$last_username   = null;

	// Detect format and parse accordingly.
	foreach ( $lines as $line_index => $line ) {
		$line = trim( $line );
		if ( empty( $line ) ) {
			continue;
		}
		// Skip WEBVTT header.
		if ( 'WEBVTT' === $line || preg_match( '/^WEBVTT\s/', $line ) ) {
			continue;
		}

		// VTT format: 00:00:01.000 --> 00:00:05.000. phpcs:ignore Squiz.PHP.CommentedOutCode.Found.
		if ( preg_match( '/^(\d{2}:\d{2}:\d{2}[.,]\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}[.,]\d{3})$/', $line, $matches ) ) {
			if ( null !== $current_message ) {
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}
			$current_message = array(
				'speaker'   => ! empty( $last_username ) ? $last_username : 'Speaker',
				'timestamp' => $matches[1],
				'body'      => '',
				'type'      => 'message',
				'is_thread' => false,
			);
			continue;
		}

		// VTT format: <v Speaker Name>Dialogue text. phpcs:ignore Squiz.PHP.CommentedOutCode.Found.
		if ( preg_match( '/^<v\s+([^>]+)>(.*)$/i', $line, $matches ) ) {
			if ( null !== $current_message && ! empty( $current_message['body'] ) ) {
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}
			$speaker       = trim( $matches[1] );
			$text          = trim( $matches[2] );
			$last_username = $speaker;
			if ( null !== $current_message && empty( $current_message['body'] ) ) {
				$current_message['speaker'] = $speaker;
				$current_message['body']    = $text;
			} else {
				$current_message = array(
					'speaker'   => $speaker,
					'timestamp' => '00:00:00',
					'body'      => $text,
					'type'      => 'message',
					'is_thread' => false,
				);
			}
			continue;
		}

		// SRT format: numeric ID line (skip it).
		if ( preg_match( '/^\d+$/', $line ) && $line_index > 0 ) {
			continue;
		}

		// SRT format: 00:00:01,000 --> 00:00:05,000. phpcs:ignore Squiz.PHP.CommentedOutCode.Found.
		if ( preg_match( '/^(\d{2}:\d{2}:\d{2}[.,]\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}[.,]\d{3})$/', $line, $matches ) ) {
			if ( null !== $current_message ) {
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}
			$current_message = array(
				'speaker'   => ! empty( $last_username ) ? $last_username : 'Speaker',
				'timestamp' => str_replace( ',', '.', $matches[1] ),
				'body'      => '',
				'type'      => 'message',
				'is_thread' => false,
			);
			continue;
		}

		// Descript format: Speaker Name (00:00:01): Dialogue.
		if ( preg_match( '/^([^([:]+)\s*\((\d{2}:\d{2}:\d{2}(?:[.,]\d{3})?)\):\s*(.+)$/i', $line, $matches ) ) {
			$messages[]    = array(
				'speaker'   => trim( $matches[1] ),
				'timestamp' => $matches[2],
				'body'      => chatlog_replace_emoji( trim( $matches[3] ) ),
				'type'      => 'message',
				'is_thread' => false,
			);
			$last_username = trim( $matches[1] );
			continue;
		}

		// Descript format: [00:00:01] Speaker Name: Dialogue.
		if ( preg_match( '/^\[(\d{2}:\d{2}:\d{2}(?:[.,]\d{3})?)\]\s*([^:]+):\s*(.+)$/i', $line, $matches ) ) {
			$messages[]    = array(
				'speaker'   => trim( $matches[2] ),
				'timestamp' => $matches[1],
				'body'      => chatlog_replace_emoji( trim( $matches[3] ) ),
				'type'      => 'message',
				'is_thread' => false,
			);
			$last_username = trim( $matches[2] );
			continue;
		}

		// Skip reaction counts and reply indicators.
		if ( preg_match( '/^\d+\s*(?:repl(?:y|ies))?$/i', $line ) ) {
			continue;
		}

		// Skip URLs.
		if ( null === $current_message && preg_match( '/^https?:\/\//', $line ) ) {
			continue;
		}

		// Skip "Posted using" lines.
		if ( preg_match( '/^Posted using/', $line ) ) {
			continue;
		}

		// Skip lines that are ONLY emoji shortcodes with optional "Last reply" text.
		if ( preg_match( '/^(?::\w+(?:-\w+)*:|\+\d+)\s*(?:Last reply)?/i', $line ) && ! preg_match( '/\d{1,2}:\d{2}\s*(?:AM|PM)/i', $line ) ) {
			continue;
		}

		// Slack format: emoji + timestamp on same line (e.g., ":flag-ie:  3:45 AM").
		if ( preg_match( '/^:\w+(?:-\w+)*:\s+(\d{1,2}:\d{2}\s*(?:AM|PM|am|pm)?)$/i', $line, $matches ) ) {
			// Save previous message if exists.
			if ( null !== $current_message ) {
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}

			// Use the last username we saw.
			$username = ! empty( $last_username ) ? $last_username : 'Unknown';

			$current_message = array(
				'speaker'   => trim( $username ),
				'timestamp' => trim( $matches[1] ),
				'body'      => '',
				'type'      => 'message',
				'is_thread' => false,
			);
			continue;
		}

		// Slack format with relative dates or just time.
		// Handles: "Yesterday at 3:45 PM", "3:45 PM", "3:45" (sequential messages from same user).
		if ( preg_match( '/^(?:Yesterday|Today|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)?\s*(?:at\s+)?(\d{1,2}:\d{2})\s*(?:AM|PM|am|pm)?$/i', $line, $matches ) ) {
			// This is a timestamp line.
			// Save previous message if exists.
			if ( null !== $current_message ) {
				// Replace emoji shortcodes in the message body.
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}

			// Use the last username we saw (allows sequential messages from same person).
			$username = ! empty( $last_username ) ? $last_username : 'Unknown';

			$current_message = array(
				'speaker'   => trim( $username ),
				'timestamp' => trim( $matches[1] ),
				'body'      => '',
				'type'      => 'message',
				'is_thread' => false,
			);
			continue;
		}

		// Check if this line looks like a username (before timestamp).
		// Only detect usernames when we're NOT already collecting a message body.
		// Usernames don't start with : (emoji), digits, +, or contain timestamps.
		if ( ( null === $current_message || ! empty( $current_message['body'] ) ) && strlen( $line ) < 80 &&
			! preg_match( '/^[:\d\+]/', $line ) &&
			! preg_match( '/\d{1,2}:\d{2}\s*(?:AM|PM)/i', $line ) &&
			! preg_match( '/^https?:\/\//', $line ) ) {
			// Could be a username - save it.
			$last_username = $line;
			continue;
		}

		// Slack/Discord format variations (original formats):
		// 1. "Name  HH:MM AM/PM" (2+ spaces)
		// 2. "Name [HH:MM AM/PM]" (brackets)
		// 3. "Name HH:MM AM/PM" (single space).
		if ( preg_match( '/^(.+?)(?:\s{2,}|\s*\[|\s+)(\d{1,2}:\d{2}\s*(?:AM|PM|am|pm))\]?(?:\s+\(in thread\))?$/i', $line, $matches ) ) {
			// Save previous message if exists.
			if ( null !== $current_message ) {
				// Replace emoji shortcodes in the message body.
				$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
				$messages[]              = $current_message;
			}

			$current_message = array(
				'speaker'   => trim( $matches[1] ),
				'timestamp' => trim( $matches[2] ),
				'body'      => '',
				'type'      => 'message',
				'is_thread' => false !== stripos( $line, 'in thread' ),
			);
			continue;
		}

		// WhatsApp format: [DD/MM/YYYY, HH:MM:SS] Name: Message.
		if ( preg_match( '/^\[([^\]]+)\]\s*([^:]+):\s*(.+)$/', $line, $matches ) ) {
			$body       = chatlog_replace_emoji( $matches[3] );
			$messages[] = array(
				'timestamp' => $matches[1],
				'speaker'   => trim( $matches[2] ),
				'body'      => $body,
				'type'      => 'message',
			);
			continue;
		}

		// If we have a current message, this line is part of its body.
		if ( null !== $current_message ) {
			if ( ! empty( $current_message['body'] ) ) {
				$current_message['body'] .= "\n" . $line;
			} else {
				$current_message['body'] = $line;
			}
		}
	}

	// Don't forget the last message.
	if ( null !== $current_message ) {
		$current_message['body'] = chatlog_replace_emoji( $current_message['body'] );
		$messages[]              = $current_message;
	}

	if ( empty( $messages ) ) {
		return new WP_Error( 'parse_failed', __( 'Could not parse transcript. Please check the format.', 'post-formats-for-block-themes' ) );
	}

	return $messages;
}
