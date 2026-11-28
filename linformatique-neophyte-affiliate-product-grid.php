<?php
/**
 * Plugin Name: Affiliate Product Grid - Linformatique Néophyte
 * Plugin URI: https://www.linformatiquepourlesneophytes.fr/affiliate-product-grid/
 * Description: Create several affiliate product grids with title, image, price and link, and display them anywhere with the [liapg_grid grid="christmas"] shortcode. Bulk import/export included.
 * Version: 1.3.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: L'Informatique pour les Néophytes
 * Author URI: https://www.linformatiquepourlesneophytes.fr/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: linformatique-neophyte-affiliate-product-grid
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The whole plugin is wrapped in a class to avoid any "Cannot redeclare
 * function" fatal error if an older, non-namespaced version of this plugin
 * is still active somewhere.
 */
if ( ! class_exists( 'LIAPG_Affiliate_Grids_Plugin' ) ) :

class LIAPG_Affiliate_Grids_Plugin {

	const VERSION           = '1.3.0';
	const OPTION_DISCLOSURE = 'liapg_disclosure_text';
	const OPTION_AFFICHAGE  = 'liapg_affichage_settings';

	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_cadeau_cpt' ) );
		add_action( 'init', array( $this, 'register_grille_taxonomy' ) );

		add_action( 'liapg_grid_add_form_fields', array( $this, 'grille_add_form_fields' ) );
		add_action( 'liapg_grid_edit_form_fields', array( $this, 'grille_edit_form_fields' ) );
		add_action( 'created_liapg_grid', array( $this, 'save_grille_meta' ) );
		add_action( 'edited_liapg_grid', array( $this, 'save_grille_meta' ) );
		add_filter( 'manage_edit-liapg_grid_columns', array( $this, 'grille_columns' ) );
		add_filter( 'manage_liapg_grid_custom_column', array( $this, 'grille_column_content' ), 10, 3 );

		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_liapg_product', array( $this, 'save_meta' ) );

		add_filter( 'manage_liapg_product_posts_columns', array( $this, 'admin_columns' ) );
		add_action( 'manage_liapg_product_posts_custom_column', array( $this, 'admin_columns_content' ), 10, 2 );

		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_menu', array( $this, 'register_import_page' ) );
		add_action( 'admin_menu', array( $this, 'register_export_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_import_submit' ) );
		add_action( 'admin_notices', array( $this, 'show_import_notice' ) );
		add_action( 'admin_post_liapg_export', array( $this, 'handle_export' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_shortcode( 'liapg_grid', array( $this, 'shortcode' ) );
	}

	/* =====================================================================
	 * ACTIVATION / DEACTIVATION / UNINSTALL
	 * ===================================================================== */

	public static function activate() {
		// Register the post type and taxonomy now (the 'init' hook that normally
		// does this has not necessarily run yet at activation time), then flush
		// rewrite rules once so they are clean from the very first page load.
		$instance = self::instance();
		$instance->register_cadeau_cpt();
		$instance->register_grille_taxonomy();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	public static function uninstall() {
		delete_option( self::OPTION_DISCLOSURE );
		delete_option( self::OPTION_AFFICHAGE );
	}

	/* =====================================================================
	 * 1) CUSTOM POST TYPE "Gift" + TAXONOMY "Grid"
	 * ===================================================================== */

	public function register_cadeau_cpt() {
		register_post_type( 'liapg_product', array(
			'labels' => array(
				'name'          => __( 'Gifts', 'linformatique-neophyte-affiliate-product-grid' ),
				'singular_name' => __( 'Gift', 'linformatique-neophyte-affiliate-product-grid' ),
				'add_new_item'  => __( 'Add New Gift', 'linformatique-neophyte-affiliate-product-grid' ),
				'edit_item'     => __( 'Edit Gift', 'linformatique-neophyte-affiliate-product-grid' ),
				'new_item'      => __( 'New Gift', 'linformatique-neophyte-affiliate-product-grid' ),
				'all_items'     => __( 'All Gifts', 'linformatique-neophyte-affiliate-product-grid' ),
				'view_item'     => __( 'View Gift', 'linformatique-neophyte-affiliate-product-grid' ),
				'search_items'  => __( 'Search Gifts', 'linformatique-neophyte-affiliate-product-grid' ),
				'not_found'     => __( 'No gift found', 'linformatique-neophyte-affiliate-product-grid' ),
				'menu_name'     => __( 'Gift Grids', 'linformatique-neophyte-affiliate-product-grid' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'menu_icon'       => 'dashicons-cart',
			'supports'        => array( 'title', 'thumbnail', 'page-attributes' ),
			'has_archive'     => false,
			'capability_type' => 'post',
		) );
	}

	public function register_grille_taxonomy() {
		register_taxonomy( 'liapg_grid', 'liapg_product', array(
			'labels' => array(
				'name'          => __( 'Grids', 'linformatique-neophyte-affiliate-product-grid' ),
				'singular_name' => __( 'Grid', 'linformatique-neophyte-affiliate-product-grid' ),
				'add_new_item'  => __( 'Add New Grid', 'linformatique-neophyte-affiliate-product-grid' ),
				'search_items'  => __( 'Search Grids', 'linformatique-neophyte-affiliate-product-grid' ),
				'all_items'     => __( 'All Grids', 'linformatique-neophyte-affiliate-product-grid' ),
				'edit_item'     => __( 'Edit Grid', 'linformatique-neophyte-affiliate-product-grid' ),
				'menu_name'     => __( 'Grids', 'linformatique-neophyte-affiliate-product-grid' ),
			),
			'hierarchical'      => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_menu'      => true,
			'query_var'         => true,
		) );
	}

	/**
	 * "More choices" button fields on the ADD grid screen.
	 */
	public function grille_add_form_fields( $taxonomy ) {
		wp_nonce_field( 'liapg_grid_meta', 'liapg_grid_meta_nonce' );
		?>
		<div class="form-field">
			<label for="liapg_bouton_actif">
				<input type="checkbox" id="liapg_bouton_actif" name="liapg_bouton_actif" value="1">
				<?php esc_html_e( 'Show a "more choices" button at the end of this grid', 'linformatique-neophyte-affiliate-product-grid' ); ?>
			</label>
		</div>
		<div class="form-field">
			<label for="liapg_bouton_libelle"><?php esc_html_e( 'Button label (optional)', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
			<input type="text" id="liapg_bouton_libelle" name="liapg_bouton_libelle" value="" placeholder="<?php esc_attr_e( 'Leave empty to use the default label from Settings', 'linformatique-neophyte-affiliate-product-grid' ); ?>">
		</div>
		<div class="form-field">
			<label for="liapg_bouton_url"><?php esc_html_e( 'Button link (optional)', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
			<input type="url" id="liapg_bouton_url" name="liapg_bouton_url" value="" placeholder="<?php esc_attr_e( 'Leave empty to use the default generic link from Settings', 'linformatique-neophyte-affiliate-product-grid' ); ?>">
		</div>

			<div class="form-field">
				<label for="liapg_colonnes"><?php esc_html_e( 'Columns (0 = automatic)', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
				<input type="number" min="0" max="8" id="liapg_colonnes" name="liapg_colonnes" value="0" style="width:100px;">
			</div>
			<div class="form-field">
				<label for="liapg_lignes"><?php esc_html_e( 'Visible rows (0 = all)', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
				<input type="number" min="0" max="20" id="liapg_lignes" name="liapg_lignes" value="0" style="width:100px;">
				<p><?php esc_html_e( 'Used with scrolling: number of rows visible at once.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			</div>
			<div class="form-field">
				<label for="liapg_scroll"><?php esc_html_e( 'Scrolling', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
				<select id="liapg_scroll" name="liapg_scroll">
					<option value="none"><?php esc_html_e( 'None (show everything)', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="horizontal"><?php esc_html_e( 'Horizontal', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="vertical"><?php esc_html_e( 'Vertical', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
				</select>
			</div>
			<div class="form-field">
				<label for="liapg_taille"><?php esc_html_e( 'Tile size', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
				<select id="liapg_taille" name="liapg_taille">
					<option value="small"><?php esc_html_e( 'Small', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="medium" selected><?php esc_html_e( 'Medium', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="large"><?php esc_html_e( 'Big', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
				</select>
			</div>
		<?php
	}

	/**
	 * "More choices" button fields on the EDIT grid screen.
	 */
	public function grille_edit_form_fields( $term ) {
		wp_nonce_field( 'liapg_grid_meta', 'liapg_grid_meta_nonce' );

		$actif   = get_term_meta( $term->term_id, '_liapg_bouton_actif', true );
		$libelle = get_term_meta( $term->term_id, '_liapg_bouton_libelle', true );
		$url     = get_term_meta( $term->term_id, '_liapg_bouton_url', true );
		$colonnes = absint( get_term_meta( $term->term_id, '_liapg_colonnes', true ) );
		$lignes   = absint( get_term_meta( $term->term_id, '_liapg_lignes', true ) );
		$scroll   = get_term_meta( $term->term_id, '_liapg_scroll', true );
		$taille   = get_term_meta( $term->term_id, '_liapg_taille', true );
		if ( ! in_array( $taille, array( 'small', 'large' ), true ) ) {
			$taille = 'medium';
		}
		if ( ! in_array( $scroll, array( 'horizontal', 'vertical' ), true ) ) {
			$scroll = 'none';
		}
		?>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Shortcode', 'linformatique-neophyte-affiliate-product-grid' ); ?></th>
			<td>
				<input type="text" readonly value="<?php echo esc_attr( '[liapg_grid grid="' . $term->slug . '"]' ); ?>" onclick="this.select();document.execCommand('copy');" style="width:100%;max-width:400px;font-family:monospace;">
				<p class="description"><?php esc_html_e( 'Click to copy, then paste it into your page or post.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_bouton_actif"><?php esc_html_e( '"More choices" button', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<label>
					<input type="checkbox" id="liapg_bouton_actif" name="liapg_bouton_actif" value="1" <?php checked( $actif, '1' ); ?>>
					<?php esc_html_e( 'Show a "more choices" button at the end of this grid', 'linformatique-neophyte-affiliate-product-grid' ); ?>
				</label>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_bouton_libelle"><?php esc_html_e( 'Button label', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<input type="text" id="liapg_bouton_libelle" name="liapg_bouton_libelle" value="<?php echo esc_attr( $libelle ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the default label from Settings', 'linformatique-neophyte-affiliate-product-grid' ); ?>" style="width:100%;max-width:400px;">
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_bouton_url"><?php esc_html_e( 'Button link', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<input type="url" id="liapg_bouton_url" name="liapg_bouton_url" value="<?php echo esc_attr( $url ); ?>" placeholder="<?php esc_attr_e( 'Leave empty to use the default generic link from Settings', 'linformatique-neophyte-affiliate-product-grid' ); ?>" style="width:100%;max-width:400px;">
			</td>
		</tr>

		<tr class="form-field">
			<th scope="row"><label for="liapg_colonnes"><?php esc_html_e( 'Columns', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<input type="number" min="0" max="8" id="liapg_colonnes" name="liapg_colonnes" value="<?php echo esc_attr( $colonnes ); ?>" style="width:100px;">
				<p class="description"><?php esc_html_e( '0 = automatic (adapts to the screen width). Otherwise the exact number of columns (reduced to 2 on small phones).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_lignes"><?php esc_html_e( 'Visible rows', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<input type="number" min="0" max="20" id="liapg_lignes" name="liapg_lignes" value="<?php echo esc_attr( $lignes ); ?>" style="width:100px;">
				<p class="description"><?php esc_html_e( 'Number of rows visible at once when scrolling is enabled. 0 = show everything (no scrolling).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_scroll"><?php esc_html_e( 'Scrolling', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<select id="liapg_scroll" name="liapg_scroll">
					<option value="none" <?php selected( $scroll, 'none' ); ?>><?php esc_html_e( 'None (show everything)', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="horizontal" <?php selected( $scroll, 'horizontal' ); ?>><?php esc_html_e( 'Horizontal', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="vertical" <?php selected( $scroll, 'vertical' ); ?>><?php esc_html_e( 'Vertical', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
				</select>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="liapg_taille"><?php esc_html_e( 'Tile size', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
			<td>
				<select id="liapg_taille" name="liapg_taille">
					<option value="small" <?php selected( $taille, 'small' ); ?>><?php esc_html_e( 'Small', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="medium" <?php selected( $taille, 'medium' ); ?>><?php esc_html_e( 'Medium', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
					<option value="large" <?php selected( $taille, 'large' ); ?>><?php esc_html_e( 'Big', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'With "Columns" set to 0, the size changes how wide the tiles are. With a fixed number of columns, it changes the size of the text and spacing inside the tiles.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Shortcode column in the Grids list.
	 */
	public function grille_columns( $columns ) {
		$columns['liapg_shortcode'] = __( 'Shortcode', 'linformatique-neophyte-affiliate-product-grid' );
		return $columns;
	}

	public function grille_column_content( $content, $column_name, $term_id ) {
		if ( 'liapg_shortcode' !== $column_name ) {
			return $content;
		}
		$term = get_term( $term_id, 'liapg_grid' );
		if ( ! $term || is_wp_error( $term ) ) {
			return $content;
		}
		return '<input type="text" readonly value="' . esc_attr( '[liapg_grid grid="' . $term->slug . '"]' ) . '" onclick="this.select();document.execCommand(\'copy\');" style="width:100%;max-width:260px;font-family:monospace;">';
	}

	public function save_grille_meta( $term_id ) {
		if ( ! isset( $_POST['liapg_grid_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['liapg_grid_meta_nonce'] ) ), 'liapg_grid_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_categories' ) ) {
			return;
		}

		update_term_meta( $term_id, '_liapg_bouton_actif', ! empty( $_POST['liapg_bouton_actif'] ) ? '1' : '' );

		if ( isset( $_POST['liapg_bouton_libelle'] ) ) {
			update_term_meta( $term_id, '_liapg_bouton_libelle', sanitize_text_field( wp_unslash( $_POST['liapg_bouton_libelle'] ) ) );
		}
		if ( isset( $_POST['liapg_bouton_url'] ) ) {
			update_term_meta( $term_id, '_liapg_bouton_url', esc_url_raw( wp_unslash( $_POST['liapg_bouton_url'] ) ) );
		}

		update_term_meta( $term_id, '_liapg_colonnes', isset( $_POST['liapg_colonnes'] ) ? min( 8, absint( wp_unslash( $_POST['liapg_colonnes'] ) ) ) : 0 );
		update_term_meta( $term_id, '_liapg_lignes', isset( $_POST['liapg_lignes'] ) ? min( 20, absint( wp_unslash( $_POST['liapg_lignes'] ) ) ) : 0 );
		$scroll = isset( $_POST['liapg_scroll'] ) ? sanitize_key( wp_unslash( $_POST['liapg_scroll'] ) ) : 'none';
		update_term_meta( $term_id, '_liapg_scroll', in_array( $scroll, array( 'horizontal', 'vertical' ), true ) ? $scroll : 'none' );
		$taille = isset( $_POST['liapg_taille'] ) ? sanitize_key( wp_unslash( $_POST['liapg_taille'] ) ) : 'medium';
		update_term_meta( $term_id, '_liapg_taille', in_array( $taille, array( 'small', 'large' ), true ) ? $taille : 'medium' );
	}

	/* =====================================================================
	 * 2) GIFT FIELDS (price, link, image)
	 * ===================================================================== */

	public function add_meta_box() {
		add_meta_box( 'liapg_details', __( 'Gift Details', 'linformatique-neophyte-affiliate-product-grid' ), array( $this, 'render_meta_box' ), 'liapg_product', 'normal', 'high' );
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'liapg_save_meta', 'liapg_meta_nonce' );

		$prix  = get_post_meta( $post->ID, '_liapg_prix', true );
		$lien  = get_post_meta( $post->ID, '_liapg_lien', true );
		$image = get_post_meta( $post->ID, '_liapg_image_url', true );
		?>
		<div class="liapg-champ">
			<label for="liapg_lien"><?php esc_html_e( 'Affiliate link', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
			<input type="url" id="liapg_lien" name="liapg_lien" value="<?php echo esc_attr( $lien ); ?>" placeholder="https://amzn.to/... or https://www.amazon.com/dp/XXXXXXXXXX">
		</div>

		<div class="liapg-champ">
			<label for="liapg_prix"><?php esc_html_e( 'Displayed price', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
			<input type="text" id="liapg_prix" name="liapg_prix" value="<?php echo esc_attr( $prix ); ?>" placeholder="<?php esc_attr_e( 'e.g. $19.99', 'linformatique-neophyte-affiliate-product-grid' ); ?>">
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to the plugin settings page */
					esc_html__( 'Entered manually. You can choose to show or hide it on your grids in %s.', 'linformatique-neophyte-affiliate-product-grid' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=liapg_product&page=liapg-settings' ) ) . '">' . esc_html__( 'Gift Grids > Settings', 'linformatique-neophyte-affiliate-product-grid' ) . '</a>'
				);
				?>
			</p>
		</div>

		<div class="liapg-champ">
			<label for="liapg_image_url"><?php esc_html_e( 'Image URL', 'linformatique-neophyte-affiliate-product-grid' ); ?></label>
			<input type="url" id="liapg_image_url" name="liapg_image_url" value="<?php echo esc_attr( $image ); ?>" placeholder="https://...jpg">
				<p>
					<button type="button" class="button" id="liapg_image_select"><?php esc_html_e( 'Choose from Media Library', 'linformatique-neophyte-affiliate-product-grid' ); ?></button>
					<button type="button" class="button" id="liapg_image_remove"><?php esc_html_e( 'Remove', 'linformatique-neophyte-affiliate-product-grid' ); ?></button>
				</p>
				<img id="liapg_image_preview" src="" alt="" style="display:none;max-width:150px;height:auto;margin:0 auto;border:1px solid #ddd;border-radius:6px;">
			<p class="description"><?php esc_html_e( 'Leave empty to use the featured image (right-hand column).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			<p class="description"><?php esc_html_e( 'Only use an image you have the rights to use, or that is provided under the terms of your affiliate program (e.g. official product images supplied by that program).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
		</div>
		<?php
	}

	public function save_meta( $post_id ) {
		if ( ! isset( $_POST['liapg_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['liapg_meta_nonce'] ) ), 'liapg_save_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['liapg_prix'] ) ) {
			update_post_meta( $post_id, '_liapg_prix', sanitize_text_field( wp_unslash( $_POST['liapg_prix'] ) ) );
		}
		if ( isset( $_POST['liapg_lien'] ) ) {
			update_post_meta( $post_id, '_liapg_lien', esc_url_raw( wp_unslash( $_POST['liapg_lien'] ) ) );
		}
		if ( isset( $_POST['liapg_image_url'] ) ) {
			update_post_meta( $post_id, '_liapg_image_url', esc_url_raw( wp_unslash( $_POST['liapg_image_url'] ) ) );
		}
	}

	/**
	 * Admin CSS (gift meta box) and JS (import screen), enqueued the WordPress way.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		if ( 'liapg_product' === $screen->post_type && in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			wp_register_style( 'liapg-admin', false, array(), self::VERSION );
			wp_enqueue_style( 'liapg-admin' );
			wp_add_inline_style( 'liapg-admin', '.liapg-champ{max-width:520px;margin:0 auto 18px auto;text-align:center}.liapg-champ label{display:block;font-weight:600;margin-bottom:6px;font-size:14px}.liapg-champ input{width:100%;text-align:center;padding:10px;font-size:15px}.liapg-champ p.description{margin-top:4px;color:#666;font-size:12px}' );

			// Media Library picker for the image field.
			wp_enqueue_media();
			wp_register_script( 'liapg-admin-media', '', array( 'jquery' ), self::VERSION, true );
			wp_enqueue_script( 'liapg-admin-media' );
			$liapg_media_js = <<<'JS'
jQuery(function($){
	var frame;
	var $input   = $('#liapg_image_url');
	var $preview = $('#liapg_image_preview');

	function refreshPreview(){
		var url = $input.val();
		if(url){ $preview.attr('src', url).show(); } else { $preview.hide(); }
	}
	refreshPreview();
	$input.on('change input', refreshPreview);

	$('#liapg_image_select').on('click', function(e){
		e.preventDefault();
		if(frame){ frame.open(); return; }
		frame = wp.media({
			title: 'Choisir une image',
			button: { text: 'Utiliser cette image' },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('select', function(){
			var a = frame.state().get('selection').first().toJSON();
			var url = (a.sizes && a.sizes.large) ? a.sizes.large.url : a.url;
			$input.val(url).trigger('change');
		});
		frame.open();
	});

	$('#liapg_image_remove').on('click', function(e){
		e.preventDefault();
		$input.val('').trigger('change');
	});
});
JS;
			wp_add_inline_script( 'liapg-admin-media', $liapg_media_js );
		}

		if ( false !== strpos( $screen->id, 'liapg-import' ) ) {
			wp_register_script( 'liapg-admin-import', '', array(), self::VERSION, true );
			wp_enqueue_script( 'liapg-admin-import' );
			wp_add_inline_script( 'liapg-admin-import', "document.addEventListener('DOMContentLoaded',function(){var s=document.getElementById('liapg_import_grille'),n=document.getElementById('liapg_import_nouvelle_grille');if(!s||!n){return;}s.addEventListener('change',function(){n.style.display=(this.value==='__nouvelle__')?'block':'none';});});" );
		}
	}

	/* =====================================================================
	 * 3) ADMIN COLUMNS
	 * ===================================================================== */

	public function admin_columns( $columns ) {
		$columns['liapg_prix'] = __( 'Price', 'linformatique-neophyte-affiliate-product-grid' );
		$columns['liapg_lien'] = __( 'Link', 'linformatique-neophyte-affiliate-product-grid' );
		return $columns;
	}

	public function admin_columns_content( $column, $post_id ) {
		if ( 'liapg_prix' === $column ) {
			echo esc_html( get_post_meta( $post_id, '_liapg_prix', true ) );
		}
		if ( 'liapg_lien' === $column ) {
			$lien = get_post_meta( $post_id, '_liapg_lien', true );
			if ( $lien ) {
				echo '<a href="' . esc_url( $lien ) . '" target="_blank">' . esc_html( $lien ) . '</a>';
			}
		}
	}

	/* =====================================================================
	 * 4) SETTINGS: disclosure text and display options
	 * ===================================================================== */

	public function default_disclosure_text() {
		return __( 'This post contains affiliate links. If you buy through these links, we may earn a commission at no extra cost to you.', 'linformatique-neophyte-affiliate-product-grid' );
	}

	public function default_affichage_settings() {
		return array(
			'afficher_prix'         => 1, // shown by default, matching earlier versions
			'afficher_credit'       => 0, // credit link disabled by default (opt-in required)
			'bouton_libelle_defaut' => __( 'See more choices →', 'linformatique-neophyte-affiliate-product-grid' ),
			'bouton_url_defaut'     => '',
			'cta_libelle'           => __( 'View product', 'linformatique-neophyte-affiliate-product-grid' ), // generic label, works for any affiliate program
			'amazon_mention'        => 0, // off by default: only relevant if the site actually uses Amazon Associates links
		);
	}

	public function affichage_settings() {
		return wp_parse_args( get_option( self::OPTION_AFFICHAGE, array() ), $this->default_affichage_settings() );
	}

	public function register_settings_page() {
		add_submenu_page( 'edit.php?post_type=liapg_product', __( 'Settings', 'linformatique-neophyte-affiliate-product-grid' ), __( 'Settings', 'linformatique-neophyte-affiliate-product-grid' ), 'manage_options', 'liapg-settings', array( $this, 'render_settings_page' ) );
	}

	public function register_settings() {
		register_setting( 'liapg_settings_group', self::OPTION_DISCLOSURE, array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_textarea_field',
			'default'           => $this->default_disclosure_text(),
		) );

		register_setting( 'liapg_settings_group', self::OPTION_AFFICHAGE, array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_affichage_settings' ),
			'default'           => $this->default_affichage_settings(),
		) );
	}

	public function sanitize_affichage_settings( $input ) {
		return array(
			'afficher_prix'         => ! empty( $input['afficher_prix'] ) ? 1 : 0,
			'afficher_credit'       => ! empty( $input['afficher_credit'] ) ? 1 : 0,
			'bouton_libelle_defaut' => isset( $input['bouton_libelle_defaut'] ) ? sanitize_text_field( $input['bouton_libelle_defaut'] ) : __( 'See more choices →', 'linformatique-neophyte-affiliate-product-grid' ),
			'bouton_url_defaut'     => isset( $input['bouton_url_defaut'] ) ? esc_url_raw( $input['bouton_url_defaut'] ) : '',
			'cta_libelle'           => isset( $input['cta_libelle'] ) && '' !== trim( $input['cta_libelle'] ) ? sanitize_text_field( $input['cta_libelle'] ) : __( 'View product', 'linformatique-neophyte-affiliate-product-grid' ),
			'amazon_mention'        => ! empty( $input['amazon_mention'] ) ? 1 : 0,
		);
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$affichage = $this->affichage_settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Settings — Linformatique Néophyte Affiliate Product Grid', 'linformatique-neophyte-affiliate-product-grid' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'liapg_settings_group' ); ?>

				<h2><?php esc_html_e( 'Affiliate disclosure', 'linformatique-neophyte-affiliate-product-grid' ); ?></h2>
				<p><?php esc_html_e( 'Automatically shown above each grid (the [liapg_grid] shortcode).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="liapg_disclosure"><?php esc_html_e( 'Text', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td><textarea id="liapg_disclosure" name="<?php echo esc_attr( self::OPTION_DISCLOSURE ); ?>" rows="3" style="width:100%;max-width:600px;"><?php echo esc_textarea( get_option( self::OPTION_DISCLOSURE, $this->default_disclosure_text() ) ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Amazon Associates wording', 'linformatique-neophyte-affiliate-product-grid' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[amazon_mention]" value="1" <?php checked( $affichage['amazon_mention'], 1 ); ?>>
								<?php esc_html_e( 'Also show the exact wording required by the Amazon Associates program: "As an Amazon Associate I earn from qualifying purchases."', 'linformatique-neophyte-affiliate-product-grid' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Enable this only if your grids actually use Amazon affiliate links — Amazon Associates requires this specific sentence in addition to a general disclosure. It is appended under the disclosure text above.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Grid display', 'linformatique-neophyte-affiliate-product-grid' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Price', 'linformatique-neophyte-affiliate-product-grid' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[afficher_prix]" value="1" <?php checked( $affichage['afficher_prix'], 1 ); ?>>
								<?php esc_html_e( 'Show the price entered on each gift in the grids', 'linformatique-neophyte-affiliate-product-grid' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'If unchecked, the price is hidden on all grids on the site, even if it is filled in on the gift entries. You can also override this setting per grid with [liapg_grid price="no"] or [liapg_grid price="yes"].', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="liapg_cta_libelle"><?php esc_html_e( 'Product button label', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<input type="text" id="liapg_cta_libelle" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[cta_libelle]" value="<?php echo esc_attr( $affichage['cta_libelle'] ); ?>" style="width:100%;max-width:400px;">
							<p class="description"><?php esc_html_e( 'Label shown on the button of every gift card (e.g. "View product", "See the deal", "Buy now"). Kept generic by default since the plugin works with any affiliate program, not just Amazon.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Plugin credit', 'linformatique-neophyte-affiliate-product-grid' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[afficher_credit]" value="1" <?php checked( $affichage['afficher_credit'], 1 ); ?>>
								<?php esc_html_e( 'Show a small credit link "Grid built with the plugin by L\'Informatique pour les Néophytes" under my gift grids', 'linformatique-neophyte-affiliate-product-grid' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Disabled by default. This is entirely optional and does not change how the plugin works — just a way to support the plugin author if you wish to.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="liapg_bouton_libelle_defaut"><?php esc_html_e( '"More choices" button', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<input type="text" id="liapg_bouton_libelle_defaut" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[bouton_libelle_defaut]" value="<?php echo esc_attr( $affichage['bouton_libelle_defaut'] ); ?>" style="width:100%;max-width:400px;">
							<p class="description"><?php esc_html_e( 'Default label for the card shown at the end of your grids. Used for any grid that does not have its own custom label.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
							<br>
							<label for="liapg_bouton_url_defaut"><?php esc_html_e( 'Default generic link (optional)', 'linformatique-neophyte-affiliate-product-grid' ); ?></label><br>
							<input type="url" id="liapg_bouton_url_defaut" name="<?php echo esc_attr( self::OPTION_AFFICHAGE ); ?>[bouton_url_defaut]" value="<?php echo esc_attr( $affichage['bouton_url_defaut'] ); ?>" placeholder="https://amzn.to/..." style="width:100%;max-width:400px;">
							<p class="description"><?php esc_html_e( 'Used when a grid enables the "more choices" button without specifying its own link. This button is enabled grid by grid in Gift Grids > Grids ("Edit" on each grid).', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save', 'linformatique-neophyte-affiliate-product-grid' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Builds a local placeholder image (inline SVG, data URI) when a gift has no
	 * image set. No external HTTP request is made — everything is generated and
	 * embedded directly in the page's HTML.
	 */
	private function placeholder_image( $titre ) {
		$lettre = '';
		if ( function_exists( 'mb_substr' ) ) {
			$lettre = mb_strtoupper( mb_substr( trim( (string) $titre ), 0, 1 ) );
		} else {
			$lettre = strtoupper( substr( trim( (string) $titre ), 0, 1 ) );
		}
		if ( '' === $lettre ) {
			$lettre = '?';
		}

		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 300">'
			 . '<rect width="300" height="300" fill="#3b82f6"/>'
			 . '<text x="150" y="150" font-family="Arial, sans-serif" font-size="110" fill="#ffffff" text-anchor="middle" dominant-baseline="central">' . htmlspecialchars( $lettre, ENT_XML1 ) . '</text>'
			 . '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg );
	}

	/* =====================================================================
	 * 8) GRID STYLE (blue/white "neo" theme)
	 * ===================================================================== */

	private function register_styles() {
		$css = "
		.liapg-disclosure { font-size: 12.5px; color: #6b7280; background: #f3f4f6; border-left: 3px solid #3b82f6; padding: 8px 12px; margin-bottom: 16px; border-radius: 4px; }
		.liapg-credit { font-size: 11.5px; color: #9ca3af; text-align: right; margin: 10px 0 0 0; }
		.liapg-credit a { color: #9ca3af; }
		.liapg-grid-wrapper { --liapg-primaire: #3b82f6; --liapg-primaire-hover: #2563eb; --liapg-fond: #ffffff; --liapg-texte: #1f2937; --liapg-bordure: #e5e7eb; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; color: var(--liapg-texte); margin: 24px 0; }
		.liapg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(var(--liapg-tile-min, 220px), 1fr)); gap: var(--liapg-gap, 20px); }
		.liapg-grid--cols { grid-template-columns: repeat(var(--liapg-cols, 3), minmax(0, 1fr)); }
		.liapg-grid--small { --liapg-tile-min: 150px; --liapg-tile-min-m: 120px; --liapg-fs: 0.88; }
		.liapg-grid--medium { --liapg-tile-min: 220px; --liapg-tile-min-m: 150px; --liapg-fs: 1; }
		.liapg-grid--large { --liapg-tile-min: 300px; --liapg-tile-min-m: 200px; --liapg-fs: 1.12; }
		.liapg-grid--h, .liapg-grid--v { position: relative; box-sizing: border-box; padding: 6px 4px 10px 4px; }
		.liapg-grid--v { overflow-y: auto; overflow-x: hidden; }
		.liapg-grid--h { grid-template-columns: none; grid-template-rows: repeat(var(--liapg-rows, 1), auto); grid-auto-flow: column; grid-auto-columns: calc((100% - (var(--liapg-cols, 3) - 1) * var(--liapg-gap, 20px)) / var(--liapg-cols, 3)); overflow-x: auto; overflow-y: hidden; scroll-snap-type: x proximity; }
		.liapg-grid--h > .liapg-carte { scroll-snap-align: start; }
		.liapg-carte { border: 1px solid var(--liapg-bordure); border-radius: 12px; overflow: hidden; background: var(--liapg-fond); display: flex; flex-direction: column; transition: box-shadow 0.2s ease, transform 0.2s ease; }
		.liapg-carte:hover { box-shadow: 0 6px 18px rgba(59, 130, 246, 0.15); transform: translateY(-3px); }
		.liapg-image-lien { display: block; background: #f3f4f6; }
		.liapg-image-lien img { width: 100%; aspect-ratio: 1 / 1; object-fit: cover; display: block; }
		.liapg-info { padding: calc(12px * var(--liapg-fs, 1)) calc(14px * var(--liapg-fs, 1)) calc(16px * var(--liapg-fs, 1)) calc(14px * var(--liapg-fs, 1)); display: flex; flex-direction: column; gap: 6px; flex: 1; }
		.liapg-titre-lien { font-size: calc(0.98rem * var(--liapg-fs, 1)); font-weight: 600; color: var(--liapg-texte); text-decoration: none; line-height: 1.3; }
		.liapg-titre-lien:hover { color: var(--liapg-primaire); text-decoration: underline; }
		.liapg-prix { font-size: calc(0.95rem * var(--liapg-fs, 1)); font-weight: 700; color: var(--liapg-primaire); margin-top: auto; }
		.liapg-cta { margin-top: 8px; display: inline-block; text-align: center; font-size: calc(0.85rem * var(--liapg-fs, 1)); font-weight: 600; color: #fff; background: var(--liapg-primaire); padding: 8px 10px; border-radius: 8px; text-decoration: none; }
		.liapg-cta:hover { background: var(--liapg-primaire-hover); }
		.liapg-carte-plus { display: flex; align-items: center; justify-content: center; text-align: center; background: var(--liapg-primaire); border-color: var(--liapg-primaire); text-decoration: none; padding: 20px 16px; min-height: 100%; transition: background 0.2s ease, transform 0.2s ease; }
		.liapg-carte-plus:hover { background: var(--liapg-primaire-hover); transform: translateY(-3px); }
		.liapg-plus-libelle { color: #fff; font-weight: 700; font-size: calc(1rem * var(--liapg-fs, 1)); }
		@media (max-width: 480px) {
			.liapg-grid { --liapg-gap: 14px; grid-template-columns: repeat(auto-fill, minmax(var(--liapg-tile-min-m, 150px), 1fr)); }
			.liapg-grid--cols { grid-template-columns: repeat(var(--liapg-cols-m, 2), minmax(0, 1fr)); }
			.liapg-grid--h { grid-template-columns: none; grid-auto-columns: calc((100% - (var(--liapg-cols-m, 2) - 1) * var(--liapg-gap, 14px)) / var(--liapg-cols-m, 2)); }
		}
		";
		wp_register_style( 'liapg-style', false, array(), self::VERSION );
		wp_enqueue_style( 'liapg-style' );
		wp_add_inline_style( 'liapg-style', $css );
	}

	/* =====================================================================
	 * 9ter) EXPORT (to re-import on another site)
	 * ===================================================================== */

	public function register_front_script() {
		if ( wp_script_is( 'liapg-front', 'enqueued' ) ) {
			return;
		}
		wp_register_script( 'liapg-front', false, array(), self::VERSION, true );
		wp_enqueue_script( 'liapg-front' );
		$js = <<<'JS'
(function(){
	function fit(g){
		g.style.maxHeight = '';
		var rows = parseInt(g.getAttribute('data-rows'), 10) || 0;
		if(!rows){ return; }
		var cards = g.querySelectorAll(':scope > .liapg-carte');
		if(!cards.length){ return; }
		var top0 = cards[0].offsetTop, cols = 0;
		while(cols < cards.length && cards[cols].offsetTop === top0){ cols++; }
		var c = cards[Math.min(rows * cols, cards.length) - 1];
		var pad = parseFloat(getComputedStyle(g).paddingBottom) || 0;
		g.style.maxHeight = (c.offsetTop + c.offsetHeight + pad) + 'px';
	}
	function run(){
		var list = document.querySelectorAll('.liapg-grid--v');
		for(var i = 0; i < list.length; i++){ fit(list[i]); }
	}
	if(document.readyState === 'loading'){ document.addEventListener('DOMContentLoaded', run); } else { run(); }
	window.addEventListener('load', run);
	window.addEventListener('resize', run);
})();
JS;
		wp_add_inline_script( 'liapg-front', $js );
	}

	public function register_export_page() {
		add_submenu_page( 'edit.php?post_type=liapg_product', __( 'Export List', 'linformatique-neophyte-affiliate-product-grid' ), __( 'Export List', 'linformatique-neophyte-affiliate-product-grid' ), 'edit_posts', 'liapg-export', array( $this, 'render_export_page' ) );
	}

	public function render_export_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$grilles = get_terms( array( 'taxonomy' => 'liapg_grid', 'hide_empty' => false ) );
		$total   = wp_count_posts( 'liapg_product' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Export the gift list', 'linformatique-neophyte-affiliate-product-grid' ); ?></h1>
			<p><?php esc_html_e( 'Generates a .txt file in the same format as the import (Title | Link | Price | Image | Grid). You can then paste it directly into the import screen of another site using this plugin.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>
			<p>
				<?php
				printf(
					/* translators: %d: total number of gifts on the site */
					esc_html__( '%d gift(s) in total on this site.', 'linformatique-neophyte-affiliate-product-grid' ),
					intval( $total->publish + $total->draft )
				);
				?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'liapg_export_action', 'liapg_export_nonce' ); ?>
				<input type="hidden" name="action" value="liapg_export">

				<table class="form-table">
					<tr>
						<th scope="row"><label for="liapg_export_grille"><?php esc_html_e( 'Grid to export', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<select id="liapg_export_grille" name="liapg_export_grille">
								<option value=""><?php esc_html_e( '— All grids —', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
								<?php if ( ! is_wp_error( $grilles ) ) : foreach ( $grilles as $grille ) : ?>
									<option value="<?php echo esc_attr( $grille->term_id ); ?>"><?php echo esc_html( $grille->name ); ?></option>
								<?php endforeach; endif; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="liapg_export_statut"><?php esc_html_e( 'Statuses included', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<select id="liapg_export_statut" name="liapg_export_statut">
								<option value="publish"><?php esc_html_e( 'Published only', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
								<option value="all"><?php esc_html_e( 'Published + drafts', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Download the .txt file', 'linformatique-neophyte-affiliate-product-grid' ) ); ?>
			</form>
		</div>
		<?php
	}

	public function handle_export() {
		if ( ! isset( $_POST['liapg_export_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['liapg_export_nonce'] ) ), 'liapg_export_action' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'linformatique-neophyte-affiliate-product-grid' ) );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Action not allowed.', 'linformatique-neophyte-affiliate-product-grid' ) );
		}

		$grille_id = ! empty( $_POST['liapg_export_grille'] ) ? absint( wp_unslash( $_POST['liapg_export_grille'] ) ) : 0;
		$tous_statuts = isset( $_POST['liapg_export_statut'] ) && 'all' === sanitize_key( wp_unslash( $_POST['liapg_export_statut'] ) );

		$args = array(
			'post_type'      => 'liapg_product',
			'post_status'    => $tous_statuts ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'menu_order date',
			'order'          => 'ASC',
		);
		if ( $grille_id ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'liapg_grid', 'field' => 'term_id', 'terms' => $grille_id ) );
		}

		$cadeaux = get_posts( $args );
		$lignes  = array();

		foreach ( $cadeaux as $cadeau ) {
			$titre = $cadeau->post_title;
			$lien  = get_post_meta( $cadeau->ID, '_liapg_lien', true );
			$prix  = get_post_meta( $cadeau->ID, '_liapg_prix', true );
			$image = get_post_meta( $cadeau->ID, '_liapg_image_url', true );

			if ( ! $image && has_post_thumbnail( $cadeau->ID ) ) {
				$image = get_the_post_thumbnail_url( $cadeau->ID, 'medium' );
			}

			$terms = get_the_terms( $cadeau->ID, 'liapg_grid' );
			$grille_nom = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';

			// Strip any "|" separator that might appear inside a field, so it doesn't break the format.
			$nettoyer = function( $valeur ) {
				return str_replace( '|', '/', (string) $valeur );
			};

			$lignes[] = implode( '|', array(
				$nettoyer( $titre ),
				$nettoyer( $lien ),
				$nettoyer( $prix ),
				$nettoyer( $image ),
				$nettoyer( $grille_nom ),
			) );
		}

		$contenu  = implode( "\n", $lignes );
		$fichier  = 'gift-export-' . gmdate( 'Y-m-d' ) . '.txt';

		// Discard any stray output (notices, BOM, whitespace) that would corrupt the download.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $fichier . '"' );
		// No Content-Length header on purpose: if the server compresses the response (gzip),
		// a fixed length no longer matches and Safari refuses the download.
		echo $contenu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download, not HTML.
		exit;
	}

	/* =====================================================================
	 * 9bis) BULK IMPORT
	 * ===================================================================== */

	public function register_import_page() {
		add_submenu_page( 'edit.php?post_type=liapg_product', __( 'Import a List', 'linformatique-neophyte-affiliate-product-grid' ), __( 'Import a List', 'linformatique-neophyte-affiliate-product-grid' ), 'edit_posts', 'liapg-import', array( $this, 'render_import_page' ) );
	}

	private function exemple_import() {
		return "Just One|https://example.com/product-1|$15.99\n"
			 . "Toy Battle|https://example.com/product-2|$22.50\n"
			 . "Time's Up|https://example.com/product-3|$25 – 30\n"
			 . "Dixit|https://example.com/product-4|$28 – 35";
	}

	public function render_import_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$grilles = get_terms( array( 'taxonomy' => 'liapg_grid', 'hide_empty' => false ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import a list of gifts', 'linformatique-neophyte-affiliate-product-grid' ); ?></h1>
			<p>
				<?php esc_html_e( 'Paste your list below, one line per gift, with the information separated by a vertical bar |:', 'linformatique-neophyte-affiliate-product-grid' ); ?>
			</p>
			<p><code><?php esc_html_e( 'Title | Affiliate link | Price | Image URL (optional) | Grid (optional)', 'linformatique-neophyte-affiliate-product-grid' ); ?></code></p>
			<p><?php esc_html_e( 'The image and grid are optional. If you are importing a file generated by "Export List" (5 fields), the grid listed on each line is used automatically — it is created if it does not exist yet on this site, and takes priority over the choice below.', 'linformatique-neophyte-affiliate-product-grid' ); ?></p>

			<form method="post">
				<?php wp_nonce_field( 'liapg_import_action', 'liapg_import_nonce' ); ?>

				<table class="form-table">
					<tr>
						<th scope="row"><label for="liapg_import_texte"><?php esc_html_e( 'List to import', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<textarea id="liapg_import_texte" name="liapg_import_texte" rows="10" style="width:100%;max-width:700px;font-family:monospace;" placeholder="<?php echo esc_attr( $this->exemple_import() ); ?>"></textarea>
							<p class="description"><?php esc_html_e( 'Expected format example (feel free to use it as a base):', 'linformatique-neophyte-affiliate-product-grid' ); ?><br><code style="white-space:pre-line;"><?php echo esc_html( $this->exemple_import() ); ?></code></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="liapg_import_grille"><?php esc_html_e( 'Destination grid', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<select id="liapg_import_grille" name="liapg_import_grille">
								<option value=""><?php esc_html_e( '— None (no grid assigned) —', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
								<?php if ( ! is_wp_error( $grilles ) ) : foreach ( $grilles as $grille ) : ?>
									<option value="<?php echo esc_attr( $grille->term_id ); ?>"><?php echo esc_html( $grille->name ); ?></option>
								<?php endforeach; endif; ?>
								<option value="__nouvelle__">+ <?php esc_html_e( 'Create a new grid', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
							</select>
							<input type="text" id="liapg_import_nouvelle_grille" name="liapg_import_nouvelle_grille" placeholder="<?php esc_attr_e( 'New grid name', 'linformatique-neophyte-affiliate-product-grid' ); ?>" style="display:none;margin-top:6px;width:100%;max-width:300px;">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="liapg_import_statut"><?php esc_html_e( 'Status of created gifts', 'linformatique-neophyte-affiliate-product-grid' ); ?></label></th>
						<td>
							<select id="liapg_import_statut" name="liapg_import_statut">
								<option value="publish"><?php esc_html_e( 'Published (visible immediately)', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
								<option value="draft"><?php esc_html_e( 'Draft (to review before publishing)', 'linformatique-neophyte-affiliate-product-grid' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Import the list', 'linformatique-neophyte-affiliate-product-grid' ), 'primary', 'liapg_import_submit' ); ?>
			</form>
		</div>
		<?php
	}

	public function handle_import_submit() {
		if ( ! isset( $_POST['liapg_import_submit'] ) ) {
			return;
		}
		if ( ! isset( $_POST['liapg_import_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['liapg_import_nonce'] ) ), 'liapg_import_action' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$texte  = isset( $_POST['liapg_import_texte'] ) ? sanitize_textarea_field( wp_unslash( $_POST['liapg_import_texte'] ) ) : '';
		$statut = ( isset( $_POST['liapg_import_statut'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['liapg_import_statut'] ) ) ) ? 'draft' : 'publish';

		// Determine the target grid (existing or new).
		$term_id      = 0;
		$choix_grille = isset( $_POST['liapg_import_grille'] ) ? sanitize_text_field( wp_unslash( $_POST['liapg_import_grille'] ) ) : '';
		if ( '' !== $choix_grille ) {
			if ( '__nouvelle__' === $choix_grille && ! empty( $_POST['liapg_import_nouvelle_grille'] ) ) {
				$nom_grille = sanitize_text_field( wp_unslash( $_POST['liapg_import_nouvelle_grille'] ) );
				$existante  = get_term_by( 'name', $nom_grille, 'liapg_grid' );
				if ( $existante ) {
					$term_id = $existante->term_id;
				} else {
					$nouvelle = wp_insert_term( $nom_grille, 'liapg_grid' );
					if ( ! is_wp_error( $nouvelle ) ) {
						$term_id = $nouvelle['term_id'];
					}
				}
			} elseif ( is_numeric( $choix_grille ) ) {
				$term_id = absint( $choix_grille );
			}
		}

		$lignes    = preg_split( '/\r\n|\r|\n/', trim( $texte ) );
		$crees     = 0;
		$ignorees  = 0;
		$erreurs   = array();

		foreach ( $lignes as $numero => $ligne ) {
			$ligne = trim( $ligne );
			if ( '' === $ligne ) {
				continue;
			}

			$champs = array_map( 'trim', explode( '|', $ligne ) );
			$titre  = isset( $champs[0] ) ? $champs[0] : '';
			$url    = isset( $champs[1] ) ? $champs[1] : '';
			$prix   = isset( $champs[2] ) ? $champs[2] : '';
			$image  = isset( $champs[3] ) ? $champs[3] : '';
			$grille_ligne = isset( $champs[4] ) ? $champs[4] : '';

			if ( '' === $titre || '' === $url ) {
				$ignorees++;
				/* translators: %d: line number in the pasted list */
				$erreurs[] = sprintf( __( 'Line %d skipped (missing title or link).', 'linformatique-neophyte-affiliate-product-grid' ), $numero + 1 );
				continue;
			}

			// If the line specifies its own grid (5th field, e.g. from an export), it takes priority over the global choice.
			$term_id_ligne = $term_id;
			if ( '' !== $grille_ligne ) {
				$terme_existant = get_term_by( 'name', $grille_ligne, 'liapg_grid' );
				if ( $terme_existant ) {
					$term_id_ligne = $terme_existant->term_id;
				} else {
					$terme_cree = wp_insert_term( $grille_ligne, 'liapg_grid' );
					if ( ! is_wp_error( $terme_cree ) ) {
						$term_id_ligne = $terme_cree['term_id'];
					}
				}
			}

			$post_id = wp_insert_post( array(
				'post_type'   => 'liapg_product',
				'post_title'  => sanitize_text_field( $titre ),
				'post_status' => $statut,
			), true );

			if ( is_wp_error( $post_id ) ) {
				$ignorees++;
				/* translators: 1: line number, 2: WordPress error message */
				$erreurs[] = sprintf( __( 'Line %1$d: %2$s', 'linformatique-neophyte-affiliate-product-grid' ), $numero + 1, $post_id->get_error_message() );
				continue;
			}

			update_post_meta( $post_id, '_liapg_lien', esc_url_raw( $url ) );
			if ( $prix ) {
				update_post_meta( $post_id, '_liapg_prix', sanitize_text_field( $prix ) );
			}
			if ( $image ) {
				update_post_meta( $post_id, '_liapg_image_url', esc_url_raw( $image ) );
			}
			if ( $term_id_ligne ) {
				wp_set_object_terms( $post_id, array( $term_id_ligne ), 'liapg_grid' );
			}

			$crees++;
		}

		set_transient( 'liapg_import_resultat_' . get_current_user_id(), array(
			'crees'    => $crees,
			'ignorees' => $ignorees,
			'erreurs'  => array_slice( $erreurs, 0, 10 ),
		), 60 );

		wp_safe_redirect( admin_url( 'edit.php?post_type=liapg_product&page=liapg-import&import=1' ) );
		exit;
	}

	public function show_import_notice() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'liapg-import' ) ) {
			return;
		}
		if ( ! isset( $_GET['import'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$resultat = get_transient( 'liapg_import_resultat_' . get_current_user_id() );
		if ( ! $resultat ) {
			return;
		}
		delete_transient( 'liapg_import_resultat_' . get_current_user_id() );

		$classe = $resultat['ignorees'] > 0 ? 'notice-warning' : 'notice-success';
		?>
		<div class="notice <?php echo esc_attr( $classe ); ?> is-dismissible">
			<p>
				✅
				<?php
				printf(
					/* translators: %d: number of gifts successfully imported */
					esc_html( _n( '%d gift imported.', '%d gifts imported.', $resultat['crees'], 'linformatique-neophyte-affiliate-product-grid' ) ),
					intval( $resultat['crees'] )
				);
				?>
				<?php if ( $resultat['ignorees'] > 0 ) : ?>
					⚠️
					<?php
					printf(
						/* translators: %d: number of lines skipped during import */
						esc_html( _n( '%d line skipped.', '%d lines skipped.', $resultat['ignorees'], 'linformatique-neophyte-affiliate-product-grid' ) ),
						intval( $resultat['ignorees'] )
					);
					?>
				<?php endif; ?>
			</p>
			<?php if ( ! empty( $resultat['erreurs'] ) ) : ?>
				<ul style="margin-left:20px;list-style:disc;">
					<?php foreach ( $resultat['erreurs'] as $erreur ) : ?>
						<li><?php echo esc_html( $erreur ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php
	}

	/* =====================================================================
	 * 10) SHORTCODE [liapg_grid]
	 * ===================================================================== */

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'grid' => '', 'ids' => '', 'limit' => -1, 'price' => '', 'columns' => '', 'rows' => '', 'scroll' => '', 'size' => '' ), $atts, 'liapg_grid' );

		$this->register_styles();
		$this->register_front_script();

		$args = array(
			'post_type'      => 'liapg_product',
			'post_status'    => 'publish',
			'posts_per_page' => intval( $atts['limit'] ),
			'orderby'        => 'menu_order date',
			'order'          => 'ASC',
		);

		if ( ! empty( $atts['grid'] ) ) {
			$args['tax_query'] = array( array( 'taxonomy' => 'liapg_grid', 'field' => 'slug', 'terms' => sanitize_title( $atts['grid'] ) ) );
		}
		if ( ! empty( $atts['ids'] ) ) {
			$args['post__in'] = array_map( 'intval', explode( ',', $atts['ids'] ) );
			$args['orderby']  = 'post__in';
			unset( $args['posts_per_page'] );
		}

		$query = new WP_Query( $args );
		if ( ! $query->have_posts() ) {
			return '<p>' . esc_html__( 'No gift to display at the moment.', 'linformatique-neophyte-affiliate-product-grid' ) . '</p>';
		}

		$disclosure      = trim( (string) get_option( self::OPTION_DISCLOSURE, $this->default_disclosure_text() ) );
		$affichage       = $this->affichage_settings();
		$mention_amazon  = ! empty( $affichage['amazon_mention'] ) ? __( 'As an Amazon Associate I earn from qualifying purchases.', 'linformatique-neophyte-affiliate-product-grid' ) : '';

		if ( 'yes' === strtolower( $atts['price'] ) ) {
			$afficher_prix = true;
		} elseif ( 'no' === strtolower( $atts['price'] ) ) {
			$afficher_prix = false;
		} else {
			$afficher_prix = ! empty( $affichage['afficher_prix'] );
		}

		// "More choices" button: tied to the grid being displayed (a single slug via the "grid" attribute).
		$bouton_actif   = false;
		$bouton_libelle = '';
		$bouton_url     = '';
		$mise_cols      = 0;
		$mise_rows      = 0;
		$mise_scroll    = 'none';
		$mise_taille    = 'medium';
		if ( ! empty( $atts['grid'] ) ) {
			$terme_grille = get_term_by( 'slug', sanitize_title( $atts['grid'] ), 'liapg_grid' );
			if ( $terme_grille ) {
				$bouton_actif   = '1' === get_term_meta( $terme_grille->term_id, '_liapg_bouton_actif', true );
				$bouton_libelle = get_term_meta( $terme_grille->term_id, '_liapg_bouton_libelle', true );
				$bouton_url     = get_term_meta( $terme_grille->term_id, '_liapg_bouton_url', true );
				$mise_cols      = absint( get_term_meta( $terme_grille->term_id, '_liapg_colonnes', true ) );
				$mise_rows      = absint( get_term_meta( $terme_grille->term_id, '_liapg_lignes', true ) );
				$mise_scroll    = get_term_meta( $terme_grille->term_id, '_liapg_scroll', true );
				$mise_taille    = get_term_meta( $terme_grille->term_id, '_liapg_taille', true );
			}
		}
		if ( ! $bouton_libelle ) {
			$bouton_libelle = $affichage['bouton_libelle_defaut'];
		}
		if ( ! $bouton_url ) {
			$bouton_url = $affichage['bouton_url_defaut'];
		}
		// The card only shows if the grid explicitly enabled it AND a link is available (dedicated or default).
		$afficher_bouton_plus = $bouton_actif && ! empty( $bouton_url );

		// Layout: shortcode attributes override the grid's own settings.
		$cols   = '' !== $atts['columns'] ? absint( $atts['columns'] ) : $mise_cols;
		$rows   = '' !== $atts['rows'] ? absint( $atts['rows'] ) : $mise_rows;
		$scroll = '' !== $atts['scroll'] ? sanitize_key( $atts['scroll'] ) : $mise_scroll;
		if ( ! in_array( $scroll, array( 'horizontal', 'vertical' ), true ) ) {
			$scroll = 'none';
		}
		$cols = min( $cols, 8 );
		$rows = min( $rows, 20 );
		if ( 'horizontal' === $scroll ) {
			$cols = $cols < 1 ? 3 : $cols;
			$rows = $rows < 1 ? 1 : $rows;
		}
		$taille = '' !== $atts['size'] ? sanitize_key( $atts['size'] ) : $mise_taille;
		if ( 'big' === $taille ) {
			$taille = 'large';
		}
		if ( ! in_array( $taille, array( 'small', 'large' ), true ) ) {
			$taille = 'medium';
		}
		$grid_classes = 'liapg-grid liapg-grid--' . $taille;
		$grid_style   = '';
		$grid_rows    = 0;
		if ( $cols > 0 ) {
			$grid_style = '--liapg-cols:' . $cols . ';--liapg-cols-m:' . min( $cols, 2 ) . ';';
			if ( 'horizontal' !== $scroll ) {
				$grid_classes .= ' liapg-grid--cols';
			}
		}
		if ( 'horizontal' === $scroll ) {
			$grid_classes .= ' liapg-grid--h';
			$grid_style   .= '--liapg-rows:' . $rows . ';';
		} elseif ( 'vertical' === $scroll && $rows > 0 ) {
			$grid_classes .= ' liapg-grid--v';
			$grid_rows     = $rows;
		}

		ob_start();
		?>
		<div class="liapg-grid-wrapper">
			<?php if ( $disclosure ) : ?>
				<p class="liapg-disclosure"><?php echo esc_html( $disclosure ); ?></p>
			<?php endif; ?>
			<?php if ( $mention_amazon ) : ?>
				<p class="liapg-disclosure liapg-disclosure-amazon"><?php echo esc_html( $mention_amazon ); ?></p>
			<?php endif; ?>
			<div class="<?php echo esc_attr( $grid_classes ); ?>"<?php if ( $grid_style ) : ?> style="<?php echo esc_attr( $grid_style ); ?>"<?php endif; ?><?php if ( $grid_rows ) : ?> data-rows="<?php echo esc_attr( $grid_rows ); ?>"<?php endif; ?>>
				<?php while ( $query->have_posts() ) : $query->the_post(); ?>
					<?php
					$post_id   = get_the_ID();
					$prix      = get_post_meta( $post_id, '_liapg_prix', true );
					$lien      = get_post_meta( $post_id, '_liapg_lien', true );
					$image_url = get_post_meta( $post_id, '_liapg_image_url', true );
					$titre     = get_the_title();

					if ( $image_url ) {
						$image = $image_url;
					} elseif ( has_post_thumbnail( $post_id ) ) {
						$image = get_the_post_thumbnail_url( $post_id, 'medium' );
					} else {
						$image = $this->placeholder_image( $titre );
					}

					$lien = $lien ? $lien : '#';
					?>
					<div class="liapg-carte">
						<a class="liapg-image-lien" href="<?php echo esc_url( $lien ); ?>" target="_blank" rel="nofollow sponsored noopener">
							<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $titre ); ?>" loading="lazy">
						</a>
						<div class="liapg-info">
							<a class="liapg-titre-lien" href="<?php echo esc_url( $lien ); ?>" target="_blank" rel="nofollow sponsored noopener"><?php echo esc_html( $titre ); ?></a>
							<?php if ( $afficher_prix && $prix ) : ?><span class="liapg-prix"><?php echo esc_html( $prix ); ?></span><?php endif; ?>
							<a class="liapg-cta" href="<?php echo esc_url( $lien ); ?>" target="_blank" rel="nofollow sponsored noopener"><?php echo esc_html( $affichage['cta_libelle'] ); ?></a>
						</div>
					</div>
				<?php endwhile; ?>
				<?php if ( $afficher_bouton_plus ) : ?>
					<a class="liapg-carte liapg-carte-plus" href="<?php echo esc_url( $bouton_url ); ?>" target="_blank" rel="nofollow sponsored noopener">
						<span class="liapg-plus-libelle"><?php echo esc_html( $bouton_libelle ); ?></span>
					</a>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $affichage['afficher_credit'] ) ) : ?>
				<p class="liapg-credit">
					<?php
					printf(
						/* translators: %s: linked plugin author name */
						esc_html__( 'Grid built with the plugin by %s.', 'linformatique-neophyte-affiliate-product-grid' ),
						'<a href="https://www.linformatiquepourlesneophytes.fr/" target="_blank" rel="noopener">L\'Informatique pour les Néophytes</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
		wp_reset_postdata();
		return ob_get_clean();
	}
}

endif; // class_exists

if ( class_exists( 'LIAPG_Affiliate_Grids_Plugin' ) ) {
	LIAPG_Affiliate_Grids_Plugin::instance();

	register_activation_hook( __FILE__, array( 'LIAPG_Affiliate_Grids_Plugin', 'activate' ) );
	register_deactivation_hook( __FILE__, array( 'LIAPG_Affiliate_Grids_Plugin', 'deactivate' ) );
	register_uninstall_hook( __FILE__, array( 'LIAPG_Affiliate_Grids_Plugin', 'uninstall' ) );
}