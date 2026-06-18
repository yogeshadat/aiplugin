<?php
/**
 * Plugin Name: Room AI Designer
 * Plugin URI: https://example.com/room-ai-designer
 * Description: Adds a shortcode-powered room image editing tool that sends uploaded images and free-form commands to an AI image editing API.
 * Version: 1.0.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: Room AI Designer
 * License: GPL-2.0-or-later
 * Text Domain: room-ai-designer
 *
 * @package RoomAIDesigner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Room_AI_Designer_Plugin {
	private const VERSION        = '1.0.0';
	private const REST_NAMESPACE = 'room-ai/v1';
	private const OPTION_NAME    = 'room_ai_designer_settings';
	private const UPLOAD_ROOT    = 'ai-designs';
	private const MAX_REFERENCES = 3;
	private const PROMPT_LIMIT   = 2000;

	private static ?Room_AI_Designer_Plugin $instance = null;

	private ?string $upload_subdir = null;

	public static function instance(): Room_AI_Designer_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( $this, 'add_settings_link' ) );
	}

	public static function activate(): void {
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			deactivate_plugins( plugin_basename( __FILE__ ) );
			wp_die(
				esc_html__( 'Room AI Designer requires PHP 8.1 or newer.', 'room-ai-designer' ),
				esc_html__( 'Plugin activation failed', 'room-ai-designer' ),
				array( 'back_link' => true )
			);
		}
	}

	public function register_assets(): void {
		wp_register_style(
			'room-ai-designer',
			plugins_url( 'assets/css/room-ai-designer.css', __FILE__ ),
			array(),
			self::VERSION
		);

		wp_register_script(
			'room-ai-designer',
			plugins_url( 'assets/js/room-ai-designer.js', __FILE__ ),
			array(),
			self::VERSION,
			true
		);

		wp_localize_script(
			'room-ai-designer',
			'RoomAIDesigner',
			array(
				'restUrl'       => esc_url_raw( rest_url( self::REST_NAMESPACE . '/generate' ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'maxUploadSize' => wp_max_upload_size(),
				'maxReferences' => self::MAX_REFERENCES,
				'strings'       => array(
					'generating'    => __( 'Generating your design...', 'room-ai-designer' ),
					'genericError'  => __( 'Unable to generate the image. Please try again.', 'room-ai-designer' ),
					'fileTooLarge'  => __( 'One or more selected images exceed the site upload limit.', 'room-ai-designer' ),
					'missingPrompt' => __( 'Please describe the design change you want.', 'room-ai-designer' ),
					'missingImage'  => __( 'Please upload a room image first.', 'room-ai-designer' ),
					'tooManyRefs'   => __( 'Please remove extra reference images before generating.', 'room-ai-designer' ),
				),
			)
		);
	}

	public function register_shortcode(): void {
		add_shortcode( 'room_ai_designer', array( $this, 'render_shortcode' ) );
	}

	/**
	 * Renders the public upload and prompt form.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public function render_shortcode( array $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'title'       => __( 'AI Room Designer', 'room-ai-designer' ),
				'description' => __( 'Upload a room photo, optionally add curtain or cloth references, then describe the change you want.', 'room-ai-designer' ),
				'button'      => __( 'Generate design', 'room-ai-designer' ),
			),
			$atts,
			'room_ai_designer'
		);

		wp_enqueue_style( 'room-ai-designer' );
		wp_enqueue_script( 'room-ai-designer' );

		ob_start();
		?>
		<div class="room-ai-designer" data-room-ai-designer>
			<form class="room-ai-designer__form" enctype="multipart/form-data">
				<div class="room-ai-designer__header">
					<h2 class="room-ai-designer__title"><?php echo esc_html( (string) $atts['title'] ); ?></h2>
					<p class="room-ai-designer__description"><?php echo esc_html( (string) $atts['description'] ); ?></p>
				</div>

				<label class="room-ai-designer__field">
					<span><?php esc_html_e( 'Room image', 'room-ai-designer' ); ?></span>
					<input type="file" name="room_image" accept="image/jpeg,image/png,image/webp" required>
					<small><?php esc_html_e( 'Upload a JPG, PNG, or WebP room photo.', 'room-ai-designer' ); ?></small>
				</label>

				<label class="room-ai-designer__field">
					<span><?php esc_html_e( 'Curtain or cloth reference images', 'room-ai-designer' ); ?></span>
					<input type="file" name="reference_images[]" accept="image/jpeg,image/png,image/webp" multiple>
					<small>
						<?php
						printf(
							/* translators: %d: maximum reference image count */
							esc_html__( 'Optional. Add up to %d product, fabric, or inspiration images.', 'room-ai-designer' ),
							self::MAX_REFERENCES
						);
						?>
					</small>
				</label>

				<label class="room-ai-designer__field">
					<span><?php esc_html_e( 'Design command', 'room-ai-designer' ); ?></span>
					<textarea name="prompt" rows="4" maxlength="<?php echo esc_attr( (string) self::PROMPT_LIMIT ); ?>" placeholder="<?php esc_attr_e( 'Example: Add beige blackout curtains on the back wall behind the bed.', 'room-ai-designer' ); ?>" required></textarea>
					<small><?php esc_html_e( 'Commands are free-form, so describe the room edit naturally.', 'room-ai-designer' ); ?></small>
				</label>

				<button type="submit" class="room-ai-designer__button"><?php echo esc_html( (string) $atts['button'] ); ?></button>
			</form>

			<div class="room-ai-designer__status" role="status" aria-live="polite" hidden></div>
			<div class="room-ai-designer__result" hidden></div>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/generate',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'generate_design' ),
				'permission_callback' => array( $this, 'can_generate' ),
			)
		);
	}

	public function can_generate( WP_REST_Request $request ): bool {
		/**
		 * Allows site owners to restrict public generation requests.
		 *
		 * Return false to block a request, or add your own authentication,
		 * membership, captcha, or rate-limit logic in a small companion plugin.
		 */
		return (bool) apply_filters( 'room_ai_designer_rest_permission', true, $request );
	}

	public function generate_design( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$settings = $this->get_settings();

		if ( empty( $settings['api_key'] ) ) {
			return new WP_Error(
				'room_ai_designer_missing_api_key',
				__( 'The Room AI Designer API key has not been configured.', 'room-ai-designer' ),
				array( 'status' => 500 )
			);
		}

		if ( ! function_exists( 'curl_version' ) && ! function_exists( 'wp_remote_post' ) ) {
			return new WP_Error(
				'room_ai_designer_http_unavailable',
				__( 'The server cannot make outbound AI API requests.', 'room-ai-designer' ),
				array( 'status' => 500 )
			);
		}

		$prompt = $this->sanitize_prompt( (string) $request->get_param( 'prompt' ) );
		if ( '' === $prompt ) {
			return new WP_Error(
				'room_ai_designer_missing_prompt',
				__( 'Please enter a design command.', 'room-ai-designer' ),
				array( 'status' => 400 )
			);
		}

		$file_params      = $request->get_file_params();
		$room_files       = $this->normalize_uploaded_files( $file_params, 'room_image' );
		$reference_files  = $this->normalize_uploaded_files( $file_params, 'reference_images' );

		if ( empty( $room_files ) ) {
			return new WP_Error(
				'room_ai_designer_missing_room_image',
				__( 'Please upload a room image.', 'room-ai-designer' ),
				array( 'status' => 400 )
			);
		}

		if ( count( $reference_files ) > self::MAX_REFERENCES ) {
			return new WP_Error(
				'room_ai_designer_too_many_references',
				sprintf(
					/* translators: %d: maximum reference image count */
					__( 'Please upload no more than %d reference images.', 'room-ai-designer' ),
					self::MAX_REFERENCES
				),
				array( 'status' => 400 )
			);
		}

		try {
			$room_upload = $this->store_uploaded_image( $room_files[0], self::UPLOAD_ROOT . '/originals' );

			$reference_uploads = array();
			foreach ( $reference_files as $reference_file ) {
				$reference_upload    = $this->store_uploaded_image( $reference_file, self::UPLOAD_ROOT . '/references' );
				$reference_uploads[] = $reference_upload;
			}

			$generation = $this->call_openai_image_edit( $settings, $prompt, $room_upload, $reference_uploads );
			$result     = $this->store_generated_image(
				$generation['binary'],
				(string) $settings['output_format'],
				self::UPLOAD_ROOT . '/results'
			);
		} catch ( Exception $exception ) {
			return new WP_Error(
				'room_ai_designer_generation_failed',
				$exception->getMessage(),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response(
			array(
				'success'          => true,
				'image_url'        => $result['url'],
				'generated_image'  => $this->attachment_response( $result ),
				'room_image'       => $this->attachment_response( $room_upload ),
				'reference_images' => array_map( array( $this, 'attachment_response' ), $reference_uploads ),
				'revised_prompt'   => $generation['revised_prompt'],
			)
		);
	}

	public function register_settings_page(): void {
		add_options_page(
			__( 'Room AI Designer', 'room-ai-designer' ),
			__( 'Room AI Designer', 'room-ai-designer' ),
			'manage_options',
			'room-ai-designer',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings(): void {
		register_setting(
			'room_ai_designer_options',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => $this->default_settings(),
			)
		);

		add_settings_section(
			'room_ai_designer_api',
			__( 'AI image editing API', 'room-ai-designer' ),
			function (): void {
				echo '<p>' . esc_html__( 'Configure OpenAI image editing. The shortcode sends the uploaded room image, optional references, and the visitor command to this API.', 'room-ai-designer' ) . '</p>';
			},
			'room-ai-designer'
		);

		add_settings_field(
			'api_key',
			__( 'OpenAI API key', 'room-ai-designer' ),
			array( $this, 'render_api_key_field' ),
			'room-ai-designer',
			'room_ai_designer_api'
		);

		add_settings_field(
			'model',
			__( 'Image edit model', 'room-ai-designer' ),
			array( $this, 'render_model_field' ),
			'room-ai-designer',
			'room_ai_designer_api'
		);

		add_settings_field(
			'size',
			__( 'Output size', 'room-ai-designer' ),
			array( $this, 'render_size_field' ),
			'room-ai-designer',
			'room_ai_designer_api'
		);

		add_settings_field(
			'quality',
			__( 'Quality', 'room-ai-designer' ),
			array( $this, 'render_quality_field' ),
			'room-ai-designer',
			'room_ai_designer_api'
		);

		add_settings_field(
			'output_format',
			__( 'Output format', 'room-ai-designer' ),
			array( $this, 'render_output_format_field' ),
			'room-ai-designer',
			'room_ai_designer_api'
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Room AI Designer', 'room-ai-designer' ); ?></h1>
			<?php if ( ! function_exists( 'curl_version' ) ) : ?>
				<div class="notice notice-warning">
					<p><?php esc_html_e( 'The PHP cURL extension is recommended for reliable image API requests.', 'room-ai-designer' ); ?></p>
				</div>
			<?php endif; ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'room_ai_designer_options' );
				do_settings_sections( 'room-ai-designer' );
				submit_button();
				?>
			</form>
			<hr>
			<h2><?php esc_html_e( 'Shortcode', 'room-ai-designer' ); ?></h2>
			<p><?php esc_html_e( 'Add this shortcode to any page or post:', 'room-ai-designer' ); ?></p>
			<code>[room_ai_designer]</code>
		</div>
		<?php
	}

	public function render_api_key_field(): void {
		$settings = $this->get_settings();
		printf(
			'<input type="password" class="regular-text" name="%1$s[api_key]" value="%2$s" autocomplete="off" spellcheck="false">',
			esc_attr( self::OPTION_NAME ),
			esc_attr( (string) $settings['api_key'] )
		);
		echo '<p class="description">' . esc_html__( 'Stored in the WordPress options table. Keep this key private.', 'room-ai-designer' ) . '</p>';
	}

	public function render_model_field(): void {
		$settings = $this->get_settings();
		printf(
			'<input type="text" class="regular-text" name="%1$s[model]" value="%2$s">',
			esc_attr( self::OPTION_NAME ),
			esc_attr( (string) $settings['model'] )
		);
		echo '<p class="description">' . esc_html__( 'Default: gpt-image-1. Use another compatible image editing model if your account supports it.', 'room-ai-designer' ) . '</p>';
	}

	public function render_size_field(): void {
		$settings = $this->get_settings();
		$options  = array( 'auto', '1024x1024', '1536x1024', '1024x1536' );
		$this->render_select( 'size', $options, (string) $settings['size'] );
	}

	public function render_quality_field(): void {
		$settings = $this->get_settings();
		$options  = array( 'auto', 'low', 'medium', 'high' );
		$this->render_select( 'quality', $options, (string) $settings['quality'] );
	}

	public function render_output_format_field(): void {
		$settings = $this->get_settings();
		$options  = array( 'png', 'jpeg', 'webp' );
		$this->render_select( 'output_format', $options, (string) $settings['output_format'] );
	}

	public function add_settings_link( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=room-ai-designer' ) ),
			esc_html__( 'Settings', 'room-ai-designer' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * @param array<string, mixed> $input Raw option values.
	 *
	 * @return array<string, string>
	 */
	public function sanitize_settings( array $input ): array {
		$defaults = $this->default_settings();
		$output   = array();

		$output['api_key'] = isset( $input['api_key'] ) ? sanitize_text_field( (string) $input['api_key'] ) : $defaults['api_key'];
		$output['model']   = isset( $input['model'] ) ? sanitize_key( (string) $input['model'] ) : $defaults['model'];

		$allowed_sizes             = array( 'auto', '1024x1024', '1536x1024', '1024x1536' );
		$output['size']            = isset( $input['size'] ) && in_array( $input['size'], $allowed_sizes, true ) ? (string) $input['size'] : $defaults['size'];
		$allowed_quality           = array( 'auto', 'low', 'medium', 'high' );
		$output['quality']         = isset( $input['quality'] ) && in_array( $input['quality'], $allowed_quality, true ) ? (string) $input['quality'] : $defaults['quality'];
		$allowed_formats           = array( 'png', 'jpeg', 'webp' );
		$output['output_format']   = isset( $input['output_format'] ) && in_array( $input['output_format'], $allowed_formats, true ) ? (string) $input['output_format'] : $defaults['output_format'];

		return $output;
	}

	/**
	 * @return array<string, string>
	 */
	private function default_settings(): array {
		return array(
			'api_key'       => '',
			'model'         => 'gpt-image-1',
			'size'          => '1024x1024',
			'quality'       => 'auto',
			'output_format' => 'png',
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function get_settings(): array {
		$options = get_option( self::OPTION_NAME, array() );

		if ( ! is_array( $options ) ) {
			$options = array();
		}

		return wp_parse_args( $options, $this->default_settings() );
	}

	private function render_select( string $field, array $options, string $selected ): void {
		printf( '<select name="%s[%s]">', esc_attr( self::OPTION_NAME ), esc_attr( $field ) );

		foreach ( $options as $option ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $option ),
				selected( $selected, $option, false ),
				esc_html( ucfirst( (string) $option ) )
			);
		}

		echo '</select>';
	}

	private function sanitize_prompt( string $prompt ): string {
		$prompt = sanitize_textarea_field( wp_unslash( $prompt ) );
		$prompt = trim( $prompt );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $prompt, 0, self::PROMPT_LIMIT );
		}

		return substr( $prompt, 0, self::PROMPT_LIMIT );
	}

	/**
	 * @param array<string, mixed> $file_params REST file params.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_uploaded_files( array $file_params, string $field ): array {
		if ( empty( $file_params[ $field ] ) || ! is_array( $file_params[ $field ] ) ) {
			return array();
		}

		$file = $file_params[ $field ];

		if ( isset( $file['name'] ) && is_array( $file['name'] ) ) {
			$files = array();
			foreach ( $file['name'] as $index => $name ) {
				$error = (int) ( $file['error'][ $index ] ?? UPLOAD_ERR_NO_FILE );
				if ( UPLOAD_ERR_NO_FILE === $error ) {
					continue;
				}

				$files[] = array(
					'name'     => $name,
					'type'     => $file['type'][ $index ] ?? '',
					'tmp_name' => $file['tmp_name'][ $index ] ?? '',
					'error'    => $error,
					'size'     => (int) ( $file['size'][ $index ] ?? 0 ),
				);
			}

			return $files;
		}

		if ( UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return array();
		}

		return array( $file );
	}

	/**
	 * @param array<string, mixed> $file Upload array in $_FILES format.
	 *
	 * @return array<string, mixed>
	 * @throws RuntimeException When validation or storage fails.
	 */
	private function store_uploaded_image( array $file, string $subdir ): array {
		$this->assert_upload_is_valid( $file );

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$uploaded = $this->with_upload_subdir(
			$subdir,
			function () use ( $file ): array {
				$result = wp_handle_upload(
					$file,
					array(
						'test_form' => false,
						'mimes'     => $this->allowed_mimes(),
					)
				);

				if ( isset( $result['error'] ) ) {
					throw new RuntimeException( sanitize_text_field( (string) $result['error'] ) );
				}

				return $result;
			}
		);

		return $this->insert_attachment( $uploaded['file'], $uploaded['url'], $uploaded['type'] );
	}

	/**
	 * @return array<string, mixed>
	 * @throws RuntimeException When the API call fails or response is invalid.
	 */
	private function call_openai_image_edit( array $settings, string $prompt, array $room_upload, array $reference_uploads ): array {
		$fields = array(
			'model'         => (string) $settings['model'],
			'prompt'        => $prompt,
			'n'             => '1',
			'size'          => (string) $settings['size'],
			'quality'       => (string) $settings['quality'],
			'output_format' => (string) $settings['output_format'],
		);

		$image_field_name = empty( $reference_uploads ) ? 'image' : 'image[]';
		$files            = array(
			array(
				'name'     => $image_field_name,
				'path'     => (string) $room_upload['file'],
				'filename' => basename( (string) $room_upload['file'] ),
				'mime'     => (string) $room_upload['mime_type'],
			),
		);

		foreach ( $reference_uploads as $reference_upload ) {
			$files[] = array(
				'name'     => $image_field_name,
				'path'     => (string) $reference_upload['file'],
				'filename' => basename( (string) $reference_upload['file'] ),
				'mime'     => (string) $reference_upload['mime_type'],
			);
		}

		$payload = $this->build_multipart_payload( $fields, $files );
		$args    = array(
			'timeout' => 180,
			'headers' => array(
				'Authorization' => 'Bearer ' . (string) $settings['api_key'],
				'Content-Type'  => 'multipart/form-data; boundary=' . $payload['boundary'],
			),
			'body'    => $payload['body'],
		);

		/**
		 * Filters the OpenAI images edit endpoint.
		 *
		 * Advanced users can point this to a compatible proxy or provider.
		 */
		$endpoint = (string) apply_filters( 'room_ai_designer_openai_endpoint', 'https://api.openai.com/v1/images/edits' );
		$response = wp_remote_post( $endpoint, $args );

		if ( is_wp_error( $response ) ) {
			throw new RuntimeException( $response->get_error_message() );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( 200 > $status || 299 < $status ) {
			throw new RuntimeException( $this->extract_api_error_message( $data, $status ) );
		}

		if ( ! is_array( $data ) || empty( $data['data'][0] ) || ! is_array( $data['data'][0] ) ) {
			throw new RuntimeException( __( 'The AI API returned an unexpected response.', 'room-ai-designer' ) );
		}

		$item = $data['data'][0];

		if ( ! empty( $item['b64_json'] ) && is_string( $item['b64_json'] ) ) {
			$binary = base64_decode( $item['b64_json'], true );
			if ( false === $binary ) {
				throw new RuntimeException( __( 'The AI API returned invalid image data.', 'room-ai-designer' ) );
			}

			return array(
				'binary'         => $binary,
				'revised_prompt' => isset( $item['revised_prompt'] ) ? sanitize_text_field( (string) $item['revised_prompt'] ) : '',
			);
		}

		if ( ! empty( $item['url'] ) && is_string( $item['url'] ) ) {
			$image_response = wp_remote_get(
				$item['url'],
				array(
					'timeout' => 60,
				)
			);

			if ( is_wp_error( $image_response ) ) {
				throw new RuntimeException( $image_response->get_error_message() );
			}

			$image_status = wp_remote_retrieve_response_code( $image_response );
			if ( 200 > $image_status || 299 < $image_status ) {
				throw new RuntimeException( __( 'The generated image could not be downloaded.', 'room-ai-designer' ) );
			}

			return array(
				'binary'         => wp_remote_retrieve_body( $image_response ),
				'revised_prompt' => isset( $item['revised_prompt'] ) ? sanitize_text_field( (string) $item['revised_prompt'] ) : '',
			);
		}

		throw new RuntimeException( __( 'The AI API response did not include an image.', 'room-ai-designer' ) );
	}

	/**
	 * @param array<string, string> $fields Text fields.
	 * @param array<int, array<string, string>> $files File fields.
	 *
	 * @return array{boundary: string, body: string}
	 * @throws RuntimeException When a file cannot be read.
	 */
	private function build_multipart_payload( array $fields, array $files ): array {
		$boundary = 'room-ai-' . wp_generate_uuid4();
		$eol      = "\r\n";
		$body     = '';

		foreach ( $fields as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}

			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $name . '"' . $eol . $eol;
			$body .= (string) $value . $eol;
		}

		foreach ( $files as $file ) {
			$content = file_get_contents( $file['path'] );
			if ( false === $content ) {
				throw new RuntimeException( __( 'An uploaded image could not be read.', 'room-ai-designer' ) );
			}

			$body .= '--' . $boundary . $eol;
			$body .= 'Content-Disposition: form-data; name="' . $file['name'] . '"; filename="' . $this->sanitize_multipart_filename( $file['filename'] ) . '"' . $eol;
			$body .= 'Content-Type: ' . $file['mime'] . $eol . $eol;
			$body .= $content . $eol;
		}

		$body .= '--' . $boundary . '--' . $eol;

		return array(
			'boundary' => $boundary,
			'body'     => $body,
		);
	}

	private function sanitize_multipart_filename( string $filename ): string {
		return str_replace( array( "\r", "\n", '"' ), '', sanitize_file_name( $filename ) );
	}

	/**
	 * @return array<string, mixed>
	 * @throws RuntimeException When the image cannot be stored.
	 */
	private function store_generated_image( string $binary, string $format, string $subdir ): array {
		if ( '' === $binary ) {
			throw new RuntimeException( __( 'The generated image was empty.', 'room-ai-designer' ) );
		}

		$format    = in_array( $format, array( 'png', 'jpeg', 'webp' ), true ) ? $format : 'png';
		$extension = 'jpeg' === $format ? 'jpg' : $format;
		$mime_type = 'image/' . $format;
		$filename  = sprintf( 'room-ai-result-%s-%s.%s', gmdate( 'Ymd-His' ), wp_generate_password( 8, false, false ), $extension );

		$uploaded = $this->with_upload_subdir(
			$subdir,
			function () use ( $filename, $binary ): array {
				$result = wp_upload_bits( $filename, null, $binary );
				if ( ! empty( $result['error'] ) ) {
					throw new RuntimeException( sanitize_text_field( (string) $result['error'] ) );
				}

				return $result;
			}
		);

		return $this->insert_attachment( $uploaded['file'], $uploaded['url'], $mime_type );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function insert_attachment( string $file_path, string $url, string $mime_type ): array {
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$title         = pathinfo( basename( $file_path ), PATHINFO_FILENAME );
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime_type,
				'post_title'     => sanitize_text_field( $title ),
				'post_status'    => 'inherit',
			),
			$file_path
		);

		if ( is_wp_error( $attachment_id ) ) {
			throw new RuntimeException( $attachment_id->get_error_message() );
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
		if ( is_array( $metadata ) && ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		return array(
			'id'        => (int) $attachment_id,
			'file'      => $file_path,
			'url'       => $url,
			'mime_type' => $mime_type,
		);
	}

	/**
	 * @param array<string, mixed> $attachment Attachment record.
	 *
	 * @return array<string, mixed>
	 */
	private function attachment_response( array $attachment ): array {
		return array(
			'id'  => (int) $attachment['id'],
			'url' => esc_url_raw( (string) $attachment['url'] ),
		);
	}

	/**
	 * @param array<string, mixed> $file Upload array in $_FILES format.
	 *
	 * @throws RuntimeException When upload validation fails.
	 */
	private function assert_upload_is_valid( array $file ): void {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error ) {
			throw new RuntimeException( $this->upload_error_message( $error ) );
		}

		$tmp_name = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			throw new RuntimeException( __( 'The uploaded image is invalid.', 'room-ai-designer' ) );
		}

		$max_size = (int) wp_max_upload_size();
		$size     = (int) ( $file['size'] ?? 0 );
		if ( 0 >= $size || $size > $max_size ) {
			throw new RuntimeException( __( 'The uploaded image exceeds the site upload limit.', 'room-ai-designer' ) );
		}

		$type = wp_check_filetype_and_ext( $tmp_name, (string) ( $file['name'] ?? '' ), $this->allowed_mimes() );
		if ( empty( $type['type'] ) || ! in_array( $type['type'], array_values( $this->allowed_mimes() ), true ) ) {
			throw new RuntimeException( __( 'Only JPG, PNG, and WebP images are supported.', 'room-ai-designer' ) );
		}
	}

	/**
	 * @return array<string, string>
	 */
	private function allowed_mimes(): array {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
		);
	}

	private function upload_error_message( int $error ): string {
		return match ( $error ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'The uploaded image is too large.', 'room-ai-designer' ),
			UPLOAD_ERR_PARTIAL => __( 'The image upload did not complete.', 'room-ai-designer' ),
			UPLOAD_ERR_NO_FILE => __( 'Please choose an image to upload.', 'room-ai-designer' ),
			default => __( 'The image could not be uploaded.', 'room-ai-designer' ),
		};
	}

	/**
	 * @template T
	 *
	 * @param callable():T $callback Callback that runs while upload_dir is overridden.
	 *
	 * @return T
	 */
	private function with_upload_subdir( string $subdir, callable $callback ): mixed {
		$this->upload_subdir = trim( $subdir, '/' );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		try {
			return $callback();
		} finally {
			remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
			$this->upload_subdir = null;
		}
	}

	/**
	 * @param array<string, string> $uploads WordPress upload directory data.
	 *
	 * @return array<string, string>
	 */
	public function filter_upload_dir( array $uploads ): array {
		if ( null === $this->upload_subdir ) {
			return $uploads;
		}

		$subdir = '/' . $this->upload_subdir;

		$uploads['subdir'] = $subdir;
		$uploads['path']   = $uploads['basedir'] . $subdir;
		$uploads['url']    = $uploads['baseurl'] . $subdir;

		return $uploads;
	}

	private function extract_api_error_message( mixed $data, int $status ): string {
		if ( is_array( $data ) && ! empty( $data['error']['message'] ) && is_string( $data['error']['message'] ) ) {
			return sanitize_text_field( $data['error']['message'] );
		}

		return sprintf(
			/* translators: %d: HTTP status code */
			__( 'The AI API request failed with HTTP status %d.', 'room-ai-designer' ),
			$status
		);
	}
}

register_activation_hook( __FILE__, array( 'Room_AI_Designer_Plugin', 'activate' ) );

Room_AI_Designer_Plugin::instance();
