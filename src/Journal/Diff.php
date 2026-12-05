<?php
/**
 * Turning a change into something a person can read.
 *
 * @package PookieMCP
 */

namespace Sovlix\PookieMCP\Journal;

use Sovlix\PookieMCP\Abilities\ContentFields;

defined( 'ABSPATH' ) || exit;

/**
 * Describes what changed, or what would change, field by field.
 *
 * **A diff is a safety feature, not developer output.** Somebody deciding
 * whether to approve a change has to understand it without reading JSON, so
 * every row carries a label written for a person and values that have been
 * shortened to fit on a screen. Ids are resolved to names wherever a name
 * exists, because "term 47" tells the person approving nothing at all.
 *
 * Two entry points, one row shape, so a single renderer serves both:
 *
 * - `for_change()` describes something that already happened, comparing the
 *   before state in the journal against the object now.
 * - `for_proposal()` describes something that has not happened, comparing the
 *   object now against what the proposed arguments would set. The approval
 *   screen has no after state to look at, because nothing has run.
 */
class Diff {

	/**
	 * Longest value shown before it is shortened.
	 *
	 * @var int
	 */
	const MAX_VALUE = 220;

	/**
	 * Describe a change that already happened.
	 *
	 * @param array<string, mixed>|null $entry   Journal row.
	 * @param Journal                   $journal Journal.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_change( $entry, Journal $journal ) {
		if ( ! is_array( $entry ) ) {
			return array();
		}

		$type   = (string) $entry['object_type'];
		$id     = (int) $entry['object_id'];
		$before = $journal->unpack( $entry['before_state'] );

		// A create has no before state. Saying "nothing changed" would be
		// wrong and saying nothing at all would be worse, so it reads as an
		// addition with the thing that was made.
		if ( null === $before ) {
			return self::created_rows( $type, $id, $journal->unpack( isset( $entry['result'] ) ? $entry['result'] : null ) );
		}

		return self::field_rows( self::readable( $before ), self::current_fields( $type, $id ) );
	}

	/**
	 * Describe a change that has not happened yet.
	 *
	 * @param string               $tool      Tool name.
	 * @param array<string, mixed> $arguments Proposed arguments.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_proposal( $tool, array $arguments ) {
		$id = isset( $arguments['id'] ) ? (int) $arguments['id'] : 0;

		if ( 'wp_create_draft' === $tool ) {
			return array(
				self::row(
					'post_title',
					'',
					isset( $arguments['title'] ) ? sanitize_text_field( (string) $arguments['title'] ) : '',
					'added'
				),
			);
		}

		$post = get_post( $id );

		if ( ! $post ) {
			return array();
		}

		$before   = array();
		$proposed = array();

		foreach ( ContentFields::clean( $arguments ) as $field => $value ) {
			$before[ $field ]   = (string) $post->$field;
			$proposed[ $field ] = $value;
		}

		$now = self::current_fields( 'post', $id );

		foreach ( array( 'categories', 'tags', 'featured_image' ) as $key ) {
			if ( ! array_key_exists( $key, $arguments ) ) {
				continue;
			}

			$before[ $key ] = isset( $now[ $key ] ) ? $now[ $key ] : '';

			if ( 'featured_image' === $key ) {
				$proposed[ $key ] = self::image_name( (int) $arguments[ $key ] );
			} else {
				$proposed[ $key ] = self::term_names( (array) $arguments[ $key ], ContentFields::TAXONOMIES[ $key ] );
			}
		}

		return self::field_rows( $before, $proposed );
	}

	/**
	 * Rows for an object that did not exist before.
	 *
	 * The live object is preferred, because somebody may have renamed it since
	 * and that is the more useful truth. What was recorded at the time is the
	 * fallback, and it is the only thing left once the object is gone.
	 *
	 * That fallback is the whole point. Reading the live object alone meant the
	 * Activity screen emptied itself the moment a creation was undone: it said
	 * "Title:" and then nothing, forever, on the one screen whose job is to say
	 * what happened. **A record that reads the world it describes is not a
	 * record.** The name was in the journal the whole time.
	 *
	 * @param string                    $type      Object type.
	 * @param int                       $id        Object id.
	 * @param array<string, mixed>|null $recorded  What the tool returned when it ran.
	 * @return array<int, array<string, mixed>>
	 */
	private static function created_rows( $type, $id, $recorded = null ) {
		$recorded = is_array( $recorded ) ? $recorded : array();

		if ( 'post' === $type ) {
			$post  = get_post( $id );
			$title = $post ? (string) $post->post_title : (string) ( isset( $recorded['title'] ) ? $recorded['title'] : '' );

			// Nothing live and nothing recorded. A label with an empty space
			// after it is worse than no row: it reads as a bug rather than as
			// an absence, which is exactly how it was reported.
			return '' === $title ? array() : array( self::row( 'post_title', '', $title, 'added' ) );
		}

		if ( 'term' === $type ) {
			$term = get_term( $id );
			$name = $term instanceof \WP_Term ? $term->name : (string) ( isset( $recorded['name'] ) ? $recorded['name'] : '' );

			return '' === $name ? array() : array( self::row( 'name', '', $name, 'added' ) );
		}

		return array( self::row( $type, '', (string) $id, 'added' ) );
	}

	/**
	 * Turn term ids into names.
	 *
	 * @param array<int, mixed> $ids      Term ids.
	 * @param string            $taxonomy Taxonomy.
	 * @return string Comma separated names.
	 */
	private static function term_names( array $ids, $taxonomy ) {
		$names = array();

		foreach ( $ids as $term_id ) {
			$term = get_term( (int) $term_id, $taxonomy );

			if ( $term instanceof \WP_Term ) {
				$names[] = $term->name;
			}
		}

		sort( $names );

		return implode( ', ', $names );
	}

	/**
	 * An image's title, for a featured image row.
	 *
	 * @param int $id Attachment id.
	 * @return string
	 */
	private static function image_name( $id ) {
		if ( $id <= 0 ) {
			return '';
		}

		$title = (string) get_post_field( 'post_title', $id );

		/* translators: %d: attachment id */
		return '' === $title ? sprintf( __( 'Image %d', 'pookie-mcp' ), $id ) : $title;
	}

	/**
	 * Turn a stored before state into the same readable shape as the current
	 * fields, so the two can be compared row by row.
	 *
	 * @param array<string, mixed> $before Stored before state.
	 * @return array<string, string>
	 */
	private static function readable( array $before ) {
		$out = array();

		foreach ( $before as $key => $value ) {
			if ( isset( ContentFields::TAXONOMIES[ $key ] ) ) {
				$out[ $key ] = self::term_names( (array) $value, ContentFields::TAXONOMIES[ $key ] );
			} elseif ( 'featured_image' === $key ) {
				$out[ $key ] = self::image_name( (int) $value );
			} elseif ( is_scalar( $value ) ) {
				$out[ $key ] = (string) $value;
			}
		}

		return $out;
	}

	/**
	 * The fields of an object as they stand now.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object id.
	 * @return array<string, string>
	 */
	private static function current_fields( $type, $id ) {
		if ( 'post' !== $type ) {
			return array();
		}

		$post = get_post( $id );

		if ( ! $post ) {
			return array();
		}

		$fields = array();

		foreach ( ContentFields::FIELDS as $field ) {
			$fields[ $field ] = (string) $post->$field;
		}

		foreach ( ContentFields::TAXONOMIES as $key => $taxonomy ) {
			$ids = is_object_in_taxonomy( $post->post_type, $taxonomy )
				? wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) )
				: array();

			$fields[ $key ] = self::term_names( is_wp_error( $ids ) ? array() : $ids, $taxonomy );
		}

		$fields['featured_image'] = self::image_name( (int) get_post_thumbnail_id( $id ) );

		return $fields;
	}

	/**
	 * Compare two field maps and describe only what moved.
	 *
	 * @param array<string, mixed> $before Before values.
	 * @param array<string, mixed> $after  After values.
	 * @return array<int, array<string, mixed>>
	 */
	private static function field_rows( array $before, array $after ) {
		$rows = array();

		foreach ( $before as $field => $was ) {
			if ( ! array_key_exists( $field, $after ) ) {
				continue;
			}

			$now = (string) $after[ $field ];
			$was = (string) $was;

			if ( $was === $now ) {
				continue;
			}

			$rows[] = self::row( $field, $was, $now, '' === $was ? 'added' : 'changed' );
		}

		return $rows;
	}

	/**
	 * Build one row.
	 *
	 * @param string $field  Field name.
	 * @param string $before Value before.
	 * @param string $after  Value after.
	 * @param string $kind   added, removed or changed.
	 * @return array<string, mixed>
	 */
	private static function row( $field, $before, $after, $kind ) {
		$short_before = self::shorten( $before );
		$short_after  = self::shorten( $after );

		return array(
			'field'       => $field,
			'label'       => self::label( $field ),
			'before'      => $short_before,
			'after'       => $short_after,
			'kind'        => $kind,
			'full_before' => (string) $before,
			'full_after'  => (string) $after,
			'shortened'   => self::is_long( $before ) || self::is_long( $after ),
		);
	}

	/**
	 * Rows without the whole values, for anything that stores or sends them.
	 *
	 * The full before and after exist for the Proposals screen to draw the
	 * complete change. A conversation keeps only the preview, so one proposal
	 * to a long post does not copy its body into the chat history.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from this class.
	 * @return array<int, array<string, mixed>>
	 */
	public static function preview( array $rows ) {
		foreach ( $rows as $i => $row ) {
			unset( $rows[ $i ]['full_before'], $rows[ $i ]['full_after'] );
		}

		return $rows;
	}

	/**
	 * The whole change to one field, line by line, as escaped table rows.
	 *
	 * The short preview is for scanning. A person deciding whether to apply a
	 * change has to be able to see every character of it, because the part a
	 * preview cuts off is exactly where an unwanted link would sit.
	 *
	 * @param array<string, mixed> $row One row from this class.
	 * @return string Markup from core's `wp_text_diff()`, which escapes every line.
	 */
	public static function full( array $row ) {
		$before = isset( $row['full_before'] ) ? (string) $row['full_before'] : '';
		$after  = isset( $row['full_after'] ) ? (string) $row['full_after'] : '';

		// One line per block or paragraph, so the diff shows where in the body
		// a change sits rather than one line holding the whole post.
		$split = static function ( $value ) {
			return preg_replace( '/(<\/(?:p|h[1-6]|li|ul|ol|blockquote|figure|div|table)>|<!-- \/wp:[^>]*-->)/i', "$1\n", $value );
		};

		return (string) wp_text_diff(
			$split( $before ),
			$split( $after ),
			array(
				'title_left'  => __( 'Now', 'pookie-mcp' ),
				'title_right' => __( 'Proposed', 'pookie-mcp' ),
			)
		);
	}

	/**
	 * A field name as a person would say it.
	 *
	 * @param string $field Field name.
	 * @return string
	 */
	private static function label( $field ) {
		$labels = array(
			'post_title'     => __( 'Title', 'pookie-mcp' ),
			'post_content'   => __( 'Content', 'pookie-mcp' ),
			'post_excerpt'   => __( 'Excerpt', 'pookie-mcp' ),
			'post_status'    => __( 'Status', 'pookie-mcp' ),
			'post_name'      => __( 'Slug', 'pookie-mcp' ),
			'categories'     => __( 'Categories', 'pookie-mcp' ),
			'tags'           => __( 'Tags', 'pookie-mcp' ),
			'featured_image' => __( 'Featured image', 'pookie-mcp' ),
		);

		if ( isset( $labels[ $field ] ) ) {
			return $labels[ $field ];
		}

		return ucfirst( str_replace( array( 'post_', '_' ), array( '', ' ' ), $field ) );
	}

	/**
	 * Shorten a value so a screen stays readable.
	 *
	 * Whole post bodies go through here. Showing all of one would push the
	 * decision the user has to make off the bottom of the screen.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function shorten( $value ) {
		$value = trim( preg_replace( '/\s+/', ' ', (string) $value ) );

		if ( ! self::is_long( $value ) ) {
			return $value;
		}

		return mb_substr( $value, 0, self::MAX_VALUE ) . '…';
	}

	/**
	 * Whether a value is too long to show whole in a preview.
	 *
	 * @param string $value Raw value.
	 * @return bool
	 */
	private static function is_long( $value ) {
		return mb_strlen( trim( preg_replace( '/\s+/', ' ', (string) $value ) ) ) > self::MAX_VALUE;
	}
}
