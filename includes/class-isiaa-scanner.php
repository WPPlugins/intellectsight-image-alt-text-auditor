<?php
/**
 * Finds images and judges their alt text.
 *
 * @package IntellectSight_Image_Alt_Auditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISIAA_Scanner {

	const MAX_ALT = 125;

	/**
	 * Words that say nothing about the image.
	 *
	 * @return string[]
	 */
	public static function generic_words() {
		return array( 'image', 'img', 'photo', 'picture', 'pic', 'graphic', 'screenshot', 'banner', 'logo', 'icon', 'untitled', 'thumbnail', 'placeholder', 'alt', 'alt text' );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'isiaa_issues';
	}

	/**
	 * Post types and statuses that are scanned.
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	public static function statuses() {
		return array( 'publish', 'draft', 'pending', 'future', 'private' );
	}

	/**
	 * Does this text look like a file name rather than a description?
	 */
	public static function looks_like_filename( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return false;
		}
		if ( preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|bmp|tiff?)$/i', $text ) ) {
			return true;
		}
		if ( preg_match( '/^\d+$/', $text ) ) {
			return true;
		}
		if ( preg_match( '/^(img|dsc|dscn|dscf|pxl|image|photo|screenshot|screen shot|scan|wp|mvimg|pic)[-_ ]?\d+/i', $text ) ) {
			return true;
		}
		// One long token joined by dashes/underscores, e.g. "hero-banner-final_v2".
		if ( false === strpos( $text, ' ' ) && preg_match( '/[-_]/', $text ) && strlen( $text ) > 8 ) {
			return true;
		}
		return false;
	}

	/**
	 * Judge one alt value. Returns '' when it is fine.
	 *
	 * @param string|null $alt Null means the attribute is absent.
	 */
	public static function judge( $alt ) {
		if ( null === $alt ) {
			return 'missing';
		}
		$alt = trim( (string) $alt );
		if ( '' === $alt ) {
			return 'empty';
		}
		if ( self::looks_like_filename( $alt ) ) {
			return 'filename';
		}
		if ( in_array( strtolower( $alt ), self::generic_words(), true ) ) {
			return 'generic';
		}
		if ( preg_match( '/^(image|picture|photo|graphic|screenshot) (of|for)\b/i', $alt ) ) {
			return 'redundant';
		}
		if ( mb_strlen( $alt ) > self::MAX_ALT ) {
			return 'long';
		}
		return '';
	}

	/**
	 * Human text built from a file name.
	 */
	public static function humanize( $text ) {
		$text = rawurldecode( (string) $text );
		$text = preg_replace( '/\.[a-z0-9]{2,4}$/i', '', $text );
		$text = preg_replace( '/-\d{2,5}x\d{2,5}$/', '', $text );
		$text = preg_replace( '/-scaled$/', '', $text );
		$text = trim( preg_replace( '/[-_\s]+/', ' ', $text ) );
		return $text;
	}

	/**
	 * Best guess for a good alt text, from information the site already has.
	 */
	public static function suggest( $attachment_id, $src, $post_title ) {
		$candidates = array();

		if ( $attachment_id ) {
			$att = get_post( $attachment_id );
			if ( $att ) {
				$candidates[] = $att->post_title;
				$candidates[] = $att->post_excerpt;
			}
		}

		$path = wp_parse_url( (string) $src, PHP_URL_PATH );
		if ( $path ) {
			$candidates[] = self::humanize( wp_basename( $path ) );
		}

		foreach ( $candidates as $text ) {
			$text = trim( wp_strip_all_tags( (string) $text ) );
			// Skip empty, file-name-like, number-heavy or too-short candidates ("a", "c1").
			if ( '' === $text || self::looks_like_filename( $text ) || preg_match( '/\d{3,}/', $text ) || ! preg_match( '/\p{L}{3,}/u', $text ) ) {
				continue;
			}
			if ( in_array( strtolower( $text ), self::generic_words(), true ) ) {
				continue;
			}
			return self::clip( $text );
		}

		return self::clip( trim( wp_strip_all_tags( (string) $post_title ) ) );
	}

	protected static function clip( $text ) {
		if ( mb_strlen( $text ) > self::MAX_ALT ) {
			$text = rtrim( mb_substr( $text, 0, self::MAX_ALT - 1 ) ) . '…';
		}
		return $text;
	}

	/**
	 * Attachment ID from a wp-image-N class, falling back to a URL lookup.
	 */
	public static function attachment_id_for( $class, $src ) {
		if ( is_string( $class ) && preg_match( '/\bwp-image-(\d+)\b/', $class, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Every <img> in a post's content.
	 *
	 * @return array[] Each: index, src, alt (string|null), class.
	 */
	public static function images_in_content( $html ) {
		$images = array();
		if ( '' === trim( (string) $html ) || false === stripos( (string) $html, '<img' ) ) {
			return $images;
		}
		$p     = new WP_HTML_Tag_Processor( $html );
		$index = 0;
		while ( $p->next_tag( 'img' ) ) {
			$alt = $p->get_attribute( 'alt' );
			if ( true === $alt ) {
				$alt = '';
			}
			$images[] = array(
				'index' => $index,
				'src'   => (string) $p->get_attribute( 'src' ),
				'alt'   => $alt,
				'class' => (string) $p->get_attribute( 'class' ),
			);
			++$index;
		}
		return $images;
	}

	/**
	 * Replace the stored issues of one post with fresh findings.
	 *
	 * @return int Number of issues found.
	 */
	public static function scan_post( $post ) {
		global $wpdb;
		$table = self::table();

		$wpdb->delete( $table, array( 'post_id' => (int) $post->ID ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found = 0;

		foreach ( self::images_in_content( $post->post_content ) as $img ) {
			$issue = self::judge( $img['alt'] );
			if ( '' === $issue ) {
				continue;
			}
			$att_id = self::attachment_id_for( $img['class'], $img['src'] );
			self::insert( $post, $img['index'], $att_id, 'content', $img['src'], (string) $img['alt'], $issue );
			++$found;
		}

		$thumb_id = (int) get_post_thumbnail_id( $post->ID );
		if ( $thumb_id ) {
			$alt   = get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
			$issue = self::judge( '' === $alt ? null : $alt );
			if ( '' !== $issue && 'empty' !== $issue ) {
				$src = (string) wp_get_attachment_url( $thumb_id );
				self::insert( $post, -1, $thumb_id, 'featured', $src, (string) $alt, $issue );
				++$found;
			}
		}

		return $found;
	}

	protected static function insert( $post, $index, $att_id, $context, $src, $alt, $issue ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'post_id'       => (int) $post->ID,
				'img_index'     => (int) $index,
				'attachment_id' => (int) $att_id,
				'context'       => $context,
				'src'           => $src,
				'alt'           => $alt,
				'issue'         => $issue,
				'suggestion'    => self::suggest( $att_id, $src, $post->post_title ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Scan one batch of posts. Offset 0 starts a fresh scan.
	 *
	 * @return array total, done, next_offset.
	 */
	public static function scan_batch( $offset, $limit = 25 ) {
		global $wpdb;

		if ( 0 === (int) $offset ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$query = new WP_Query(
			array(
				'post_type'              => self::post_types(),
				'post_status'            => self::statuses(),
				'posts_per_page'         => $limit,
				'offset'                 => (int) $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $query->posts as $post ) {
			self::scan_post( $post );
		}

		$next = (int) $offset + count( $query->posts );
		$done = $next >= (int) $query->found_posts || empty( $query->posts );

		if ( $done ) {
			update_option( 'isiaa_last_scan', time(), false );
		}

		return array(
			'total'       => (int) $query->found_posts,
			'next_offset' => $next,
			'done'        => $done,
		);
	}

	/**
	 * Counts per issue type.
	 */
	public static function counts() {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT issue, COUNT(*) AS n FROM %i GROUP BY issue', self::table() ), OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$counts = array();
		foreach ( (array) $rows as $issue => $row ) {
			$counts[ $issue ] = (int) $row->n;
		}
		return $counts;
	}

	/**
	 * Write a new alt text into the right place and drop the stored issue.
	 *
	 * @return true|WP_Error
	 */
	public static function apply_fix( $row_id, $alt ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $row_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return new WP_Error( 'isiaa_gone', __( 'That item no longer exists. Run the scan again.', 'intellectsight-image-alt-text-auditor' ) );
		}

		$alt = trim( wp_strip_all_tags( (string) $alt ) );

		if ( 'featured' === $row->context ) {
			if ( ! current_user_can( 'edit_post', (int) $row->attachment_id ) ) {
				return new WP_Error( 'isiaa_cap', __( 'You are not allowed to edit this image.', 'intellectsight-image-alt-text-auditor' ) );
			}
			update_post_meta( (int) $row->attachment_id, '_wp_attachment_image_alt', $alt );
			$wpdb->delete( self::table(), array( 'id' => (int) $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return true;
		}

		$post = get_post( (int) $row->post_id );
		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'isiaa_cap', __( 'You are not allowed to edit this post.', 'intellectsight-image-alt-text-auditor' ) );
		}

		$p     = new WP_HTML_Tag_Processor( $post->post_content );
		$index = 0;
		$done  = false;
		while ( $p->next_tag( 'img' ) ) {
			if ( $index === (int) $row->img_index ) {
				if ( (string) $p->get_attribute( 'src' ) !== $row->src ) {
					return new WP_Error( 'isiaa_stale', __( 'The post changed since the scan. Run the scan again.', 'intellectsight-image-alt-text-auditor' ) );
				}
				$p->set_attribute( 'alt', $alt );
				$done = true;
				break;
			}
			++$index;
		}

		if ( ! $done ) {
			return new WP_Error( 'isiaa_stale', __( 'The image was not found. Run the scan again.', 'intellectsight-image-alt-text-auditor' ) );
		}

		$result = wp_update_post(
			array(
				'ID'           => $post->ID,
				'post_content' => wp_slash( $p->get_updated_html() ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Give future inserts of this library image a sensible default too.
		if ( $row->attachment_id && '' !== $alt && '' === (string) get_post_meta( (int) $row->attachment_id, '_wp_attachment_image_alt', true ) ) {
			update_post_meta( (int) $row->attachment_id, '_wp_attachment_image_alt', $alt );
		}

		// Editing the content shifts nothing (same number of images), so other rows stay valid.
		$wpdb->delete( self::table(), array( 'id' => (int) $row->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return true;
	}
}
