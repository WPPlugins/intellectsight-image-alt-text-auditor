<?php
/**
 * Admin screen and AJAX endpoints.
 *
 * @package IntellectSight_Image_Alt_Auditor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ISIAA_Admin {

	const PER_PAGE = 20;
	const SLUG     = 'intellectsight-image-alt-auditor';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'wp_ajax_isiaa_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_isiaa_fix', array( $this, 'ajax_fix' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ISIAA_FILE ), array( $this, 'action_links' ) );
	}

	public function action_links( $links ) {
		$url = admin_url( 'upload.php?page=' . self::SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Audit images', 'intellectsight-image-alt-text-auditor' ) . '</a>' );
		return $links;
	}

	public function menu() {
		add_submenu_page(
			'upload.php',
			__( 'Image Alt Text Auditor', 'intellectsight-image-alt-text-auditor' ),
			__( 'Alt Text Auditor', 'intellectsight-image-alt-text-auditor' ),
			'edit_others_posts',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public function assets( $hook ) {
		if ( 'media_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'isiaa-admin', ISIAA_URL . 'assets/css/admin.css', array(), ISIAA_VERSION );
		wp_enqueue_script( 'isiaa-admin', ISIAA_URL . 'assets/js/admin.js', array(), ISIAA_VERSION, true );
		wp_localize_script(
			'isiaa-admin',
			'ISIAA',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'isiaa' ),
				'i18n'  => array(
					/* translators: 1: posts scanned so far, 2: total posts. */
					'scanning' => __( 'Scanning… %1$d of %2$d posts', 'intellectsight-image-alt-text-auditor' ),
					'saved'    => __( 'Saved', 'intellectsight-image-alt-text-auditor' ),
					'error'    => __( 'Something went wrong. Please try again.', 'intellectsight-image-alt-text-auditor' ),
					/* translators: 1: current item number, 2: total items. */
					'working'  => __( 'Fixing %1$d of %2$d…', 'intellectsight-image-alt-text-auditor' ),
					'finished' => __( 'Done. Reloading…', 'intellectsight-image-alt-text-auditor' ),
				),
			)
		);
	}

	/**
	 * Labels and short explanations for each issue type.
	 */
	public static function issue_labels() {
		return array(
			'missing'   => array( __( 'Missing alt', 'intellectsight-image-alt-text-auditor' ), __( 'No alt attribute at all. Screen readers read out the file name.', 'intellectsight-image-alt-text-auditor' ) ),
			'filename'  => array( __( 'File name as alt', 'intellectsight-image-alt-text-auditor' ), __( 'The alt text looks like a file name such as IMG_2041.jpg.', 'intellectsight-image-alt-text-auditor' ) ),
			'generic'   => array( __( 'Generic alt', 'intellectsight-image-alt-text-auditor' ), __( 'Words like “image” or “photo” describe nothing.', 'intellectsight-image-alt-text-auditor' ) ),
			'redundant' => array( __( '“Image of…”', 'intellectsight-image-alt-text-auditor' ), __( 'Screen readers already announce an image, so “image of” is noise.', 'intellectsight-image-alt-text-auditor' ) ),
			'long'      => array( __( 'Too long', 'intellectsight-image-alt-text-auditor' ), __( 'Over 125 characters. Long descriptions belong in the caption or body text.', 'intellectsight-image-alt-text-auditor' ) ),
			'empty'     => array( __( 'Empty (decorative?)', 'intellectsight-image-alt-text-auditor' ), __( 'alt="" is correct for decorative images. Check that these really are decorative.', 'intellectsight-image-alt-text-auditor' ) ),
		);
	}

	public function render() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			return;
		}

		$labels  = self::issue_labels();
		$counts  = ISIAA_Scanner::counts();
		$filter  = isset( $_GET['issue'] ) ? sanitize_key( wp_unslash( $_GET['issue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$last    = (int) get_option( 'isiaa_last_scan', 0 );
		$problem = 0;
		foreach ( $counts as $issue => $n ) {
			if ( 'empty' !== $issue ) {
				$problem += $n;
			}
		}

		echo '<div class="wrap isiaa">';
		echo '<h1>' . esc_html__( 'Image Alt Text Auditor', 'intellectsight-image-alt-text-auditor' ) . '</h1>';
		echo '<p class="isiaa-lead">' . esc_html__( 'Scans the images inside your posts, pages and featured images. Everything runs on your own server; nothing is sent anywhere.', 'intellectsight-image-alt-text-auditor' ) . '</p>';

		echo '<div class="isiaa-bar">';
		echo '<button type="button" class="button button-primary" id="isiaa-scan">' . esc_html( $last ? __( 'Scan again', 'intellectsight-image-alt-text-auditor' ) : __( 'Scan my site', 'intellectsight-image-alt-text-auditor' ) ) . '</button>';
		echo '<span id="isiaa-progress" class="isiaa-progress" role="status" aria-live="polite"></span>';
		if ( $last ) {
			/* translators: %s: human readable time difference, e.g. "2 hours". */
			echo '<span class="isiaa-last">' . esc_html( sprintf( __( 'Last scan: %s ago', 'intellectsight-image-alt-text-auditor' ), human_time_diff( $last ) ) ) . '</span>';
		}
		echo '</div>';

		if ( ! $last ) {
			echo '<p>' . esc_html__( 'No scan yet. Press “Scan my site” to start.', 'intellectsight-image-alt-text-auditor' ) . '</p></div>';
			return;
		}

		/* translators: %d: number of images needing attention. */
		echo '<h2 class="isiaa-headline">' . esc_html( sprintf( _n( '%d image needs attention', '%d images need attention', $problem, 'intellectsight-image-alt-text-auditor' ), $problem ) ) . '</h2>';

		$base = admin_url( 'upload.php?page=' . self::SLUG );
		echo '<ul class="subsubsub">';
		$all   = array_sum( $counts );
		$items = array();
		/* translators: %d: count. */
		$items[] = '<li><a href="' . esc_url( $base ) . '"' . ( '' === $filter ? ' class="current"' : '' ) . '>' . esc_html__( 'All', 'intellectsight-image-alt-text-auditor' ) . ' <span class="count">(' . (int) $all . ')</span></a>';
		foreach ( $labels as $slug => $label ) {
			$n = isset( $counts[ $slug ] ) ? $counts[ $slug ] : 0;
			if ( ! $n ) {
				continue;
			}
			$items[] = '<li><a href="' . esc_url( add_query_arg( 'issue', $slug, $base ) ) . '"' . ( $filter === $slug ? ' class="current"' : '' ) . ' title="' . esc_attr( $label[1] ) . '">' . esc_html( $label[0] ) . ' <span class="count">(' . (int) $n . ')</span></a>';
		}
		echo wp_kses_post( implode( ' | </li>', $items ) . '</li>' );
		echo '</ul><br class="clear" />';

		global $wpdb;
		$table  = ISIAA_Scanner::table();
		$issue  = ( '' !== $filter && isset( $labels[ $filter ] ) ) ? $filter : '';
		$offset = ( $paged - 1 ) * self::PER_PAGE;
		if ( '' !== $issue ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE issue = %s', $table, $issue ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE issue = %s ORDER BY post_id ASC, img_index ASC LIMIT %d OFFSET %d', $table, $issue, self::PER_PAGE, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY post_id ASC, img_index ASC LIMIT %d OFFSET %d', $table, self::PER_PAGE, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		if ( ! $rows ) {
			echo '<p class="isiaa-good">' . esc_html__( 'Nothing to fix here. Nice work.', 'intellectsight-image-alt-text-auditor' ) . '</p></div>';
			return;
		}

		echo '<div class="isiaa-bulk"><button type="button" class="button" id="isiaa-apply-all">' . esc_html__( 'Apply suggestions to all on this page', 'intellectsight-image-alt-text-auditor' ) . '</button> <span class="isiaa-meta">' . esc_html__( 'Rows marked “Empty (decorative?)” are skipped; review those one by one.', 'intellectsight-image-alt-text-auditor' ) . '</span></div>';

		echo '<table class="widefat striped isiaa-table"><thead><tr>';
		echo '<th class="isiaa-c-img">' . esc_html__( 'Image', 'intellectsight-image-alt-text-auditor' ) . '</th>';
		echo '<th>' . esc_html__( 'Where', 'intellectsight-image-alt-text-auditor' ) . '</th>';
		echo '<th>' . esc_html__( 'Problem', 'intellectsight-image-alt-text-auditor' ) . '</th>';
		echo '<th class="isiaa-c-alt">' . esc_html__( 'New alt text', 'intellectsight-image-alt-text-auditor' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$post  = get_post( (int) $row->post_id );
			$title = $post ? ( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'intellectsight-image-alt-text-auditor' ) ) : __( '(deleted)', 'intellectsight-image-alt-text-auditor' );
			$edit  = $post ? get_edit_post_link( $post->ID ) : '';
			$label = isset( $labels[ $row->issue ] ) ? $labels[ $row->issue ] : array( $row->issue, '' );

			echo '<tr data-id="' . (int) $row->id . '" data-issue="' . esc_attr( $row->issue ) . '">';
			echo '<td class="isiaa-c-img"><img src="' . esc_url( $row->src ) . '" alt="" loading="lazy" /></td>';
			echo '<td>';
			if ( $edit ) {
				echo '<a href="' . esc_url( $edit ) . '">' . esc_html( $title ) . '</a>';
			} else {
				echo esc_html( $title );
			}
			echo '<br /><span class="isiaa-meta">' . esc_html( 'featured' === $row->context ? __( 'Featured image', 'intellectsight-image-alt-text-auditor' ) : __( 'In content', 'intellectsight-image-alt-text-auditor' ) ) . '</span>';
			echo '</td>';
			echo '<td><strong>' . esc_html( $label[0] ) . '</strong>';
			if ( '' !== $row->alt ) {
				echo '<br /><span class="isiaa-meta">' . esc_html( mb_substr( $row->alt, 0, 80 ) ) . '</span>';
			}
			echo '</td>';
			echo '<td class="isiaa-c-alt">';
			echo '<input type="text" class="large-text isiaa-input" maxlength="300" value="' . esc_attr( $row->suggestion ) . '" aria-label="' . esc_attr__( 'New alt text', 'intellectsight-image-alt-text-auditor' ) . '" />';
			echo '<span class="isiaa-actions">';
			echo '<button type="button" class="button button-primary isiaa-save">' . esc_html__( 'Save', 'intellectsight-image-alt-text-auditor' ) . '</button> ';
			echo '<button type="button" class="button isiaa-decor" title="' . esc_attr__( 'Mark as decorative: saves alt="" so screen readers skip it', 'intellectsight-image-alt-text-auditor' ) . '">' . esc_html__( 'Decorative', 'intellectsight-image-alt-text-auditor' ) . '</button>';
			echo '<span class="isiaa-msg" role="status"></span>';
			echo '</span></td></tr>';
		}
		echo '</tbody></table>';

		$pages = (int) ceil( $total / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', '' !== $filter ? add_query_arg( 'issue', $filter, $base ) : $base ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
			echo '</div></div>';
		}
		echo '</div>';
	}

	public function ajax_scan() {
		check_ajax_referer( 'isiaa', 'nonce' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		wp_send_json_success( ISIAA_Scanner::scan_batch( $offset ) );
	}

	public function ajax_fix() {
		check_ajax_referer( 'isiaa', 'nonce' );
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$alt = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Bad request.', 'intellectsight-image-alt-text-auditor' ) ), 400 );
		}
		$result = ISIAA_Scanner::apply_fix( $id, $alt );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success();
	}
}
