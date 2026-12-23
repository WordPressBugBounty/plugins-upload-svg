<?php

// Exit if accessed directly.
if( ! defined( 'ABSPATH' ) ){
	
	exit;
}

class SVGUPL_Upload {

		private $sanitizer;
		
		function __construct(){
			
			// Checking site params. Otherwise, we stop further execution
			if( ! $this->check_version_php() || ! $this->check_version_wp() ){
				
				return;
			}
			
			// Register svg mime in WP
			add_filter( 'upload_mimes', array( $this, 'allow_mime_type_svg' ) );
			
			// Correct mimetype
			add_filter( 'wp_check_filetype_and_ext', array( $this, 'correct_mimetype_svg' ), 100, 4 );
			
			// The plugin configuration is available only to the administrator role
			add_action( 'plugins_loaded', array( $this, 'admin_page_view' ) );
			
			// Apply the same policy to form uploads and sideloads.
			add_filter( 'wp_handle_sideload_prefilter', array( $this, 'svg_upload_process' ) );
			add_filter( 'wp_upload_bits', array( $this, 'filter_upload_bits' ) );
			add_filter( 'wp_handle_upload_prefilter', array( $this, 'svg_upload_process' ) );
						
			// Set meta WP
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'svg_attache_meta' ), 10, 2 );
			
			// Style load
			add_action( 'admin_footer', array( $this, 'load_assets' ) );
			
			add_filter( 'wp_calculate_image_srcset_meta', array( $this, 'srcset_off' ), 10, 4 );
		}
		
		/*
		**
		 *
		 * Sanitize a submitted settings value.
		 *
		 * @param string $key       Form field name.
		 * @param array  $post_data Unslashed form data, verified by a nonce.
		 * @return string
		 */
		 
		private function sanitize_form_value( $key, $post_data ) {
			if( ! isset( $post_data[ $key ] ) || ! is_scalar( $post_data[ $key ] ) ) {
				return '';
			}

			$value = sanitize_text_field( (string) $post_data[ $key ] );
			return str_replace( "'", '', $value );
		}
		
		/*
		**
		 *   Plugin styles & script
		 *
		 */
		
		public function load_assets(){
			wp_enqueue_style ( SVGUPL_PLUGIN_SHORT_NAME, SVGUPL_PLUGIN_URL . 'assets/css/plugin_style.css', array(), SVGUPL_PLUGIN_VERSION );
		}
		
		/*
		**
		 *   Checking the current PHP version 
		 *
		 *  @return bool
		 */
		
		private function check_version_php(){
			
			if( version_compare( PHP_VERSION, SVGUPL_PHP_MIN_VERSION, '<' ) ){
				
				$this->view_notice( 
					'notice-error', 
					'<b>' . SVGUPL_PLUGIN_NAME . ':</b> ' . __( 'Minimum required PHP version ( or later ) ', 'upload-svg' ) . SVGUPL_PHP_MIN_VERSION
				);
				return false;
			}
			return true;
		}
		
		/*
		**
		 *  Checking the current WP version 
		 *
		 *  @return bool
		 */
		
		private function check_version_wp(){
			global $wp_version;
			
			if( version_compare( $wp_version, SVGUPL_WP_MIN_VERSION, '<' ) ){
				$this->view_notice( 
					'notice-error', 
					'<b>' . SVGUPL_PLUGIN_NAME . ':</b> ' . __( 'Minimum required WP version ( or later ) ', 'upload-svg' ) . SVGUPL_WP_MIN_VERSION
				);
				return false;
			}
			return true;
		}
		
		/*
		**
		 *  Displays a notification in the admin panel
		 *
		 *  @param string $type Accepts 'notice-error', 'notice-success', 'notice-warning', 'notice-info', 'is-dismissible'
		 *  @param string $message
		 */
		
		public function view_notice( $type,  $message ){
			
			?>
				<div class="notice <?php echo wp_kses_post( $type ); ?>">
					<p>
						<?php echo wp_kses_post( $message ); ?>
					</p>
				</div>
			<?php
		}
		
		/*
		**
		 *  The plugin settings page is available only to the system administrator
		 *
		 */
		
		public function admin_page_view(){
			
			if( ! current_user_can('administrator') ){
				
				return;
			}
			
			// Keep all existing roles
			add_action( 'current_screen', array( $this, 'save_all_users_roles' ) );
			
			// Add menu
			add_action( 'admin_menu', array( $this, 'admin_page_view_menu' ) );
			
			// Add link
			add_filter( 'plugin_action_links_' . SVGUPL_PLUGIN_NAME . '/' . SVGUPL_PLUGIN_NAME . '.php', array( $this, 'admin_plugin_link' ), 10, 2 );
		}

		/*
		**
		 *  Menu item
		 *
		 */
		
		public function admin_page_view_menu(){
			
			if( ! current_user_can('administrator') ){
				
				return;
			}

			add_menu_page(  
				__( 'Upload SVG', 'upload-svg' ),
				__( 'Upload SVG', 'upload-svg' ),       
				'administrator',          
				'upload-svg',                   
				array( $this, 'admin_setting_page'),
				'dashicons-upload', 90
			);  
		}
		
		/*
		**
		 *  Link to settings
		 *
		 *  @return string
		 */
		
		public function admin_plugin_link( $links, $file )
		{
			if( ! current_user_can('administrator') ){
				
				return $links;
			}
			
			array_unshift( 
				$links, 
				'<a href="admin.php?page=' . SVGUPL_PLUGIN_NAME . '">' . __( 'Settings', 'upload-svg' ) . '</a>' 
			);
			
			return $links;
		}
		
		/*
		**
		 *  View setting HTML page
		 *
		 */
		 
		public function admin_setting_page(){
			
			if( ! current_user_can('administrator') ){
				
				return;
			}
			
			$user_roles = get_option( SVGUPL_PLUGIN_SHORT_NAME . '_user_roles' );
			$params     = get_option( SVGUPL_PLUGIN_SHORT_NAME . '_params' );
			$file_limit = get_option( SVGUPL_PLUGIN_SHORT_NAME . '_file_limit' );

			$request_method = isset( $_SERVER['REQUEST_METHOD'] )
				? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
				: '';

			// Process form data only after verifying the request nonce.
			if( 'POST' === $request_method ) {
				check_admin_referer( 'save_current_config', 'params_nonce' );
				$post_data = wp_unslash( $_POST );

				if( '1' === $this->sanitize_form_value( 'save_params', $post_data ) ) {
					
					$params = array();
					foreach( $user_roles as $role_slug ){
						
						if( ! empty( $role_slug ) ){
							
							$post_value = $this->sanitize_form_value( 'role_' . $role_slug, $post_data );
							
							if( ! empty($post_value) ){
								
								$params[ $role_slug ] = $post_value;
							}
						}
					}
					
					// Save the received values
					update_option( SVGUPL_PLUGIN_SHORT_NAME . '_params', $params );
					
					// File limit
					$file_limit = 0;
					
					$submitted_file_limit = $this->sanitize_form_value( 'file_limit', $post_data );
					if( (int) $submitted_file_limit > 0 ) {
						
						$file_limit = (int) $submitted_file_limit;
					}
					
					// Save
					update_option( SVGUPL_PLUGIN_SHORT_NAME . '_file_limit', $file_limit );
					
					$this->view_notice( 
						'notice-success', 
						__( 'The changes were saved successfully.', 'upload-svg' )
					);
				}
			}
			
			// Settings are not saved, we create by default
			if( ! is_array( $params ) && $user_roles ){
				
				$params = array();
				foreach( $user_roles as $role_slug ){
					
					if( $role_slug == 'administrator' ){
						
						$params[ $role_slug ] = 'sanitized';
					}else{
						
						$params[ $role_slug ] = 'disabled';
					}
				}
				
				// Save option file limit default
				update_option( SVGUPL_PLUGIN_SHORT_NAME . '_file_limit', 0 );
				
				// Saving parameters by default
				update_option( SVGUPL_PLUGIN_SHORT_NAME . '_params', $params );
			}
		
			if( is_array( $user_roles ) && current_user_can('administrator') ){
				
				$option_array = array(
					'sanitized'     => esc_html__( 'Enable SVG Upload with Sanitization', 'upload-svg' ),
					'non-sanitized' => esc_html__( 'Enable SVG Upload without Sanitization', 'upload-svg' ),
					'disabled'      => esc_html__( 'Disable SVG Upload', 'upload-svg' )
				);

				?>
					<div class="wrap">
						<h2><?php echo esc_html__( 'Upload SVG', 'upload-svg' ); ?></h2>
						
						<div class="postbox" style="margin-top:10px">
							<div class="inside" style="padding-bottom:2px">
								<h3><?php echo esc_html__( 'Important Security Notice', 'upload-svg'); ?></h3>
								
								<p>
									<?php echo esc_html__( 'SVG files may contain malicious code, including JavaScript, making them a potential security risk.', 'upload-svg'); ?>
								</p>
								
								<p>
									<?php echo esc_html__( 'Configure SVG file upload mode for each user role in the dropdown lists. Choose whether to enable sanitization for uploaded SVG files to enhance security. Consider limiting the file size of uploaded SVGs for additional safety.', 'upload-svg'); ?>
								</p>
								
								<p class="notice notice-large notice-warning">
									<?php echo esc_html__( 'We strongly recommend enabling the upload mode only with sanitization and only for trusted user roles.', 'upload-svg'); ?>
								</p>
							</div>
						</div>
						
						
						<div class="postbox" style="margin-top:10px">
							<div class="inside" style="padding-bottom:2px">
								<div class="settings_select_block_info">
									<?php 
										echo esc_html__( 'Available user roles and permissions for uploading SVG images. Select the desired settings options.', 'upload-svg' );
									?>
								</div>
								<form action="<?php echo esc_url( admin_url( 'admin.php?page=' . SVGUPL_PLUGIN_NAME ) ); ?>" name="save_params" method="post" >
									
									<?php 
										wp_nonce_field( 'save_current_config', 'params_nonce' ); 
									
										// Roles
										foreach( $user_roles as $role_slug ){
											
											if( !empty( $role_slug ) ){
												?>
													<div class="settings_select_block">
														<span><?php echo esc_html( $role_slug ); ?></span>
														
														<select name="role_<?php echo esc_html( $role_slug ); ?>" >
															<?php
																// Options
																foreach( $option_array as $mode => $option ){
																	
																	$selected = '';
																	if( 
																		array_key_exists( $role_slug,  $params) 
																		&& ! empty( $params[$role_slug] ) 
																		&& $params[$role_slug] == $mode 
																	){
																		$selected = 'selected';
																	}
																	?>
																		<option value="<?php echo esc_html( $mode ); ?>" <?php echo esc_html( $selected ); ?> ><?php echo esc_html( $option ); ?></option>
																	<?php
																}
															?>
														</select>
													</div>
												<?php
											}
										}
									?>
									
									<div class="settings_limit_block">
										<span ><?php echo esc_html__( 'SVG file upload limit, KB (0 - unlimited)', 'upload-svg' ); ?></span>
										
										<input type="number" name="file_limit" value="<?php echo esc_html( $file_limit ); ?>" >
									</div>
									
									<p class="submit">
										<input type="submit" class="button button-primary" value="<?php echo esc_html__( 'Save сhanges', 'upload-svg' ); ?>" >
									</p>
									<input type="hidden" name="save_params" value="1">
								</form>
							</div>
						</div>	
					</div>
				<?php
			}
		}
		
		/*
		**
		 *   We check that the admin is on the plugin settings page. 
		 *   We save all user roles
		 *
		 */
		
		public function save_all_users_roles(){
			
			global $wp_roles;
			
			// Check current page
			$screen = get_current_screen();
			if( 'toplevel_page_' . SVGUPL_PLUGIN_NAME === $screen->id && current_user_can('administrator') ){
				
				$user_roles = array();
				
				// Forming an array of roles
				foreach( $wp_roles->roles as $role_slug => $role ){
					
					if( !empty( $role_slug ) ){
						
						$user_roles[] = esc_attr( $role_slug );
					}
				}
				
				// Save user roles
				update_option( SVGUPL_PLUGIN_SHORT_NAME . '_user_roles', $user_roles );
			}else{
				return;
			}
		}
		
		// Authentication can change after plugins_loaded, especially for API requests.
		private function upload_mode() {
			$roles  = wp_get_current_user()->roles;
			$role   = reset( $roles );
			$params = get_option( SVGUPL_PLUGIN_SHORT_NAME . '_params' );
			$mode   = $role && is_array( $params ) && isset( $params[ $role ] ) ? $params[ $role ] : '';

			return in_array( $mode, array( 'sanitized', 'non-sanitized' ), true ) ? $mode : '';
		}

		private function svg_extension( $name ) {
			// Check both the supplied name and the name WordPress will store.
			foreach ( array( $name, sanitize_file_name( $name ) ) as $filename ) {
				$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
				if ( 'svg' === $ext || 'svgz' === $ext ) {
					return $ext;
				}
			}
			return '';
		}

		public function allow_mime_type_svg( $mimes ) {
			if ( $this->upload_mode() ) {
				$mimes['svg']  = 'image/svg+xml';
				$mimes['svgz'] = 'image/svg+xml';
			}
			return $mimes;
		}

		public function correct_mimetype_svg( $data, $file, $filename, $mimes ) {
			$ext = $this->svg_extension( $filename );
			if ( $ext && $this->upload_mode() ) {
				$data['type'] = 'image/svg+xml';
				$data['ext']  = $ext;
			}
			return $data;
		}

		// wp_upload_bits() writes the original bytes even if a filter changes the array.
		public function filter_upload_bits( $upload ) {
			if ( is_array( $upload ) && isset( $upload['name'] ) && $this->svg_extension( $upload['name'] ) ) {
				return __( 'SVG uploads through this method are disabled. Please use the Media Library.', 'upload-svg' );
			}
			return $upload;
		}

		public function svg_upload_process( $file ) {
			if ( ! empty( $file['error'] ) || empty( $file['name'] ) || ! $this->svg_extension( $file['name'] ) ) {
				return $file;
			}

			$mode = $this->upload_mode();
			if ( ! $mode ) {
				$file['error'] = __( 'Sorry, you cannot upload SVG files. Contact your system administrator.', 'upload-svg' );
				return $file;
			}

			if ( empty( $file['tmp_name'] ) || ! is_file( $file['tmp_name'] ) || ! is_readable( $file['tmp_name'] ) ) {
				$file['error'] = __( 'Could not read this SVG file.', 'upload-svg' );
				return $file;
			}

			// REST sideloads may omit the size field.
			$limit = (int) get_option( SVGUPL_PLUGIN_SHORT_NAME . '_file_limit' );
			$size  = filesize( $file['tmp_name'] );
			if ( false === $size ) {
				$file['error'] = __( 'Could not read this SVG file.', 'upload-svg' );
				return $file;
			}
			if ( $limit > 0 && $size > $limit * KB_IN_BYTES ) {
				$file['error'] = sprintf(
					/* translators: %s: Maximum allowed SVG file size in kilobytes. */
					__( 'Sorry, the allowed file size has been exceeded. Allowed size: %s KB', 'upload-svg' ),
					$limit
				);
				return $file;
			}

			if ( 'sanitized' === $mode ) {
				try {
					$sanitized = $this->action_sanitize( $file['tmp_name'] );
				} catch ( \Throwable $exception ) {
					$sanitized = false;
				}
				if ( ! $sanitized ) {
					$file['error'] = __( 'Could not sanitize this SVG file!', 'upload-svg' );
				}
			}
			return $file;
		}

		/*
		**
		 *   Get the SVG file sizes
		 *
		 *   @param $file_path 
		 *
		 *   @return array
		 */
		
		public function svg_sizes( $file_path ){
			$svg    = false;
			$width  = 0;
			$height = 0;

			$libxml_error_state = libxml_use_internal_errors( true );

			try {
				$svg = simplexml_load_file( $file_path, 'SimpleXMLElement', LIBXML_NONET );
			} catch( \Throwable $exception ) {
				$svg = false;
			}

			libxml_clear_errors();
			libxml_use_internal_errors( $libxml_error_state );
			
			if( $svg ){
				
				$attributes = $svg->attributes();
				
				// Data from size
				if( isset( $attributes->width, $attributes->height ) ){
					
					if( substr( trim( (string) $attributes->width ), -1 ) != '%' ){
						
						$width = floatval( $attributes->width );
					}
					if( substr( trim( (string) $attributes->height ), -1 ) != '%' ){
						
						$height = floatval( $attributes->height );
					}
				}
				
				// Data from viewBox
				if( ( ! $width || ! $height ) && isset( $attributes->viewBox ) ){
					
					$sizes = preg_split( '/[\s,]+/', trim( (string) $attributes->viewBox ) );
					
					if( isset( $sizes[2], $sizes[3] ) ){
						
						$width  = floatval( $sizes[2] );
						$height = floatval( $sizes[3] );
					}
				}
			}
			return array( 
				'width'       => $width, 
				'height'      => $height,
				'orientation' => ( $width > $height ) ? 'landscape' : 'portrait',
			);
		}
		
		/*
		**
		 *   Get the SVG file sizes
		 *
		 *   @param array $metadata      An array of attachment meta data.
		 *   @param int   $attachment_id Attachment Id to process.
		 *
		 *   @return mixed Metadata for attachment.
		 */
		
		public function svg_attache_meta( $metadata, $attachment_id ){
			
			$mime = get_post_mime_type( $attachment_id );
			
			if( 'image/svg+xml' === $mime ){
				
				$svg_path   = get_attached_file( $attachment_id );
				$upload_dir = wp_upload_dir();

				if( ! $svg_path || ! file_exists( $svg_path ) ) {
					return $metadata;
				}
				
				$relative_path = str_replace( trailingslashit( $upload_dir[ 'basedir' ] ), '', $svg_path );
				$svg_sizes = $this->svg_sizes( $svg_path );

				if( ! $svg_sizes ){
					
					return $metadata;
				}
				
				$svg_width  = intval( $svg_sizes[ 'width' ] );
				$svg_height = intval( $svg_sizes[ 'height' ] );
			
				$metadata = array(
					'width'  => $svg_width,
					'height' => $svg_height,
					'file'   => $relative_path,
				);
			}
			return $metadata;
		}
		
		/*
		**
		 *   Clearing data
		 *
		 *   @param string $file_path
		 *
		 *   @return bool
		 */
		
		protected function action_sanitize( $file_path ){
			if( ! class_exists( 'WP_Filesystem_Direct' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
				require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			}

			$filesystem = new WP_Filesystem_Direct( null );
			$data       = $filesystem->get_contents( $file_path );

			if( false === $data ) {
				return false;
			}
			
			$is_zipped = $this->is_gzipped( $data );
			if( $is_zipped ){
				
				$data = gzdecode( $data );

				if( $data === false ){
					
					return false;
				}
			}
			
			// load sanitizer
			$this->sanitizer = new \enshrined\svgSanitize\Sanitizer();
			$this->sanitizer->removeXMLTag( true );
			$this->sanitizer->minify( true );

			$clean = $this->sanitizer->sanitize( $data );
			
			if( $clean === false ){
				
				return false;
			}

			if( $is_zipped ){
				$clean = gzencode( $clean );
			}
			
			$file_mode = octdec( $filesystem->getchmod( $file_path ) );
			if( ! $file_mode ) {
				$file_mode = 0644;
			}

			// Save cleaned file and preserve permissions of the uploaded temp file.
			return $filesystem->put_contents( $file_path, $clean, $file_mode );
		}
		
		/*
		**
		 *   Check svg data on gzipped
		 *
		 *   @param string $data
		 *
		 *   @return string
		 */
		
		public function is_gzipped( $data ){
			
			if( function_exists('mb_strpos') ){
				
				return 0 === mb_strpos( $data, "\x1f" . "\x8b" . "\x08" );
			}else{
				
				return 0 === strpos( $data, "\x1f" . "\x8b" . "\x08" );
			}
		}
		
		/*
		**
		 *   Disable generate srcset
		 *
		 *   @return array
		 */
		
		public function srcset_off( $image_meta, $size_array, $image_src, $attachment_id ){
			
			if( $attachment_id && 'image/svg+xml' === get_post_mime_type( $attachment_id ) ){
				
				$image_meta['sizes'] = array();
			}
			return $image_meta;
		}
}
